<?php
require 'C:/wamp64/www/pms_badar/vendor/autoload.php';
$app = require 'C:/wamp64/www/pms_badar/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

$user = \App\Models\User::whereHas('roles', fn($q) => $q->where('name', 'admin'))->first() ?: \App\Models\User::first();
auth()->login($user);

$controller = app(\Modules\Procurement\Http\Controllers\RfqController::class);
$vendor = \Modules\Procurement\Entities\ProcurementVendor::where('company_id', company()->id)->where('is_blacklisted', false)->first()
    ?: \Modules\Procurement\Entities\ProcurementVendor::where('company_id', company()->id)->first();
$vendorId = $vendor ? $vendor->id : 1;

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

runTest('1. store() Valid', function() use ($controller, $user, $vendorId) {
    $req = Illuminate\Http\Request::create('/account/procurement/rfq', 'POST', [
        'title'               => 'Test RFQ',
        'issue_date'          => '04-12-2026',
        'submission_deadline' => '11-12-2026',
        'items'               => [['item_name' => 'Item 1', 'quantity' => 5]],
        'vendor_ids'          => [$vendorId],
        'action'              => 'draft',
    ]);
    $req->setUserResolver(fn() => $user);
    return $controller->store($req);
});

runTest('2. store() Invalid issue_date (abc)', function() use ($controller, $user, $vendorId) {
    $req = Illuminate\Http\Request::create('/account/procurement/rfq', 'POST', [
        'title'               => 'Test RFQ',
        'issue_date'          => 'abc',
        'submission_deadline' => '11-12-2026',
        'items'               => [['item_name' => 'Item 1', 'quantity' => 5]],
        'vendor_ids'          => [$vendorId],
    ]);
    $req->setUserResolver(fn() => $user);
    return $controller->store($req);
});

$rfq = \Modules\Procurement\Entities\ProcurementRfq::where('company_id', company()->id)->first();
if ($rfq) {
    runTest('3. update() Valid', function() use ($controller, $user, $rfq, $vendorId) {
        $req = Illuminate\Http\Request::create('/account/procurement/rfq/' . $rfq->id, 'PUT', [
            'title'               => 'Updated RFQ',
            'issue_date'          => '04-12-2026',
            'submission_deadline' => '12-12-2026',
            'items'               => [['item_name' => 'Item 1', 'quantity' => 5]],
            'vendor_ids'          => [$vendorId],
        ]);
        $req->setUserResolver(fn() => $user);
        return $controller->update($req, $rfq->id);
    });

    runTest('4. update() Invalid submission_deadline (abc)', function() use ($controller, $user, $rfq, $vendorId) {
        $req = Illuminate\Http\Request::create('/account/procurement/rfq/' . $rfq->id, 'PUT', [
            'title'               => 'Updated RFQ',
            'issue_date'          => '04-12-2026',
            'submission_deadline' => 'abc',
            'items'               => [['item_name' => 'Item 1', 'quantity' => 5]],
            'vendor_ids'          => [$vendorId],
        ]);
        $req->setUserResolver(fn() => $user);
        return $controller->update($req, $rfq->id);
    });
}
