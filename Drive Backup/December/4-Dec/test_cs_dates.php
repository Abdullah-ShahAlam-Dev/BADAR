<?php
require 'C:/wamp64/www/pms_badar/vendor/autoload.php';
$app = require 'C:/wamp64/www/pms_badar/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

$user = \App\Models\User::whereHas('roles', fn($q) => $q->where('name', 'admin'))->first() ?: \App\Models\User::first();
auth()->login($user);

$controller = app(\Modules\Procurement\Http\Controllers\ComparativeStatementController::class);
$rfq = \Modules\Procurement\Entities\ProcurementRfq::with('quotations')->where('company_id', company()->id)->whereHas('quotations')->first()
    ?: \Modules\Procurement\Entities\ProcurementRfq::where('company_id', company()->id)->first();
$rfqId = $rfq ? $rfq->id : 1;
$vendorId = ($rfq && $rfq->quotations->first()) ? $rfq->quotations->first()->vendor_id : ((\Modules\Procurement\Entities\ProcurementVendor::where('company_id', company()->id)->first())->id ?? 1);
$validDate = now(company() ? company()->timezone : 'UTC')->format(company() ? company()->date_format : 'Y-m-d');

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

runTest('1. store() Invalid evaluation_date (abc)', function() use ($controller, $user, $rfqId, $vendorId) {
    $req = Illuminate\Http\Request::create('/account/procurement/cs', 'POST', [
        'rfq_id'                => $rfqId,
        'evaluation_date'       => 'abc',
        'recommended_vendor_id' => $vendorId,
        'recommendation_notes'  => 'Test notes',
    ]);
    $req->setUserResolver(fn() => $user);
    return $controller->store($req);
});

runTest('2. store() Empty evaluation_date', function() use ($controller, $user, $rfqId, $vendorId) {
    $req = Illuminate\Http\Request::create('/account/procurement/cs', 'POST', [
        'rfq_id'                => $rfqId,
        'evaluation_date'       => '',
        'recommended_vendor_id' => $vendorId,
        'recommendation_notes'  => 'Test notes',
    ]);
    $req->setUserResolver(fn() => $user);
    return $controller->store($req);
});

if ($rfq && $rfq->quotations->count() > 0) {
    runTest('3. store() Valid evaluation_date', function() use ($controller, $user, $rfq, $vendorId, $validDate) {
        \Modules\Procurement\Entities\ProcurementComparativeStatement::where('rfq_id', $rfq->id)->delete();
        $req = Illuminate\Http\Request::create('/account/procurement/cs', 'POST', [
            'rfq_id'                => $rfq->id,
            'evaluation_date'       => $validDate,
            'recommended_vendor_id' => $vendorId,
            'recommendation_notes'  => 'Lowest quote recommended',
            'action'                => 'draft',
        ]);
        $req->setUserResolver(fn() => $user);
        return $controller->store($req);
    });
}
