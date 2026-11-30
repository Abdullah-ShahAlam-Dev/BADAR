<?php

require_once 'c:/laragon/www/New folder/pms_badar/vendor/autoload.php';
$app = require_once 'c:/laragon/www/New folder/pms_badar/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Models\User;
use Illuminate\Http\Request;
use Modules\Procurement\Entities\ProcurementComparativeStatement;
use Modules\Procurement\Entities\ProcurementPurchaseOrder;
use Modules\Procurement\Http\Controllers\PurchaseOrderController;
use Illuminate\Support\Facades\DB;

$user = User::first();
auth()->login($user);

$cs = ProcurementComparativeStatement::find(6);
if (!$cs) {
    echo "CS #6 not found" . PHP_EOL;
    exit;
}

echo "CS #6 Status: " . $cs->status . PHP_EOL;
echo "CS #6 Selected Vendor: " . $cs->selected_vendor_id . PHP_EOL;

$controller = new PurchaseOrderController();

// Check if any active PO already exists for CS #6
$existingActivePo = ProcurementPurchaseOrder::where('cs_id', 6)->where('status', '!=', 'cancelled')->first();
if ($existingActivePo) {
    echo "Active PO already exists for CS #6: " . $existingActivePo->po_number . " (ID: " . $existingActivePo->id . ")" . PHP_EOL;
}

// Simulate Request
$requestData = [
    'cs_id' => 6,
    'vendor_id' => $cs->selected_vendor_id ?: $cs->recommended_vendor_id,
    'po_date' => now()->format(company()->date_format),
    'expected_delivery_date' => now()->addDays(7)->format(company()->date_format),
    'action' => 'draft',
    'items' => [
        [
            'item_name' => 'Test Item',
            'quantity_ordered' => 2,
            'unit_price' => 100,
        ]
    ]
];

$request = Request::create('/account/procurement/po', 'POST', $requestData);

DB::beginTransaction();
try {
    $response = $controller->store($request);
    echo "Store response: " . json_encode($response) . PHP_EOL;
    DB::rollBack();
    echo "SUCCESS: PO store simulated cleanly without 500 error!" . PHP_EOL;
} catch (\Throwable $e) {
    DB::rollBack();
    echo "ERROR: " . $e->getMessage() . PHP_EOL;
    echo $e->getTraceAsString() . PHP_EOL;
}
