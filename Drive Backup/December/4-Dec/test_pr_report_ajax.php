<?php
require 'C:/wamp64/www/pms_badar/vendor/autoload.php';
$app = require 'C:/wamp64/www/pms_badar/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);

$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$user = \App\Models\User::first();
auth()->login($user);

$pass = 0;
$fail = 0;

function check($name, $cond, $detail = '') {
    global $pass, $fail;
    if ($cond) {
        $pass++;
        echo "[PASS] $name\n";
    } else {
        $fail++;
        echo "[FAIL] $name" . ($detail ? " ($detail)" : "") . "\n";
    }
}

$companyFormat = company()->date_format ?? 'd-m-Y';
$startDate = now()->subDays(30)->format($companyFormat);
$endDate = now()->format($companyFormat);

// 1. Normal GET 200 full page
$req1 = Illuminate\Http\Request::create('/account/procurement/reports/pr', 'GET');
$req1->setUserResolver(fn() => $user);
$res1 = $kernel->handle($req1);
$body1 = $res1->getContent();
check('Normal GET returns 200', $res1->getStatusCode() === 200, 'status=' . $res1->getStatusCode());
check('Full page contains filter-form, datatableRange, wrapper',
    str_contains($body1, 'id="filter-form"') &&
    str_contains($body1, 'id="datatableRange"') &&
    str_contains($body1, 'id="pr-report-table-wrapper"')
);

// 2. AJAX GET returns JSON partial only
$req2 = Illuminate\Http\Request::create('/account/procurement/reports/pr', 'GET');
$req2->headers->set('X-Requested-With', 'XMLHttpRequest');
$req2->setUserResolver(fn() => $user);
$res2 = $kernel->handle($req2);
$json2 = json_decode($res2->getContent(), true);
check('AJAX GET returns 200 JSON success', $res2->getStatusCode() === 200 && ($json2['status'] ?? '') === 'success');
check('AJAX partial does not contain full layout',
    isset($json2['html']) &&
    !str_contains($json2['html'], '<html') &&
    str_contains($json2['html'], '<table')
);

// 3. AJAX GET with filters (status + start_date + end_date)
$req3 = Illuminate\Http\Request::create('/account/procurement/reports/pr', 'GET', [
    'status' => 'approved',
    'department_id' => 'all',
    'start_date' => $startDate,
    'end_date' => $endDate,
]);
$req3->headers->set('X-Requested-With', 'XMLHttpRequest');
$req3->setUserResolver(fn() => $user);
$res3 = $kernel->handle($req3);
$json3 = json_decode($res3->getContent(), true);
check('AJAX GET with filters returns 200 JSON success', $res3->getStatusCode() === 200 && ($json3['status'] ?? '') === 'success');

// 4. AJAX GET page 2 with filters
$req4 = Illuminate\Http\Request::create('/account/procurement/reports/pr', 'GET', [
    'status' => 'all',
    'start_date' => $startDate,
    'end_date' => $endDate,
    'page' => 2,
]);
$req4->headers->set('X-Requested-With', 'XMLHttpRequest');
$req4->setUserResolver(fn() => $user);
$res4 = $kernel->handle($req4);
$json4 = json_decode($res4->getContent(), true);
check('AJAX GET page=2 with filters returns 200 JSON success', $res4->getStatusCode() === 200 && ($json4['status'] ?? '') === 'success');

echo "\nSummary: $pass passed, $fail failed\n";
exit($fail > 0 ? 1 : 0);
