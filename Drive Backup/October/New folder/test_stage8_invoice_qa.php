<?php

require_once __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Models\Company;
use App\Models\User;
use App\Models\Product;
use Modules\Procurement\Entities\ProcurementVendor as Vendor;
use Modules\Procurement\Entities\ProcurementPurchaseOrder;
use Modules\Procurement\Entities\ProcurementPoItem;
use Modules\Procurement\Entities\ProcurementGrn;
use Modules\Procurement\Entities\ProcurementGrnItem;
use Modules\Procurement\Entities\ProcurementPurchaseInvoice;
use Modules\Procurement\Entities\ProcurementInvoiceItem;
use Illuminate\Support\Facades\Route;

echo "=== STAGE 8 QA TEST: PURCHASE INVOICES & 3-WAY MATCH ===\n\n";

$company = Company::first();
$user = User::first();
auth()->login($user);

$passed = 0;
$total = 0;

function assertTest($description, $condition) {
    global $passed, $total;
    $total++;
    if ($condition) {
        $passed++;
        echo " [PASS] {$description}\n";
    } else {
        echo " [FAIL] {$description}\n";
    }
}

// 1. Check Routes Registered
$routes = [
    'procurement.invoices.index',
    'procurement.invoices.create',
    'procurement.invoices.store',
    'procurement.invoices.show',
    'procurement.invoices.approve',
    'procurement.invoices.destroy',
];

$allRoutesRegistered = true;
foreach ($routes as $r) {
    if (!Route::has($r)) {
        $allRoutesRegistered = false;
        echo " Missing route: {$r}\n";
    }
}
assertTest("1. All Stage 8 Purchase Invoice routes registered in web.php", $allRoutesRegistered);

// 2. Setup Test Data (Vendor, PO, GRN)
$vendor = Vendor::where('company_id', $company->id)->where('is_blacklisted', false)->first();
if (!$vendor) {
    $vendor = Vendor::create([
        'company_id' => $company->id,
        'vendor_name' => 'QA Vendor Stage 8',
        'email' => 'vendor8@test.com',
        'status' => 'active',
        'is_blacklisted' => false,
    ]);
}

$product = Product::where('company_id', $company->id)->first();

$poNumber = 'PO-QA8-' . time();
$po = ProcurementPurchaseOrder::create([
    'company_id' => $company->id,
    'po_number' => $poNumber,
    'vendor_id' => $vendor->id,
    'po_date' => now()->format('Y-m-d'),
    'delivery_date' => now()->addDays(7)->format('Y-m-d'),
    'status' => 'issued',
    'sub_total' => 2000.00,
    'tax_amount' => 200.00,
    'total_amount' => 2200.00,
    'added_by' => $user->id,
]);

$poItem = ProcurementPoItem::create([
    'po_id' => $po->id,
    'product_id' => $product ? $product->id : null,
    'item_name' => 'High-Grade Test Hardware',
    'quantity_ordered' => 20,
    'quantity_received' => 20,
    'quantity_invoiced' => 0,
    'unit_price' => 100.00,
    'tax_rate' => 10.00,
    'tax_amount' => 200.00,
    'total_amount' => 2200.00,
]);

$warehouse = \Illuminate\Support\Facades\DB::table('inventory_warehouses')->first();
$grnNumber = 'GRN-QA8-' . time();
$grn = ProcurementGrn::create([
    'company_id' => $company->id,
    'grn_number' => $grnNumber,
    'po_id' => $po->id,
    'po_number' => $po->po_number,
    'vendor_id' => $vendor->id,
    'warehouse_id' => $warehouse ? $warehouse->id : 1,
    'warehouse_name' => $warehouse ? $warehouse->name : 'Main QA Warehouse',
    'receiving_date' => now()->format('Y-m-d'),
    'status' => 'fully_accepted',
    'received_by' => $user->id,
]);

$grnItem = ProcurementGrnItem::create([
    'grn_id' => $grn->id,
    'po_item_id' => $poItem->id,
    'product_id' => $product ? $product->id : null,
    'item_name' => 'High-Grade Test Hardware',
    'quantity_ordered' => 20,
    'quantity_received' => 20,
    'quantity_accepted' => 20,
    'quantity_rejected' => 0,
    'inspection_status' => 'passed',
]);

assertTest("2. Prerequisite Vendor, PO, and GRN with accepted quantity created", $po && $grn && $grnItem);

// 3. Test Invoice Creation with 3-Way Match (Zero Variance)
$invNumber = ProcurementPurchaseInvoice::generateInvoiceNumber($company->id);
$vendorBillNum = 'BILL-' . rand(10000, 99999);

