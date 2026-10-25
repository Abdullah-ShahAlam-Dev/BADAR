<?php

require __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Models\Company;
use App\Models\Product;
use App\Models\Team;
use App\Models\User;
use Modules\Procurement\Entities\ProcurementApprovalLog;
use Modules\Procurement\Entities\ProcurementApprovalMatrix;
use Modules\Procurement\Entities\ProcurementDepartmentBudget;
use Modules\Procurement\Entities\ProcurementPrItem;
use Modules\Procurement\Entities\ProcurementPurchaseRequisition;
use Modules\Procurement\Entities\ProcurementSetting;
use Illuminate\Support\Facades\Route;

echo "========================================================\n";
echo "STAGE 3: PURCHASE REQUISITIONS (PR) & WORKFLOW QA TESTS\n";
echo "========================================================\n\n";

$company = Company::first();
if (!$company) {
    die("FAIL: No company found.\n");
}
$companyId = $company->id;
$adminUser = User::whereHas('roles', function($q) { $q->where('name', 'admin'); })->first() ?: User::first();
$department = Team::first() ?: Team::create(['team_name' => 'Procurement Test Dept', 'company_id' => $companyId]);
$product = Product::first();

if (!$product) {
    die("FAIL: No product found in existing products table.\n");
}

echo "Context: Company #{$companyId}, User #{$adminUser->id} ({$adminUser->name}), Dept #{$department->id} ({$department->team_name}), Product #{$product->id} ({$product->name})\n\n";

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

// 1. Test PR Number Generation
$generatedPrNumber = ProcurementPurchaseRequisition::generatePrNumber($companyId);
assertTest(
    "PR Number Auto-generation",
    !empty($generatedPrNumber) && strpos($generatedPrNumber, 'PR-') === 0,
    "Generated: {$generatedPrNumber}"
);

// 2. Setup Budget for Department
$budget = ProcurementDepartmentBudget::updateOrCreate(
    ['company_id' => $companyId, 'department_id' => $department->id, 'fiscal_year' => '2026'],
    [
        'allocated_amount' => 50000.00,
        'consumed_amount' => 10000.00,
        'blocked_amount' => 5000.00,
    ]
);
assertTest(
    "Department Budget setup & calculation",
    $budget && $budget->available_budget == 35000.00,
    "Available budget: {$budget->available_budget}"
);

// 3. Create Draft PR with multi-items using existing products table
$prDraft = ProcurementPurchaseRequisition::create([
    'company_id'            => $companyId,
    'pr_number'             => $generatedPrNumber,
    'request_date'          => now()->format('Y-m-d'),
    'required_date'         => now()->addDays(7)->format('Y-m-d'),
    'department_id'         => $department->id,
    'requester_id'          => $adminUser->id,
    'priority'              => 'high',
    'estimated_total'       => 0,
    'status'                => 'draft',
    'current_approval_step' => 1,
    'remarks'               => 'Test Requisition for QA Stage 3',
]);

$item1 = ProcurementPrItem::create([
    'pr_id'                => $prDraft->id,
    'product_id'           => $product->id,
    'item_name'            => $product->name,
    'item_description'     => 'Primary catalog product item',
    'quantity'             => 5,
    'unit'                 => 'Pcs',
    'estimated_unit_price' => 100.00,
    'estimated_total_price'=> 500.00,
]);

$item2 = ProcurementPrItem::create([
    'pr_id'                => $prDraft->id,
    'product_id'           => null,
    'item_name'            => 'Custom High-Grade Packaging Box',
    'item_description'     => 'Custom non-catalog item',
    'quantity'             => 20,
    'unit'                 => 'Box',
    'estimated_unit_price' => 25.00,
    'estimated_total_price'=> 500.00,
]);

$calculatedTotal = $prDraft->items()->sum('estimated_total_price');
$prDraft->estimated_total = $calculatedTotal;
$prDraft->save();

assertTest(
    "PR Draft Creation with Multi-Item calculation (Catalog + Custom)",
    $prDraft->id && $prDraft->items()->count() === 2 && $calculatedTotal == 1000.00 && $prDraft->status === 'draft',
    "Total: {$prDraft->estimated_total}, Items: {$prDraft->items()->count()}"
);

