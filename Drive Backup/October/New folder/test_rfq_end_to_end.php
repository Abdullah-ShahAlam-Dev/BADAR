<?php

/**
 * End-to-End Procurement Flow Test Script
 * PR -> RFQ -> Multiple Quotations -> CS -> CS Approve -> PO
 * 
 * Execution: php test_rfq_end_to_end.php
 */

require __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$kernel = $app->make(\Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Models\User;
use App\Models\Company;
use App\Models\Team;
use Modules\Procurement\Entities\ProcurementPurchaseRequisition;
use Modules\Procurement\Entities\ProcurementPrItem;
use Modules\Procurement\Entities\ProcurementRfq;
use Modules\Procurement\Entities\ProcurementRfqItem;
use Modules\Procurement\Entities\ProcurementRfqVendor;
use Modules\Procurement\Entities\ProcurementVendor;
use Modules\Procurement\Entities\ProcurementVendorQuotation;
use Modules\Procurement\Entities\ProcurementQuotationItem;
use Modules\Procurement\Entities\ProcurementComparativeStatement;
use Modules\Procurement\Entities\ProcurementCsItem;
use Modules\Procurement\Entities\ProcurementPurchaseOrder;
use Modules\Procurement\Entities\ProcurementPoItem;
use Modules\Procurement\Http\Controllers\RfqController;
use Modules\Procurement\Http\Controllers\VendorQuotationController;
use Modules\Procurement\Http\Controllers\ComparativeStatementController;
use Modules\Procurement\Http\Controllers\PurchaseOrderController;

// -----------------------------------------------------------------------------
// Environment & Authentication Setup
// -----------------------------------------------------------------------------
$adminUser = User::whereHas('roles', fn($q) => $q->where('name', 'admin'))->first();
if (!$adminUser) {
    $adminUser = User::first();
}

auth()->login($adminUser);
$company = Company::find($adminUser->company_id ?? 1);
session([
    'user' => $adminUser,
    'company' => $company,
    'user_roles' => ['admin'],
    'user_role_ids' => [1],
]);

$passedSteps = 0;
$failedSteps = 0;

function printStepResult(int $stepNum, string $desc, bool $passed, array $details, ?string $errorMsg = null): void
{
    global $passedSteps, $failedSteps;
    if ($passed) {
        $passedSteps++;
        $statusStr = "\033[32m✓ PASS\033[0m";
    } else {
        $failedSteps++;
        $statusStr = "\033[31m✗ FAIL\033[0m";
    }

    echo "======================================================================\n";
    echo "Step {$stepNum}: {$desc}\n";
    echo "Status: {$statusStr}\n";
    echo "Details:\n";
    foreach ($details as $k => $v) {
        echo "  - {$k}: " . (is_array($v) ? json_encode($v) : $v) . "\n";
    }
    if (!$passed && $errorMsg) {
        echo "  \033[31mError:\033[0m {$errorMsg}\n";
    }
    echo "======================================================================\n\n";
}

echo "\n>>> STARTING PROCUREMENT END-TO-END AUTOMATED LIFECYCLE TEST <<<\n";
echo "Active Company ID: {$company->id} | Acting User: {$adminUser->name} (#{$adminUser->id})\n\n";

DB::beginTransaction();

try {
    // -------------------------------------------------------------------------
    // Step 1: Fresh PR Create (Approved status)
    // -------------------------------------------------------------------------
    $department = Team::where('company_id', $company->id)->first() ?? Team::first();
    $prNumber = 'PR-TEST-' . time();

    $pr = ProcurementPurchaseRequisition::create([
        'company_id'            => $company->id,
        'pr_number'             => $prNumber,
        'request_date'          => now()->format('Y-m-d'),
        'required_date'         => now()->addDays(14)->format('Y-m-d'),
        'department_id'         => $department->id ?? 1,
        'requester_id'          => $adminUser->id,
        'priority'              => 'medium',
        'estimated_total'       => 82500.00,
        'status'                => 'approved', // Pre-approved for RFQ creation
        'current_approval_step' => 1,
        'remarks'               => 'E2E Test Purchase Requisition',
    ]);

    // Item 1: Steel Beams (Unit: Kg)
    $prItem1 = ProcurementPrItem::create([
        'pr_id'                 => $pr->id,
        'item_name'             => 'Structural Steel Beams Grade A',
        'item_description'      => 'High tensile steel beams for fabrication',
        'quantity'              => 50.00,
        'unit'                  => 'Kg',
        'estimated_unit_price'  => 250.00,
        'estimated_total_price' => 12500.00,
        'required_date'         => now()->addDays(10)->format('Y-m-d'),
    ]);

    // Item 2: Copper Cable (Unit: Meter)
    $prItem2 = ProcurementPrItem::create([
        'pr_id'                 => $pr->id,
        'item_name'             => 'Industrial Armored Copper Cable',
        'item_description'      => '4-core 16mm armored cable',
        'quantity'              => 100.00,
        'unit'                  => 'Meter',
        'estimated_unit_price'  => 400.00,
        'estimated_total_price' => 40000.00,
        'required_date'         => now()->addDays(10)->format('Y-m-d'),
    ]);

    // Item 3: Pressure Valves (Unit: Set)
    $prItem3 = ProcurementPrItem::create([
        'pr_id'                 => $pr->id,
        'item_name'             => 'High Pressure Safety Valves',
        'item_description'      => 'Certified hydraulic pressure valves',
        'quantity'              => 20.00,
        'unit'                  => 'Set',
        'estimated_unit_price'  => 1500.00,
        'estimated_total_price' => 30000.00,
        'required_date'         => now()->addDays(10)->format('Y-m-d'),
    ]);

    $prPassed = ($pr->exists && $pr->status === 'approved' && $pr->items()->count() === 3);
    printStepResult(1, 'Fresh Purchase Requisition Created (Approved Status)', $prPassed, [
        'PR ID'              => $pr->id,
        'PR Number'          => $pr->pr_number,
        'Status'             => $pr->status,
        'Items Count'        => $pr->items()->count(),
        'Distinct Units'     => $pr->items()->pluck('unit')->unique()->values()->toArray(),
        'Estimated Total'    => $pr->estimated_total,
    ]);

    // -------------------------------------------------------------------------
    // Step 2: Fresh RFQ Create (linked to PR, 4 vendors invited, published)
    // -------------------------------------------------------------------------
    $invitedVendors = ProcurementVendor::where('company_id', $company->id)
        ->where('is_blacklisted', false)
        ->where('status', 'active')
        ->limit(4)
        ->get();

    if ($invitedVendors->count() < 3) {
        throw new \Exception("Need at least 3 active non-blacklisted vendors for this test.");
    }

    $vendorIds = $invitedVendors->pluck('id')->toArray();

    $rfqController = app(RfqController::class);
    $rfqStoreRequest = new Request([
        'pr_id'               => $pr->id,
        'action'              => 'publish',
        'issue_date'          => now()->format('Y-m-d'),
        'submission_deadline' => now()->addDays(7)->format('Y-m-d'),
        'vendor_ids'          => $vendorIds,
        'terms_conditions'    => 'Standard 30 days bid validity.',
        'notes'               => 'E2E automated test RFQ.',
        'items'               => [
            [
                'pr_item_id'     => $prItem1->id,
                'item_name'      => $prItem1->item_name,
                'quantity'       => $prItem1->quantity,
                'unit'           => $prItem1->unit,
                'specifications' => $prItem1->item_description,
            ],
            [
                'pr_item_id'     => $prItem2->id,
                'item_name'      => $prItem2->item_name,
                'quantity'       => $prItem2->quantity,
                'unit'           => $prItem2->unit,
                'specifications' => $prItem2->item_description,
            ],
            [
                'pr_item_id'     => $prItem3->id,
                'item_name'      => $prItem3->item_name,
                'quantity'       => $prItem3->quantity,
                'unit'           => $prItem3->unit,
                'specifications' => $prItem3->item_description,
            ],
        ],
    ]);

    $rfqResponse = $rfqController->store($rfqStoreRequest);
    $rfq = ProcurementRfq::where('pr_id', $pr->id)->latest('id')->first();
    $pr->refresh();

    $rfqPassed = (
        $rfq &&
        $rfq->status === 'published' &&
        $rfq->rfqVendors()->count() === count($vendorIds) &&
        $pr->status === 'converted_to_rfq'
    );

    printStepResult(2, 'Fresh RFQ Created from PR & Published to 4 Vendors', $rfqPassed, [
        'RFQ ID'             => $rfq->id ?? null,
        'RFQ Number'         => $rfq->rfq_number ?? null,
        'RFQ Status'         => $rfq->status ?? null,
        'Invited Vendors'    => $rfq ? $rfq->rfqVendors()->pluck('vendor_id')->toArray() : [],
        'Linked PR Status'   => $pr->status,
    ]);

    // -------------------------------------------------------------------------
    // Step 3: Vendor 1 Quotation Submit
    // -------------------------------------------------------------------------
    $v1 = $invitedVendors[0];
    $quoteController = app(VendorQuotationController::class);

    $v1QuoteRequest = new Request([
        'rfq_id'                 => $rfq->id,
        'vendor_id'              => $v1->id,
        'quotation_date'         => now()->format('Y-m-d'),
        'valid_until'            => now()->addDays(30)->format('Y-m-d'),
        'delivery_timeline_days' => 5,
        'warranty_period'        => '1 Year',
        'payment_terms'          => 'Net 30 Days',
        'items'                  => [
            [
                'rfq_item_id'     => $rfq->items[0]->id,
                'item_name'       => $rfq->items[0]->item_name,
                'quoted_quantity' => 50.00,
                'unit_price'      => 240.00, // 12,000
                'tax_rate'        => 0,
            ],
            [
                'rfq_item_id'     => $rfq->items[1]->id,
                'item_name'       => $rfq->items[1]->item_name,
                'quoted_quantity' => 100.00,
                'unit_price'      => 390.00, // 39,000
                'tax_rate'        => 0,
            ],
            [
                'rfq_item_id'     => $rfq->items[2]->id,
                'item_name'       => $rfq->items[2]->item_name,
                'quoted_quantity' => 20.00,
                'unit_price'      => 1450.00, // 29,000
                'tax_rate'        => 0,
            ],
        ],
    ]);

    $v1Response = $quoteController->store($v1QuoteRequest);
    $rfq->refresh();

    $q1 = ProcurementVendorQuotation::where('rfq_id', $rfq->id)->where('vendor_id', $v1->id)->first();
    $v1Submitted = ProcurementRfqVendor::where('rfq_id', $rfq->id)->where('vendor_id', $v1->id)->value('quotation_submitted');

    $step3Passed = ($q1 && $rfq->status === 'quotations_received' && $v1Submitted);

    printStepResult(3, 'Vendor 1 Quotation Submitted (RFQ Transitions to quotations_received)', $step3Passed, [
        'Quote #1 ID'        => $q1->id ?? null,
        'Quote #1 Number'    => $q1->quotation_number ?? null,
        'Vendor 1'           => "{$v1->vendor_name} (#{$v1->id})",
        'Quote Net Total'    => $q1->net_total ?? null,
        'RFQ New Status'     => $rfq->status,
        'V1 quotation_submitted' => $v1Submitted ? 'true' : 'false',
    ]);

    // -------------------------------------------------------------------------
    // Step 4: Vendor 2 Quotation Submit (Critical: Was Blocked Before)
    // -------------------------------------------------------------------------
    $v2 = $invitedVendors[1];
    $v2QuoteRequest = new Request([
        'rfq_id'                 => $rfq->id,
        'vendor_id'              => $v2->id,
        'quotation_date'         => now()->format('Y-m-d'),
        'valid_until'            => now()->addDays(30)->format('Y-m-d'),
        'delivery_timeline_days' => 4,
        'warranty_period'        => '2 Years Extended',
        'payment_terms'          => 'Net 30 Days',
        'items'                  => [
            [
                'rfq_item_id'     => $rfq->items[0]->id,
                'item_name'       => $rfq->items[0]->item_name,
                'quoted_quantity' => 50.00,
                'unit_price'      => 230.00, // 11,500 (Lowest)
                'tax_rate'        => 0,
            ],
            [
                'rfq_item_id'     => $rfq->items[1]->id,
                'item_name'       => $rfq->items[1]->item_name,
                'quoted_quantity' => 100.00,
                'unit_price'      => 380.00, // 38,000 (Lowest)
                'tax_rate'        => 0,
            ],
            [
                'rfq_item_id'     => $rfq->items[2]->id,
                'item_name'       => $rfq->items[2]->item_name,
                'quoted_quantity' => 20.00,
                'unit_price'      => 1400.00, // 28,000 (Lowest)
                'tax_rate'        => 0,
            ],
        ],
    ]);

    $v2Response = $quoteController->store($v2QuoteRequest);
    $rfq->refresh();

    $q2 = ProcurementVendorQuotation::where('rfq_id', $rfq->id)->where('vendor_id', $v2->id)->first();
    $v2Submitted = ProcurementRfqVendor::where('rfq_id', $rfq->id)->where('vendor_id', $v2->id)->value('quotation_submitted');

    // RFQ status must remain quotations_received (NOT locked) and Vendor 2 quote must exist
    $step4Passed = ($q2 && $rfq->status === 'quotations_received' && $v2Submitted);

    printStepResult(4, 'Vendor 2 Quotation Submitted (Unblocked & Accepted in quotations_received Status)', $step4Passed, [
        'Quote #2 ID'        => $q2->id ?? null,
        'Quote #2 Number'    => $q2->quotation_number ?? null,
        'Vendor 2'           => "{$v2->vendor_name} (#{$v2->id})",
        'Quote Net Total'    => $q2->net_total ?? null,
        'RFQ Status'         => $rfq->status,
        'V2 quotation_submitted' => $v2Submitted ? 'true' : 'false',
    ]);

    // -------------------------------------------------------------------------
    // Step 5: Vendor 3 Quotation Submit
    // -------------------------------------------------------------------------
    $v3 = $invitedVendors[2];
    $v3QuoteRequest = new Request([
        'rfq_id'                 => $rfq->id,
        'vendor_id'              => $v3->id,
        'quotation_date'         => now()->format('Y-m-d'),
        'valid_until'            => now()->addDays(30)->format('Y-m-d'),
        'delivery_timeline_days' => 10,
        'warranty_period'        => '6 Months',
        'payment_terms'          => '50% Advance',
        'items'                  => [
            [
                'rfq_item_id'     => $rfq->items[0]->id,
                'item_name'       => $rfq->items[0]->item_name,
                'quoted_quantity' => 50.00,
                'unit_price'      => 260.00, // 13,000
                'tax_rate'        => 0,
            ],
            [
                'rfq_item_id'     => $rfq->items[1]->id,
                'item_name'       => $rfq->items[1]->item_name,
                'quoted_quantity' => 100.00,
                'unit_price'      => 410.00, // 41,000
                'tax_rate'        => 0,
            ],
            [
                'rfq_item_id'     => $rfq->items[2]->id,
                'item_name'       => $rfq->items[2]->item_name,
                'quoted_quantity' => 20.00,
                'unit_price'      => 1550.00, // 31,000
                'tax_rate'        => 0,
            ],
        ],
    ]);

    $v3Response = $quoteController->store($v3QuoteRequest);
    $rfq->refresh();

    $q3 = ProcurementVendorQuotation::where('rfq_id', $rfq->id)->where('vendor_id', $v3->id)->first();
    $totalQuotesOnRfq = $rfq->quotations()->count();
    $step5Passed = ($q3 && $totalQuotesOnRfq === 3);

    printStepResult(5, 'Vendor 3 Quotation Submitted (Total 3 Quotes Recorded on RFQ)', $step5Passed, [
        'Quote #3 ID'        => $q3->id ?? null,
        'Quote #3 Number'    => $q3->quotation_number ?? null,
        'Vendor 3'           => "{$v3->vendor_name} (#{$v3->id})",
        'Quote Net Total'    => $q3->net_total ?? null,
        'Total RFQ Quotes'   => $totalQuotesOnRfq,
    ]);

    // -------------------------------------------------------------------------
    // Step 6: Comparative Statement Generate
    // -------------------------------------------------------------------------
    $csController = app(ComparativeStatementController::class);
    $csStoreRequest = new Request([
        'rfq_id'                => $rfq->id,
        'evaluation_date'       => now()->format('Y-m-d'),
        'recommended_vendor_id' => $v2->id, // Vendor 2 had lowest net total (77,500)
        'recommendation_notes'  => 'Vendor 2 offered the lowest compliant bid with 2-year warranty.',
        'action'                => 'submit',
    ]);

    $csResponse = $csController->store($csStoreRequest);
    $cs = ProcurementComparativeStatement::where('rfq_id', $rfq->id)->latest('id')->first();
    $rfq->refresh();

    $step6Passed = (
        $cs &&
        $cs->status === 'pending_approval' &&
        $cs->recommended_vendor_id == $v2->id &&
        $cs->csItems()->count() === 3 &&
        $rfq->status === 'evaluated'
    );

    printStepResult(6, 'Comparative Statement (CS) Generated from 3 Quotations', $step6Passed, [
        'CS ID'              => $cs->id ?? null,
        'CS Number'          => $cs->cs_number ?? null,
        'CS Status'          => $cs->status ?? null,
        'Recommended Vendor' => "{$v2->vendor_name} (#{$v2->id})",
        'Evaluated Items'    => $cs ? $cs->csItems()->count() : 0,
        'RFQ Status'         => $rfq->status,
    ]);

    // -------------------------------------------------------------------------
    // Step 7: CS Committee Approval
    // -------------------------------------------------------------------------
    $csApproveRequest = new Request([
        'selected_vendor_id' => $v2->id,
        'remarks'            => 'Approved by procurement committee. Awarded to lowest bidder Vendor 2.',
    ]);

    $csApproveResponse = $csController->approve($csApproveRequest, $cs->id);
    $cs->refresh();
    $q1->refresh();
    $q2->refresh();
    $q3->refresh();

    $step7Passed = (
        $cs->status === 'approved' &&
        $cs->selected_vendor_id == $v2->id &&
        $cs->selected_quotation_id == $q2->id &&
        $q2->status === 'selected' &&
        $q1->status === 'rejected' &&
        $q3->status === 'rejected'
    );

    printStepResult(7, 'Comparative Statement Approved & Winning Vendor Awarded', $step7Passed, [
        'CS Status'             => $cs->status,
        'Awarded Vendor'        => "{$v2->vendor_name} (#{$cs->selected_vendor_id})",
        'Selected Quote'        => $q2->quotation_number . " (Status: {$q2->status})",
        'Rejected Quotes'       => "{$q1->quotation_number} ({$q1->status}), {$q3->quotation_number} ({$q3->status})",
    ]);

    // -------------------------------------------------------------------------
    // Step 8: Purchase Order Generate (Preserve Original Units & Transition RFQ)
    // -------------------------------------------------------------------------
    $poController = app(PurchaseOrderController::class);
    $poStoreRequest = new Request([
        'cs_id'                  => $cs->id,
        'vendor_id'              => $v2->id,
        'po_date'                => now()->format('Y-m-d'),
        'expected_delivery_date' => now()->addDays(15)->format('Y-m-d'),
        'delivery_warehouse_id'  => 1,
        'delivery_address'       => 'Site Delivery - Central Store',
        'action'                 => 'submit',
        'items'                  => [
            [
                'pr_item_id'       => $prItem1->id,
                'item_name'        => $prItem1->item_name,
                'quantity_ordered' => 50.00,
                'unit'             => 'Kg',    // Must NOT be hardcoded 'Pcs'
                'unit_price'       => 230.00,
                'tax_rate'         => 0,
            ],
            [
                'pr_item_id'       => $prItem2->id,
                'item_name'        => $prItem2->item_name,
                'quantity_ordered' => 100.00,
                'unit'             => 'Meter', // Must NOT be hardcoded 'Pcs'
                'unit_price'       => 380.00,
                'tax_rate'         => 0,
            ],
            [
                'pr_item_id'       => $prItem3->id,
                'item_name'        => $prItem3->item_name,
                'quantity_ordered' => 20.00,
                'unit'             => 'Set',   // Must NOT be hardcoded 'Pcs'
                'unit_price'       => 1400.00,
                'tax_rate'         => 0,
            ],
        ],
    ]);

    $poResponse = $poController->store($poStoreRequest);
    $po = ProcurementPurchaseOrder::where('cs_id', $cs->id)->latest('id')->first();
    $rfq->refresh();

    $poUnits = $po ? $po->items()->pluck('unit')->toArray() : [];
    $expectedUnits = ['Kg', 'Meter', 'Set'];
    $unitsCorrect = ($poUnits === $expectedUnits);
    $rfqConverted = ($rfq->status === 'converted_to_po');

    $step8Passed = (
        $po &&
        in_array($po->status, ['draft', 'pending_approval']) &&
        $unitsCorrect &&
        $rfqConverted
    );

    printStepResult(8, 'Purchase Order Generated (Original Units Preserved & RFQ Converted to PO)', $step8Passed, [
        'PO ID'              => $po->id ?? null,
        'PO Number'          => $po->po_number ?? null,
        'PO Status'          => $po->status ?? null,
        'PO Total Amount'    => $po->total_amount ?? null,
        'PO Line Item Units' => $poUnits,
        'Units Preserved?'   => $unitsCorrect ? 'YES (Kg, Meter, Set)' : 'NO (Hardcoded Pcs detected)',
        'RFQ Final Status'   => $rfq->status,
    ]);

    // Rollback test transaction so production/dev database remains completely clean
    DB::rollBack();
    echo ">> Database rolled back cleanly. No dummy records left in database. <<\n\n";

} catch (\Throwable $e) {
    DB::rollBack();
    $failedSteps++;
    echo "\n\033[31mCRITICAL EXCEPTION OCCURRED DURING TEST EXECUTION:\033[0m\n";
    echo "Message: " . $e->getMessage() . "\n";
    echo "File: " . $e->getFile() . " (Line " . $e->getLine() . ")\n";
    echo "Trace:\n" . $e->getTraceAsString() . "\n\n";
}

// -----------------------------------------------------------------------------
// Final Summary Report
// -----------------------------------------------------------------------------
echo "======================================================================\n";
echo ">>> TEST EXECUTION SUMMARY <<<\n";
echo "Total Steps Tested: 8\n";
echo "Passed: \033[32m{$passedSteps}\033[0m\n";
echo "Failed: " . ($failedSteps > 0 ? "\033[31m{$failedSteps}\033[0m" : "\033[32m0\033[0m") . "\n";
if ($failedSteps === 0 && $passedSteps === 8) {
    echo "\033[32mALL 8 STEPS PASSED SUCCESSFULLY! THE ENTIRE PROCUREMENT FLOW IS ROCK-SOLID.\033[0m\n";
} else {
    echo "\033[31mSOME STEPS FAILED. PLEASE REVIEW THE ERROR OUTPUT ABOVE.\033[0m\n";
}
echo "======================================================================\n";