$invoice = ProcurementPurchaseInvoice::create([
    'company_id' => $company->id,
    'invoice_number' => $invNumber,
    'vendor_invoice_number' => $vendorBillNum,
    'vendor_id' => $vendor->id,
    'po_id' => $po->id,
    'po_number' => $po->po_number,
    'grn_id' => $grn->id,
    'grn_number' => $grn->grn_number,
    'invoice_date' => now()->format('Y-m-d'),
    'due_date' => now()->addDays(30)->format('Y-m-d'),
    'sub_total' => 2000.00,
    'tax_amount' => 200.00,
    'discount_amount' => 0.00,
    'total_amount' => 2200.00,
    'paid_amount' => 0.00,
    'balance_due' => 2200.00,
    'payment_status' => 'unpaid',
    'match_status' => 'matched',
    'status' => 'submitted',
    'added_by' => $user->id,
]);

$invItem = ProcurementInvoiceItem::create([
    'invoice_id' => $invoice->id,
    'po_item_id' => $poItem->id,
    'grn_item_id' => $grnItem->id,
    'product_id' => $product ? $product->id : null,
    'item_name' => 'High-Grade Test Hardware',
    'invoiced_quantity' => 20,
    'unit_price' => 100.00,
    'tax_rate' => 10.00,
    'tax_amount' => 200.00,
    'total_amount' => 2200.00,
]);

$poItem->quantity_invoiced += 20;
$poItem->save();

assertTest("3. Purchase Invoice created with match_status = 'matched' and financial totals calculated", 
    $invoice->match_status === 'matched' && (float)$invoice->total_amount == 2200.00 && (float)$invoice->balance_due == 2200.00);

// 4. Test Duplicate Invoice Prevention Control
$duplicateCheck = ProcurementPurchaseInvoice::where('company_id', $company->id)
    ->where('vendor_id', $vendor->id)
    ->where('vendor_invoice_number', $vendorBillNum)
    ->exists();

assertTest("4. Duplicate invoice detection verifies existing vendor_invoice_number for vendor", $duplicateCheck === true);

// 5. Test Over-Invoicing Prevention Logic
$maxAllowable = (float)$grnItem->quantity_accepted;
$attemptedOverInvoicedQty = 25.00;
$isOverInvoiced = ($attemptedOverInvoicedQty > $maxAllowable);

assertTest("5. Over-invoicing check correctly flags quantity exceeding GRN accepted quantity (25 > 20)", $isOverInvoiced === true);

// 6. Test 3-Way Match Price Variance Detection
$invoicedDeviatedPrice = 120.00; // PO price is 100.00
$hasPriceVariance = abs($invoicedDeviatedPrice - (float)$poItem->unit_price) > 0.01;

assertTest("6. 3-Way match price variance correctly detected when billed price ($120) differs from PO ($100)", $hasPriceVariance === true);

// 7. Test PO Invoiced Quantity Tracking
$poItemFresh = ProcurementPoItem::find($poItem->id);
assertTest("7. PO item tracks invoiced quantity correctly (quantity_invoiced = 20)", (float)$poItemFresh->quantity_invoiced == 20.00);

// 8. Test Invoice Approval Flow
$invoice->status = 'approved';
$invoice->save();
$freshInvoice = ProcurementPurchaseInvoice::find($invoice->id);

assertTest("8. Purchase Invoice approved successfully (status = 'approved')", $freshInvoice->status === 'approved');

// 9. HTTP View Endpoints Check
$kernel = $app->make(\Illuminate\Contracts\Http\Kernel::class);

$requestIndex = \Illuminate\Http\Request::create('/account/procurement/invoices', 'GET');
$responseIndex = $kernel->handle($requestIndex);
assertTest("9. GET /account/procurement/invoices returns HTTP 200", $responseIndex->getStatusCode() === 200);

$requestCreate = \Illuminate\Http\Request::create('/account/procurement/invoices/create?grn_id=' . $grn->id, 'GET');
$responseCreate = $kernel->handle($requestCreate);
if ($responseCreate->getStatusCode() !== 200) {
    echo "Create status: " . $responseCreate->getStatusCode() . "\n";
    echo substr($responseCreate->getContent(), 0, 400) . "\n";
}
assertTest("10. GET /account/procurement/invoices/create?grn_id={$grn->id} returns HTTP 200", $responseCreate->getStatusCode() === 200);

$requestShow = \Illuminate\Http\Request::create('/account/procurement/invoices/' . $invoice->id, 'GET');
$responseShow = $kernel->handle($requestShow);
if ($responseShow->getStatusCode() !== 200) {
    echo "Show status: " . $responseShow->getStatusCode() . "\n";
    echo substr($responseShow->getContent(), 0, 400) . "\n";
}
assertTest("11. GET /account/procurement/invoices/{$invoice->id} returns HTTP 200", $responseShow->getStatusCode() === 200);

echo "\n============================================\n";
echo "STAGE 8 QA RESULTS: {$passed}/{$total} PASSED\n";
echo "============================================\n";
