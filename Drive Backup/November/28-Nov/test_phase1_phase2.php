<?php

require_once 'c:/laragon\www/New folder/pms_badar/vendor/autoload.php';
$app = require_once 'c:/laragon/www/New folder/pms_badar/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Models\Company;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Modules\Procurement\Entities\ProcurementContract;
use Modules\Procurement\Entities\ProcurementRfq;
use Modules\Procurement\Entities\ProcurementRfqItem;
use Modules\Procurement\Entities\ProcurementVendor;
use Modules\Procurement\Http\Controllers\ProcurementReportController;
use Modules\Procurement\Http\Controllers\RfqController;

echo "=== STARTING VERIFICATION TEST ===\n";

$company = Company::first();
if (!$company) {
    echo "FAIL: No company found.\n";
    exit(1);
}
auth()->loginUsingId(1);
$user = User::first();

// Share view variables normally provided by web middleware
view()->share('pushSetting', push_setting());
view()->share('pusherSettings', pusher_settings());
view()->share('smtpSetting', smtp_setting());
view()->share('company', $company);
view()->share('user', $user);

$companyDateFormat = $company->date_format ?: 'd-m-Y';
echo "Company ID: {$company->id}, Date Format: {$companyDateFormat}, Timezone: {$company->timezone}\n\n";

$passed = 0;
$failed = 0;

function assertTest($name, $condition, &$passed, &$failed) {
    if ($condition) {
        echo "[PASS] $name\n";
        $passed++;
    } else {
        echo "[FAIL] $name\n";
        $failed++;
    }
}

// -------------------------------------------------------------
// TEST 1: Phase 1 - ProcurementReportController with date filter
// -------------------------------------------------------------
try {
    $reportController = new ProcurementReportController();
    $request = Request::create('/account/procurement/reports/rfq', 'GET', [
        'start_date' => '2026-01-01',
        'end_date'   => '2026-12-31',
    ]);
    
    $response = $reportController->rfqReport($request);
    $viewData = $response->getData();
    assertTest("Phase 1: RFQ Report date filter executes without SQL column error", isset($viewData['records']), $passed, $failed);
} catch (\Throwable $e) {
    echo "Phase 1 Exception: " . $e->getMessage() . "\n";
    assertTest("Phase 1: RFQ Report date filter executes without SQL column error", false, $passed, $failed);
}

// -------------------------------------------------------------
// TEST 2: Phase 1 - Contract Show view logic calculation with company timezone
// -------------------------------------------------------------
try {
    $vendor = ProcurementVendor::where('company_id', $company->id)->first();
    $dummyContract = new ProcurementContract([
        'company_id'      => $company->id,
        'contract_number' => 'TEST-CON-001',
        'title'           => 'Test Contract',
        'vendor_id'       => $vendor ? $vendor->id : 1,
        'contract_type'   => 'goods',
        'start_date'      => Carbon::now($company->timezone)->subDays(10)->format('Y-m-d'),
        'end_date'        => Carbon::now($company->timezone)->addDays(20)->format('Y-m-d'),
        'contract_value'  => 10000,
        'status'          => 'active',
    ]);
    $dummyContract->setRelation('vendor', $vendor);

    // Test line 8 of contracts/show.blade.php
    $alert = $dummyContract->expiry_alert;
    $totalDays = max(1, $dummyContract->start_date->diffInDays($dummyContract->end_date));
    $elapsedDays = max(0, min($totalDays, $dummyContract->start_date->diffInDays(now($company->timezone))));
    $percentElapsed = min(100, round(($elapsedDays / $totalDays) * 100));

    echo "Contract Expiry calculation: Total: {$totalDays}d, Elapsed: {$elapsedDays}d ({$percentElapsed}%)\n";
    assertTest("Phase 1: Contract elapsed days with company timezone works ({$elapsedDays}/{$totalDays} days, {$percentElapsed}%)", $elapsedDays === 10 && $totalDays === 30, $passed, $failed);
} catch (\Throwable $e) {
    echo "Contract Show Exception: " . $e->getMessage() . "\n";
    assertTest("Phase 1: Contract elapsed days calculation", false, $passed, $failed);
}

