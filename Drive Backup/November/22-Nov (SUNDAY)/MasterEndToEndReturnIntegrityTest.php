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
use Modules\Inventory\Entities\InventoryProductSerial;
use Modules\Inventory\Entities\InventoryStockOut;
use Modules\Inventory\Entities\InventoryStockOutItem;
use Modules\Inventory\Entities\InventoryReturn;
use Modules\GatePass\Entities\GatePassRequest;
use Modules\GatePass\Entities\GatePassItem;
use Modules\GatePass\Entities\GatePassItemReturn;
use Modules\GatePass\Entities\GatePassReturn;
use Modules\Inventory\Services\StockReturnService;

echo "========================================================================================\n";
echo "MASTER END-TO-END RETURN INTEGRITY & MULTI-CHANNEL EDGE CASE TEST SUITE\n";
echo "========================================================================================\n\n";

$passed = 0;
$failed = 0;

function checkTest($condition, $description, &$passed, &$failed) {
    if ($condition) {
        echo "  [PASS] {$description}\n";
        $passed++;
    } else {
        echo "  [FAIL] {$description}\n";
        $failed++;
    }
}

DB::beginTransaction();

try {
    $user = User::first();
    $companyId = $user->company_id ?? 1;
    auth()->login($user);
    $uniq = uniqid();

    // -------------------------------------------------------------------------
    // SETUP: Fixtures (Warehouse, Products, Stock, Serials)
    // -------------------------------------------------------------------------
    $warehouse = InventoryWarehouse::create([
        'company_id' => $companyId,
        'name'       => "E2E WH {$uniq}",
        'status'     => 'active',
    ]);

    // Product 1: Returnable with Serial Tracking
    $prod1 = Product::create([
        'company_id'          => $companyId,
        'name'                => "E2E Serial Asset {$uniq}",
        'warehouse_id'        => $warehouse->id,
        'has_serial_tracking' => 1,
    ]);

    // Product 2: Returnable Standard (No Serials)
    $prod2 = Product::create([
        'company_id'          => $companyId,
        'name'                => "E2E Returnable Standard {$uniq}",
        'warehouse_id'        => $warehouse->id,
        'has_serial_tracking' => 0,
    ]);

    // Product 3: Non-Returnable Consumable
    $prod3 = Product::create([
        'company_id'          => $companyId,
        'name'                => "E2E Non-Returnable Consumable {$uniq}",
        'warehouse_id'        => $warehouse->id,
        'has_serial_tracking' => 0,
    ]);

    // Initial Live Stocks
    $whStock1 = InventoryProductWarehouse::create([
        'company_id'      => $companyId,
        'product_id'      => $prod1->id,
        'warehouse_id'    => $warehouse->id,
        'current_stock'   => 10.0,
        'available_stock' => 10.0,
    ]);

    $whStock2 = InventoryProductWarehouse::create([
        'company_id'      => $companyId,
        'product_id'      => $prod2->id,
        'warehouse_id'    => $warehouse->id,
        'current_stock'   => 10.0,
        'available_stock' => 10.0,
    ]);

    $whStock3 = InventoryProductWarehouse::create([
        'company_id'      => $companyId,
        'product_id'      => $prod3->id,
        'warehouse_id'    => $warehouse->id,
        'current_stock'   => 10.0,
        'available_stock' => 10.0,
    ]);

    // Create Stock Out Header (Status: 'issued')
    $stockOut = InventoryStockOut::create([
        'company_id'   => $companyId,
        'employee_id'  => $user->id,
        'issue_number' => "ISS-E2E-{$uniq}",
        'date'         => now()->toDateString(),
        'status'       => 'issued',
        'remarks'      => 'E2E Mixed Return Verification Issue',
    ]);

    // Line 1: 5 Qty Serial-Tracked Returnable
    $soItem1 = InventoryStockOutItem::create([
        'stock_out_id'         => $stockOut->id,
        'product_id'           => $prod1->id,
        'warehouse_id'         => $warehouse->id,
        'quantity'             => 5.0,
        'returned_quantity'    => 0.0,
        'missing_qty'          => 0.0,
        'damage_qty'           => 0.0,
        'status'               => 'issued',
        'returnable'           => 1,
        'expected_return_date' => now()->addDays(7)->toDateString(),
    ]);

    // Create 5 serials linked to line 1
    $serials = [];
    for ($i = 1; $i <= 5; $i++) {
        $serials[$i] = InventoryProductSerial::create([
            'company_id'         => $companyId,
            'product_id'         => $prod1->id,
            'warehouse_id'       => $warehouse->id,
            'stock_out_item_id'  => $soItem1->id,
            'serial_number'      => "SN-E2E-{$uniq}-0{$i}",
            'status'             => 'issued',
        ]);
    }

    // Line 2: 4 Qty Standard Returnable (No Serials)
    $soItem2 = InventoryStockOutItem::create([
        'stock_out_id'         => $stockOut->id,
        'product_id'           => $prod2->id,
        'warehouse_id'         => $warehouse->id,
        'quantity'             => 4.0,
        'returned_quantity'    => 0.0,
        'missing_qty'          => 0.0,
        'damage_qty'           => 0.0,
        'status'               => 'issued',
        'returnable'           => 1,
        'expected_return_date' => now()->addDays(7)->toDateString(),
    ]);

    // Line 3: 3 Qty Consumable Non-Returnable
    $soItem3 = InventoryStockOutItem::create([
        'stock_out_id'         => $stockOut->id,
        'product_id'           => $prod3->id,
        'warehouse_id'         => $warehouse->id,
        'quantity'             => 3.0,
        'returned_quantity'    => 0.0,
        'missing_qty'          => 0.0,
        'damage_qty'           => 0.0,
        'status'               => 'issued',
        'returnable'           => 0,
        'expected_return_date' => null,
    ]);

    // Create Linked Gate Pass (Status: 'open' - Security approved)
    $gatePass = GatePassRequest::create([
        'company_id'           => $companyId,
        'stock_out_id'         => $stockOut->id,
        'user_id'              => $user->id,
        'request_number'       => "GP-OUT-E2E-{$uniq}",
        'request_date'         => now()->toDateString(),
        'type'                 => 'out',
        'return_type'          => 'returnable',
        'status'               => 'open',
        'expected_return_date' => now()->addDays(7)->toDateString(),
    ]);

    $gpItem1 = GatePassItem::create([
        'gate_pass_request_id' => $gatePass->id,
        'product_id'           => $prod1->id,
        'quantity'             => 5.0,
        'returned_quantity'    => 0.0,
        'settled_quantity'     => 0.0,
        'unit_price'           => 100,
    ]);

    $gpItem2 = GatePassItem::create([
        'gate_pass_request_id' => $gatePass->id,
        'product_id'           => $prod2->id,
        'quantity'             => 4.0,
        'returned_quantity'    => 0.0,
        'settled_quantity'     => 0.0,
        'unit_price'           => 50,
    ]);

    $gpItem3 = GatePassItem::create([
        'gate_pass_request_id' => $gatePass->id,
        'product_id'           => $prod3->id,
        'quantity'             => 3.0,
        'returned_quantity'    => 0.0,
        'settled_quantity'     => 0.0,
        'unit_price'           => 25,
    ]);

    echo "--- [PHASE 1: INITIAL STATE VERIFICATION] ---\n";
    checkTest($stockOut->status === 'issued', "ISS Header Status is 'issued'", $passed, $failed);
    checkTest($gatePass->status === 'open', "Gate Pass Header Status is 'open'", $passed, $failed);
    checkTest($gpItem1->is_returnable_line === true, "GP Line 1 correctly derived as returnable", $passed, $failed);
    checkTest($gpItem3->is_returnable_line === false, "GP Line 3 correctly derived as NON-returnable", $passed, $failed);
    checkTest($gpItem1->pending_quantity === 5.0, "GP Line 1 Initial Pending Qty is 5.0", $passed, $failed);
    checkTest($gpItem3->pending_quantity === 0.0, "GP Line 3 (Non-returnable) Pending Qty is 0.0", $passed, $failed);

    // =========================================================================
    // STEP 1: Partial Return of Product 1 (2 qty) via GATE PASS Channel
    // =========================================================================
    echo "\n--- [STEP 2: PARTIAL RETURN VIA GATE PASS MODAL (2 of Product 1)] ---\n";
    $gpRetVoucher = GatePassReturn::create([
        'company_id'           => $companyId,
        'gate_pass_request_id' => $gatePass->id,
        'return_number'        => "GP-RET-E2E-{$uniq}",
        'return_date'          => now()->toDateString(),
        'received_by'          => $user->id,
    ]);

    $ret1 = StockReturnService::processReturn($stockOut->id, [
        [
            'stock_out_item_id' => $soItem1->id,
            'gate_pass_item_id' => $gpItem1->id,
            'return_qty'        => 2.0,
            'damage_qty'        => 0.0,
            'missing_qty'       => 0.0,
            'condition'         => 'good',
            'good_serials'      => [$serials[1]->id, $serials[2]->id],
        ]
    ], [
        'channel'                  => 'gate_pass',
        'gate_pass_id'             => $gatePass->id,
        'gate_pass_return_id'      => $gpRetVoucher->id,
        'gate_pass_return_number'  => $gpRetVoucher->return_number,
        'user_id'                  => $user->id,
    ]);

    $stockOut->refresh();
    $soItem1->refresh();
    $gpItem1->refresh();
    $gatePass->refresh();
    $whStock1->refresh();
    $serials[1]->refresh();
    $serials[2]->refresh();

    checkTest($ret1->source_channel === 'gate_pass', "Step 2: Return Voucher source_channel is 'gate_pass'", $passed, $failed);
    checkTest($ret1->return_number === $gpRetVoucher->return_number, "Step 2: Voucher uses GP-RET number strictly ({$ret1->return_number})", $passed, $failed);
    checkTest((float)$whStock1->current_stock === 12.0, "Step 2: Live warehouse stock incremented by +2.0 (10 -> 12)", $passed, $failed);
    checkTest($serials[1]->status === 'available' && $serials[2]->status === 'available', "Step 2: Returned serials status transitioned to 'available'", $passed, $failed);
    checkTest((float)$gpItem1->returned_quantity === 2.0, "Step 2: Gate Pass item returned_quantity incremented to 2.0", $passed, $failed);
    checkTest((float)$gpItem1->pending_quantity === 3.0, "Step 2: Gate Pass item pending_quantity decreased to 3.0", $passed, $failed);
    checkTest((float)$soItem1->returned_quantity === 2.0, "Step 2: Stock Out item returned_quantity incremented to 2.0", $passed, $failed);
    checkTest($soItem1->status === 'partial_returned', "Step 2: Stock Out item status is 'partial_returned'", $passed, $failed);
    checkTest($stockOut->status === 'issued', "Step 2: [OPTION 1 VERIFIED] Parent Stock Out header status remains 'issued'", $passed, $failed);
    checkTest($gatePass->status === 'open', "Step 2: Gate Pass status remains 'open'", $passed, $failed);

    // =========================================================================
    // STEP 2: Partial Return of Product 2 (2 qty) via STORE RETURN Page
    // =========================================================================
    echo "\n--- [STEP 3: PARTIAL RETURN VIA STORE INVENTORY RETURN (2 of Product 2)] ---\n";
    $ret2 = StockReturnService::processReturn($stockOut->id, [
        [
            'stock_out_item_id' => $soItem2->id,
            'return_qty'        => 2.0,
            'damage_qty'        => 0.0,
            'missing_qty'       => 0.0,
            'condition'         => 'good',
        ]
    ], [
        'channel' => 'inventory_return',
        'user_id' => $user->id,
    ]);

    $stockOut->refresh();
    $soItem2->refresh();
    $gpItem2->refresh();
    $gatePass->refresh();
    $whStock2->refresh();

    checkTest($ret2->source_channel === 'inventory_return', "Step 3: Return Voucher source_channel is 'inventory_return'", $passed, $failed);
    checkTest(str_starts_with($ret2->return_number, 'RET-'), "Step 3: Voucher uses standard RET-XXXX number format ({$ret2->return_number})", $passed, $failed);
    checkTest((float)$whStock2->current_stock === 12.0, "Step 3: Live warehouse stock incremented by +2.0 (10 -> 12)", $passed, $failed);
    checkTest((float)$soItem2->returned_quantity === 2.0, "Step 3: Stock Out item returned_quantity incremented to 2.0", $passed, $failed);
    checkTest($soItem2->status === 'partial_returned', "Step 3: Stock Out item status is 'partial_returned'", $passed, $failed);
    checkTest((float)$gpItem2->returned_quantity === 2.0, "Step 3: [CROSS-CHANNEL SYNC] Linked Gate Pass item was AUTO-SETTLED (+2.0)", $passed, $failed);
    checkTest((float)$gpItem2->pending_quantity === 2.0, "Step 3: Linked Gate Pass item pending_quantity decreased to 2.0", $passed, $failed);
    checkTest($stockOut->status === 'issued', "Step 3: [OPTION 1 VERIFIED] Parent Stock Out header status remains 'issued'", $passed, $failed);

    // Dropdown Check during partial state
    $inDropdownPartial = InventoryStockOut::where('status', 'issued')
        ->whereHas('items', function ($q) {
            $q->where('returnable', true)
              ->whereRaw('quantity > (returned_quantity + missing_qty + damage_qty)');
        })
        ->where('id', $stockOut->id)
        ->exists();
    checkTest($inDropdownPartial === true, "Step 3: ISS is visible in Returns/Stock-In dropdown for remaining balance", $passed, $failed);

    // =========================================================================
    // STEP 3: Damaged & Missing Return via STOCK IN Channel
    // =========================================================================
    echo "\n--- [STEP 4: DAMAGED & MISSING RETURN VIA STOCK-IN (1 Dmg + 1 Mis Prod 1, 1 Dmg Prod 2)] ---\n";
    $initialStock1 = $whStock1->current_stock;
    $initialStock2 = $whStock2->current_stock;

    $ret3 = StockReturnService::processReturn($stockOut->id, [
        [
            'stock_out_item_id' => $soItem1->id,
            'return_qty'        => 0.0,
            'damage_qty'        => 1.0,
            'missing_qty'       => 1.0,
            'condition'         => 'damaged',
            'damaged_serials'   => [$serials[3]->id],
            'missing_serials'   => [$serials[4]->id],
        ],
        [
            'stock_out_item_id' => $soItem2->id,
            'return_qty'        => 0.0,
            'damage_qty'        => 1.0,
            'missing_qty'       => 0.0,
            'condition'         => 'damaged',
        ]
    ], [
        'channel' => 'stock_in',
        'user_id' => $user->id,
    ]);

    $stockOut->refresh();
    $soItem1->refresh();
    $soItem2->refresh();
    $gpItem1->refresh();
    $gpItem2->refresh();
    $whStock1->refresh();
    $whStock2->refresh();
    $serials[3]->refresh();
    $serials[4]->refresh();

    checkTest($ret3->source_channel === 'stock_in', "Step 4: Return Voucher source_channel is 'stock_in'", $passed, $failed);
    checkTest((float)$whStock1->current_stock === (float)$initialStock1, "Step 4: Live warehouse stock did NOT increment for damaged/missing Prod 1 ({$whStock1->current_stock})", $passed, $failed);
    checkTest((float)$whStock2->current_stock === (float)$initialStock2, "Step 4: Live warehouse stock did NOT increment for damaged Prod 2 ({$whStock2->current_stock})", $passed, $failed);
    checkTest($serials[3]->status === 'damaged', "Step 4: Damaged serial status switched to 'damaged'", $passed, $failed);
    checkTest($serials[4]->status === 'missing', "Step 4: Missing serial status switched to 'missing'", $passed, $failed);
    checkTest((float)$gpItem1->settled_quantity === 2.0, "Step 4: Gate Pass item 1 settled_quantity incremented to 2.0", $passed, $failed);
    checkTest((float)$gpItem2->settled_quantity === 1.0, "Step 4: Gate Pass item 2 settled_quantity incremented to 1.0", $passed, $failed);
    checkTest((float)$gpItem1->pending_quantity === 1.0, "Step 4: Gate Pass item 1 pending_quantity is now 1.0", $passed, $failed);
    checkTest((float)$gpItem2->pending_quantity === 1.0, "Step 4: Gate Pass item 2 pending_quantity is now 1.0", $passed, $failed);
    checkTest($stockOut->status === 'issued', "Step 4: [OPTION 1 VERIFIED] Parent Stock Out header status remains 'issued'", $passed, $failed);

    // =========================================================================
    // STEP 4: Final Return Completing All Returnables
    // =========================================================================
    echo "\n--- [STEP 5: FINAL RETURN COMPLETING ALL RETURNABLES (1 of Prod 1, 1 of Prod 2)] ---\n";
    $ret4 = StockReturnService::processReturn($stockOut->id, [
        [
            'stock_out_item_id' => $soItem1->id,
            'return_qty'        => 1.0,
            'damage_qty'        => 0.0,
            'missing_qty'       => 0.0,
            'condition'         => 'good',
            'good_serials'      => [$serials[5]->id],
        ],
        [
            'stock_out_item_id' => $soItem2->id,
            'return_qty'        => 1.0,
            'damage_qty'        => 0.0,
            'missing_qty'       => 0.0,
            'condition'         => 'good',
        ]
    ], [
        'channel' => 'inventory_return',
        'user_id' => $user->id,
    ]);

    $stockOut->refresh();
    $soItem1->refresh();
    $soItem2->refresh();
    $gpItem1->refresh();
    $gpItem2->refresh();
    $gatePass->refresh();
    $serials[5]->refresh();

    checkTest($soItem1->status === 'returned', "Step 5: Line Item 1 status transitioned to 'returned' (2 ret + 1 dmg + 1 mis + 1 ret = 5)", $passed, $failed);
    checkTest($soItem2->status === 'returned', "Step 5: Line Item 2 status transitioned to 'returned' (2 ret + 1 dmg + 1 ret = 4)", $passed, $failed);
    checkTest((float)$gpItem1->pending_quantity === 0.0, "Step 5: Gate Pass item 1 pending_quantity is 0.0", $passed, $failed);
    checkTest((float)$gpItem2->pending_quantity === 0.0, "Step 5: Gate Pass item 2 pending_quantity is 0.0", $passed, $failed);
    checkTest($gatePass->status === 'completed', "Step 5: [GATE PASS AUTO-CLOSE] Gate Pass auto-closed to 'completed'", $passed, $failed);
    checkTest($serials[5]->status === 'available', "Step 5: Final serial status transitioned to 'available'", $passed, $failed);
    checkTest($stockOut->status === 'issued', "Step 5: [OPTION 1 ERP STANDARD] Parent Stock Out header status remains 'issued'", $passed, $failed);

    // Verify Dropdown behavior when all items are returned
    $inDropdownFull = InventoryStockOut::where('status', 'issued')
        ->whereHas('items', function ($q) {
            $q->where('returnable', true)
              ->whereRaw('quantity > (returned_quantity + missing_qty + damage_qty)');
        })
        ->where('id', $stockOut->id)
        ->exists();
    checkTest($inDropdownFull === false, "Step 5: [DROPDOWN CLEANUP] Fully returned ISS correctly DROPS OUT of dropdown automatically via quantity condition!", $passed, $failed);

    // =========================================================================
    // STEP 5: Edge Cases & Security Guards
    // =========================================================================
    echo "\n--- [STEP 6: EDGE CASES & HARD DEFENSE GUARDS] ---\n";

    // Edge Case 1: Return attempt on Non-Returnable line (Product 3)
    $nonReturnableBlocked = false;
    try {
        StockReturnService::processReturn($stockOut->id, [
            [
                'stock_out_item_id' => $soItem3->id,
                'return_qty'        => 1.0,
                'damage_qty'        => 0.0,
                'missing_qty'       => 0.0,
                'condition'         => 'good',
            ]
        ], ['channel' => 'inventory_return', 'user_id' => $user->id]);
    } catch (\Exception $e) {
        $nonReturnableBlocked = true;
        $msg = $e->getMessage();
    }
    checkTest($nonReturnableBlocked, "Guard 1: Non-returnable item return strictly BLOCKED with error: '{$msg}'", $passed, $failed);

    // Edge Case 2: Over-return attempt on fully returned line (Product 1)
    $overReturnBlocked = false;
    try {
        StockReturnService::processReturn($stockOut->id, [
            [
                'stock_out_item_id' => $soItem1->id,
                'return_qty'        => 1.0,
                'damage_qty'        => 0.0,
                'missing_qty'       => 0.0,
                'condition'         => 'good',
            ]
        ], ['channel' => 'inventory_return', 'user_id' => $user->id]);
    } catch (\Exception $e) {
        $overReturnBlocked = true;
        $msg = $e->getMessage();
    }
    checkTest($overReturnBlocked, "Guard 2: Over-return attempt on fully returned line strictly BLOCKED with error: '{$msg}'", $passed, $failed);

    // Edge Case 3: Line ID Tampering (Injecting Line from another ISS)
    $tamperBlocked = false;
    try {
        StockReturnService::processReturn($stockOut->id, [
            [
                'stock_out_item_id' => 99999999, // non-existent or other ISS line
                'return_qty'        => 1.0,
                'damage_qty'        => 0.0,
                'missing_qty'       => 0.0,
                'condition'         => 'good',
            ]
        ], ['channel' => 'inventory_return', 'user_id' => $user->id]);
    } catch (\Exception $e) {
        $tamperBlocked = true;
        $msg = $e->getMessage();
    }
    checkTest($tamperBlocked, "Guard 3: Tampered / unowned Line ID strictly BLOCKED with error: '{$msg}'", $passed, $failed);

    // Edge Case 4: Re-using already returned serial
    $badSerialBlocked = false;
    try {
        StockReturnService::processReturn($stockOut->id, [
            [
                'stock_out_item_id' => $soItem1->id,
                'return_qty'        => 1.0,
                'damage_qty'        => 0.0,
                'missing_qty'       => 0.0,
                'condition'         => 'good',
                'good_serials'      => [$serials[1]->id], // already returned in Step 2!
            ]
        ], ['channel' => 'inventory_return', 'user_id' => $user->id]);
    } catch (\Exception $e) {
        $badSerialBlocked = true;
        $msg = $e->getMessage();
    }
    checkTest($badSerialBlocked, "Guard 4: Re-returning already available serial strictly BLOCKED", $passed, $failed);

} catch (\Exception $e) {
    echo "\n[CRITICAL RUNTIME ERROR]: " . $e->getMessage() . "\n";
    echo $e->getTraceAsString() . "\n";
    $failed++;
} finally {
    DB::rollBack();
    echo "\n========================================================================================\n";
    echo "TEST COMPLETE. DATABASE 100% ROLLED BACK & UNTOUCHED.\n";
    echo "TOTAL PASSED: {$passed} | TOTAL FAILED: {$failed}\n";
    echo "========================================================================================\n";
}