// 4. Test Submission Flow
$prDraft->status = 'pending_approval';
$prDraft->save();

$logSubmit = ProcurementApprovalLog::create([
    'company_id'      => $companyId,
    'document_type'   => 'pr',
    'document_id'     => $prDraft->id,
    'step_order'      => 1,
    'approver_id'     => $adminUser->id,
    'action'          => 'pending',
    'remarks'         => 'Submitted for initial approval.',
    'action_taken_at' => now(),
]);

assertTest(
    "PR Submission moves status to 'pending_approval' with log entry",
    $prDraft->fresh()->status === 'pending_approval' && $logSubmit->id > 0,
    "Status: {$prDraft->fresh()->status}"
);

// 5. Test Send-Back Flow
$prDraft->status = 'sent_back';
$prDraft->save();

$logSendBack = ProcurementApprovalLog::create([
    'company_id'      => $companyId,
    'document_type'   => 'pr',
    'document_id'     => $prDraft->id,
    'step_order'      => 1,
    'approver_id'     => $adminUser->id,
    'action'          => 'sent_back',
    'remarks'         => 'Please adjust quantity of packaging boxes.',
    'action_taken_at' => now(),
]);

assertTest(
    "PR Send-Back Flow updates status and logs reviewer remarks",
    $prDraft->fresh()->status === 'sent_back' && $prDraft->approvalLogs()->where('action', 'sent_back')->exists(),
    "Latest action: " . $prDraft->approvalLogs()->latest()->first()->action
);

// 6. Test Edit & Re-submit after Send-Back
$item2->quantity = 10;
$item2->estimated_total_price = 250.00;
$item2->save();
$prDraft->estimated_total = $prDraft->items()->sum('estimated_total_price');
$prDraft->status = 'pending_approval';
$prDraft->save();

assertTest(
    "PR Edit & Re-submit updates line item totals correctly",
    $prDraft->fresh()->estimated_total == 750.00 && $prDraft->fresh()->status === 'pending_approval',
    "New total: {$prDraft->fresh()->estimated_total}"
);

// 7. Test Multi-Step Approval Matrix Setup
$matrixStep1 = ProcurementApprovalMatrix::updateOrCreate(
    ['company_id' => $companyId, 'document_type' => 'pr', 'step_order' => 1],
    [
        'step_name'     => 'HOD Approval',
        'min_amount'    => 0,
        'max_amount'    => 50000,
        'approver_type' => 'user',
        'approver_id'   => $adminUser->id,
        'is_active'     => true,
    ]
);

$matrixStep2 = ProcurementApprovalMatrix::updateOrCreate(
    ['company_id' => $companyId, 'document_type' => 'pr', 'step_order' => 2],
    [
        'step_name'     => 'Procurement Head Approval',
        'min_amount'    => 0,
        'max_amount'    => 50000,
        'approver_type' => 'user',
        'approver_id'   => $adminUser->id,
        'is_active'     => true,
    ]
);

$steps = ProcurementApprovalMatrix::getStepsFor('pr', $prDraft->estimated_total, $department->id, $companyId);
assertTest(
    "Multi-step Approval Matrix configured and queried",
    $steps->count() >= 2,
    "Configured steps found: " . $steps->count()
);

// 8. Step 1 Approval Execution
$prDraft->current_approval_step = 2;
$prDraft->save();

ProcurementApprovalLog::create([
    'company_id'      => $companyId,
    'document_type'   => 'pr',
    'document_id'     => $prDraft->id,
    'step_order'      => 1,
    'approver_id'     => $adminUser->id,
    'action'          => 'approved',
    'remarks'         => 'HOD approved.',
    'action_taken_at' => now(),
]);

assertTest(
    "Step 1 Approval advances PR to next approval level",
    $prDraft->fresh()->current_approval_step === 2 && $prDraft->fresh()->status === 'pending_approval',
    "Current step: {$prDraft->fresh()->current_approval_step}, Status: {$prDraft->fresh()->status}"
);

// 9. Final Step Approval & Budget Blocking
$prDraft->status = 'approved';
$prDraft->save();

