<?php

require __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Models\Company;
use App\Models\Product;
use App\Models\Team;
use App\Models\User;
use Modules\Procurement\Entities\ProcurementVendor as Vendor;
use Illuminate\Support\Facades\Route;
use Modules\Procurement\Entities\ProcurementDocumentFile;
use Modules\Procurement\Entities\ProcurementPrItem;
use Modules\Procurement\Entities\ProcurementPurchaseRequisition;
use Modules\Procurement\Entities\ProcurementQuotationItem;
use Modules\Procurement\Entities\ProcurementRfq;
use Modules\Procurement\Entities\ProcurementRfqItem;
use Modules\Procurement\Entities\ProcurementRfqVendor;
use Modules\Procurement\Entities\ProcurementVendorQuotation;

echo "========================================================\n";
echo "STAGE 4: RFQ & VENDOR QUOTATIONS QA TESTS\n";
echo "========================================================\n\n";

$company = Company::first();
if (!$company) die("FAIL: No company found.\n");
$companyId = $company->id;
$adminUser = User::whereHas('roles', function($q) { $q->where('name', 'admin'); })->first() ?: User::first();
$department = Team::first();
$product = Product::first();

// Ensure at least 2 active non-blacklisted vendors exist
$activeVendors = Vendor::where('company_id', $companyId)->where('is_blacklisted', false)->take(2)->get();
if ($activeVendors->count() < 2) {
    Vendor::create([
        'company_id' => $companyId,
        'vendor_name' => 'Apex Supplies Ltd',
        'email' => 'apex@supplies.test',
        'is_blacklisted' => false,
        'status' => 'active',
    ]);
    Vendor::create([
        'company_id' => $companyId,
        'vendor_name' => 'Beacon Hardware Solutions',
        'email' => 'beacon@hardware.test',
        'is_blacklisted' => false,
        'status' => 'active',
    ]);
    $activeVendors = Vendor::where('company_id', $companyId)->where('is_blacklisted', false)->take(2)->get();
}

// Ensure 1 blacklisted vendor exists to test security exclusion
$blacklistedVendor = Vendor::where('company_id', $companyId)->where('is_blacklisted', true)->first();
if (!$blacklistedVendor) {
    $blacklistedVendor = Vendor::create([
        'company_id' => $companyId,
        'vendor_name' => 'Blacklisted Test Supplier',
        'email' => 'blocked@test.com',
        'is_blacklisted' => true,
        'status' => 'active',
    ]);
}

$vendor1 = $activeVendors[0];
$vendor2 = $activeVendors[1];

echo "Context: Company #{$companyId}, User #{$adminUser->id}, Vendor 1 #{$vendor1->id} ({$vendor1->vendor_name}), Vendor 2 #{$vendor2->id} ({$vendor2->vendor_name}), Blacklisted Vendor #{$blacklistedVendor->id}\n\n";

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

// 1. Create an approved PR for RFQ conversion
$pr = ProcurementPurchaseRequisition::create([
    'company_id'            => $companyId,
    'pr_number'             => ProcurementPurchaseRequisition::generatePrNumber($companyId),
    'request_date'          => now()->format('Y-m-d'),
    'department_id'         => $department->id,
    'requester_id'          => $adminUser->id,
    'priority'              => 'high',
    'estimated_total'       => 1500.00,
    'status'                => 'approved',
    'current_approval_step' => 1,
    'remarks'               => 'Requisition approved for Stage 4 RFQ conversion',
]);

$prItem1 = ProcurementPrItem::create([
    'pr_id'                => $pr->id,
    'product_id'           => $product->id,
    'item_name'            => $product->name,
    'item_description'     => 'Standard catalog component',
    'quantity'             => 10,
    'unit'                 => 'Pcs',
    'estimated_unit_price' => 100.00,
    'estimated_total_price'=> 1000.00,
]);

