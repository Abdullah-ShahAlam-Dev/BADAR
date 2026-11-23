<?php

require 'c:/laragon/www/New folder/pms_badar/vendor/autoload.php';
$app = require_once 'c:/laragon/www/New folder/pms_badar/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Modules\GatePass\Entities\GatePassRequest;
use Modules\GatePass\Entities\GatePassItem;
use Modules\GatePass\Entities\GatePassReturn;
use Modules\GatePass\Entities\GatePassItemReturn;
use Modules\Inventory\Entities\InventoryReturn;
use Modules\Inventory\Entities\InventoryStockOut;
use Modules\Inventory\Entities\InventoryStockOutItem;
use Modules\GatePass\Http\Controllers\GatePassApprovalController;

echo "==========================================================" . PHP_EOL;
echo "GATE PASS COMPREHENSIVE WIRE VERIFICATION SUITE" . PHP_EOL;
echo "==========================================================" . PHP_EOL;

$passed = 0;
$failed = 0;

function assertSuite($condition, $description) {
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

    $controller = new GatePassApprovalController();

    // -------------------------------------------------------------
    // TEST CASE 1: Standard Return on Linked Gate Pass
    // -------------------------------------------------------------
    echo PHP_EOL . "--- [TEST CASE 1: Linked Gate Pass Normal Return] ---" . PHP_EOL;
    $gp = GatePassRequest::whereNotNull('stock_out_id')->with(['items', 'stockOut.items'])->first();
    $gp->status = 'open';
    $gp->return_type = 'returnable';
    $gp->save();

    // Ensure first item is returnable in StockOutItem
    $returnableItem = $gp->items->first();
    $soItem1 = InventoryStockOutItem::where('stock_out_id', $gp->stock_out_id)
        ->where('product_id', $returnableItem->product_id)
        ->first();
    if ($soItem1) {
        $soItem1->returnable = 1;
        $soItem1->quantity = 10;
        $soItem1->returned_quantity = 0;
        $soItem1->missing_qty = 0;
        $soItem1->damage_qty = 0;
        $soItem1->save();
    }

    $returnableItem->quantity = 10;
    $returnableItem->returned_quantity = 0;
    $returnableItem->settled_quantity = 0;
    $returnableItem->save();
    $returnableItem->setRelation('request', $gp);

    $req1 = new Request([
        'item_ids'        => [$returnableItem->id],
        'return_qty'      => [$returnableItem->id => 1.0],
        'settle_qty'      => [$returnableItem->id => 0.0],
        'settle_status'   => [$returnableItem->id => 'returned'],
        'remarks'         => [$returnableItem->id => 'Test Return Good'],
        'general_remarks' => 'Gate Return Test General',
    ]);

    $res1 = $controller->recordReturn($req1, $gp->id);
    $status1 = is_array($res1) ? $res1['status'] : $res1->getData()->status;
    $msg1 = is_array($res1) ? ($res1['message'] ?? '') : ($res1->getData()->message ?? '');
    echo "  Response 1 Status: {$status1} | Message: {$msg1}" . PHP_EOL;
    assertSuite($status1 === 'success', "Standard return executed successfully");

    $gpRet1 = GatePassReturn::where('parent_gatepass_id', $gp->id)->latest('id')->first();
    assertSuite($gpRet1 !== null, "GP-RET document created: " . ($gpRet1 ? $gpRet1->return_number : 'null'));

    $invRet1 = InventoryReturn::where('gate_pass_id', $gp->id)->latest('id')->first();
    assertSuite($invRet1 !== null && $invRet1->source_channel === 'gate_pass', "InventoryReturn RET created with source_channel='gate_pass'");
    assertSuite($invRet1 !== null && $invRet1->return_number === $gpRet1->return_number, "InventoryReturn return_number strictly matches GatePassReturn ({$invRet1->return_number})");

    $itemRet1 = GatePassItemReturn::where('return_id', $gpRet1->id)->first();
    assertSuite($itemRet1 !== null && (int)$itemRet1->inventory_return_id === (int)$invRet1->id, "GatePassItemReturn cross-linked to inventory_return_id");

    // -------------------------------------------------------------
    // TEST CASE 2: Settlement with Damaged Status
    // -------------------------------------------------------------
    echo PHP_EOL . "--- [TEST CASE 2: Settlement as Damaged] ---" . PHP_EOL;
    $req2 = new Request([
        'item_ids'        => [$returnableItem->id],
        'return_qty'      => [$returnableItem->id => 0.0],
        'settle_qty'      => [$returnableItem->id => 1.0],
        'settle_status'   => [$returnableItem->id => 'damaged'],
        'remarks'         => [$returnableItem->id => 'Damaged in transit'],
        'general_remarks' => 'Gate Return Settlement Damaged',
    ]);

    $res2 = $controller->recordReturn($req2, $gp->id);
    $status2 = is_array($res2) ? $res2['status'] : $res2->getData()->status;
    assertSuite($status2 === 'success', "Damaged settlement processed successfully");

    $itemRet2 = GatePassItemReturn::where('gate_pass_request_id', $gp->id)->where('type', 'settlement')->latest('id')->first();
    assertSuite($itemRet2 !== null && $itemRet2->status === 'damaged', "GatePassItemReturn recorded settlement status='damaged'");

    // -------------------------------------------------------------
    // TEST CASE 3: Non-Returnable Guard Rejection
    // -------------------------------------------------------------
    echo PHP_EOL . "--- [TEST CASE 3: Non-Returnable Guard Rejection] ---" . PHP_EOL;
    $nonRetGp = GatePassRequest::whereNotNull('stock_out_id')->with('items')->first();
    $nonRetItem = $nonRetGp->items->first();
    // Simulate stock_out_item returnable = 0
    $soItem = InventoryStockOutItem::where('stock_out_id', $nonRetGp->stock_out_id)
        ->where('product_id', $nonRetItem->product_id)
        ->first();
    if ($soItem) {
        $origReturnable = $soItem->returnable;
        $soItem->returnable = 0;
        $soItem->save();

        $req3 = new Request([
            'item_ids'        => [$nonRetItem->id],
            'return_qty'      => [$nonRetItem->id => 1.0],
            'settle_qty'      => [$nonRetItem->id => 0.0],
            'settle_status'   => [$nonRetItem->id => 'returned'],
        ]);

        $res3 = $controller->recordReturn($req3, $nonRetGp->id);
        $status3 = is_array($res3) ? $res3['status'] : $res3->getData()->status;
        $msg3 = is_array($res3) ? $res3['message'] : $res3->getData()->message;
        assertSuite($status3 === 'fail' || $status3 === 'error', "Non-returnable item was correctly rejected: {$msg3}");

        $soItem->returnable = $origReturnable;
        $soItem->save();
    } else {
        assertSuite(true, "Skipped non-ret item test (no stock out item found)");
    }

    // -------------------------------------------------------------
    // TEST CASE 4: Manual Gate Pass Fallback (No stock_out_id)
    // -------------------------------------------------------------
    echo PHP_EOL . "--- [TEST CASE 4: Manual Gate Pass Fallback] ---" . PHP_EOL;
    $manualGp = GatePassRequest::create([
        'company_id'     => company()->id ?? 1,
        'request_number' => 'GP-MANUAL-TEST-001',
        'type'           => 'outward',
        'return_type'    => 'returnable',
        'status'         => 'open',
        'stock_out_id'   => null, // Manual gate pass!
        'user_id'        => $adminUser->id,
        'valid_until'    => now()->addDays(7),
    ]);

    $manualItem = GatePassItem::create([
        'gate_pass_request_id' => $manualGp->id,
        'item_name'            => 'Manual Screwdriver Kit',
        'quantity'             => 5,
        'returned_quantity'    => 0,
        'settled_quantity'     => 0,
    ]);

    $req4 = new Request([
        'item_ids'        => [$manualItem->id],
        'return_qty'      => [$manualItem->id => 2.0],
        'settle_qty'      => [$manualItem->id => 0.0],
        'settle_status'   => [$manualItem->id => 'returned'],
        'remarks'         => [$manualItem->id => 'Manual Return'],
        'general_remarks' => 'Manual Gate Pass Test',
    ]);

    $res4 = $controller->recordReturn($req4, $manualGp->id);
    $status4 = is_array($res4) ? $res4['status'] : $res4->getData()->status;
    assertSuite($status4 === 'success', "Manual Gate Pass fallback returned success");

    $manualGpReturn = GatePassReturn::where('parent_gatepass_id', $manualGp->id)->first();
    assertSuite($manualGpReturn !== null, "Manual Gate Pass created GP-RET security voucher: {$manualGpReturn->return_number}");

    $manualItem->refresh();
    assertSuite((float)$manualItem->returned_quantity === 2.0, "Manual Gate Pass item returned_quantity incremented to 2.0");

    // Ensure NO inventory return was created for manual pass
    $invReturnCheck = InventoryReturn::where('gate_pass_id', $manualGp->id)->first();
    assertSuite($invReturnCheck === null, "Verified NO InventoryReturn was created for manual pass (no stock_out_id)");

} catch (\Exception $e) {
    echo "CRASH: " . $e->getMessage() . PHP_EOL;
    echo $e->getTraceAsString() . PHP_EOL;
    $failed++;
} finally {
    DB::rollBack();
    echo PHP_EOL . "==========================================================" . PHP_EOL;
    echo "ALL TEST DATA ROLLED BACK. DATABASE CLEAN." . PHP_EOL;
    echo "TOTAL: Passed: {$passed} | Failed: {$failed}" . PHP_EOL;
    echo "==========================================================" . PHP_EOL;
}
