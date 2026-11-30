<?php

require_once 'c:/laragon/www/New folder/pms_badar/vendor/autoload.php';
$app = require_once 'c:/laragon/www/New folder/pms_badar/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Models\Company;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Modules\Procurement\Entities\ProcurementComparativeStatement;
use Modules\Procurement\Entities\ProcurementCsItem;
use Modules\Procurement\Entities\ProcurementQuotationItem;
use Modules\Procurement\Entities\ProcurementRfq;
use Modules\Procurement\Entities\ProcurementRfqItem;
use Modules\Procurement\Entities\ProcurementRfqVendor;
use Modules\Procurement\Entities\ProcurementVendor;
use Modules\Procurement\Entities\ProcurementVendorQuotation;
use Modules\Procurement\Http\Controllers\ComparativeStatementController;
use Modules\Procurement\Http\Controllers\VendorQuotationController;

echo "=== STARTING PHASE 3 VERIFICATION TEST ===\n";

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
$tz = $company->timezone ?: 'Asia/Karachi';
echo "Company ID: {$company->id}, Date Format: {$companyDateFormat}, Timezone: {$tz}\n\n";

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

$httpKernel = $app->make(\Illuminate\Contracts\Http\Kernel::class);

$createdRfqId = null;
$createdQuoteId = null;
$createdCsId = null;

