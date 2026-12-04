<?php
require 'C:/wamp64/www/pms_badar/vendor/autoload.php';
$app = require 'C:/wamp64/www/pms_badar/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

$user = \App\Models\User::first();
auth()->login($user);

$vendor = \Modules\Procurement\Entities\ProcurementVendor::where('company_id', company()->id)->first();
$vendorId = $vendor ? $vendor->id : 1;
$controller = app(\Modules\Procurement\Http\Controllers\VendorContractController::class);

function runTest($label, callable $fn) {
    DB::beginTransaction();
    try {
        $res = $fn();
        $status = (is_object($res) && method_exists($res, 'getStatusCode')) ? $res->getStatusCode() : 200;
        $json = is_array($res) ? $res : ((is_object($res) && method_exists($res, 'getData')) ? $res->getData(true) : []);
        $msg = $json['message'] ?? ($json['status'] ?? 'OK');
        echo "$label | HTTP $status | $msg\n";
    } catch (\Illuminate\Validation\ValidationException $e) {
        echo "$label | HTTP 422 | " . $e->getMessage() . "\n";
    } catch (\Throwable $e) {
        echo "$label | HTTP 500 | " . $e->getMessage() . "\n";
    } finally {
        DB::rollBack();
    }
}

runTest('1. store() Valid (empty renewal_date)', function() use ($controller, $user, $vendorId) {
    $req = Illuminate\Http\Request::create('/account/procurement/contracts', 'POST', [
        'contract_number' => 'TEST-CON-' . rand(10000, 99999),
        'vendor_id'       => $vendorId,
        'title'           => 'Test Contract',
        'start_date'      => '01-12-2026',
        'end_date'        => '31-12-2026',
        'renewal_date'    => '',
        'contract_value'  => 5000,
    ]);
    $req->setUserResolver(fn() => $user);
    return $controller->store($req);
});

runTest('2. store() Invalid (abc)', function() use ($controller, $user, $vendorId) {
    $req = Illuminate\Http\Request::create('/account/procurement/contracts', 'POST', [
        'contract_number' => 'TEST-CON-' . rand(10000, 99999),
        'vendor_id'       => $vendorId,
        'title'           => 'Test Contract',
        'start_date'      => 'abc',
        'end_date'        => '31-12-2026',
        'contract_value'  => 5000,
    ]);
    $req->setUserResolver(fn() => $user);
    return $controller->store($req);
});

$existing = \Modules\Procurement\Entities\ProcurementContract::where('company_id', company()->id)->first();
if ($existing) {
    runTest('3. update() Valid', function() use ($controller, $user, $existing) {
        $req = Illuminate\Http\Request::create('/account/procurement/contracts/' . $existing->id, 'PUT', [
            'title'          => $existing->title,
            'start_date'     => '01-12-2026',
            'end_date'       => '31-12-2026',
            'renewal_date'   => '',
            'contract_value' => 6000,
            'status'         => 'active',
        ]);
        $req->setUserResolver(fn() => $user);
        return $controller->update($req, $existing->id);
    });

    runTest('4. update() Invalid (abc)', function() use ($controller, $user, $existing) {
        $req = Illuminate\Http\Request::create('/account/procurement/contracts/' . $existing->id, 'PUT', [
            'title'          => $existing->title,
            'start_date'     => '01-12-2026',
            'end_date'       => 'abc',
            'contract_value' => 6000,
            'status'         => 'active',
        ]);
        $req->setUserResolver(fn() => $user);
        return $controller->update($req, $existing->id);
    });

    runTest('5. renew() Valid', function() use ($controller, $user, $existing) {
        $req = Illuminate\Http\Request::create('/account/procurement/contracts/' . $existing->id . '/renew', 'POST', [
            'new_end_date' => '31-12-2028',
        ]);
        $req->setUserResolver(fn() => $user);
        return $controller->renew($req, $existing->id);
    });

    runTest('6. renew() Invalid (abc)', function() use ($controller, $user, $existing) {
        $req = Illuminate\Http\Request::create('/account/procurement/contracts/' . $existing->id . '/renew', 'POST', [
            'new_end_date' => 'abc',
        ]);
        $req->setUserResolver(fn() => $user);
        return $controller->renew($req, $existing->id);
    });
} else {
    echo "No existing contract found for update/renew tests.\n";
}
