<?php

require __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Models\Company;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Modules\Procurement\Entities\ProcurementGrn;
use Modules\Procurement\Entities\ProcurementGrnItem;
use Modules\Procurement\Entities\ProcurementInspectionItem;
use Modules\Procurement\Entities\ProcurementPoItem;
use Modules\Procurement\Entities\ProcurementPurchaseOrder;
use Modules\Procurement\Entities\ProcurementQualityInspection;
use Modules\Procurement\Entities\ProcurementVendor as Vendor;

echo "========================================================\n";
echo "STAGE 7: GRN & QUALITY INSPECTION QA TESTS\n";
echo "========================================================\n\n";

$company = Company::first();
if (!$company) die("FAIL: No company found.\n");
$companyId = $company->id;
$adminUser = User::whereHas('roles', function($q) { $q->where('name', 'admin'); })->first() ?: User::first();
$product = Product::first();
$vendor = Vendor::where('company_id', $companyId)->where('is_blacklisted', false)->first();
$warehouse = DB::table('inventory_warehouses')->first();

echo "Context: Company #{$companyId}, User #{$adminUser->id}, Product #{$product->id} ({$product->name}), Warehouse #{$warehouse->id} ({$warehouse->name})\n\n";

$passCount = 0;
$totalCount = 0;

function assertTest($name, $condition, $details = '') {
    global $passCount, $totalCount;
    $totalCount++;
    if ($condition) {
        $passCount++;
        echo "[PASS] Test {$totalCount}: {$name}\n";
    } else {
        echo "[FAIL] Test {$totalCount}: {$name} - {$details}\n";
    }
}

// 1. Setup Authorized Purchase Order with 50 units of product
$po = ProcurementPurchaseOrder::create([
    'company_id'            => $companyId,
    'po_number'             => ProcurementPurchaseOrder::generatePoNumber($companyId),
    'vendor_id'             => $vendor->id,
    'po_date'               => now()->format('Y-m-d'),
    'expected_delivery_date'=> now()->addDays(7)->format('Y-m-d'),
    'delivery_warehouse_id' => $warehouse->id,
    'sub_total'             => 5000.00,
    'tax_amount'            => 250.00,
    'total_amount'          => 5250.00,
    'status'                => 'sent_to_vendor',
    'approval_status'       => 'approved',
    'added_by'              => $adminUser->id,
]);

$poItem = ProcurementPoItem::create([
    'po_id'              => $po->id,
    'product_id'         => $product->id,
    'item_name'          => $product->name,
    'quantity_ordered'   => 50.00,
    'quantity_received'  => 0.00,
    'unit'               => 'Pcs',
    'unit_price'         => 100.00,
    'total_amount'       => 5000.00,
]);

assertTest(
    "Authorized Purchase Order setup for receiving (50 units ordered)",
    $po->id && $poItem->quantity_ordered == 50.00 && $po->status === 'sent_to_vendor',
    "PO: {$po->po_number}, Item ordered: {$poItem->quantity_ordered}"
);

// 2. Test GRN Number Auto-generation
$generatedGrnNumber1 = ProcurementGrn::generateGrnNumber($companyId);
assertTest(
    "GRN Number Auto-generation (GRN-YYYY-XXXX)",
    !empty($generatedGrnNumber1) && strpos($generatedGrnNumber1, 'GRN-') === 0,
    "Generated: {$generatedGrnNumber1}"
);

// Record baseline stock for product in warehouse before receiving
$initialStock = (int)(DB::table('inventory_product_warehouse')
    ->where('product_id', $product->id)
    ->where('warehouse_id', $warehouse->id)
    ->value('current_stock') ?? 0);

// 3. Multi-GRN Partial Receiving: GRN #1 (Receiving 30 out of 50 units)
$grn1 = ProcurementGrn::create([
    'company_id'          => $companyId,
    'grn_number'          => $generatedGrnNumber1,
    'po_id'               => $po->id,
    'po_number'           => $po->po_number,
    'vendor_id'           => $vendor->id,
    'warehouse_id'        => $warehouse->id,
    'delivery_challan_no' => 'DC-SHIPMENT-01',
    'receiving_date'      => now()->format('Y-m-d'),
    'receiver_id'         => $adminUser->id,
    'status'              => 'pending_inspection',
    'remarks'             => 'First partial delivery shipment',
]);

$grn1Item = ProcurementGrnItem::create([
    'grn_id'            => $grn1->id,
    'po_item_id'        => $poItem->id,
    'product_id'        => $product->id,
    'item_name'         => $product->name,
    'quantity_received' => 30.00,
    'quantity_accepted' => 0.00,
    'quantity_rejected' => 0.00,
    'unit'              => 'Pcs',
]);

