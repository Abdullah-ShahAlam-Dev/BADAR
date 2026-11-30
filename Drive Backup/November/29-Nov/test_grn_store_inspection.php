<?php

require_once 'c:/laragon/www/New folder/pms_badar/vendor/autoload.php';
$app = require_once 'c:/laragon/www/New folder/pms_badar/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Models\User;
use Illuminate\Http\Request;
use Modules\Procurement\Entities\ProcurementGrn;
use Modules\Procurement\Http\Controllers\GoodsReceivedNoteController;
use Illuminate\Support\Facades\DB;

$user = User::first();
auth()->login($user);

$grnId = 5;
$grn = ProcurementGrn::with(['items', 'po'])->find($grnId);

if (!$grn) {
    echo "GRN #{$grnId} not found." . PHP_EOL;
    exit(1);
}

echo "Found GRN #{$grnId}: status={$grn->status}, items_count=" . $grn->items->count() . PHP_EOL;

$firstItem = $grn->items->first();
if (!$firstItem) {
    echo "No items on GRN #{$grnId}" . PHP_EOL;
    exit(1);
}

echo "First Item ID: {$firstItem->id}, Name: {$firstItem->item_name}, Received: {$firstItem->quantity_received}" . PHP_EOL;

$companyFormat = company() ? company()->date_format : 'd-m-Y';
$inputDate = now()->format($companyFormat);

$requestData = [
    'inspection_date' => $inputDate,
    'remarks' => 'Automated test inspection',
    'items' => [
        [
            'grn_item_id' => $firstItem->id,
            'passed_quantity' => (int)$firstItem->quantity_received,
            'rejected_quantity' => 0,
            'defect_reasons' => null,
            'serials' => '',
        ]
    ]
];

$request = Request::create("/account/procurement/grn/{$grnId}/inspect", 'POST', $requestData);

$controller = new GoodsReceivedNoteController();

echo "Calling GoodsReceivedNoteController::storeInspection() with inspection_date='{$inputDate}' (format: {$companyFormat})..." . PHP_EOL;

DB::beginTransaction();
try {
    $response = $controller->storeInspection($request, $grnId);
    
    // Convert JsonResponse to array if needed
    $responseData = is_object($response) && method_exists($response, 'getData') ? (array)$response->getData(true) : (array)$response;
    echo "Response: " . json_encode($responseData) . PHP_EOL;

    // Check inspection created in DB before rollback
    $inspection = DB::table('procurement_quality_inspections')->where('grn_id', $grnId)->latest()->first();
    if ($inspection) {
        echo "Inspection record created: ID={$inspection->id}, Number={$inspection->inspection_number}, Date={$inspection->inspection_date}, Status={$inspection->overall_status}" . PHP_EOL;
    }

    DB::rollBack();
    echo "SUCCESS: storeInspection() executed with ZERO 500 errors! Rolled back cleanly so GRN #{$grnId} is ready for live testing." . PHP_EOL;
} catch (\Throwable $e) {
    DB::rollBack();
    echo "FAIL: " . $e->getMessage() . PHP_EOL;
    echo "File: " . $e->getFile() . ":" . $e->getLine() . PHP_EOL;
    echo $e->getTraceAsString() . PHP_EOL;
    exit(1);
}
