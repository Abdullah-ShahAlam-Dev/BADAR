<?php
require 'C:/wamp64/www/pms_badar/vendor/autoload.php';
$app = require 'C:/wamp64/www/pms_badar/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

$user = \App\Models\User::first();
auth()->login($user);

$controller = app(\Modules\Procurement\Http\Controllers\PurchaseOrderController::class);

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

$anyCs = \Modules\Procurement\Entities\ProcurementComparativeStatement::where('company_id', company()->id)->first();
$csId = $anyCs ? $anyCs->id : 1;
$vendorId = ($anyCs && ($anyCs->selected_vendor_id || $anyCs->recommended_vendor_id))
    ? ($anyCs->selected_vendor_id ?: $anyCs->recommended_vendor_id)
    : ((\Modules\Procurement\Entities\ProcurementVendor::where('company_id', company()->id)->first())->id ?? 1);

runTest('1. store() Invalid po_date (abc)', function() use ($controller, $user, $csId, $vendorId) {
    $req = Illuminate\Http\Request::create('/account/procurement/po', 'POST', [
        'cs_id'   => $csId,
        'vendor_id' => $vendorId,
        'po_date' => 'abc',
        'items'   => [['item_name' => 'Item', 'quantity_ordered' => 1, 'unit_price' => 100]],
    ]);
    $req->setUserResolver(fn() => $user);
    return $controller->store($req);
});

runTest('2. store() Invalid expected_delivery_date (abc)', function() use ($controller, $user, $csId, $vendorId) {
    $req = Illuminate\Http\Request::create('/account/procurement/po', 'POST', [
        'cs_id'   => $csId,
        'vendor_id' => $vendorId,
        'po_date' => '04-12-2026',
        'expected_delivery_date' => 'abc',
        'items'   => [['item_name' => 'Item', 'quantity_ordered' => 1, 'unit_price' => 100]],
    ]);
    $req->setUserResolver(fn() => $user);
    return $controller->store($req);
});

$po = \Modules\Procurement\Entities\ProcurementPurchaseOrder::where('company_id', company()->id)
    ->whereIn('status', ['draft', 'pending_approval', 'sent_back', 'approved'])
    ->first();

if ($po) {
    $poVendorId = $po->vendor_id;
    if ($po->cs_id) {
        $poCs = \Modules\Procurement\Entities\ProcurementComparativeStatement::find($po->cs_id);
        if ($poCs && ($poCs->selected_vendor_id || $poCs->recommended_vendor_id)) {
            $poVendorId = $poCs->selected_vendor_id ?: $poCs->recommended_vendor_id;
        }
    }

    runTest('3. update() Valid (empty expected_delivery_date)', function() use ($controller, $user, $po, $poVendorId) {
        $req = Illuminate\Http\Request::create('/account/procurement/po/' . $po->id, 'PUT', [
            'vendor_id' => $poVendorId,
            'po_date'   => '04-12-2026',
            'expected_delivery_date' => '',
            'items'     => [['item_name' => 'Item', 'quantity_ordered' => 1, 'unit_price' => 100]],
        ]);
        $req->setUserResolver(fn() => $user);
        return $controller->update($req, $po->id);
    });

    runTest('4. update() Invalid (abc)', function() use ($controller, $user, $po, $poVendorId) {
        $req = Illuminate\Http\Request::create('/account/procurement/po/' . $po->id, 'PUT', [
            'vendor_id' => $poVendorId,
            'po_date'   => 'abc',
            'items'     => [['item_name' => 'Item', 'quantity_ordered' => 1, 'unit_price' => 100]],
        ]);
        $req->setUserResolver(fn() => $user);
        return $controller->update($req, $po->id);
    });
}

runTest('5. store() Valid (action=draft, empty expected_delivery_date)', function() use ($controller, $user, $anyCs, $vendorId) {
    $csId = $anyCs ? $anyCs->id : 1;
    if ($anyCs) {
        $anyCs->update(['status' => 'approved']);
        \Modules\Procurement\Entities\ProcurementPurchaseOrder::where('cs_id', $csId)->update(['status' => 'cancelled']);
    }
    $req = Illuminate\Http\Request::create('/account/procurement/po', 'POST', [
        'cs_id'     => $csId,
        'vendor_id' => $vendorId,
        'po_date'   => '04-12-2026',
        'expected_delivery_date' => '',
        'action'    => 'draft',
        'items'     => [['item_name' => 'Item', 'quantity_ordered' => 1, 'unit_price' => 100]],
    ]);
    $req->setUserResolver(fn() => $user);
    return $controller->store($req);
});

runTest('6. store() Valid (action=draft, filled expected_delivery_date)', function() use ($controller, $user, $anyCs, $vendorId) {
    $csId = $anyCs ? $anyCs->id : 1;
    if ($anyCs) {
        $anyCs->update(['status' => 'approved']);
        \Modules\Procurement\Entities\ProcurementPurchaseOrder::where('cs_id', $csId)->update(['status' => 'cancelled']);
    }
    $req = Illuminate\Http\Request::create('/account/procurement/po', 'POST', [
        'cs_id'     => $csId,
        'vendor_id' => $vendorId,
        'po_date'   => '04-12-2026',
        'expected_delivery_date' => '10-12-2026',
        'action'    => 'draft',
        'items'     => [['item_name' => 'Item', 'quantity_ordered' => 1, 'unit_price' => 100]],
    ]);
    $req->setUserResolver(fn() => $user);
    return $controller->store($req);
});