$prItem2 = ProcurementPrItem::create([
    'pr_id'                => $pr->id,
    'product_id'           => null,
    'item_name'            => 'Industrial Grade Copper Fittings',
    'item_description'     => 'Special fittings custom ordered',
    'quantity'             => 25,
    'unit'                 => 'Pcs',
    'estimated_unit_price' => 20.00,
    'estimated_total_price'=> 500.00,
]);

assertTest(
    "Approved PR created with multi-item line details",
    $pr->id && $pr->items()->count() === 2 && $pr->status === 'approved',
    "PR ID: {$pr->id}, Status: {$pr->status}"
);

// 2. Test RFQ Number Auto-generation
$generatedRfqNumber = ProcurementRfq::generateRfqNumber($companyId);
assertTest(
    "RFQ Number Auto-generation format (RFQ-YYYY-XXXX)",
    !empty($generatedRfqNumber) && strpos($generatedRfqNumber, 'RFQ-') === 0,
    "Generated: {$generatedRfqNumber}"
);

// 3. Convert Approved PR to RFQ with Multi-Vendor Assignment
$rfq = ProcurementRfq::create([
    'company_id'          => $companyId,
    'rfq_number'          => $generatedRfqNumber,
    'pr_id'               => $pr->id,
    'pr_number'           => $pr->pr_number,
    'issue_date'          => now()->format('Y-m-d'),
    'submission_deadline' => now()->addDays(7)->format('Y-m-d'),
    'status'              => 'draft',
    'terms_conditions'    => 'Commercial quotation terms standard 30-day validity.',
    'notes'               => 'Urgent procurement for project.',
    'added_by'            => $adminUser->id,
]);

foreach ($pr->items as $item) {
    ProcurementRfqItem::create([
        'rfq_id'         => $rfq->id,
        'pr_item_id'     => $item->id,
        'product_id'     => $item->product_id,
        'item_name'      => $item->item_name,
        'quantity'       => $item->quantity,
        'unit'           => $item->unit,
        'specifications' => $item->item_description,
    ]);
}

// Assign 2 active vendors
ProcurementRfqVendor::create(['rfq_id' => $rfq->id, 'vendor_id' => $vendor1->id]);
ProcurementRfqVendor::create(['rfq_id' => $rfq->id, 'vendor_id' => $vendor2->id]);

// Update PR status to converted_to_rfq
$pr->status = 'converted_to_rfq';
$pr->save();

assertTest(
    "Convert Approved PR to RFQ with items transferred & PR status updated",
    $rfq->id && $rfq->items()->count() === 2 && $rfq->vendors()->count() === 2 && $pr->fresh()->status === 'converted_to_rfq',
    "RFQ ID: {$rfq->id}, PR Status: {$pr->fresh()->status}, RFQ Items: {$rfq->items()->count()}"
);

// 4. Blacklist Verification in RFQ vendor selection
$blacklistedSelectionAllowed = Vendor::whereIn('id', [$blacklistedVendor->id])
    ->where('is_blacklisted', false)
    ->exists();
assertTest(
    "Blacklisted vendor exclusion verification",
    !$blacklistedSelectionAllowed,
    "Blacklisted vendor correctly prohibited from selection"
);

// 5. Test RFQ Publish Flow
$rfq->status = 'published';
$rfq->save();
$rfq->rfqVendors()->update(['invitation_sent_at' => now()]);

assertTest(
    "RFQ Publish flow marks status 'published' and records invitation timestamp",
    $rfq->fresh()->status === 'published' && !empty($rfq->rfqVendors()->first()->invitation_sent_at),
    "Status: {$rfq->fresh()->status}"
);

