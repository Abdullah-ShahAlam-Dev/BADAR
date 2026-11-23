<?php
require 'c:/laragon/www/New folder/pms_badar/vendor/autoload.php';
$app = require_once 'c:/laragon/www/New folder/pms_badar/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use Illuminate\Support\Facades\DB;
use App\Models\User;
use App\Models\Product;
use Modules\Inventory\Entities\InventoryWarehouse;
use Modules\Inventory\Entities\InventoryProductWarehouse;
use Modules\Inventory\Entities\InventoryStockOut;
use Modules\Inventory\Entities\InventoryStockOutItem;
use Modules\Inventory\Entities\InventoryProductSerial;
use Modules\Inventory\Entities\InventoryReturn;
use Modules\Inventory\Entities\InventoryReturnItem;
use Modules\Inventory\Entities\InventoryTransaction;
use Modules\GatePass\Entities\GatePassRequest;
use Modules\GatePass\Entities\GatePassItem;
use Modules\GatePass\Entities\GatePassItemReturn;
use Modules\GatePass\Entities\GatePassApprovalLog;
use Modules\Inventory\Services\StockReturnService;
use Modules\Inventory\Exceptions\StockReturnException;

echo "==========================================================\n";
echo "PHASE 4: END-TO-END VERIFICATION SUITE\n";
echo "==========================================================\n\n";

$passed = 0;
$failed = 0;

function assertCondition($cond, $desc, &$passed, &$failed) {
    if ($cond) {
        echo "  [PASS] {$desc}\n";
        $passed++;
    } else {
        echo "  [FAIL] {$desc}\n";
        $failed++;
    }
}