try {
    $vendor = ProcurementVendor::where('company_id', $company->id)->first();
    if (!$vendor) {
        echo "FAIL: No active vendor found for company.\n";
        exit(1);
    }

    // -------------------------------------------------------------
    // SETUP: Create an active Published RFQ for quotation testing
    // -------------------------------------------------------------
    $nowCompany = now($tz);
    $issueDateDb = $nowCompany->format('Y-m-d');
    $deadlineDb = $nowCompany->copy()->addDays(14)->format('Y-m-d');

    $testRfq = ProcurementRfq::create([
        'company_id'          => $company->id,
        'rfq_number'          => ProcurementRfq::generateRfqNumber($company->id),
        'issue_date'          => $issueDateDb,
        'submission_deadline' => $deadlineDb,
        'status'              => 'published',
        'terms_conditions'    => 'Test RFQ Terms',
        'notes'               => 'PHASE3_AUTOMATED_TEST_RFQ',
        'added_by'            => $user->id,
    ]);
    $createdRfqId = $testRfq->id;

    $rfqItem = ProcurementRfqItem::create([
        'rfq_id'         => $testRfq->id,
        'item_name'      => 'Test Office Supplies',
        'quantity'       => 10,
        'unit'           => 'Pcs',
        'specifications' => 'High quality',
    ]);

    ProcurementRfqVendor::create([
        'rfq_id'             => $testRfq->id,
        'vendor_id'          => $vendor->id,
        'invitation_sent_at' => now(),
    ]);

    // -------------------------------------------------------------
    // TEST 1: Quotation Store with Formatted Date (company date format)
    // -------------------------------------------------------------
    $quoteDateFormatted = $nowCompany->format($companyDateFormat);
    $validUntilFormatted = $nowCompany->copy()->addDays(30)->format($companyDateFormat);

    echo "Testing Vendor Quotation Store with formatted dates:\n";
    echo "  Input quotation_date: {$quoteDateFormatted} (format: {$companyDateFormat})\n";
    echo "  Input valid_until:    {$validUntilFormatted} (format: {$companyDateFormat})\n";

    $quoteController = new VendorQuotationController();
    $storeQuoteReq = Request::create('/account/procurement/quotations', 'POST', [
        'rfq_id'                 => $testRfq->id,
        'vendor_id'              => $vendor->id,
        'quotation_number'       => 'Q-TEST-' . time(),
        'quotation_date'         => $quoteDateFormatted,
        'valid_until'            => $validUntilFormatted,
        'delivery_timeline_days' => 5,
        'warranty_period'        => '1 Year',
        'payment_terms'          => '30 Days Net',
        'items'                  => [
            [
                'rfq_item_id'     => $rfqItem->id,
                'item_name'       => 'Test Office Supplies',
                'quoted_quantity' => 10,
                'unit_price'      => 150.00,
                'tax_rate'        => 0,
            ]
        ]
    ]);

    $quoteStoreRes = $quoteController->store($storeQuoteReq);
    $isQuoteSuccess = is_array($quoteStoreRes) ? ($quoteStoreRes['status'] === 'success') : (($quoteStoreRes->getData(true)['status'] ?? '') === 'success');
    assertTest("Phase 3: Vendor Quotation store returned success", $isQuoteSuccess, $passed, $failed);

    $createdQuote = ProcurementVendorQuotation::where('company_id', $company->id)
        ->where('rfq_id', $testRfq->id)
        ->where('vendor_id', $vendor->id)
        ->first();

    if ($createdQuote) {
        $createdQuoteId = $createdQuote->id;
        $rawQuoteDate = $createdQuote->getRawOriginal('quotation_date');
        $rawValidUntil = $createdQuote->getRawOriginal('valid_until');

        echo "  DB Stored quotation_date: {$rawQuoteDate} (expected: {$issueDateDb})\n";
        echo "  DB Stored valid_until:    {$rawValidUntil} (expected: " . $nowCompany->copy()->addDays(30)->format('Y-m-d') . ")\n";

        assertTest("Phase 3: DB stored quotation_date is canonical Y-m-d", $rawQuoteDate === $issueDateDb, $passed, $failed);
        assertTest("Phase 3: DB stored valid_until is canonical Y-m-d", $rawValidUntil === $nowCompany->copy()->addDays(30)->format('Y-m-d'), $passed, $failed);

        // -------------------------------------------------------------
        // TEST 2: Quotation Show and Print HTTP GET (200 OK)
        // -------------------------------------------------------------
        $quoteShowReq = Request::create("/account/procurement/quotations/{$createdQuoteId}", 'GET');
        $quoteShowRes = $httpKernel->handle($quoteShowReq);
        assertTest("Phase 3: HTTP GET /account/procurement/quotations/{$createdQuoteId} returns 200", $quoteShowRes->getStatusCode() === 200, $passed, $failed);

        $quotePrintReq = Request::create("/account/procurement/quotations/{$createdQuoteId}/print", 'GET');
        $quotePrintRes = $httpKernel->handle($quotePrintReq);
        assertTest("Phase 3: HTTP GET /account/procurement/quotations/{$createdQuoteId}/print returns 200", $quotePrintRes->getStatusCode() === 200, $passed, $failed);

        // -------------------------------------------------------------
        // TEST 3: Comparative Statement (CS) Create Page Render
        // -------------------------------------------------------------
        $csCreateReq = Request::create('/account/procurement/cs/create?rfq_id=' . $testRfq->id, 'GET');
        $csCreateRes = $httpKernel->handle($csCreateReq);
        $csCreateContent = $csCreateRes->getContent();
        assertTest("Phase 3: HTTP GET /account/procurement/cs/create returns 200", $csCreateRes->getStatusCode() === 200, $passed, $failed);
        assertTest("Phase 3: cs/create.blade.php contains date-picker class and company format value", strpos($csCreateContent, 'date-picker') !== false && strpos($csCreateContent, $quoteDateFormatted) !== false, $passed, $failed);

        // -------------------------------------------------------------
        // TEST 4: Comparative Statement (CS) Store with Formatted Date
        // -------------------------------------------------------------
        $evalDateFormatted = $nowCompany->format($companyDateFormat);
        echo "\nTesting CS Store with formatted evaluation_date: {$evalDateFormatted}\n";

        $csController = new ComparativeStatementController();
        $storeCsReq = Request::create('/account/procurement/cs', 'POST', [
            'rfq_id'                => $testRfq->id,
            'evaluation_date'       => $evalDateFormatted,
            'recommended_vendor_id' => $vendor->id,
            'recommendation_notes'  => 'Automated test recommendation based on evaluation matrix.',
            'action'                => 'draft',
        ]);

        $csStoreRes = $csController->store($storeCsReq);
        $isCsSuccess = is_array($csStoreRes) ? ($csStoreRes['status'] === 'success') : (($csStoreRes->getData(true)['status'] ?? '') === 'success');
        assertTest("Phase 3: CS store returned success", $isCsSuccess, $passed, $failed);

        $createdCs = ProcurementComparativeStatement::where('company_id', $company->id)
            ->where('rfq_id', $testRfq->id)
            ->first();

        if ($createdCs) {
            $createdCsId = $createdCs->id;
            $rawEvalDate = $createdCs->getRawOriginal('evaluation_date');
            echo "  DB Stored evaluation_date: {$rawEvalDate} (expected: {$issueDateDb})\n";
            assertTest("Phase 3: DB stored evaluation_date is canonical Y-m-d", $rawEvalDate === $issueDateDb, $passed, $failed);

            // -------------------------------------------------------------
            // TEST 5: CS Show, Print, and Index HTTP GET (200 OK)
            // -------------------------------------------------------------
            $csShowReq = Request::create("/account/procurement/cs/{$createdCsId}", 'GET');
            $csShowRes = $httpKernel->handle($csShowReq);
            assertTest("Phase 3: HTTP GET /account/procurement/cs/{$createdCsId} returns 200", $csShowRes->getStatusCode() === 200, $passed, $failed);

            $csPrintReq = Request::create("/account/procurement/cs/{$createdCsId}/print", 'GET');
            $csPrintRes = $httpKernel->handle($csPrintReq);
            assertTest("Phase 3: HTTP GET /account/procurement/cs/{$createdCsId}/print returns 200", $csPrintRes->getStatusCode() === 200, $passed, $failed);

            $csIndexReq = Request::create('/account/procurement/cs', 'GET');
            $csIndexRes = $httpKernel->handle($csIndexReq);
            assertTest("Phase 3: HTTP GET /account/procurement/cs index returns 200", $csIndexRes->getStatusCode() === 200, $passed, $failed);
        } else {
            assertTest("Phase 3: Created CS located in DB", false, $passed, $failed);
        }

        // -------------------------------------------------------------
        // TEST 6: Expired RFQ Deadline Check
        // -------------------------------------------------------------
        $expiredRfq = ProcurementRfq::create([
            'company_id'          => $company->id,
            'rfq_number'          => ProcurementRfq::generateRfqNumber($company->id),
            'issue_date'          => $nowCompany->copy()->subDays(20)->format('Y-m-d'),
            'submission_deadline' => $nowCompany->copy()->subDays(2)->format('Y-m-d'), // Expired 2 days ago
            'status'              => 'published',
            'added_by'            => $user->id,
        ]);
        ProcurementRfqVendor::create([
            'rfq_id'             => $expiredRfq->id,
            'vendor_id'          => $vendor->id,
            'invitation_sent_at' => now(),
        ]);

        $expiredStoreReq = Request::create('/account/procurement/quotations', 'POST', [
            'rfq_id'                 => $expiredRfq->id,
            'vendor_id'              => $vendor->id,
            'quotation_date'         => $quoteDateFormatted,
            'delivery_timeline_days' => 5,
            'items'                  => [
                [
                    'item_name'       => 'Item',
                    'quoted_quantity' => 1,
                    'unit_price'      => 10,
                ]
            ]
        ]);
        $expiredStoreRes = $quoteController->store($expiredStoreReq);
        $expiredStatus = is_array($expiredStoreRes) ? ($expiredStoreRes['status'] ?? '') : (($expiredStoreRes->getData(true)['status'] ?? ''));
        assertTest("Phase 3: Submission on expired deadline RFQ is blocked (status != success)", $expiredStatus !== 'success', $passed, $failed);

        // Cleanup expired test RFQ
        ProcurementRfqVendor::where('rfq_id', $expiredRfq->id)->delete();
        $expiredRfq->forceDelete();
    }
} catch (\Throwable $e) {
    echo "Exception occurred: " . $e->getMessage() . "\n";
    echo $e->getTraceAsString() . "\n";
    assertTest("Phase 3: Execution completed without exception", false, $passed, $failed);
} finally {
    // -------------------------------------------------------------
    // CLEANUP TEST DATA
    // -------------------------------------------------------------
    echo "\nCleaning up Phase 3 test data...\n";
    if ($createdCsId) {
        ProcurementCsItem::where('cs_id', $createdCsId)->delete();
        ProcurementComparativeStatement::where('id', $createdCsId)->forceDelete();
        echo "  Deleted test CS #{$createdCsId}\n";
    }
    if ($createdQuoteId) {
        ProcurementQuotationItem::where('quotation_id', $createdQuoteId)->delete();
        ProcurementVendorQuotation::where('id', $createdQuoteId)->forceDelete();
        echo "  Deleted test Quotation #{$createdQuoteId}\n";
    }
    if ($createdRfqId) {
        ProcurementRfqItem::where('rfq_id', $createdRfqId)->delete();
        ProcurementRfqVendor::where('rfq_id', $createdRfqId)->delete();
        ProcurementRfq::where('id', $createdRfqId)->forceDelete();
        echo "  Deleted test RFQ #{$createdRfqId}\n";
    }
}

echo "\n=== TEST SUMMARY ===\n";
echo "Total Passed: {$passed}\n";
echo "Total Failed: {$failed}\n";

if ($failed === 0) {
    echo "ALL PHASE 3 TESTS PASSED SUCCESSFULLY!\n";
    exit(0);
} else {
    echo "SOME TESTS FAILED!\n";
    exit(1);
}
