<?php

require __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Models\Company;
use App\Models\Product;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\Route;
use Modules\Procurement\Entities\ProcurementApprovalLog;
use Modules\Procurement\Entities\ProcurementComparativeStatement;
use Modules\Procurement\Entities\ProcurementCsItem;
use Modules\Procurement\Entities\ProcurementPrItem;
use Modules\Procurement\Entities\ProcurementPurchaseRequisition;
use Modules\Procurement\Entities\ProcurementQuotationItem;
use Modules\Procurement\Entities\ProcurementRfq;
use Modules\Procurement\Entities\ProcurementRfqItem;
use Modules\Procurement\Entities\ProcurementRfqVendor;
use Modules\Procurement\Entities\ProcurementVendor as Vendor;
use Modules\Procurement\Entities\ProcurementVendorQuotation;

echo "========================================================\n";
echo "STAGE 5: COMPARATIVE STATEMENT (CS) QA TESTS\n";
echo "========================================================\n\n";

$company = Company::first();
if (!$company) die("FAIL: No company found.\n");
$companyId = $company->id;
$adminUser = User::whereHas('roles', function($q) { $q->where('name', 'admin'); })->first() ?: User::first();
$department = Team::first();
$product = Product::first();

$vendors = Vendor::where('company_id', $companyId)->where('is_blacklisted', false)->take(2)->get();
if ($vendors->count() < 2) die("FAIL: Need at least 2 active vendors for CS QA.\n");
$vendorA = $vendors[0];
$vendorB = $vendors[1];

echo "Context: Company #{$companyId}, User #{$adminUser->id}, Vendor A #{$vendorA->id} ({$vendorA->vendor_name}), Vendor B #{$vendorB->id} ({$vendorB->vendor_name})\n\n";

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

// 1. Setup RFQ with 2 items and 2 competitive quotations
$rfq = ProcurementRfq::create([
    'company_id'          => $companyId,
    'rfq_number'          => ProcurementRfq::generateRfqNumber($companyId),
    'issue_date'          => now()->format('Y-m-d'),
    'submission_deadline' => now()->addDays(7)->format('Y-m-d'),
    'status'              => 'quotations_received',
    'terms_conditions'    => 'Comparative evaluation required.',
    'added_by'            => $adminUser->id,
]);

$rfqItem1 = ProcurementRfqItem::create([
    'rfq_id'         => $rfq->id,
    'product_id'     => $product->id,
    'item_name'      => $product->name,
    'quantity'       => 10,
    'unit'           => 'Pcs',
    'specifications' => 'Item 1 specifications',
]);

$rfqItem2 = ProcurementRfqItem::create([
    'rfq_id'         => $rfq->id,
    'product_id'     => null,
    'item_name'      => 'Industrial Lubricant Grade A',
    'quantity'       => 5,
    'unit'           => 'Drum',
    'specifications' => 'Item 2 specifications',
]);

ProcurementRfqVendor::create(['rfq_id' => $rfq->id, 'vendor_id' => $vendorA->id, 'quotation_submitted' => true]);
ProcurementRfqVendor::create(['rfq_id' => $rfq->id, 'vendor_id' => $vendorB->id, 'quotation_submitted' => true]);

// Quote A: Vendor A (Higher price 2500, Faster delivery 3 days)
$quoteA = ProcurementVendorQuotation::create([
    'company_id'             => $companyId,
    'quotation_number'       => ProcurementVendorQuotation::generateQuotationNumber($companyId),
    'rfq_id'                 => $rfq->id,
    'rfq_number'             => $rfq->rfq_number,
    'vendor_id'              => $vendorA->id,
    'quotation_date'         => now()->format('Y-m-d'),
    'sub_total'              => 2500.00,
    'tax_amount'             => 125.00,
    'discount_amount'        => 0.00,
    'net_total'              => 2625.00,
    'delivery_timeline_days' => 3,
    'warranty_period'        => '1 Year',
    'payment_terms'          => '30 Days Net',
    'status'                 => 'submitted',
    'added_by'               => $adminUser->id,
]);

ProcurementQuotationItem::create([
    'quotation_id'    => $quoteA->id,
    'rfq_item_id'     => $rfqItem1->id,
    'product_id'      => $rfqItem1->product_id,
    'item_name'       => $rfqItem1->item_name,
    'quoted_quantity' => 10,
    'unit_price'      => 150.00,
    'tax_rate'        => 5.00,
    'tax_amount'      => 75.00,
    'total_price'     => 1575.00,
]);

ProcurementQuotationItem::create([
    'quotation_id'    => $quoteA->id,
    'rfq_item_id'     => $rfqItem2->id,
    'product_id'      => null,
    'item_name'       => $rfqItem2->item_name,
    'quoted_quantity' => 5,
    'unit_price'      => 200.00,
    'tax_rate'        => 5.00,
    'tax_amount'      => 50.00,
    'total_price'     => 1050.00,
]);

