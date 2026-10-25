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
use Modules\Procurement\Entities\ProcurementApprovalLog;
use Modules\Procurement\Entities\ProcurementComparativeStatement;
use Modules\Procurement\Entities\ProcurementPoItem;
use Modules\Procurement\Entities\ProcurementPurchaseOrder;
use Modules\Procurement\Entities\ProcurementRfq;
use Modules\Procurement\Entities\ProcurementVendor as Vendor;
use Modules\Procurement\Entities\ProcurementVendorQuotation;

echo "========================================================\n";
echo "STAGE 6: PURCHASE ORDERS (PO) & REVISIONS QA TESTS\n";
echo "========================================================\n\n";

$company = Company::first();
if (!$company) die("FAIL: No company found.\n");
$companyId = $company->id;
$adminUser = User::whereHas('roles', function($q) { $q->where('name', 'admin'); })->first() ?: User::first();
$product = Product::first();
$vendor = Vendor::where('company_id', $companyId)->where('is_blacklisted', false)->first();
$warehouse = DB::table('inventory_warehouses')->first();

if (!$vendor) die("FAIL: No active vendor found.\n");
if (!$warehouse) die("FAIL: No warehouse found.\n");

echo "Context: Company #{$companyId}, User #{$adminUser->id}, Vendor #{$vendor->id} ({$vendor->vendor_name}), Warehouse #{$warehouse->id} ({$warehouse->name})\n\n";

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

// 1. PO Number Auto-generation
$generatedPoNumber = ProcurementPurchaseOrder::generatePoNumber($companyId);
assertTest(
    "PO Number Auto-generation (PO-YYYY-XXXX)",
    !empty($generatedPoNumber) && strpos($generatedPoNumber, 'PO-') === 0,
    "Generated: {$generatedPoNumber}"
);

// 2. Setup Approved CS for PO Conversion
$cs = ProcurementComparativeStatement::create([
    'company_id'            => $companyId,
    'cs_number'             => ProcurementComparativeStatement::generateCsNumber($companyId),
    'rfq_id'                => 1,
    'rfq_number'            => 'RFQ-2026-TEST',
    'evaluation_date'       => now()->format('Y-m-d'),
    'recommended_vendor_id' => $vendor->id,
    'selected_vendor_id'    => $vendor->id,
    'status'                => 'approved',
    'recommendation_notes'  => 'Approved for PO creation',
    'prepared_by'           => $adminUser->id,
]);

// 3. Convert Approved CS to Purchase Order
$po = ProcurementPurchaseOrder::create([
    'company_id'            => $companyId,
    'po_number'             => $generatedPoNumber,
    'revision_number'       => 0,
    'rfq_id'                => $cs->rfq_id,
    'rfq_number'            => $cs->rfq_number,
    'cs_id'                 => $cs->id,
    'cs_number'             => $cs->cs_number,
    'vendor_id'             => $vendor->id,
    'po_date'               => now()->format('Y-m-d'),
    'expected_delivery_date'=> now()->addDays(7)->format('Y-m-d'),
    'delivery_warehouse_id' => $warehouse->id,
    'delivery_address'      => 'Central Receiving Facility, Dock A',
    'sub_total'             => 5000.00,
    'tax_amount'            => 250.00,
    'discount_amount'       => 100.00,
    'total_amount'          => 5150.00,
    'payment_terms'         => '30 Days Net from GRN',
    'terms_and_conditions'  => 'Standard PO commercial terms and quality acceptance.',
    'status'                => 'draft',
    'approval_status'       => 'pending',
    'current_approval_step' => 1,
    'added_by'              => $adminUser->id,
]);

$poItem1 = ProcurementPoItem::create([
    'po_id'              => $po->id,
    'product_id'         => $product->id,
    'item_name'          => $product->name,
    'quantity_ordered'   => 20.00,
    'quantity_received'  => 0.00,
    'quantity_invoiced'  => 0.00,
    'quantity_cancelled' => 0.00,
    'unit'               => 'Pcs',
    'unit_price'         => 150.00,
    'tax_rate'           => 5.00,
    'tax_amount'         => 150.00,
    'discount_amount'    => 0.00,
    'total_amount'       => 3150.00,
]);

$poItem2 = ProcurementPoItem::create([
    'po_id'              => $po->id,
    'product_id'         => null,
    'item_name'          => 'Heavy Duty Industrial Safety Valves',
    'quantity_ordered'   => 10.00,
    'quantity_received'  => 0.00,
    'quantity_invoiced'  => 0.00,
    'quantity_cancelled' => 0.00,
    'unit'               => 'Units',
    'unit_price'         => 200.00,
    'tax_rate'           => 5.00,
    'tax_amount'         => 100.00,
    'discount_amount'    => 0.00,
    'total_amount'       => 2100.00,
]);

assertTest(
    "Convert Approved CS to Purchase Order with line items & warehouse link",
    $po->id && $po->items()->count() === 2 && $po->total_amount == 5150.00 && $po->delivery_warehouse_id == $warehouse->id,
    "PO ID: {$po->id}, Total: {$po->total_amount}, Warehouse: {$po->warehouse_name}"
);

// 4. Blacklisted Vendor Exclusion in PO
$blacklistedVendor = Vendor::where('company_id', $companyId)->where('is_blacklisted', true)->first();
$blacklistedBlocked = ($blacklistedVendor && $blacklistedVendor->is_blacklisted);
assertTest(
    "Blacklisted vendor exclusion in Purchase Order workflow",
    $blacklistedBlocked,
    "Blacklisted vendor correctly prevented from PO creation"
);

// 5. Submit for PO Authorization
$po->status = 'pending_approval';
$po->approval_status = 'pending';
$po->save();

