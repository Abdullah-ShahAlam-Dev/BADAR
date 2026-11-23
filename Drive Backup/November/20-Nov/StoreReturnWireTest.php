<?php

require 'c:/laragon/www/New folder/pms_badar/vendor/autoload.php';
$app = require_once 'c:/laragon/www/New folder/pms_badar/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Modules\GatePass\Entities\GatePassRequest;
use Modules\GatePass\Entities\GatePassItem;
use Modules\GatePass\Entities\GatePassItemReturn;
use Modules\GatePass\Entities\GatePassApprovalLog;
use Modules\Inventory\Entities\InventoryReturn;
use Modules\Inventory\Entities\InventoryStockOut;
use Modules\Inventory\Entities\InventoryStockOutItem;
use Modules\Inventory\Http\Controllers\InventoryReturnController;

echo "==========================================================" . PHP_EOL;
echo "STORE DIRECT RETURN (STEP 2B) VERIFICATION SUITE" . PHP_EOL;
echo "==========================================================" . PHP_EOL;

$passed = 0;
$failed = 0;

function assertStoreSuite($condition, $description) {
    global $passed, $failed;
    if ($condition) {
        echo "  [PASS] " . $description . PHP_EOL;
        $passed++;
    } else {
        echo "  [FAIL] " . $description . PHP_EOL;
        $failed++;
    }
}

DB::beginTransaction();

try {
    $adminUser = \App\Models\User::first();
    auth()->login($adminUser);

    $controller = new InventoryReturnController();

    // Find or prepare an open GatePass linked to an ISS
    $gp = GatePassRequest::whereNotNull('stock_out_id')->with(['items', 'stockOut.items'])->first();
    $gp->status = 'open';
    $gp->return_type = 'returnable';
    $gp->save();

    $gpItem = $gp->items->first();
    $gpItem->quantity = 2.0;
    $gpItem->returned_quantity = 0.0;
    $gpItem->settled_quantity = 0.0;
    $gpItem->save();

    // Prepare matching StockOutItem
    $soItem = InventoryStockOutItem::where('stock_out_id', $gp->stock_out_id)
        ->where('product_id', $gpItem->product_id)
        ->first();
    $soItem->returnable = 1;
    $soItem->quantity = 2.0;
    $soItem->returned_quantity = 0.0;
    $soItem->missing_qty = 0.0;
    $soItem->damage_qty = 0.0;
    $soItem->save();

    echo "Testing with ISS #{$gp->stockOut->issue_number} (ID: {$gp->stock_out_id}) and linked GP #{$gp->request_number} (ID: {$gp->id})" . PHP_EOL;

    // 1. Simulate Store Return request
    $req = new Request([
        'stock_out_id' => $gp->stock_out_id,
        'date'         => now()->toDateString(),
        'remarks'      => 'Store direct return test',
        'items'        => [
            [
                'product_id'   => $soItem->product_id,
                'warehouse_id' => $soItem->warehouse_id,
                'return_qty'   => 2.0,
                'missing_qty'  => 0,
                'damage_qty'   => 0,
                'condition'    => 'good',
            ]
        ],
    ]);

    $res = $controller->store($req);
    $status = is_array($res) ? $res['status'] : $res->getData()->status;
    assertStoreSuite($status === 'success', "Store return executed successfully");

    // 2. Verify InventoryReturn created with RET-XXXX code and channel 'inventory_return'
    $invReturn = InventoryReturn::where('stock_out_id', $gp->stock_out_id)->latest('id')->first();
    assertStoreSuite($invReturn !== null, "InventoryReturn record found: {$invReturn->return_number}");
    assertStoreSuite(str_starts_with($invReturn->return_number, 'RET-'), "InventoryReturn uses RET-XXXX format ({$invReturn->return_number})");
    assertStoreSuite($invReturn->source_channel === 'inventory_return', "source_channel is 'inventory_return'");

    // 3. Verify GatePassItem auto-settled without exceeding quantity
    $gpItem->refresh();
    assertStoreSuite((float)$gpItem->returned_quantity === 2.0, "GatePassItem returned_quantity updated to 2.0");

    // 4. Verify GatePassItemReturn written with return_id = null and linked inventory_return_id
    $itemReturn = GatePassItemReturn::where('inventory_return_id', $invReturn->id)->first();
    assertStoreSuite($itemReturn !== null, "GatePassItemReturn created for store return");
    assertStoreSuite($itemReturn->return_id === null, "GatePassItemReturn.return_id is NULL (no GP-RET created for store return)");
    assertStoreSuite((int)$itemReturn->inventory_return_id === (int)$invReturn->id, "GatePassItemReturn linked to store return ID");

    // 5. Verify GatePass auto-closed if all returnable items returned
    $gp->refresh();
    assertStoreSuite($gp->status === 'completed', "GatePass auto-closed to 'completed' status");

    // 6. Verify GatePassApprovalLog recorded with Store Officer name
    $log = GatePassApprovalLog::where('gate_pass_request_id', $gp->id)
        ->where('remarks', 'like', "%Items received at Warehouse Store by {$adminUser->name}%")
        ->first();
    assertStoreSuite($log !== null, "GatePassApprovalLog contains Store Officer name: '{$adminUser->name}'");

} catch (\Exception $e) {
    echo "ERROR: " . $e->getMessage() . PHP_EOL;
    echo $e->getTraceAsString() . PHP_EOL;
    $failed++;
} finally {
    DB::rollBack();
    echo PHP_EOL . "==========================================================" . PHP_EOL;
    echo "ALL TEST DATA ROLLED BACK. DATABASE 100% CLEAN." . PHP_EOL;
    echo "TOTAL: Passed: {$passed} | Failed: {$failed}" . PHP_EOL;
    echo "==========================================================" . PHP_EOL;
}
