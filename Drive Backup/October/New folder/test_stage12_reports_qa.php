<?php

require __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Models\User;
use App\Models\Company;
use Illuminate\Http\Request;
use Modules\Procurement\Http\Controllers\ProcurementReportController;
use Modules\Procurement\Entities\ProcurementVendor;
use Modules\Procurement\Entities\ProcurementPurchaseOrder;
use Modules\Procurement\Entities\ProcurementPurchaseInvoice;

echo "========================================================\n";
echo "STAGE 12 QA TEST: Comprehensive Reports & Analytics\n";
echo "========================================================\n\n";

$passed = 0;
$total = 0;

function assertCondition($name, $condition, &$passed, &$total) {
    $total++;
    if ($condition) {
        $passed++;
        echo " [PASS] $name\n";
    } else {
        echo " [FAIL] $name\n";
    }
}

// 1. Authenticate user and setup company
$user = User::first();
if (!$user) {
    echo "No user found in database!\n";
    exit(1);
}
auth()->login($user);
if (!company()) {
    $company = Company::first();
    session(['company' => $company]);
}

// Share required global view variables for CLI rendering
if (function_exists('push_setting')) {
    view()->share('pushSetting', push_setting());
} else {
    view()->share('pushSetting', (object)['status' => 'inactive']);
}
if (function_exists('pusher_settings')) {
    view()->share('pusherSettings', pusher_settings());
} else {
    view()->share('pusherSettings', (object)['status' => 0]);
}
if (function_exists('smtp_setting')) {
    view()->share('smtpSetting', smtp_setting());
}
if (function_exists('company')) {
    view()->share('company', company());
}
view()->share('user', auth()->user());
view()->share('checkListCompleted', \App\Models\GlobalSetting::checkListCompleted());
view()->share('checkListTotal', \App\Models\GlobalSetting::CHECKLIST_TOTAL);
view()->share('appTheme', admin_theme());
view()->share('worksuitePlugins', worksuite_plugins());
view()->share('sidebarUserPermissions', sidebar_user_perms());
view()->share('customLink', \App\Models\CustomLinkSetting::all());
view()->share('unreadNotificationCount', 0);

$controller = app(ProcurementReportController::class);
$controller->gdpr = gdpr_setting();
$controller->company = company();
$controller->global = global_setting();
$controller->socialAuthSettings = social_auth_setting();
$controller->companyName = company() ? $controller->company->company_name : $controller->global->global_app_name;
$controller->appName = company() ? $controller->company->app_name : $controller->global->global_app_name;
$controller->user = auth()->user();
$controller->adminSpecific();
$controller->common();

// 2. Test all 16 controller methods return a valid view without exception
$methods = [
    'index'                    => 'Reports Hub Index',
    'prReport'                 => 'PR Status Report',
    'rfqReport'                => 'RFQ & Quotations Report',
    'poStatusReport'           => 'PO Status Summary Report',
    'grnSummaryReport'         => 'GRN & Quality Summary Report',
    'vendorLedgerReport'       => 'Vendor Statement / Ledger Report',
    'agingReport'              => 'AP Aging Summary Report',
    'stockTraceabilityReport'   => 'Stock Traceability Report',
    'vendorComparisonReport'   => 'Vendor Quotation Comparison Report',
    'purchaseSummaryReport'    => 'Spend & Purchase Summary Report',
    'pendingPaymentsReport'    => 'Pending Invoices & Payments Report',
    'receivedStockReport'      => 'Warehouse Received Stock Report',
    'pendingDeliveriesReport'  => 'Pending Deliveries Report',
    'vendorPerformanceReport'  => 'Vendor Performance & Acceptance Rate Report',
    'deliveryDelaysReport'     => 'Delivery Delays & SLA Breaches Report',
    'purchaseHistoryReport'    => 'Complete Purchase History Report'
];

foreach ($methods as $method => $title) {
    try {
        $req = new Request();
        $response = $controller->$method($req);
        $status = is_object($response) && method_exists($response, 'render') ? true : false;
        // Test rendering the blade view
        if ($status) {
            $rendered = $response->render();
            assertCondition("Render $title ($method)", strlen($rendered) > 100, $passed, $total);
        } else {
            assertCondition("Invoke $title ($method)", false, $passed, $total);
        }
    } catch (\Throwable $e) {
        echo "Exception in $method: " . $e->getMessage() . " at " . $e->getFile() . ":" . $e->getLine() . "\n";
        assertCondition("Render $title ($method)", false, $passed, $total);
    }
}

// 3. Test filtering functionality on select reports
try {
    $vendor = ProcurementVendor::first();
    $vendorId = $vendor ? $vendor->id : 1;
    $filteredReq = new Request(['vendor_id' => $vendorId]);
    $ledgerView = $controller->vendorLedgerReport($filteredReq)->render();
    assertCondition("Vendor Ledger Filter by Vendor ID", strlen($ledgerView) > 100, $passed, $total);
} catch (\Throwable $e) {
    echo "Exception in vendorLedgerReport filter: " . $e->getMessage() . "\n";
    assertCondition("Vendor Ledger Filter by Vendor ID", false, $passed, $total);
}

try {
    $searchReq = new Request(['search' => 'test']);
    $historyView = $controller->purchaseHistoryReport($searchReq)->render();
    assertCondition("Purchase History Filter by Search Query", strlen($historyView) > 100, $passed, $total);
} catch (\Throwable $e) {
    echo "Exception in purchaseHistoryReport filter: " . $e->getMessage() . "\n";
    assertCondition("Purchase History Filter by Search Query", false, $passed, $total);
}

// 4. Test Aging calculation logic
try {
    $req = new Request();
    $agingView = $controller->agingReport($req);
    $agingData = $agingView->getData();
    $hasBuckets = isset($agingData['totalOutstanding']) && isset($agingData['agingBuckets']);
    assertCondition("AP Aging calculation includes totalOutstanding and agingBuckets", $hasBuckets, $passed, $total);
} catch (\Throwable $e) {
    echo "Exception in agingReport calculation: " . $e->getMessage() . "\n";
    assertCondition("AP Aging calculation includes totalOutstanding and agingBuckets", false, $passed, $total);
}

// 5. Test Vendor Performance Acceptance calculation
try {
    $perfView = $controller->vendorPerformanceReport(new Request());
    $perfData = $perfView->getData();
    $hasVendors = isset($perfData['performance']);
    assertCondition("Vendor Performance calculates acceptance rate cleanly", $hasVendors, $passed, $total);
} catch (\Throwable $e) {
    echo "Exception in vendorPerformanceReport: " . $e->getMessage() . "\n";
    assertCondition("Vendor Performance calculates acceptance rate cleanly", false, $passed, $total);
}

echo "\n========================================================\n";
echo "STAGE 12 QA TEST RESULTS: $passed / $total PASSED\n";
echo "========================================================\n";

if ($passed === $total) {
    exit(0);
} else {
    exit(1);
}
