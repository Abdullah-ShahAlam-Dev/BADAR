<?php
require 'C:/wamp64/www/pms_badar/vendor/autoload.php';
$app = require 'C:/wamp64/www/pms_badar/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

$user = \App\Models\User::first();
auth()->login($user);

$vendor = \Modules\Procurement\Entities\ProcurementVendor::where('company_id', company()->id)->first();
$vendorId = $vendor ? $vendor->id : 1;

function runCase($label, $invoiceDate, $dueDate) {
    global $kernel, $user, $vendorId;
    DB::beginTransaction();
    try {
        $req = Illuminate\Http\Request::create('/account/procurement/invoices', 'POST', [
            'vendor_id'             => $vendorId,
            'vendor_invoice_number' => 'TEST-INV-' . rand(10000, 99999),
            'invoice_date'          => $invoiceDate,
            'due_date'              => $dueDate,
            'items'                 => [
                ['item_name' => 'Test Item', 'invoiced_quantity' => 1, 'unit_price' => 100, 'tax_rate' => 0]
            ],
        ]);
        $req->headers->set('X-Requested-With', 'XMLHttpRequest');
        $req->headers->set('Accept', 'application/json');
        $req->setUserResolver(fn() => $user);

        $controller = app(\Modules\Procurement\Http\Controllers\PurchaseInvoiceController::class);
        $res = $controller->store($req);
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

runCase('1. Valid (29-11-2026)', '29-11-2026', '29-11-2026');
runCase('2. Invalid (abc)', '29-11-2026', 'abc');
runCase('3. Empty due_date', '29-11-2026', '');