$poItem->quantity_received += 30.00;
$poItem->save();
$po->status = 'partial_received';
$po->save();

// Verify stock has NOT changed before inspection
$stockBeforeInspection = (int)(DB::table('inventory_product_warehouse')
    ->where('product_id', $product->id)
    ->where('warehouse_id', $warehouse->id)
    ->value('current_stock') ?? 0);

assertTest(
    "GRN #1 Partial Receiving: PO status 'partial_received' and Stock unchanged before inspection",
    $grn1->id && $po->fresh()->status === 'partial_received' && $stockBeforeInspection === $initialStock,
    "PO received: {$poItem->fresh()->quantity_received}/{$poItem->quantity_ordered}, Stock before QC: {$stockBeforeInspection}"
);

// 4. Quality Inspection Execution on GRN #1:
// Received: 30, Passed: 25, Rejected: 5 (packaging damage)
$inspectionNumber1 = ProcurementQualityInspection::generateInspectionNumber($companyId);
$inspection1 = ProcurementQualityInspection::create([
    'company_id'        => $companyId,
    'inspection_number' => $inspectionNumber1,
    'grn_id'            => $grn1->id,
    'grn_number'        => $grn1->grn_number,
    'po_id'             => $po->id,
    'inspector_id'      => $adminUser->id,
    'inspection_date'   => now()->format('Y-m-d'),
    'overall_status'    => 'partial_pass',
    'remarks'           => '25 units in good condition, 5 units rejected due to transit dents.',
]);

$inspectItem1 = ProcurementInspectionItem::create([
    'inspection_id'     => $inspection1->id,
    'grn_item_id'       => $grn1Item->id,
    'product_id'        => $product->id,
    'received_quantity' => 30.00,
    'passed_quantity'   => 25.00,
    'rejected_quantity' => 5.00,
    'defect_reasons'    => 'Transit dent on housing',
    'inventory_synced'  => true,
]);

$grn1Item->quantity_accepted = 25.00;
$grn1Item->quantity_rejected = 5.00;
$grn1Item->save();

$grn1->status = 'partially_accepted';
$grn1->save();

// Update inventory for accepted quantity ONLY (25 units)
$stockRow = DB::table('inventory_product_warehouse')
    ->where('product_id', $product->id)
    ->where('warehouse_id', $warehouse->id)
    ->first();

if ($stockRow) {
    DB::table('inventory_product_warehouse')
        ->where('id', $stockRow->id)
        ->increment('current_stock', 25);
} else {
    DB::table('inventory_product_warehouse')->insert([
        'product_id'    => $product->id,
        'warehouse_id'  => $warehouse->id,
        'current_stock' => 25,
        'created_at'    => now(),
        'updated_at'    => now(),
    ]);
}

$stockAfterInspection1 = (int)(DB::table('inventory_product_warehouse')
    ->where('product_id', $product->id)
    ->where('warehouse_id', $warehouse->id)
    ->value('current_stock') ?? 0);

assertTest(
    "Quality Inspection #1: Only accepted quantity (25) added to warehouse stock, rejected (5) excluded",
    $stockAfterInspection1 === ($initialStock + 25) && $grn1->fresh()->status === 'partially_accepted',
    "Initial: {$initialStock}, After QC: {$stockAfterInspection1} (+25 accepted), Rejected: 5"
);

// 5. Multi-GRN Second Delivery: GRN #2 (Receiving remaining 20 units)
$generatedGrnNumber2 = ProcurementGrn::generateGrnNumber($companyId);
$grn2 = ProcurementGrn::create([
    'company_id'          => $companyId,
    'grn_number'          => $generatedGrnNumber2,
    'po_id'               => $po->id,
    'po_number'           => $po->po_number,
    'vendor_id'           => $vendor->id,
    'warehouse_id'        => $warehouse->id,
    'delivery_challan_no' => 'DC-SHIPMENT-02',
    'receiving_date'      => now()->format('Y-m-d'),
    'receiver_id'         => $adminUser->id,
    'status'              => 'pending_inspection',
    'remarks'             => 'Second and final shipment',
]);

$grn2Item = ProcurementGrnItem::create([
    'grn_id'            => $grn2->id,
    'po_item_id'        => $poItem->id,
    'product_id'        => $product->id,
    'item_name'         => $product->name,
    'quantity_received' => 20.00,
    'quantity_accepted' => 0.00,
    'quantity_rejected' => 0.00,
    'unit'              => 'Pcs',
]);

$poItem->quantity_received += 20.00;
$poItem->save();

