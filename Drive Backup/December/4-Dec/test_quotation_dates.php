<?php
require 'C:/wamp64/www/pms_badar/vendor/autoload.php';
$app = require 'C:/wamp64/www/pms_badar/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

$user = \App\Models\User::whereHas('roles', fn($q) => $q->where('name', 'admin'))->first() ?: \App\Models\User::first();
auth()->login($user);

$controller = app(\Modules\Procurement\Http\Controllers\VendorQuotationController::class);
$rfq = \Modules\Procurement\Entities\ProcurementRfq::with(['vendors', 'items'])->where('company_id', company()->id)->first();
$rfqId = $rfq ? $rfq->id : 1;
$vendor = \Modules\Procurement\Entities\ProcurementVendor::where('company_id', company()->id)->where('is_blacklisted', false)->first()
    ?: \Modules\Procurement\Entities\ProcurementVendor::where('company_id', company()->id)->first();
$vendorId = $vendor ? $vendor->id : 1;
$validDate = now(company() ? company()->timezone : 'UTC')->format(company() ? company()->date_format : 'Y-m-d');
echo "Using company format=" . (company() ? company()->date_format : 'null') . ", validDate=$validDate\n";
$rfqItemId = ($rfq && $rfq->items->first()) ? $rfq->items->first()->id : 1;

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

runTest('1. store() Invalid quotation_date (abc)', function() use ($controller, $user, $rfqId, $vendorId, $rfqItemId) {
    $req = Illuminate\Http\Request::create('/account/procurement/quotations', 'POST', [
        'rfq_id'                 => $rfqId,
        'vendor_id'              => $vendorId,
        'quotation_date'         => 'abc',
        'delivery_timeline_days' => 5,
        'items'                  => [['rfq_item_id' => $rfqItemId, 'item_name' => 'Item 1', 'unit_price' => 100, 'quoted_quantity' => 1]],
    ]);
    $req->setUserResolver(fn() => $user);
    return $controller->store($req);
});

runTest('2. store() Invalid valid_until (abc)', function() use ($controller, $user, $rfqId, $vendorId, $rfqItemId, $validDate) {
    $req = Illuminate\Http\Request::create('/account/procurement/quotations', 'POST', [
        'rfq_id'                 => $rfqId,
        'vendor_id'              => $vendorId,
        'quotation_date'         => $validDate,
        'valid_until'            => 'abc',
        'delivery_timeline_days' => 5,
        'items'                  => [['rfq_item_id' => $rfqItemId, 'item_name' => 'Item 1', 'unit_price' => 100, 'quoted_quantity' => 1]],
    ]);
    $req->setUserResolver(fn() => $user);
    return $controller->store($req);
});

if ($rfq) {
    runTest('3. store() Valid (empty valid_until)', function() use ($controller, $user, $rfq, $vendorId, $rfqItemId, $validDate) {
        $rfq->update(['status' => 'published', 'submission_deadline' => now()->addDays(10)->format('Y-m-d')]);
        \Modules\Procurement\Entities\ProcurementVendorQuotation::where('rfq_id', $rfq->id)->where('vendor_id', $vendorId)->delete();
        \Modules\Procurement\Entities\ProcurementRfqVendor::firstOrCreate(['rfq_id' => $rfq->id, 'vendor_id' => $vendorId]);
        $req = Illuminate\Http\Request::create('/account/procurement/quotations', 'POST', [
            'rfq_id'                 => $rfq->id,
            'vendor_id'              => $vendorId,
            'quotation_date'         => $validDate,
            'valid_until'            => '',
            'delivery_timeline_days' => 5,
            'items'                  => [['rfq_item_id' => $rfqItemId, 'item_name' => 'Item 1', 'unit_price' => 100, 'quoted_quantity' => 1]],
        ]);
        $req->setUserResolver(fn() => $user);
        return $controller->store($req);
    });
}
