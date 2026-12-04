<?php
require 'C:/wamp64/www/pms_badar/vendor/autoload.php';
$app = require 'C:/wamp64/www/pms_badar/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

$user = \App\Models\User::first();
auth()->login($user);

$controller = app(\Modules\Procurement\Http\Controllers\GoodsReceivedNoteController::class);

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

$po = \Modules\Procurement\Entities\ProcurementPurchaseOrder::with('items')
    ->where('company_id', company()->id)
    ->first();
$wh = \Modules\Inventory\Entities\InventoryWarehouse::first();
$poId = $po ? $po->id : 1;
$whId = $wh ? $wh->id : 1;
$poItemId = ($po && $po->items->first()) ? $po->items->first()->id : 1;

runTest('1. store() Invalid receiving_date (abc)', function() use ($controller, $user, $poId, $whId, $poItemId) {
    $req = Illuminate\Http\Request::create('/account/procurement/grn', 'POST', [
        'po_id'          => $poId,
        'receiving_date' => 'abc',
        'warehouse_id'   => $whId,
        'items'          => [['po_item_id' => $poItemId, 'quantity_received' => 1]],
    ]);
    $req->setUserResolver(fn() => $user);
    return $controller->store($req);
});

runTest('2. store() Invalid delivery_challan_date (abc)', function() use ($controller, $user, $poId, $whId, $poItemId) {
    $req = Illuminate\Http\Request::create('/account/procurement/grn', 'POST', [
        'po_id'                 => $poId,
        'receiving_date'        => '04-12-2026',
        'delivery_challan_date' => 'abc',
        'warehouse_id'          => $whId,
        'items'                 => [['po_item_id' => $poItemId, 'quantity_received' => 1]],
    ]);
    $req->setUserResolver(fn() => $user);
    return $controller->store($req);
});

if ($po && $po->items->first()) {
    runTest('3. store() Valid (empty delivery_challan_date)', function() use ($controller, $user, $po, $whId) {
        $po->update(['status' => 'approved']);
        $item = $po->items->first();
        $item->update(['quantity_ordered' => 10, 'quantity_received' => 0]);
        $req = Illuminate\Http\Request::create('/account/procurement/grn', 'POST', [
            'po_id'                 => $po->id,
            'receiving_date'        => '04-12-2026',
            'delivery_challan_date' => '',
            'warehouse_id'          => $whId,
            'items'                 => [['po_item_id' => $item->id, 'quantity_received' => 1]],
        ]);
        $req->setUserResolver(fn() => $user);
        return $controller->store($req);
    });
}

$grn = \Modules\Procurement\Entities\ProcurementGrn::with('items')
    ->where('company_id', company()->id)
    ->first();

if ($grn) {
    runTest('4. storeInspection() Invalid inspection_date (abc)', function() use ($controller, $user, $grn) {
        $grn->update(['status' => 'pending_inspection']);
        $gItem = $grn->items->first();
        $req = Illuminate\Http\Request::create('/account/procurement/grn/' . $grn->id . '/inspection', 'POST', [
            'inspection_date' => 'abc',
            'items'           => [['grn_item_id' => $gItem ? $gItem->id : 1, 'passed_quantity' => 1, 'rejected_quantity' => 0]],
        ]);
        $req->setUserResolver(fn() => $user);
        return $controller->storeInspection($req, $grn->id);
    });
}