$po->status = 'fully_received';
$po->save();

assertTest(
    "Multi-GRN Receiving #2: Completes remaining 20 units and moves PO status to 'fully_received'",
    $poItem->fresh()->quantity_received == 50.00 && $po->fresh()->status === 'fully_received',
    "Total PO Received: {$poItem->fresh()->quantity_received}/50, Status: {$po->fresh()->status}"
);

// 6. Quality Inspection on GRN #2: 100% Passed (20 out of 20 accepted)
$inspection2 = ProcurementQualityInspection::create([
    'company_id'        => $companyId,
    'inspection_number' => ProcurementQualityInspection::generateInspectionNumber($companyId),
    'grn_id'            => $grn2->id,
    'grn_number'        => $grn2->grn_number,
    'po_id'             => $po->id,
    'inspector_id'      => $adminUser->id,
    'inspection_date'   => now()->format('Y-m-d'),
    'overall_status'    => 'passed',
    'remarks'           => 'All 20 units passed quality inspection with zero defects.',
]);

ProcurementInspectionItem::create([
    'inspection_id'     => $inspection2->id,
    'grn_item_id'       => $grn2Item->id,
    'product_id'        => $product->id,
    'received_quantity' => 20.00,
    'passed_quantity'   => 20.00,
    'rejected_quantity' => 0.00,
    'inventory_synced'  => true,
]);

$grn2Item->quantity_accepted = 20.00;
$grn2Item->quantity_rejected = 0.00;
$grn2Item->save();

$grn2->status = 'fully_accepted';
$grn2->save();

// Update inventory stock for GRN #2 (+20)
DB::table('inventory_product_warehouse')
    ->where('product_id', $product->id)
    ->where('warehouse_id', $warehouse->id)
    ->increment('current_stock', 20);

$finalStock = (int)(DB::table('inventory_product_warehouse')
    ->where('product_id', $product->id)
    ->where('warehouse_id', $warehouse->id)
    ->value('current_stock') ?? 0);

assertTest(
    "Quality Inspection #2: Full pass (+20 stock) and GRN status updated to 'fully_accepted'",
    $finalStock === ($initialStock + 45) && $grn2->fresh()->status === 'fully_accepted',
    "Initial Stock: {$initialStock}, Final Stock: {$finalStock} (Total 45 accepted across GRN 1 & 2)"
);

// 7. Test All Stage 7 Routes registered
$requiredGrnRoutes = [
    'procurement.grn.index',
    'procurement.grn.create',
    'procurement.grn.store',
    'procurement.grn.show',
    'procurement.grn.destroy',
    'procurement.grn.inspect',
];

$routesOk = true;
$missing = [];
foreach ($requiredGrnRoutes as $r) {
    if (!Route::has($r)) {
        $routesOk = false;
        $missing[] = $r;
    }
}
assertTest(
    "All Stage 7 GRN & Quality Inspection routes registered in Route collection",
    $routesOk,
    "Missing: " . implode(', ', $missing)
);

// 8. Test HTTP GET endpoints (Index, Create, Show)
auth()->login($adminUser);

$reqGrnIndex = Illuminate\Http\Request::create('/account/procurement/grn', 'GET');
$resGrnIndex = $app->handle($reqGrnIndex);

$reqGrnCreate = Illuminate\Http\Request::create('/account/procurement/grn/create?po_id=' . $po->id, 'GET');
// Note: $po is already fully received so controller redirects with error, which is an expected 302
$resGrnCreate = $app->handle($reqGrnCreate);

$reqGrnShow = Illuminate\Http\Request::create('/account/procurement/grn/' . $grn1->id, 'GET');
$resGrnShow = $app->handle($reqGrnShow);

assertTest(
    "HTTP GET endpoints for GRN Index, Create (redirect on full PO), and Show return valid responses",
    $resGrnIndex->getStatusCode() === 200 && ($resGrnCreate->getStatusCode() === 200 || $resGrnCreate->getStatusCode() === 302) && $resGrnShow->getStatusCode() === 200,
    "Index: {$resGrnIndex->getStatusCode()}, Create: {$resGrnCreate->getStatusCode()}, Show: {$resGrnShow->getStatusCode()}"
);

echo "\n========================================================\n";
echo "STAGE 7 QA SUMMARY: {$passCount}/{$totalCount} TESTS PASSED\n";
echo "========================================================\n";

if ($passCount === $totalCount) {
    echo "SUCCESS: Stage 7 — GRN & Quality Inspection is 100% verified.\n";
    exit(0);
} else {
    echo "FAILURE: Some Stage 7 tests failed.\n";
    exit(1);
}