DB::beginTransaction();
try {
    $user = User::first();
    $companyId = $user->company_id ?? 1;

    // 1. Create fresh test warehouse & product
    $unique = uniqid();
    $warehouse = InventoryWarehouse::create([
        'company_id' => $companyId,
        'name' => "E2E Warehouse {$unique}",
        'status' => 'active',
    ]);

    $product = Product::create([
        'company_id' => $companyId,
        'name' => "E2E Product {$unique}",
        'warehouse_id' => $warehouse->id,
        'has_serial_tracking' => 1,
    ]);

    $initialStock = InventoryProductWarehouse::create([
        'company_id' => $companyId,
        'product_id' => $product->id,
        'warehouse_id' => $warehouse->id,
        'current_stock' => 10.0,
        'available_stock' => 10.0,
    ]);

    // Create 5 serials
    $serials = [];
    for ($i = 1; $i <= 5; $i++) {
        $serials[] = InventoryProductSerial::create([
            'company_id' => $companyId,
            'product_id' => $product->id,
            'warehouse_id' => $warehouse->id,
            'serial_number' => "SN-{$unique}-{$i}",
            'status' => 'available',
        ]);
    }

    // 2. Issue (Stock Out) 5 items
    $stockOut = InventoryStockOut::create([
        'company_id' => $companyId,
        'employee_id' => $user->id,
        'issue_number' => "ISS-E2E-{$unique}",
        'date' => now()->toDateString(),
        'status' => 'issued',
    ]);

    $soItem = InventoryStockOutItem::create([
        'stock_out_id' => $stockOut->id,
        'product_id' => $product->id,
        'warehouse_id' => $warehouse->id,
        'quantity' => 5.0,
        'returned_quantity' => 0.0,
        'missing_qty' => 0.0,
        'damage_qty' => 0.0,
        'status' => 'issued',
        'returnable' => 1,
        'expected_return_date' => now()->addDays(7)->toDateString(),
    ]);

    // Mark serials as issued
    foreach ($serials as $s) {
        $s->status = 'issued';
        $s->stock_out_item_id = $soItem->id;
        $s->save();
    }
    $initialStock->current_stock = 5.0; // 10 - 5 = 5
    $initialStock->save();

    // 3. Create linked Gate Pass
    $gatePass = GatePassRequest::create([
        'company_id' => $companyId,
        'stock_out_id' => $stockOut->id,
        'user_id' => $user->id,
        'request_number' => "GP-E2E-{$unique}",
        'request_date' => now()->toDateString(),
        'type' => 'out',
        'return_type' => 'returnable',
        'status' => 'open',
    ]);

    $gpItem = GatePassItem::create([
        'gate_pass_request_id' => $gatePass->id,
        'product_id' => $product->id,
        'quantity' => 5.0,
        'returned_quantity' => 0.0,
        'settled_quantity' => 0.0,
        'unit_price' => 100,
    ]);

    echo "--- [CASE 1: Partial Return via Store Channel ('inventory_return')] ---\n";
    $ret1 = StockReturnService::processReturn($stockOut->id, [
        [
            'stock_out_item_id' => $soItem->id,
            'return_qty' => 2.0,
            'damage_qty' => 0.0,
            'missing_qty' => 0.0,
            'good_serials' => [$serials[0]->id, $serials[1]->id],
        ]
    ], [
        'channel' => 'inventory_return',
        'user_id' => $user->id,
        'company_id' => $companyId,
    ]);

    assertCondition($ret1 instanceof InventoryReturn, "Return 1 instance created", $passed, $failed);
    assertCondition(str_starts_with($ret1->return_number, 'RET-'), "Return 1 number starts with RET- ({$ret1->return_number})", $passed, $failed);
    assertCondition($ret1->source_channel === 'inventory_return', "source_channel is 'inventory_return'", $passed, $failed);

    $soItem->refresh();
    assertCondition((float)$soItem->returned_quantity === 2.0, "ISS returned_quantity updated to 2.0", $passed, $failed);
    assertCondition($soItem->status === 'partial_returned', "ISS item status is 'partial_returned'", $passed, $failed);

    $stockAfter1 = InventoryProductWarehouse::where('product_id', $product->id)->where('warehouse_id', $warehouse->id)->value('current_stock');
    assertCondition((float)$stockAfter1 === 7.0, "Live stock incremented by 2 (5 + 2 = 7)", $passed, $failed);

    $serials[0]->refresh();
    $serials[1]->refresh();
    assertCondition($serials[0]->status === 'available' && $serials[1]->status === 'available', "Returned serials switched to 'available'", $passed, $failed);
    assertCondition($serials[0]->stock_out_item_id === null, "Returned serial detached from ISS item", $passed, $failed);

    $gpItem->refresh();
    assertCondition((float)$gpItem->returned_quantity === 2.0, "Linked Gate Pass item auto-settled by 2.0", $passed, $failed);

    echo "\n--- [CASE 2: Damaged & Missing Return via Stock In Channel ('stock_in')] ---\n";
    // 1 Damaged, 1 Missing
    $ret2 = StockReturnService::processReturn($stockOut->id, [
        [
            'stock_out_item_id' => $soItem->id,
            'return_qty' => 0.0,
            'damage_qty' => 1.0,
            'missing_qty' => 1.0,
            'damaged_serials' => [$serials[2]->id],
            'missing_serials' => [$serials[3]->id],
        ]
    ], [
        'channel' => 'stock_in',
        'user_id' => $user->id,
        'company_id' => $companyId,
    ]);

    assertCondition($ret2->source_channel === 'stock_in', "Return 2 source_channel is 'stock_in'", $passed, $failed);
    $soItem->refresh();
    assertCondition((float)$soItem->damage_qty === 1.0, "ISS damage_qty incremented to 1.0", $passed, $failed);
    assertCondition((float)$soItem->missing_qty === 1.0, "ISS missing_qty incremented to 1.0", $passed, $failed);

    // CRITICAL: Damaged & Missing MUST NOT increment stock!
    $stockAfter2 = InventoryProductWarehouse::where('product_id', $product->id)->where('warehouse_id', $warehouse->id)->value('current_stock');
    assertCondition((float)$stockAfter2 === 7.0, "Live stock did NOT increment for damaged/missing (still 7.0)", $passed, $failed);

    $serials[2]->refresh();
    $serials[3]->refresh();
    assertCondition($serials[2]->status === 'damaged', "Serial 3 status switched to 'damaged'", $passed, $failed);
    assertCondition($serials[3]->status === 'missing', "Serial 4 status switched to 'missing'", $passed, $failed);

    // Ledger check: No in_qty ledger created for damaged/missing
    $ledgerEntries = InventoryTransaction::where('source_type', 'inventory_return')->where('source_id', $ret2->id)->count();
    assertCondition($ledgerEntries === 0, "No inventory ledger entry created for 0 good qty return", $passed, $failed);

    echo "\n--- [CASE 3: Final 1 Item Return via Gate Pass Channel ('gate_pass')] ---\n";
    $gpReturnDoc = \Modules\GatePass\Entities\GatePassReturn::create([
        'gate_pass_request_id' => $gatePass->id,
        'return_number' => "GP-RET-" . date('Y') . "-9999",
        'return_date' => now()->toDateString(),
        'received_by' => $user->id,
    ]);

    $ret3 = StockReturnService::processReturn($stockOut->id, [
        [
            'stock_out_item_id' => $soItem->id,
            'return_qty' => 1.0,
            'damage_qty' => 0.0,
            'missing_qty' => 0.0,
            'good_serials' => [$serials[4]->id],
        ]
    ], [
        'channel' => 'gate_pass',
        'gate_pass_id' => $gatePass->id,
        'gate_pass_return_id' => $gpReturnDoc->id,
        'gate_pass_return_number' => $gpReturnDoc->return_number,
        'user_id' => $user->id,
        'company_id' => $companyId,
    ]);

    assertCondition($ret3->return_number === $gpReturnDoc->return_number, "Return 3 uses GP-RET number strictly ({$ret3->return_number})", $passed, $failed);
    assertCondition($ret3->source_channel === 'gate_pass', "Return 3 source_channel is 'gate_pass'", $passed, $failed);

    $soItem->refresh();
    $stockOut->refresh();
    assertCondition((float)$soItem->returned_quantity === 3.0, "ISS returned_quantity updated to 3.0", $passed, $failed);
    assertCondition($soItem->status === 'returned', "ISS item status is 'returned' (3 ret + 1 dmg + 1 mis = 5 total)", $passed, $failed);
    assertCondition($stockOut->status === 'issued', "Stock Out voucher status remains 'issued' (Option 1 ERP Standard, never blank)", $passed, $failed);

    $gatePass->refresh();
    assertCondition($gatePass->status === 'completed', "Gate Pass status auto-closed to 'completed'", $passed, $failed);

    $stockAfter3 = InventoryProductWarehouse::where('product_id', $product->id)->where('warehouse_id', $warehouse->id)->value('current_stock');
    assertCondition((float)$stockAfter3 === 8.0, "Live stock incremented by 1 (7 + 1 = 8)", $passed, $failed);

    echo "\n--- [CASE 4: Over-Return Hard Block Guard] ---\n";
    $overReturnBlocked = false;
    try {
        StockReturnService::processReturn($stockOut->id, [
            [
                'stock_out_item_id' => $soItem->id,
                'return_qty' => 1.0,
            ]
        ], ['channel' => 'inventory_return', 'user_id' => $user->id]);
    } catch (StockReturnException $e) {
        $overReturnBlocked = true;
    }
    assertCondition($overReturnBlocked, "Over-return attempt on fully returned ISS was strictly blocked", $passed, $failed);

    echo "\n--- [CASE 5: Non-Returnable Line Hard Block Guard] ---\n";
    $nonRetSoItem = InventoryStockOutItem::create([
        'stock_out_id' => $stockOut->id,
        'product_id' => $product->id,
        'warehouse_id' => $warehouse->id,
        'quantity' => 1.0,
        'returned_quantity' => 0.0,
        'returnable' => 0,
        'status' => 'issued',
    ]);

    $nonRetBlocked = false;
    try {
        StockReturnService::processReturn($stockOut->id, [
            [
                'stock_out_item_id' => $nonRetSoItem->id,
                'return_qty' => 1.0,
            ]
        ], ['channel' => 'inventory_return', 'user_id' => $user->id]);
    } catch (StockReturnException $e) {
        $nonRetBlocked = true;
    }
    assertCondition($nonRetBlocked, "Non-returnable item return attempt was strictly blocked", $passed, $failed);

} catch (\Exception $e) {
    echo "UNEXPECTED ERROR: " . $e->getMessage() . "\n";
    echo $e->getTraceAsString() . "\n";
    $failed++;
} finally {
    DB::rollBack();
    echo "\n==========================================================\n";
    echo "ALL TEST DATA ROLLED BACK. DATABASE 100% UNTOUCHED & CLEAN.\n";
    echo "TOTAL: Passed: {$passed} | Failed: {$failed}\n";
    echo "==========================================================\n";
}