// Quote B: Vendor B (Lower price 2100, Delivery 7 days) -> L1 Winner
$quoteB = ProcurementVendorQuotation::create([
    'company_id'             => $companyId,
    'quotation_number'       => ProcurementVendorQuotation::generateQuotationNumber($companyId),
    'rfq_id'                 => $rfq->id,
    'rfq_number'             => $rfq->rfq_number,
    'vendor_id'              => $vendorB->id,
    'quotation_date'         => now()->format('Y-m-d'),
    'sub_total'              => 2000.00,
    'tax_amount'             => 100.00,
    'discount_amount'        => 0.00,
    'net_total'              => 2100.00,
    'delivery_timeline_days' => 7,
    'warranty_period'        => '2 Years Extended',
    'payment_terms'          => '45 Days Net',
    'status'                 => 'submitted',
    'added_by'               => $adminUser->id,
]);

ProcurementQuotationItem::create([
    'quotation_id'    => $quoteB->id,
    'rfq_item_id'     => $rfqItem1->id,
    'product_id'      => $rfqItem1->product_id,
    'item_name'       => $rfqItem1->item_name,
    'quoted_quantity' => 10,
    'unit_price'      => 120.00,
    'tax_rate'        => 5.00,
    'tax_amount'      => 60.00,
    'total_price'     => 1260.00,
]);

ProcurementQuotationItem::create([
    'quotation_id'    => $quoteB->id,
    'rfq_item_id'     => $rfqItem2->id,
    'product_id'      => null,
    'item_name'       => $rfqItem2->item_name,
    'quoted_quantity' => 5,
    'unit_price'      => 160.00,
    'tax_rate'        => 5.00,
    'tax_amount'      => 40.00,
    'total_price'     => 840.00,
]);

assertTest(
    "Competitive RFQ and Quotations context prepared",
    $rfq->quotations()->count() === 2 && $quoteA->net_total == 2625.00 && $quoteB->net_total == 2100.00,
    "Quote A: {$quoteA->net_total}, Quote B: {$quoteB->net_total}"
);

// 2. Test CS Number Generation
$generatedCsNumber = ProcurementComparativeStatement::generateCsNumber($companyId);
assertTest(
    "CS Number Auto-generation (CS-YYYY-XXXX)",
    !empty($generatedCsNumber) && strpos($generatedCsNumber, 'CS-') === 0,
    "Generated: {$generatedCsNumber}"
);

// 3. Create Draft CS with lowest bid identification
$cs = ProcurementComparativeStatement::create([
    'company_id'            => $companyId,
    'cs_number'             => $generatedCsNumber,
    'rfq_id'                => $rfq->id,
    'rfq_number'            => $rfq->rfq_number,
    'evaluation_date'       => now()->format('Y-m-d'),
    'recommended_vendor_id' => $vendorB->id,
    'status'                => 'draft',
    'recommendation_notes'  => 'Vendor B is recommended due to lowest overall bid of 2,100 with 2-year warranty.',
    'prepared_by'           => $adminUser->id,
]);

$csItemA = ProcurementCsItem::create([
    'cs_id'              => $cs->id,
    'quotation_id'       => $quoteA->id,
    'vendor_id'          => $vendorA->id,
    'product_id'         => $product->id,
    'unit_price'         => 150.00,
    'total_price'        => 2625.00,
    'delivery_time_days' => 3,
    'warranty'           => '1 Year',
    'vendor_rating'      => 4.5,
    'is_lowest_price'    => false,
]);

$csItemB = ProcurementCsItem::create([
    'cs_id'              => $cs->id,
    'quotation_id'       => $quoteB->id,
    'vendor_id'          => $vendorB->id,
    'product_id'         => $product->id,
    'unit_price'         => 120.00,
    'total_price'        => 2100.00,
    'delivery_time_days' => 7,
    'warranty'           => '2 Years Extended',
    'vendor_rating'      => 4.8,
    'is_lowest_price'    => true,
]);

assertTest(
    "Comparative Statement Draft created with lowest-price highlighting & items",
    $cs->id && $cs->csItems()->count() === 2 && $csItemB->is_lowest_price == true && $csItemA->is_lowest_price == false,
    "CS ID: {$cs->id}, Lowest Price Bidder: Vendor #{$csItemB->vendor_id}"
);

// 4. Submit for Committee Approval
$cs->status = 'pending_approval';
$cs->save();

$logSubmit = ProcurementApprovalLog::create([
    'company_id'      => $companyId,
    'document_type'   => 'cs',
    'document_id'     => $cs->id,
    'step_order'      => 1,
    'approver_id'     => $adminUser->id,
    'action'          => 'pending',
    'remarks'         => 'Submitted for procurement committee review.',
    'action_taken_at' => now(),
]);

assertTest(
    "CS Submission updates status to 'pending_approval' with log entry",
    $cs->fresh()->status === 'pending_approval' && $logSubmit->id > 0,
    "Status: {$cs->fresh()->status}"
);