// -------------------------------------------------------------
// TEST 3: Phase 2 - RFQ Store with Company Date Format
// -------------------------------------------------------------
$testRfqId = null;
try {
    $vendor = ProcurementVendor::where('company_id', $company->id)->first();
    if (!$vendor) {
        echo "FAIL: No vendor available for RFQ test.\n";
        exit(1);
    }

    $nowCompany = now($company->timezone);
    $issueDateFormatted = $nowCompany->format($companyDateFormat);
    $deadlineFormatted = $nowCompany->copy()->addDays(10)->format($companyDateFormat);

    echo "\nTesting RFQ Store with formatted dates:\n";
    echo "  Input Issue Date: {$issueDateFormatted} (format: {$companyDateFormat})\n";
    echo "  Input Deadline:   {$deadlineFormatted} (format: {$companyDateFormat})\n";

    $rfqController = new RfqController();
    $storeRequest = Request::create('/account/procurement/rfq', 'POST', [
        'issue_date'          => $issueDateFormatted,
        'submission_deadline' => $deadlineFormatted,
        'vendor_ids'          => [$vendor->id],
        'action'              => 'draft',
        'terms_conditions'    => 'Automated test terms',
        'notes'               => 'Automated test notes',
        'items'               => [
            [
                'item_name' => 'Automated Test Item A',
                'quantity'  => 5,
                'unit'      => 'Pcs',
            ]
        ]
    ]);

    $storeResponse = $rfqController->store($storeRequest);
    $isSuccess = is_array($storeResponse) ? ($storeResponse['status'] === 'success') : (($storeResponse->getData(true)['status'] ?? '') === 'success');

    assertTest("Phase 2: RFQ Store returned success status", $isSuccess, $passed, $failed);

    // Verify in DB
    $createdRfq = ProcurementRfq::where('company_id', $company->id)
        ->where('notes', 'Automated test notes')
        ->latest('id')
        ->first();

    if ($createdRfq) {
        $testRfqId = $createdRfq->id;
        $expectedIssueDateDb = $nowCompany->format('Y-m-d');
        $expectedDeadlineDb = $nowCompany->copy()->addDays(10)->format('Y-m-d');

        // Check raw DB attribute value
        $rawIssueDate = $createdRfq->getRawOriginal('issue_date');
        $rawDeadline = $createdRfq->getRawOriginal('submission_deadline');

        echo "  DB Stored issue_date: {$rawIssueDate} (expected: {$expectedIssueDateDb})\n";
        echo "  DB Stored submission_deadline: {$rawDeadline} (expected: {$expectedDeadlineDb})\n";

        assertTest("Phase 2: DB stored issue_date is MySQL Y-m-d", $rawIssueDate === $expectedIssueDateDb, $passed, $failed);
        assertTest("Phase 2: DB stored submission_deadline is MySQL Y-m-d", $rawDeadline === $expectedDeadlineDb, $passed, $failed);

        // Check Carbon display via model cast & format(company()->date_format)
        $prefillIssueDate = $createdRfq->issue_date->format($companyDateFormat);
        $prefillDeadline = $createdRfq->submission_deadline->format($companyDateFormat);
        echo "  Edit View Prefill issue_date: {$prefillIssueDate} (matches input: {$issueDateFormatted})\n";
        echo "  Edit View Prefill deadline:   {$prefillDeadline} (matches input: {$deadlineFormatted})\n";

        assertTest("Phase 2: Edit view prefill matches company date format", $prefillIssueDate === $issueDateFormatted && $prefillDeadline === $deadlineFormatted, $passed, $failed);

        // Test Edit Page HTTP GET on this draft RFQ
        $httpKernel = $app->make(\Illuminate\Contracts\Http\Kernel::class);
        $editReq = Request::create("/account/procurement/rfq/{$testRfqId}/edit", 'GET');
        $editRes = $httpKernel->handle($editReq);
        $editContent = $editRes->getContent();
        assertTest("Phase 2: Full HTTP GET /account/procurement/rfq/{$testRfqId}/edit returns 200", $editRes->getStatusCode() === 200, $passed, $failed);
        assertTest("Phase 2: rfq/edit.blade.php contains date-picker class and formatted date values", strpos($editContent, 'date-picker') !== false && strpos($editContent, $issueDateFormatted) !== false, $passed, $failed);

        // -------------------------------------------------------------
        // TEST 4: Phase 2 - RFQ Update with Changed Date
        // -------------------------------------------------------------
        $newDeadlineFormatted = $nowCompany->copy()->addDays(15)->format($companyDateFormat);
        $updateRequest = Request::create("/account/procurement/rfq/{$testRfqId}", 'PUT', [
            'issue_date'          => $issueDateFormatted,
            'submission_deadline' => $newDeadlineFormatted,
            'vendor_ids'          => [$vendor->id],
            'terms_conditions'    => 'Updated test terms',
            'notes'               => 'Updated test notes',
            'items'               => [
                [
                    'item_name' => 'Automated Test Item A',
                    'quantity'  => 10,
                    'unit'      => 'Pcs',
                ]
            ]
        ]);

        $updateResponse = $rfqController->update($updateRequest, $testRfqId);
        $isUpdateSuccess = is_array($updateResponse) ? ($updateResponse['status'] === 'success') : (($updateResponse->getData(true)['status'] ?? '') === 'success');
        assertTest("Phase 2: RFQ Update returned success status", $isUpdateSuccess, $passed, $failed);

        $createdRfq->refresh();
        $expectedUpdatedDeadlineDb = $nowCompany->copy()->addDays(15)->format('Y-m-d');
        $rawUpdatedDeadline = $createdRfq->getRawOriginal('submission_deadline');
        assertTest("Phase 2: RFQ Update saved new deadline as Y-m-d in DB", $rawUpdatedDeadline === $expectedUpdatedDeadlineDb, $passed, $failed);
    } else {
        assertTest("Phase 2: Created RFQ located in DB", false, $passed, $failed);
    }
} catch (\Throwable $e) {
    echo "RFQ Store/Update Exception: " . $e->getMessage() . "\n";
    assertTest("Phase 2: RFQ Store/Update execution", false, $passed, $failed);
} finally {
    // Clean up test RFQ to avoid polluting DB
    if ($testRfqId) {
        ProcurementRfqItem::where('rfq_id', $testRfqId)->delete();
        \Modules\Procurement\Entities\ProcurementRfqVendor::where('rfq_id', $testRfqId)->delete();
        ProcurementRfq::where('id', $testRfqId)->forceDelete();
        echo "Cleaned up test RFQ #{$testRfqId}.\n";
    }
}

