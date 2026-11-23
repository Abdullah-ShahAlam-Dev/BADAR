<?php

require 'c:/laragon/www/New folder/pms_badar/vendor/autoload.php';
$app = require_once 'c:/laragon/www/New folder/pms_badar/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Modules\Inventory\Entities\InventoryWarehouse;
use App\Models\Product;
use Modules\Inventory\Entities\InventoryStockOut;
use Modules\Inventory\Entities\InventoryStockOutItem;
use Modules\Inventory\Entities\InventoryReturn;
use Modules\Inventory\Entities\InventoryProductSerial;
use Modules\Inventory\Entities\InventoryProductWarehouse;
use Modules\Inventory\Exceptions\StockReturnException;
use Modules\Inventory\Services\StockReturnService;
use Modules\Inventory\Http\Controllers\InventoryStockInController;

echo "==========================================================" . PHP_EOL;
echo "PHASE 3 VERIFICATION TEST SUITE (All inside DB Transaction)" . PHP_EOL;
echo "==========================================================" . PHP_EOL;

$passed = 0;
$failed = 0;

function assertTest($condition, $description) {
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
    // -------------------------------------------------------------
    // SETUP: Self-sufficient Test ISS & Lines
    // -------------------------------------------------------------
    $adminUser = \App\Models\User::first();
    auth()->login($adminUser);
    $companyId = $adminUser->company_id ?? 1;

    $warehouse = InventoryWarehouse::firstOrCreate(
        ['company_id' => $companyId],
        ['name' => 'StockIn Test WH ' . uniqid(), 'status' => 'active']
    );

    $prod1 = Product::create([
        'company_id' => $companyId,
        'name' => 'StockIn Returnable Keyboard ' . uniqid(),
        'status' => 'active',
    ]);

    $prod2 = Product::create([
        'company_id' => $companyId,
        'name' => 'StockIn NonRet Printer ' . uniqid(),
        'status' => 'active',
    ]);

    InventoryProductWarehouse::create([
        'company_id' => $companyId,
        'product_id' => $prod1->id,
        'warehouse_id' => $warehouse->id,
        'current_stock' => 10.0,
        'available_stock' => 10.0,
    ]);

    $iss = InventoryStockOut::create([
        'company_id' => $companyId,
        'issue_number' => 'ISS-STKIN-' . uniqid(),
        'employee_id' => $adminUser->id,
        'status' => 'issued',
    ]);

    $returnableLine = InventoryStockOutItem::create([
        'stock_out_id' => $iss->id,
        'product_id' => $prod1->id,
        'warehouse_id' => $warehouse->id,
        'quantity' => 10,
        'returned_quantity' => 0,
        'missing_qty' => 0,
        'damage_qty' => 0,
        'returnable' => 1,
        'status' => 'issued',
    ]);

    $nonReturnableLine = InventoryStockOutItem::create([
        'stock_out_id' => $iss->id,
        'product_id' => $prod2->id,
        'warehouse_id' => $warehouse->id,
        'quantity' => 5,
        'returned_quantity' => 0,
        'missing_qty' => 0,
        'damage_qty' => 0,
        'returnable' => 0,
        'status' => 'issued',
    ]);

    $iss->load('items');

    // Initial stock in warehouse
    $initialWhStock = InventoryProductWarehouse::where('product_id', $returnableLine->product_id)
        ->where('warehouse_id', $returnableLine->warehouse_id)
        ->value('current_stock') ?? 0;

    echo PHP_EOL . "TEST CASE 1: Valid Partial Return via StockReturnService" . PHP_EOL;
    $resReturn = StockReturnService::processReturn(
        $iss->id,
        [
            [
                'stock_out_item_id' => $returnableLine->id,
                'return_qty'        => 2.0,
                'damage_qty'        => 0.0,
                'missing_qty'       => 0.0,
                'condition'         => 'good',
            ]
        ],
        [
            'channel' => 'stock_in',
            'date'    => '2026-11-20',
            'remarks' => 'Test Stock In Return',
            'user_id' => $adminUser->id
        ]
    );

    assertTest($resReturn instanceof InventoryReturn, "Returns an instance of InventoryReturn");
    assertTest(str_starts_with($resReturn->return_number, 'RET-'), "Generated valid return number {$resReturn->return_number}");
    assertTest($resReturn->source_channel === 'stock_in', "source_channel is recorded as 'stock_in'");
    assertTest($resReturn->stock_out_id == $iss->id, "Linked stock_out_id is correct");

    $updatedLine = InventoryStockOutItem::find($returnableLine->id);
    assertTest((float)$updatedLine->returned_quantity === 2.0, "Returned quantity incremented to 2.0");
    assertTest($updatedLine->status === 'partial_returned', "Line status set to 'partial_returned'");

    $newWhStock = InventoryProductWarehouse::where('product_id', $returnableLine->product_id)
        ->where('warehouse_id', $returnableLine->warehouse_id)
        ->value('current_stock') ?? 0;
    assertTest((float)$newWhStock === (float)($initialWhStock + 2.0), "Warehouse current stock incremented by +2.0");

    // -------------------------------------------------------------
    // TEST CASE 2: Non-Returnable Line Rejection
    // -------------------------------------------------------------
    echo PHP_EOL . "TEST CASE 2: Non-Returnable Line Rejection Guard" . PHP_EOL;
    $rejectedNonRet = false;
    try {
        StockReturnService::processReturn(
            $iss->id,
            [
                [
                    'stock_out_item_id' => $nonReturnableLine->id,
                    'return_qty'        => 1.0,
                ]
            ],
            ['channel' => 'stock_in']
        );
    } catch (StockReturnException $e) {
        $rejectedNonRet = true;
        assertTest(str_contains($e->getMessage(), 'non-returnable'), "Rejected with message: " . $e->getMessage());
    }
    assertTest($rejectedNonRet, "Non-returnable item correctly threw StockReturnException");

    // -------------------------------------------------------------
    // TEST CASE 3: Over-Return Attempt Rejection
    // -------------------------------------------------------------
    echo PHP_EOL . "TEST CASE 3: Over-Return Attempt Rejection" . PHP_EOL;
    $rejectedOverReturn = false;
    try {
        // Remaining is 3.0 (5 - 2). Trying to return 10.0
        StockReturnService::processReturn(
            $iss->id,
            [
                [
                    'stock_out_item_id' => $returnableLine->id,
                    'return_qty'        => 10.0,
                ]
            ],
            ['channel' => 'stock_in']
        );
    } catch (StockReturnException $e) {
        $rejectedOverReturn = true;
        assertTest(str_contains($e->getMessage(), 'exceeds outstanding returnable balance'), "Rejected with message: " . $e->getMessage());
    }
    assertTest($rejectedOverReturn, "Over-return attempt correctly threw StockReturnException");

    // -------------------------------------------------------------
    // TEST CASE 4: Cross-ISS Line ID Tampering Guard
    // -------------------------------------------------------------
    echo PHP_EOL . "TEST CASE 4: Cross-ISS Line ID Tampering Guard" . PHP_EOL;
    $rejectedCrossIss = false;
    try {
        // Line 4 belongs to ISS-00004 (ID 9), not ISS-00058 (ID 94)
        StockReturnService::processReturn(
            $iss->id,
            [
                [
                    'stock_out_item_id' => 4,
                    'return_qty'        => 1.0,
                ]
            ],
            ['channel' => 'stock_in']
        );
    } catch (StockReturnException $e) {
        $rejectedCrossIss = true;
        assertTest(str_contains($e->getMessage(), 'does not belong to Issue voucher'), "Rejected with message: " . $e->getMessage());
    }
    assertTest($rejectedCrossIss, "Cross-ISS line injection correctly blocked");

    // -------------------------------------------------------------
    // TEST CASE 5: Serial Tracking Validation & State Transition
    // -------------------------------------------------------------
    echo PHP_EOL . "TEST CASE 5: Serial Tracking Validation & State Transition" . PHP_EOL;
    // Create a temporary issued serial on $returnableLine
    $testSerial = InventoryProductSerial::create([
        'company_id'        => $iss->company_id,
        'product_id'        => $returnableLine->product_id,
        'warehouse_id'      => $returnableLine->warehouse_id,
        'stock_out_item_id' => $returnableLine->id,
        'serial_number'     => 'TEST-SN-99999',
        'status'            => 'issued',
    ]);

    // Test 5A: Wrong / Unissued Serial Injection
    $rejectedBadSerial = false;
    try {
        // Enable serial tracking flag temporarily on product
        $returnableLine->product->has_serial_tracking = 1;
        $returnableLine->product->save();

        StockReturnService::processReturn(
            $iss->id,
            [
                [
                    'stock_out_item_id' => $returnableLine->id,
                    'return_qty'        => 1.0,
                    'good_serials'      => [99999999], // non-existent serial
                ]
            ],
            ['channel' => 'stock_in']
        );
    } catch (StockReturnException $e) {
        $rejectedBadSerial = true;
        assertTest(str_contains($e->getMessage(), 'One or more serial numbers are invalid'), "Bad serial rejected: " . $e->getMessage());
    }
    assertTest($rejectedBadSerial, "Unowned / non-existent serial rejected");

    // Test 5B: Valid Serial Return
    $validSerialReturn = StockReturnService::processReturn(
        $iss->id,
        [
            [
                'stock_out_item_id' => $returnableLine->id,
                'return_qty'        => 1.0,
                'good_serials'      => [$testSerial->id],
            ]
        ],
        ['channel' => 'stock_in', 'date' => '2026-11-20']
    );
    $testSerial->refresh();
    assertTest($testSerial->status === 'available', "Serial status transitioned from 'issued' to 'available'");
    assertTest($testSerial->stock_out_item_id === null, "Serial detached from stock_out_item_id (now null)");

    // -------------------------------------------------------------
    // TEST CASE 6: InventoryStockInController@store with returned_item
    // -------------------------------------------------------------
    echo PHP_EOL . "TEST CASE 6: Controller store() Simulation (reason === returned_item)" . PHP_EOL;
    $controller = new InventoryStockInController();
    $simRequest = new Request([
        'date'         => '2026-11-20',
        'reason'       => 'returned_item',
        'stock_out_id' => $iss->id,
        'remarks'      => 'Store Return via Stock In Controller',
        'return_items' => [
            0 => [
                'stock_out_item_id' => $returnableLine->id,
                'return_qty'        => 1.0,
                'damage_qty'        => 0.0,
                'missing_qty'       => 0.0,
                'condition'         => 'good',
            ]
        ]
    ]);

    $controllerResponse = $controller->store($simRequest);
    $status = is_array($controllerResponse) ? $controllerResponse['status'] : $controllerResponse->getData()->status;
    $message = is_array($controllerResponse) ? $controllerResponse['message'] : $controllerResponse->getData()->message;
    assertTest($status === 'success', "Controller returned success status");
    assertTest(str_contains($message, 'recorded successfully via Stock In'), "Message contains success text: " . $message);
    assertTest(str_contains($message, 'RET-'), "Message includes generated RET-XXXX voucher number");

    // -------------------------------------------------------------
    // TEST CASE 7: Missing / Consumed / Damaged mapping
    // -------------------------------------------------------------
    echo PHP_EOL . "TEST CASE 7: Damaged / Missing Qty does NOT restock warehouse" . PHP_EOL;
    $stockBeforeDamage = InventoryProductWarehouse::where('product_id', $returnableLine->product_id)
        ->where('warehouse_id', $returnableLine->warehouse_id)
        ->value('current_stock');

    $damageReturn = StockReturnService::processReturn(
        $iss->id,
        [
            [
                'stock_out_item_id' => $returnableLine->id,
                'return_qty'        => 0.0,
                'damage_qty'        => 1.0,
                'missing_qty'       => 0.0,
                'condition'         => 'damaged',
            ]
        ],
        ['channel' => 'stock_in']
    );

    $stockAfterDamage = InventoryProductWarehouse::where('product_id', $returnableLine->product_id)
        ->where('warehouse_id', $returnableLine->warehouse_id)
        ->value('current_stock');
    assertTest((float)$stockBeforeDamage === (float)$stockAfterDamage, "Damaged item did NOT increment warehouse current stock (Stock preserved: {$stockAfterDamage})");

} catch (\Exception $e) {
    echo "UNEXPECTED CRASH: " . $e->getMessage() . PHP_EOL;
    echo $e->getTraceAsString() . PHP_EOL;
    $failed++;
} finally {
    // ALWAYS ROLLBACK: Keep Database 100% untouched and pristine
    DB::rollBack();
    echo PHP_EOL . "==========================================================" . PHP_EOL;
    echo "ALL CHANGES ROLLED BACK. DATABASE IS 100% UNTOUCHED." . PHP_EOL;
    echo "SUMMARY: Passed: {$passed} | Failed: {$failed}" . PHP_EOL;
    echo "==========================================================" . PHP_EOL;
}