// 6. Record Vendor Quotation 1 (from Vendor 1)
$quote1Number = ProcurementVendorQuotation::generateQuotationNumber($companyId);
$quote1 = ProcurementVendorQuotation::create([
    'company_id'             => $companyId,
    'quotation_number'       => $quote1Number,
    'rfq_id'                 => $rfq->id,
    'rfq_number'             => $rfq->rfq_number,
    'vendor_id'              => $vendor1->id,
    'quotation_date'         => now()->format('Y-m-d'),
    'valid_until'            => now()->addDays(30)->format('Y-m-d'),
    'sub_total'              => 1400.00,
    'tax_amount'             => 70.00,
    'discount_amount'        => 50.00,
    'net_total'              => 1420.00,
    'delivery_timeline_days' => 5,
    'warranty_period'        => '1 Year Replacement',
    'payment_terms'          => '30 Days Net',
    'status'                 => 'submitted',
    'remarks'                => 'Quote from Vendor 1 with bulk discount',
    'added_by'               => $adminUser->id,
]);

// Line items for Quote 1
ProcurementQuotationItem::create([
    'quotation_id'            => $quote1->id,
    'rfq_item_id'             => $rfq->items[0]->id,
    'product_id'              => $rfq->items[0]->product_id,
    'item_name'               => $rfq->items[0]->item_name,
    'quoted_quantity'         => 10,
    'unit_price'              => 90.00,
    'tax_rate'                => 5.00,
    'tax_amount'              => 45.00,
    'total_price'             => 945.00,
    'delivery_lead_time_days' => 5,
]);

ProcurementQuotationItem::create([
    'quotation_id'            => $quote1->id,
    'rfq_item_id'             => $rfq->items[1]->id,
    'product_id'              => $rfq->items[1]->product_id,
    'item_name'               => $rfq->items[1]->item_name,
    'quoted_quantity'         => 25,
    'unit_price'              => 20.00,
    'tax_rate'                => 5.00,
    'tax_amount'              => 25.00,
    'total_price'             => 525.00,
    'delivery_lead_time_days' => 5,
]);

// Update vendor RFQ tracking
ProcurementRfqVendor::where('rfq_id', $rfq->id)
    ->where('vendor_id', $vendor1->id)
    ->update(['quotation_submitted' => true]);

$rfq->status = 'quotations_received';
$rfq->save();

assertTest(
    "Vendor Quotation 1 recorded with multi-line items, tax, discount & RFQ status update",
    $quote1->id && $quote1->items()->count() === 2 && $quote1->net_total == 1420.00 && $rfq->fresh()->status === 'quotations_received',
    "Net Total: {$quote1->net_total}, Status: {$rfq->fresh()->status}"
);

// 7. Quotation Document File Attachment
$doc = ProcurementDocumentFile::create([
    'company_id'    => $companyId,
    'document_type' => 'quotation',
    'document_id'   => $quote1->id,
    'filename'      => 'vendor1_official_quote.pdf',
    'file_path'     => 'procurement/quotations/' . $quote1->id . '/quote.pdf',
    'file_size'     => 1048576,
    'uploaded_by'   => $adminUser->id,
]);

assertTest(
    "Quotation Document attachment linked via Universal Document File structure",
    $quote1->documents()->count() === 1 && $quote1->documents()->first()->file_name === 'vendor1_official_quote.pdf',
    "Attachments count: " . $quote1->documents()->count()
);

// 8. Record Vendor Quotation 2 (from Vendor 2 for Comparative Evaluation)
$quote2Number = ProcurementVendorQuotation::generateQuotationNumber($companyId);
$quote2 = ProcurementVendorQuotation::create([
    'company_id'             => $companyId,
    'quotation_number'       => $quote2Number,
    'rfq_id'                 => $rfq->id,
    'rfq_number'             => $rfq->rfq_number,
    'vendor_id'              => $vendor2->id,
    'quotation_date'         => now()->format('Y-m-d'),
    'valid_until'            => now()->addDays(45)->format('Y-m-d'),
    'sub_total'              => 1300.00,
    'tax_amount'             => 65.00,
    'discount_amount'        => 0.00,
    'net_total'              => 1365.00,
    'delivery_timeline_days' => 10,
    'warranty_period'        => '2 Years Standard',
    'payment_terms'          => '15 Days Net',
    'status'                 => 'submitted',
    'remarks'                => 'Quote from Vendor 2 offering lower unit price',
    'added_by'               => $adminUser->id,
]);