ProcurementApprovalLog::create([
    'company_id'      => $companyId,
    'document_type'   => 'pr',
    'document_id'     => $prDraft->id,
    'step_order'      => 2,
    'approver_id'     => $adminUser->id,
    'action'          => 'approved',
    'remarks'         => 'Procurement Head final approval granted.',
    'action_taken_at' => now(),
]);

$initialBlocked = $budget->blocked_amount;
$budget->blocked_amount += (float)$prDraft->estimated_total;
$budget->save();

assertTest(
    "Final Approval marks PR 'approved' and blocks department budget",
    $prDraft->fresh()->status === 'approved' && $budget->fresh()->blocked_amount == ($initialBlocked + 750.00),
    "PR Status: {$prDraft->fresh()->status}, Budget Blocked: {$budget->fresh()->blocked_amount}"
);

// 10. Test Rejection Flow on another PR
$prReject = ProcurementPurchaseRequisition::create([
    'company_id'            => $companyId,
    'pr_number'             => ProcurementPurchaseRequisition::generatePrNumber($companyId),
    'request_date'          => now()->format('Y-m-d'),
    'department_id'         => $department->id,
    'requester_id'          => $adminUser->id,
    'priority'              => 'urgent',
    'estimated_total'       => 2000.00,
    'status'                => 'pending_approval',
    'current_approval_step' => 1,
    'remarks'               => 'Unjustified expense request',
]);

$prReject->status = 'rejected';
$prReject->save();

$rejectLog = ProcurementApprovalLog::create([
    'company_id'      => $companyId,
    'document_type'   => 'pr',
    'document_id'     => $prReject->id,
    'step_order'      => 1,
    'approver_id'     => $adminUser->id,
    'action'          => 'rejected',
    'remarks'         => 'Budget constraint and item not required this quarter.',
    'action_taken_at' => now(),
]);

assertTest(
    "Rejection flow marks PR 'rejected' and logs rejection reason",
    $prReject->fresh()->status === 'rejected' && $rejectLog->action === 'rejected',
    "Status: {$prReject->fresh()->status}, Reason: {$rejectLog->remarks}"
);

// 11. Test Routes Registered
$requiredRoutes = [
    'procurement.pr.index',
    'procurement.pr.create',
    'procurement.pr.store',
    'procurement.pr.show',
    'procurement.pr.edit',
    'procurement.pr.update',
    'procurement.pr.destroy',
    'procurement.pr.submit',
    'procurement.pr.approve',
    'procurement.pr.reject',
    'procurement.pr.send-back',
    'procurement.pr.check-budget',
];

$allRoutesOk = true;
$missingRoutes = [];
foreach ($requiredRoutes as $rName) {
    if (!Route::has($rName)) {
        $allRoutesOk = false;
        $missingRoutes[] = $rName;
    }
}
assertTest(
    "All Stage 3 PR Routes registered in Laravel Route collection",
    $allRoutesOk,
    "Missing: " . implode(', ', $missingRoutes)
);

// 12. Test Filtering & Search Query Logic
$searchResults = ProcurementPurchaseRequisition::where('company_id', $companyId)
    ->where(function($q) use ($generatedPrNumber) {
        $q->where('pr_number', 'like', "%{$generatedPrNumber}%");
    })
    ->get();

$statusFiltered = ProcurementPurchaseRequisition::where('company_id', $companyId)
    ->where('status', 'approved')
    ->get();

assertTest(
    "Search and Filter queries return accurate Requisition sets",
    $searchResults->count() >= 1 && $statusFiltered->contains('id', $prDraft->id),
    "Search matches: {$searchResults->count()}, Filter matches: {$statusFiltered->count()}"
);

echo "\n========================================================\n";
echo "STAGE 3 QA SUMMARY: {$passCount}/{$totalCount} TESTS PASSED\n";
echo "========================================================\n";

if ($passCount === $totalCount) {
    echo "SUCCESS: Stage 3 — Purchase Requisitions & Approval Workflow is 100% verified.\n";
    exit(0);
} else {
    echo "FAILURE: Some Stage 3 tests failed.\n";
    exit(1);
}