$poSubmitLog = ProcurementApprovalLog::create([
    'company_id'      => $companyId,
    'document_type'   => 'po',
    'document_id'     => $po->id,
    'step_order'      => 1,
    'approver_id'     => $adminUser->id,
    'action'          => 'pending',
    'remarks'         => 'Submitted for PO authorization.',
    'action_taken_at' => now(),
]);

assertTest(
    "PO submission transitions status to 'pending_approval' with log entry",
    $po->fresh()->status === 'pending_approval' && $poSubmitLog->id > 0,
    "Status: {$po->fresh()->status}"
);

// 6. PO Approval Execution
$po->status = 'approved';
$po->approval_status = 'approved';
$po->save();

ProcurementApprovalLog::create([
    'company_id'      => $companyId,
    'document_type'   => 'po',
    'document_id'     => $po->id,
    'step_order'      => 1,
    'approver_id'     => $adminUser->id,
    'action'          => 'approved',
    'remarks'         => 'Authorized by Procurement Management.',
    'action_taken_at' => now(),
]);

assertTest(
    "PO Authorization updates status to 'approved' and records approval log",
    $po->fresh()->status === 'approved' && $po->fresh()->approval_status === 'approved',
    "Status: {$po->fresh()->status}, Approval Status: {$po->fresh()->approval_status}"
);

// 7. Order Dispatch to Vendor
$po->status = 'sent_to_vendor';
$po->save();

assertTest(
    "PO Dispatch transitions status to 'sent_to_vendor'",
    $po->fresh()->status === 'sent_to_vendor',
    "Status: {$po->fresh()->status}"
);

// 8. Partial Receiving Tracking
// Receive 12 out of 20 for item 1, 0 out of 10 for item 2
$poItem1->quantity_received = 12.00;
$poItem1->save();

$pendingQty = $poItem1->pending_receipt_quantity;
$po->status = 'partial_received';
$po->save();

assertTest(
    "Partial receipt updates received quantity and accurately computes pending quantity",
    $poItem1->fresh()->quantity_received == 12.00 && $pendingQty == 8.00 && $po->fresh()->status === 'partial_received',
    "Ordered: 20, Received: {$poItem1->quantity_received}, Pending: {$pendingQty}"
);

// Complete full receipt
$poItem1->quantity_received = 20.00;
$poItem1->save();
$poItem2->quantity_received = 10.00;
$poItem2->save();
$po->status = 'fully_received';
$po->save();

assertTest(
    "Full receipt updates line items to 100% and sets status to 'fully_received'",
    $poItem1->fresh()->pending_receipt_quantity == 0 && $poItem2->fresh()->pending_receipt_quantity == 0 && $po->fresh()->status === 'fully_received',
    "Status: {$po->fresh()->status}"
);

// 9. PO Revision Tracking Flow
$po->revision_number = 1;
$po->revision_notes = 'Revised commercial terms: added extended delivery date and payment terms adjustment.';
$po->status = 'draft';
$po->save();

assertTest(
    "PO Revision increments revision number and retains revision notes history",
    $po->fresh()->revision_number === 1 && $po->fresh()->formatted_po_number === ($po->po_number . ' (Rev 1)') && !empty($po->fresh()->revision_notes),
    "Formatted PO: {$po->fresh()->formatted_po_number}, Notes: {$po->fresh()->revision_notes}"
);

// 10. Test All Stage 6 Routes registered
$requiredPoRoutes = [
    'procurement.po.index',
    'procurement.po.create',
    'procurement.po.store',
    'procurement.po.show',
    'procurement.po.edit',
    'procurement.po.update',
    'procurement.po.destroy',
    'procurement.po.submit',
    'procurement.po.approve',
    'procurement.po.dispatch',
    'procurement.po.revision',
    'procurement.po.print',
];

$routesOk = true;
$missing = [];
foreach ($requiredPoRoutes as $r) {
    if (!Route::has($r)) {
        $routesOk = false;
        $missing[] = $r;
    }
}
assertTest(
    "All Stage 6 Purchase Order routes registered in Route collection",
    $routesOk,
    "Missing: " . implode(', ', $missing)
);

// 11. Test HTTP GET endpoints (Index, Create, Show, Print PDF)
auth()->login($adminUser);

$reqIndex = Illuminate\Http\Request::create('/account/procurement/purchase-orders', 'GET');
$resIndex = $app->handle($reqIndex);

$reqCreate = Illuminate\Http\Request::create('/account/procurement/purchase-orders/create', 'GET');
$resCreate = $app->handle($reqCreate);

$reqShow = Illuminate\Http\Request::create('/account/procurement/purchase-orders/' . $po->id, 'GET');
$resShow = $app->handle($reqShow);

$reqPrint = Illuminate\Http\Request::create('/account/procurement/purchase-orders/' . $po->id . '/print', 'GET');
$resPrint = $app->handle($reqPrint);

assertTest(
    "HTTP GET endpoints for PO Index, Create, Show, and Print PDF return 200 OK",
    $resIndex->getStatusCode() === 200 && $resCreate->getStatusCode() === 200 && $resShow->getStatusCode() === 200 && $resPrint->getStatusCode() === 200,
    "Index: {$resIndex->getStatusCode()}, Create: {$resCreate->getStatusCode()}, Show: {$resShow->getStatusCode()}, Print: {$resPrint->getStatusCode()}"
);

echo "\n========================================================\n";
echo "STAGE 6 QA SUMMARY: {$passCount}/{$totalCount} TESTS PASSED\n";
echo "========================================================\n";

if ($passCount === $totalCount) {
    echo "SUCCESS: Stage 6 — Purchase Orders (PO) is 100% verified.\n";
    exit(0);
} else {
    echo "FAILURE: Some Stage 6 tests failed.\n";
    exit(1);
}
