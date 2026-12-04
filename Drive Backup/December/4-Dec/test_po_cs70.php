<?php
require 'C:/wamp64/www/pms_badar/vendor/autoload.php';
$app = require 'C:/wamp64/www/pms_badar/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

$user = \App\Models\User::first();
auth()->login($user);

$controller = app(\Modules\Procurement\Http\Controllers\PurchaseOrderController::class);
$c = company();
$poDate = now($c->timezone)->format($c->date_format);
$expDate = now($c->timezone)->addDays(7)->format($c->date_format);

echo "Prefill values: po_date=$poDate, expected_delivery_date=$expDate (company date_format={$c->date_format})\n";

$cs = \Modules\Procurement\Entities\ProcurementComparativeStatement::find(70)
    ?: \Modules\Procurement\Entities\ProcurementComparativeStatement::where('company_id', $c->id)->first();
$vendorId = ($cs && ($cs->selected_vendor_id || $cs->recommended_vendor_id))
    ? ($cs->selected_vendor_id ?: $cs->recommended_vendor_id)
    : ((\Modules\Procurement\Entities\ProcurementVendor::where('company_id', $c->id)->first())->id ?? 1);

function runPo($label, callable $fn) {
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

runPo('1. store() draft with exact prefill', function() use ($controller, $user, $cs, $vendorId, $poDate, $expDate) {
    if ($cs) {
        $cs->update(['status' => 'approved']);
        \Modules\Procurement\Entities\ProcurementPurchaseOrder::where('cs_id', $cs->id)->update(['status' => 'cancelled']);
    }
    $req = Illuminate\Http\Request::create('/account/procurement/po', 'POST', [
        'cs_id' => $cs ? $cs->id : 70,
        'vendor_id' => $vendorId,
        'po_date' => $poDate,
        'expected_delivery_date' => $expDate,
        'action' => 'draft',
        'items' => [['item_name' => 'Item 1', 'quantity_ordered' => 2, 'unit_price' => 100]],
    ]);
    $req->setUserResolver(fn() => $user);
    return $controller->store($req);
});

runPo('2. store() submit with exact prefill', function() use ($controller, $user, $cs, $vendorId, $poDate, $expDate) {
    if ($cs) {
        $cs->update(['status' => 'approved']);
        \Modules\Procurement\Entities\ProcurementPurchaseOrder::where('cs_id', $cs->id)->update(['status' => 'cancelled']);
    }
    $req = Illuminate\Http\Request::create('/account/procurement/po', 'POST', [
        'cs_id' => $cs ? $cs->id : 70,
        'vendor_id' => $vendorId,
        'po_date' => $poDate,
        'expected_delivery_date' => $expDate,
        'action' => 'submit',
        'items' => [['item_name' => 'Item 1', 'quantity_ordered' => 2, 'unit_price' => 100]],
    ]);
    $req->setUserResolver(fn() => $user);
    return $controller->store($req);
});

$po = \Modules\Procurement\Entities\ProcurementPurchaseOrder::where('company_id', $c->id)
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
    $editPoDate = $po->po_date ? $po->po_date->format($c->date_format) : $poDate;
    $editExpDate = $po->expected_delivery_date ? $po->expected_delivery_date->format($c->date_format) : $expDate;
    runPo('3. update() with exact edit prefill', function() use ($controller, $user, $po, $poVendorId, $editPoDate, $editExpDate) {
        $req = Illuminate\Http\Request::create('/account/procurement/po/' . $po->id, 'PUT', [
            'vendor_id' => $poVendorId,
            'po_date' => $editPoDate,
            'expected_delivery_date' => $editExpDate,
            'items' => [['item_name' => 'Item 1', 'quantity_ordered' => 2, 'unit_price' => 100]],
        ]);
        $req->setUserResolver(fn() => $user);
        return $controller->update($req, $po->id);
    });
}
