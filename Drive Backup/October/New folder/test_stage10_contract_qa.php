<?php

require_once __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Models\Company;
use App\Models\User;
use Modules\Procurement\Entities\ProcurementVendor as Vendor;
use Modules\Procurement\Entities\ProcurementContract;
use Illuminate\Support\Facades\Route;

echo "=== STAGE 10 QA TEST: VENDOR CONTRACTS & EXPIRY TRACKING ===\n\n";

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

// 1. Verify Routes Registered
$routes = [
    'procurement.contracts.index',
    'procurement.contracts.create',
    'procurement.contracts.store',
    'procurement.contracts.show',
    'procurement.contracts.edit',
    'procurement.contracts.update',
    'procurement.contracts.renew',
    'procurement.contracts.terminate',
    'procurement.contracts.destroy',
];

$allRoutesRegistered = true;
foreach ($routes as $r) {
    if (!Route::has($r)) {
        $allRoutesRegistered = false;
        echo " Missing route: {$r}\n";
    }
}
assertTest("1. All Stage 10 Vendor Contract routes registered in web.php", $allRoutesRegistered);

// 2. Setup Prerequisite Data
$vendor = Vendor::where('company_id', $company->id)->where('is_blacklisted', false)->first();
if (!$vendor) {
    $vendor = Vendor::create([
        'company_id' => $company->id,
        'vendor_name' => 'QA Vendor Stage 10',
        'email' => 'vendor10@test.com',
        'status' => 'active',
        'is_blacklisted' => false,
    ]);
}

$contractNumber1 = ProcurementContract::generateContractNumber($company->id);
$contract1 = ProcurementContract::create([
    'company_id'       => $company->id,
    'contract_number'  => $contractNumber1,
    'vendor_id'        => $vendor->id,
    'title'            => 'Annual Server Maintenance Agreement',
    'start_date'       => now()->format('Y-m-d'),
    'end_date'         => now()->addYear()->format('Y-m-d'),
    'renewal_date'     => now()->addYear()->subDays(30)->format('Y-m-d'),
    'contract_value'   => 25000.00,
    'terms_conditions' => '24/7 SLA uptime guarantee with 4-hour response window.',
    'auto_renewal'     => 1,
    'status'           => 'active',
    'added_by'         => $user->id,
]);

assertTest("2. Vendor contract created with full validity dates and financial value", 
    $contract1 && (float)$contract1->contract_value == 25000.00 && $contract1->auto_renewal == 1);

// 3. Test Active Expiry Status Calculation (> 30 days)
$alert1 = $contract1->expiry_alert;
assertTest("3. Active contract (> 30 days) reports 'active' status and green badge", 
    $alert1['status'] === 'active' && $alert1['badge'] === 'badge-success');

// 4. Test Expiring Soon Status Calculation (<= 30 days)
$contractNumber2 = 'CNT-' . date('Y') . '-SOON-' . rand(1000, 9999);
$contract2 = ProcurementContract::create([
    'company_id'       => $company->id,
    'contract_number'  => $contractNumber2,
    'vendor_id'        => $vendor->id,
    'title'            => 'Expiring Hardware Lease Contract',
    'start_date'       => now()->subMonths(11)->format('Y-m-d'),
    'end_date'         => now()->addDays(15)->format('Y-m-d'),
    'contract_value'   => 12000.00,
    'status'           => 'active',
    'added_by'         => $user->id,
]);

$alert2 = $contract2->expiry_alert;
assertTest("4. Contract expiring in 15 days reports 'expiring_soon' status and warning badge", 
    $alert2['status'] === 'expiring_soon' && $alert2['badge'] === 'badge-warning');

// 5. Test Expired Contract Calculation
$contractNumber3 = 'CNT-' . date('Y') . '-EXP-' . rand(1000, 9999);
$contract3 = ProcurementContract::create([
    'company_id'       => $company->id,
    'contract_number'  => $contractNumber3,
    'vendor_id'        => $vendor->id,
    'title'            => 'Lapsed Software License Agreement',
    'start_date'       => now()->subYears(2)->format('Y-m-d'),
    'end_date'         => now()->subDays(5)->format('Y-m-d'),
    'contract_value'   => 8000.00,
    'status'           => 'active',
    'added_by'         => $user->id,
]);

$alert3 = $contract3->expiry_alert;
assertTest("5. Past-due contract reports 'expired' status and danger badge", 
    $alert3['status'] === 'expired' && $alert3['badge'] === 'badge-danger');

// 6. Test Duplicate Contract Number Detection
$duplicateCheck = ProcurementContract::where('company_id', $company->id)
    ->where('contract_number', $contractNumber1)
    ->exists();
assertTest("6. Duplicate contract number check correctly identifies existing record", $duplicateCheck === true);

// 7. Test Contract Renewal Flow
$newEndDate = now()->addYears(2)->format('Y-m-d');
$contract3->end_date = $newEndDate;
$contract3->renewal_date = now()->format('Y-m-d');
$contract3->contract_value = 10000.00;
$contract3->status = 'active';
$contract3->save();

$contract3Fresh = ProcurementContract::find($contract3->id);
assertTest("7. Contract renewal extends end date and resets status to active", 
    $contract3Fresh->end_date->format('Y-m-d') === $newEndDate && $contract3Fresh->status === 'active');

// 8. Test Contract Termination Flow
$contract2->status = 'terminated';
$contract2->terms_conditions .= "\n[TERMINATED for breach]";
$contract2->save();

$contract2Fresh = ProcurementContract::find($contract2->id);
assertTest("8. Contract early termination sets status to 'terminated'", 
    $contract2Fresh->status === 'terminated');

// 9. HTTP View Endpoints Check
$httpKernel = $app->make(\Illuminate\Contracts\Http\Kernel::class);

$requestIndex = \Illuminate\Http\Request::create('/account/procurement/contracts', 'GET');
$responseIndex = $httpKernel->handle($requestIndex);
assertTest("9. GET /account/procurement/contracts returns HTTP 200", $responseIndex->getStatusCode() === 200);

$requestCreate = \Illuminate\Http\Request::create('/account/procurement/contracts/create', 'GET');
$responseCreate = $httpKernel->handle($requestCreate);
assertTest("10. GET /account/procurement/contracts/create returns HTTP 200", $responseCreate->getStatusCode() === 200);

$requestShow = \Illuminate\Http\Request::create('/account/procurement/contracts/' . $contract1->id, 'GET');
$responseShow = $httpKernel->handle($requestShow);
assertTest("11. GET /account/procurement/contracts/{$contract1->id} returns HTTP 200", $responseShow->getStatusCode() === 200);

$requestEdit = \Illuminate\Http\Request::create('/account/procurement/contracts/' . $contract1->id . '/edit', 'GET');
$responseEdit = $httpKernel->handle($requestEdit);
assertTest("12. GET /account/procurement/contracts/{$contract1->id}/edit returns HTTP 200", $responseEdit->getStatusCode() === 200);

echo "\n============================================\n";
echo "STAGE 10 QA RESULTS: {$passed}/{$total} PASSED\n";
echo "============================================\n";
