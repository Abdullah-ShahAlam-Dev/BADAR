<?php

require_once 'c:/laragon\www/New folder/pms_badar/vendor/autoload.php';
$app = require_once 'c:/laragon/www/New folder/pms_badar/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Models\User;
use App\Models\Company;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Procurement\Entities\ProcurementPurchaseOrder;
use Modules\Procurement\Entities\ProcurementApprovalMatrix;
use Modules\Procurement\Http\Controllers\PurchaseOrderController;

$user = User::first();
auth()->login($user);
$company = Company::first();
$companyId = $company ? $company->id : 1;
$vendorId = DB::table('vendors')->value('id');

$controller = new PurchaseOrderController();

echo "========================================================" . PHP_EOL;
echo " PO APPROVAL SCENARIOS TEST (WITH TRANSACTION ROLLBACK)" . PHP_EOL;
echo "========================================================" . PHP_EOL;

// SCENARIO 1: PO with Amount > 0 (Submit action)
DB::beginTransaction();
try {
    $po1 = ProcurementPurchaseOrder::create([
        'company_id' => $companyId,
        'vendor_id' => $vendorId,
        'po_number' => 'TEST-PO-SCENARIO-1',
        'status' => 'draft',
        'total_amount' => 50000,
        'sub_total' => 50000,
        'po_date' => now()->format('Y-m-d'),
        'added_by' => $user->id,
    ]);

    // Submit HTTP request
    $req1 = Request::create("/account/procurement/po/{$po1->id}/submit", 'POST', ['_token' => 'dummy']);
    $res1 = $controller->submit($po1->id);
    $po1->refresh();

    echo "Scenario 1 (Amount > 0 [Rs 50,000], No Matrix):" . PHP_EOL;
    echo "  Submit Response: " . json_encode($res1) . PHP_EOL;
    echo "  Status after submit: '{$po1->status}' (approval_status: '{$po1->approval_status}')" . PHP_EOL;

    DB::rollBack();
} catch (\Exception $e) {
    DB::rollBack();
    echo "Scenario 1 Exception: " . $e->getMessage() . PHP_EOL;
}

// SCENARIO 2: PO with Amount = 0 (Submit action)
DB::beginTransaction();
try {
    $po2 = ProcurementPurchaseOrder::create([
        'company_id' => $companyId,
        'vendor_id' => $vendorId,
        'po_number' => 'TEST-PO-SCENARIO-2',
        'status' => 'draft',
        'total_amount' => 0.00,
        'sub_total' => 0.00,
        'po_date' => now()->format('Y-m-d'),
        'added_by' => $user->id,
    ]);

    $res2 = $controller->submit($po2->id);
    $po2->refresh();

    echo "Scenario 2 (Amount == 0 [Rs 0.00], No Matrix):" . PHP_EOL;
    echo "  Submit Response: " . json_encode($res2) . PHP_EOL;
    echo "  Status after submit: '{$po2->status}' (approval_status: '{$po2->approval_status}')" . PHP_EOL;

    DB::rollBack();
} catch (\Exception $e) {
    DB::rollBack();
    echo "Scenario 2 Exception: " . $e->getMessage() . PHP_EOL;
}

// SCENARIO 3: PO with Multi-Step Approval Matrix Configured (Step 1, Step 2)
DB::beginTransaction();
try {
    // Temporarily create 2 approval steps for PO
    $step1 = ProcurementApprovalMatrix::create([
        'company_id' => $companyId,
        'document_type' => 'po',
        'step_order' => 1,
        'min_amount' => 0,
        'max_amount' => null,
        'is_active' => 1,
    ]);
    $step2 = ProcurementApprovalMatrix::create([
        'company_id' => $companyId,
        'document_type' => 'po',
        'step_order' => 2,
        'min_amount' => 0,
        'max_amount' => null,
        'is_active' => 1,
    ]);

    $po3 = ProcurementPurchaseOrder::create([
        'company_id' => $companyId,
        'vendor_id' => $vendorId,
        'po_number' => 'TEST-PO-SCENARIO-3',
        'status' => 'draft',
        'total_amount' => 100000,
        'sub_total' => 100000,
        'po_date' => now()->format('Y-m-d'),
        'added_by' => $user->id,
        'current_approval_step' => 1,
    ]);

    $res3 = $controller->submit($po3->id);
    $po3->refresh();

    echo "Scenario 3 (Amount Rs 100,000, Multi-Step Matrix [2 Steps Configured]):" . PHP_EOL;
    echo "  Status after submit: '{$po3->status}' (step: {$po3->current_approval_step})" . PHP_EOL;

    // Now test Step 1 Approval
    $approveReq1 = Request::create("/account/procurement/po/{$po3->id}/approve", 'POST', ['remarks' => 'Approving Step 1']);
    $appRes1 = $controller->approve($approveReq1, $po3->id);
    $po3->refresh();
    echo "  Status after Step 1 approve: '{$po3->status}' (step: {$po3->current_approval_step}) -> message: " . ($appRes1['message'] ?? '') . PHP_EOL;

    // Now test Step 2 Approval
    $approveReq2 = Request::create("/account/procurement/po/{$po3->id}/approve", 'POST', ['remarks' => 'Approving Step 2']);
    $appRes2 = $controller->approve($approveReq2, $po3->id);
    $po3->refresh();
    echo "  Status after Step 2 approve: '{$po3->status}' (step: {$po3->current_approval_step}) -> message: " . ($appRes2['message'] ?? '') . PHP_EOL;

    DB::rollBack();
    echo "Rollback successful: ZERO records persisted." . PHP_EOL;
} catch (\Exception $e) {
    DB::rollBack();
    echo "Scenario 3 Exception: " . $e->getMessage() . PHP_EOL;
}
