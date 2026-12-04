<?php
require 'C:/wamp64/www/pms_badar/vendor/autoload.php';
$app = require 'C:/wamp64/www/pms_badar/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

$user = \App\Models\User::whereHas('roles', fn($q) => $q->where('name', 'admin'))->first() ?: \App\Models\User::first();
auth()->login($user);

$controller = app(\Modules\Procurement\Http\Controllers\PurchaseRequisitionController::class);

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

$dr = \Modules\Procurement\Entities\DemandRequest::with('items')->where('company_id', company()->id)->first();
$drId = $dr ? $dr->id : 1;
$drItemId = ($dr && $dr->items->first()) ? $dr->items->first()->id : 1;

runTest('1. store() Invalid request_date (abc)', function() use ($controller, $user, $drId, $drItemId) {
    $req = Illuminate\Http\Request::create('/account/procurement/pr', 'POST', [
        'dr_id'        => $drId,
        'request_date' => 'abc',
        'priority'     => 'medium',
        'items'        => [['dr_item_id' => $drItemId, 'quantity' => 1]],
    ]);
    $req->setUserResolver(fn() => $user);
    return $controller->store($req);
});

runTest('2. store() Invalid required_date (abc)', function() use ($controller, $user, $drId, $drItemId) {
    $req = Illuminate\Http\Request::create('/account/procurement/pr', 'POST', [
        'dr_id'         => $drId,
        'request_date'  => '04-12-2026',
        'required_date' => 'abc',
        'priority'      => 'medium',
        'items'         => [['dr_item_id' => $drItemId, 'quantity' => 1]],
    ]);
    $req->setUserResolver(fn() => $user);
    return $controller->store($req);
});

if ($dr && $dr->items->first()) {
    runTest('3. store() Valid (empty required_date)', function() use ($controller, $user, $dr) {
        $dr->update(['status' => 'approved']);
        \Modules\Procurement\Entities\ProcurementPurchaseRequisition::where('dr_id', $dr->id)->update(['status' => 'cancelled']);
        $item = $dr->items->first();
        $req = Illuminate\Http\Request::create('/account/procurement/pr', 'POST', [
            'dr_id'         => $dr->id,
            'request_date'  => '04-12-2026',
            'required_date' => '',
            'priority'      => 'medium',
            'items'         => [['dr_item_id' => $item->id, 'quantity' => 1, 'estimated_unit_price' => 100]],
        ]);
        $req->setUserResolver(fn() => $user);
        return $controller->store($req);
    });
}

$pr = \Modules\Procurement\Entities\ProcurementPurchaseRequisition::where('company_id', company()->id)->first();
$dept = \App\Models\Team::where('company_id', company()->id)->first();
if ($pr && $dept) {
    runTest('4. update() Valid (empty required_date)', function() use ($controller, $user, $pr, $dept) {
        $pr->update(['status' => 'draft']);
        $req = Illuminate\Http\Request::create('/account/procurement/pr/' . $pr->id, 'PUT', [
            'department_id' => $dept->id,
            'request_date'  => '04-12-2026',
            'required_date' => '',
            'priority'      => 'medium',
            'items'         => [['item_name' => 'Item 1', 'quantity' => 1, 'estimated_unit_price' => 100]],
        ]);
        $req->setUserResolver(fn() => $user);
        return $controller->update($req, $pr->id);
    });

    runTest('5. update() Invalid request_date (abc)', function() use ($controller, $user, $pr, $dept) {
        $pr->update(['status' => 'draft']);
        $req = Illuminate\Http\Request::create('/account/procurement/pr/' . $pr->id, 'PUT', [
            'department_id' => $dept->id,
            'request_date'  => 'abc',
            'priority'      => 'medium',
            'items'         => [['item_name' => 'Item 1', 'quantity' => 1]],
        ]);
        $req->setUserResolver(fn() => $user);
        return $controller->update($req, $pr->id);
    });
}