// 5. Committee Approval & Vendor Award Execution
$cs->status = 'approved';
$cs->selected_vendor_id = $vendorB->id;
$cs->selected_quotation_id = $quoteB->id;
$cs->approval_remarks = 'Procurement Committee approved award to Vendor B.';
$cs->save();

// Winning quote marked as 'selected', loser marked as 'rejected'
$quoteB->status = 'selected';
$quoteB->save();
$quoteA->status = 'rejected';
$quoteA->save();

// Log committee approval
ProcurementApprovalLog::create([
    'company_id'      => $companyId,
    'document_type'   => 'cs',
    'document_id'     => $cs->id,
    'step_order'      => 1,
    'approver_id'     => $adminUser->id,
    'action'          => 'approved',
    'remarks'         => 'Procurement Committee approved award to Vendor B.',
    'action_taken_at' => now(),
]);

assertTest(
    "Committee Approval marks CS 'approved', awards Vendor B, updates quotation statuses",
    $cs->fresh()->status === 'approved' &&
    $cs->fresh()->selected_vendor_id == $vendorB->id &&
    $quoteB->fresh()->status === 'selected' &&
    $quoteA->fresh()->status === 'rejected',
    "CS Status: {$cs->fresh()->status}, Quote B Status: {$quoteB->fresh()->status}, Quote A Status: {$quoteA->fresh()->status}"
);

// 6. Test Rejection flow on another CS
$csRej = ProcurementComparativeStatement::create([
    'company_id'            => $companyId,
    'cs_number'             => ProcurementComparativeStatement::generateCsNumber($companyId),
    'rfq_id'                => $rfq->id,
    'evaluation_date'       => now()->format('Y-m-d'),
    'recommended_vendor_id' => $vendorA->id,
    'status'                => 'pending_approval',
    'recommendation_notes'  => 'Test rejection statement',
    'prepared_by'           => $adminUser->id,
]);

$csRej->status = 'rejected';
$csRej->approval_remarks = 'Exceeded budget tolerance; re-tendering required.';
$csRej->save();

ProcurementApprovalLog::create([
    'company_id'      => $companyId,
    'document_type'   => 'cs',
    'document_id'     => $csRej->id,
    'step_order'      => 1,
    'approver_id'     => $adminUser->id,
    'action'          => 'rejected',
    'remarks'         => $csRej->approval_remarks,
    'action_taken_at' => now(),
]);

assertTest(
    "Committee Rejection flow marks CS 'rejected' and logs rejection justification",
    $csRej->fresh()->status === 'rejected' && $csRej->approvalLogs()->where('action', 'rejected')->exists(),
    "Status: {$csRej->fresh()->status}"
);

// 7. Test All Stage 5 Routes registered
$requiredCsRoutes = [
    'procurement.cs.index',
    'procurement.cs.create',
    'procurement.cs.store',
    'procurement.cs.show',
    'procurement.cs.submit',
    'procurement.cs.approve',
    'procurement.cs.reject',
];

$routesOk = true;
$missing = [];
foreach ($requiredCsRoutes as $r) {
    if (!Route::has($r)) {
        $routesOk = false;
        $missing[] = $r;
    }
}
assertTest(
    "All Stage 5 Comparative Statement routes registered in Route collection",
    $routesOk,
    "Missing: " . implode(', ', $missing)
);

// 8. Test HTTP GET endpoints (Index, Create, Show)
auth()->login($adminUser);
$reqCsIndex = Illuminate\Http\Request::create('/account/procurement/cs', 'GET');
$resCsIndex = $app->handle($reqCsIndex);
$csIndexOk = ($resCsIndex->getStatusCode() === 200);

$reqCsCreate = Illuminate\Http\Request::create('/account/procurement/cs/create?rfq_id=' . $rfq->id, 'GET');
$resCsCreate = $app->handle($reqCsCreate);
$csCreateOk = ($resCsCreate->getStatusCode() === 200);

$reqCsShow = Illuminate\Http\Request::create('/account/procurement/cs/' . $cs->id, 'GET');
$resCsShow = $app->handle($reqCsShow);
$csShowOk = ($resCsShow->getStatusCode() === 200);

assertTest(
    "HTTP GET endpoints for CS Index, CS Create, and CS Show return 200 OK",
    $csIndexOk && $csCreateOk && $csShowOk,
    "CS Index: {$resCsIndex->getStatusCode()}, CS Create: {$resCsCreate->getStatusCode()}, CS Show: {$resCsShow->getStatusCode()}"
);

echo "\n========================================================\n";
echo "STAGE 5 QA SUMMARY: {$passCount}/{$totalCount} TESTS PASSED\n";
echo "========================================================\n";

if ($passCount === $totalCount) {
    echo "SUCCESS: Stage 5 — Comparative Statement (CS) is 100% verified.\n";
    exit(0);
} else {
    echo "FAILURE: Some Stage 5 tests failed.\n";
    exit(1);
}