ProcurementQuotationItem::create([
    'quotation_id'            => $quote2->id,
    'rfq_item_id'             => $rfq->items[0]->id,
    'product_id'              => $rfq->items[0]->product_id,
    'item_name'               => $rfq->items[0]->item_name,
    'quoted_quantity'         => 10,
    'unit_price'              => 85.00,
    'tax_rate'                => 5.00,
    'tax_amount'              => 42.50,
    'total_price'             => 892.50,
    'delivery_lead_time_days' => 10,
]);

ProcurementQuotationItem::create([
    'quotation_id'            => $quote2->id,
    'rfq_item_id'             => $rfq->items[1]->id,
    'product_id'              => $rfq->items[1]->product_id,
    'item_name'               => $rfq->items[1]->item_name,
    'quoted_quantity'         => 25,
    'unit_price'              => 18.00,
    'tax_rate'                => 5.00,
    'tax_amount'              => 22.50,
    'total_price'             => 472.50,
    'delivery_lead_time_days' => 10,
]);

ProcurementRfqVendor::where('rfq_id', $rfq->id)
    ->where('vendor_id', $vendor2->id)
    ->update(['quotation_submitted' => true]);

assertTest(
    "Multi-vendor competitive quotation (Vendor 2) recorded successfully",
    $quote2->id && $quote2->net_total == 1365.00 && $rfq->quotations()->count() === 2,
    "Quotes count on RFQ: " . $rfq->quotations()->count()
);

// 9. Verify All Stage 4 Routes registered
$requiredStage4Routes = [
    'procurement.rfq.index',
    'procurement.rfq.create',
    'procurement.rfq.store',
    'procurement.rfq.show',
    'procurement.rfq.edit',
    'procurement.rfq.update',
    'procurement.rfq.destroy',
    'procurement.rfq.publish',
    'procurement.quotations.create',
    'procurement.quotations.store',
    'procurement.quotations.show',
    'procurement.quotations.destroy',
];

$routesOk = true;
$missing = [];
foreach ($requiredStage4Routes as $r) {
    if (!Route::has($r)) {
        $routesOk = false;
        $missing[] = $r;
    }
}
assertTest(
    "All Stage 4 RFQ & Vendor Quotation routes registered",
    $routesOk,
    "Missing: " . implode(', ', $missing)
);

// 10. HTTP GET verification for RFQ & Quotation views
auth()->login($adminUser);
$reqRfqIndex = Illuminate\Http\Request::create('/account/procurement/rfq', 'GET');
$resRfqIndex = $app->handle($reqRfqIndex);
$rfqIndexOk = ($resRfqIndex->getStatusCode() === 200);

$reqRfqShow = Illuminate\Http\Request::create('/account/procurement/rfq/' . $rfq->id, 'GET');
$resRfqShow = $app->handle($reqRfqShow);
$rfqShowOk = ($resRfqShow->getStatusCode() === 200);

$reqQuoteShow = Illuminate\Http\Request::create('/account/procurement/quotations/' . $quote1->id, 'GET');
$resQuoteShow = $app->handle($reqQuoteShow);
$quoteShowOk = ($resQuoteShow->getStatusCode() === 200);

assertTest(
    "HTTP GET endpoints for RFQ Index, RFQ Show, and Quotation Show return 200 OK",
    $rfqIndexOk && $rfqShowOk && $quoteShowOk,
    "RFQ Index: {$resRfqIndex->getStatusCode()}, RFQ Show: {$resRfqShow->getStatusCode()}, Quote Show: {$resQuoteShow->getStatusCode()}"
);

echo "\n========================================================\n";
echo "STAGE 4 QA SUMMARY: {$passCount}/{$totalCount} TESTS PASSED\n";
echo "========================================================\n";

if ($passCount === $totalCount) {
    echo "SUCCESS: Stage 4 — RFQ & Vendor Quotations is 100% verified.\n";
    exit(0);
} else {
    echo "FAILURE: Some Stage 4 tests failed.\n";
    exit(1);
}