// -------------------------------------------------------------
// TEST 5: HTTP Pipeline & Blade View Checks
// -------------------------------------------------------------
try {
    $existingRfq = ProcurementRfq::where('company_id', $company->id)->first();
    if ($existingRfq) {
        $httpKernel = $app->make(\Illuminate\Contracts\Http\Kernel::class);

        // RFQ Show Page HTTP Request
        $showReq = Request::create("/account/procurement/rfq/{$existingRfq->id}", 'GET');
        $showRes = $httpKernel->handle($showReq);
        $showContent = $showRes->getContent();
        assertTest("Phase 2: Full HTTP GET /account/procurement/rfq/{$existingRfq->id} returns 200", $showRes->getStatusCode() === 200, $passed, $failed);
        assertTest("Phase 2: rfq/show.blade.php renders without layout error", strlen($showContent) > 0, $passed, $failed);

        // RFQ Report HTTP Request
        $reportReq = Request::create('/account/procurement/reports/rfq', 'GET');
        $reportRes = $httpKernel->handle($reportReq);
        $reportContent = $reportRes->getContent();
        assertTest("Phase 1: Full HTTP GET /account/procurement/reports/rfq returns 200", $reportRes->getStatusCode() === 200, $passed, $failed);

        if ($existingRfq->issue_date) {
            $formattedDate = $existingRfq->issue_date->translatedFormat($companyDateFormat);
            $hasFormattedDate = strpos($reportContent, $formattedDate) !== false;
            echo "  Found '{$formattedDate}' in rfq-report HTML: " . ($hasFormattedDate ? 'YES' : 'NO') . "\n";
            assertTest("Phase 1 & 2: rfq-report.blade.php displays actual issue date ({$formattedDate}) instead of N/A", $hasFormattedDate, $passed, $failed);
        }
    }
} catch (\Throwable $e) {
    echo "Blade Render Exception: " . $e->getMessage() . "\n";
    assertTest("Phase 2: Blade views render", false, $passed, $failed);
}

echo "\n=== TEST SUMMARY ===\n";
echo "Total Passed: {$passed}\n";
echo "Total Failed: {$failed}\n";

if ($failed === 0) {
    echo "ALL TESTS PASSED SUCCESSFULLY!\n";
    exit(0);
} else {
    echo "SOME TESTS FAILED!\n";
    exit(1);
}
