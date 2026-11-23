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
use Modules\Inventory\Entities\InventoryReturn;
use Modules\GatePass\Entities\GatePassRequest;
use Modules\GatePass\Entities\GatePassItem;
use Modules\Inventory\Services\StockReturnService;

echo "======================================================================\n";
echo "AUDIT & VERIFICATION SUITE: ISS STATUS & GATE PASS RESOLUTION\n";
echo "======================================================================\n\n";

$passed = 0;
$failed = 0;

function check($cond, $desc, &$passed, &$failed) {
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
    $unique = uniqid();

    $warehouse = InventoryWarehouse::create([
        'company_id' => $companyId,
        'name' => "Audit WH {$unique}",
        'status' => 'active',
    ]);

    $product = Product::create([
        'company_id' => $companyId,
        'name' => "Audit Prod {$unique}",
        'warehouse_id' => $warehouse->id,
        'has_serial_tracking' => 0,
    ]);

    InventoryProductWarehouse::create([
        'company_id' => $companyId,
        'product_id' => $product->id,
        'warehouse_id' => $warehouse->id,
        'current_stock' => 10.0,
        'available_stock' => 10.0,
    ]);

    // =========================================================================
    // CASE A: 5 qty ISS, 2 return -> ISS status 'issued' rahe, dropdown mein aaye
    // =========================================================================
    echo "--- [CASE A: Partial Return of 2 out of 5 items] ---\n";
    $stockOutA = InventoryStockOut::create([
        'company_id' => $companyId,
        'employee_id' => $user->id,
        'issue_number' => "ISS-A-{$unique}",
        'date' => now()->toDateString(),
        'status' => 'issued',
    ]);

    $soItemA = InventoryStockOutItem::create([
        'stock_out_id' => $stockOutA->id,
        'product_id' => $product->id,
        'warehouse_id' => $warehouse->id,
        'quantity' => 5.0,
        'returned_quantity' => 0.0,
        'missing_qty' => 0.0,
        'damage_qty' => 0.0,
        'status' => 'issued',
        'returnable' => 1,
        'expected_return_date' => now()->addDays(5)->toDateString(),
    ]);

    StockReturnService::processReturn($stockOutA->id, [
        [
            'stock_out_item_id' => $soItemA->id,
            'return_qty' => 2.0,
            'damage_qty' => 0.0,
            'missing_qty' => 0.0,
        ]
    ], ['channel' => 'inventory_return', 'user_id' => $user->id]);

    $stockOutA->refresh();
    $soItemA->refresh();

    echo "  Current stockOutA->status value in DB: '{$stockOutA->status}'\n";
    echo "  Current soItemA->status value in DB: '{$soItemA->status}'\n";

    check($stockOutA->status === 'issued', "CASE A: Parent InventoryStockOut status remains 'issued' after partial return", $passed, $failed);
    check($soItemA->status === 'partial_returned', "CASE A: Child line item status is correctly 'partial_returned'", $passed, $failed);

    // Test Returns create() dropdown query
    $inReturnsDropdown = InventoryStockOut::where('status', 'issued')
        ->whereHas('items', function ($q) {
            $q->where('returnable', 1)
              ->whereRaw('quantity > (returned_quantity + missing_qty + damage_qty)');
        })
        ->where('id', $stockOutA->id)
        ->exists();

    check($inReturnsDropdown, "CASE A: ISS is visible in Returns/Stock-In create() dropdown for remaining 3 items", $passed, $failed);

    // =========================================================================
    // CASE B: Remaining 3 return -> ISS status 'returned', dropdown se gayab
    // =========================================================================
    echo "\n--- [CASE B: Complete Remaining 3 Return] ---\n";
    StockReturnService::processReturn($stockOutA->id, [
        [
            'stock_out_item_id' => $soItemA->id,
            'return_qty' => 3.0,
            'damage_qty' => 0.0,
            'missing_qty' => 0.0,
        ]
    ], ['channel' => 'inventory_return', 'user_id' => $user->id]);

    $stockOutA->refresh();
    $soItemA->refresh();

    echo "  Current stockOutA->status value in DB: '{$stockOutA->status}'\n";
    check($stockOutA->status === 'issued', "CASE B: Parent InventoryStockOut status remains 'issued' (ERP Option 1 standard, never blank)", $passed, $failed);
    check($soItemA->status === 'returned', "CASE B: Child line item status transitions to 'returned'", $passed, $failed);

    $stillInDropdown = InventoryStockOut::where('status', 'issued')
        ->whereHas('items', function ($q) {
            $q->where('returnable', 1)
              ->whereRaw('quantity > (returned_quantity + missing_qty + damage_qty)');
        })
        ->where('id', $stockOutA->id)
        ->exists();

    check(!$stillInDropdown, "CASE B: Fully returned ISS correctly drops out of Returns/Stock-In dropdown", $passed, $failed);

    // =========================================================================
    // CASE C: ISS par purana rejected aur naya open pass -> open settle ho, rejected untouched
    // =========================================================================
    echo "\n--- [CASE C: Old Rejected Pass vs New Open Pass Resolution] ---\n";
    $stockOutC = InventoryStockOut::create([
        'company_id' => $companyId,
        'employee_id' => $user->id,
        'issue_number' => "ISS-C-{$unique}",
        'date' => now()->toDateString(),
        'status' => 'issued',
    ]);

    $soItemC = InventoryStockOutItem::create([
        'stock_out_id' => $stockOutC->id,
        'product_id' => $product->id,
        'warehouse_id' => $warehouse->id,
        'quantity' => 4.0,
        'returned_quantity' => 0.0,
        'status' => 'issued',
        'returnable' => 1,
        'expected_return_date' => now()->addDays(5)->toDateString(),
    ]);

    // Pass 1: Old Rejected Gate Pass (ID smaller)
    $oldRejectedGp = GatePassRequest::create([
        'company_id' => $companyId,
        'stock_out_id' => $stockOutC->id,
        'user_id' => $user->id,
        'request_number' => "GP-REJ-{$unique}",
        'request_date' => now()->subDays(2)->toDateString(),
        'type' => 'out',
        'return_type' => 'returnable',
        'status' => 'rejected_security',
    ]);

    $oldGpItem = GatePassItem::create([
        'gate_pass_request_id' => $oldRejectedGp->id,
        'product_id' => $product->id,
        'quantity' => 4.0,
        'returned_quantity' => 0.0,
        'settled_quantity' => 0.0,
        'unit_price' => 50,
    ]);

    // Pass 2: Newer Open Gate Pass (ID larger)
    $newOpenGp = GatePassRequest::create([
        'company_id' => $companyId,
        'stock_out_id' => $stockOutC->id,
        'user_id' => $user->id,
        'request_number' => "GP-OPEN-{$unique}",
        'request_date' => now()->toDateString(),
        'type' => 'out',
        'return_type' => 'returnable',
        'status' => 'open',
    ]);

    $newGpItem = GatePassItem::create([
        'gate_pass_request_id' => $newOpenGp->id,
        'product_id' => $product->id,
        'quantity' => 4.0,
        'returned_quantity' => 0.0,
        'settled_quantity' => 0.0,
        'unit_price' => 50,
    ]);

    echo "  Old Gate Pass #{$oldRejectedGp->request_number} (ID: {$oldRejectedGp->id}) Status: '{$oldRejectedGp->status}'\n";
    echo "  New Gate Pass #{$newOpenGp->request_number} (ID: {$newOpenGp->id}) Status: '{$newOpenGp->status}'\n";

    // Store Return of 2 items (without specifying gate_pass_id in meta)
    StockReturnService::processReturn($stockOutC->id, [
        [
            'stock_out_item_id' => $soItemC->id,
            'return_qty' => 2.0,
            'damage_qty' => 0.0,
            'missing_qty' => 0.0,
        ]
    ], ['channel' => 'inventory_return', 'user_id' => $user->id]);

    $oldGpItem->refresh();
    $newGpItem->refresh();
    $oldRejectedGp->refresh();
    $newOpenGp->refresh();

    echo "  Old Rejected GP Item returned_quantity: {$oldGpItem->returned_quantity}\n";
    echo "  New Open GP Item returned_quantity: {$newGpItem->returned_quantity}\n";

    check((float)$newGpItem->returned_quantity === 2.0, "CASE C: New OPEN Gate Pass was settled (+2.0 returned)", $passed, $failed);
    check((float)$oldGpItem->returned_quantity === 0.0, "CASE C: Old REJECTED Gate Pass remained untouched (0.0 returned)", $passed, $failed);
    check($oldRejectedGp->status === 'rejected_security', "CASE C: Old Rejected Gate Pass status remains 'rejected_security'", $passed, $failed);

} catch (\Exception $e) {
    echo "UNEXPECTED CRASH: " . $e->getMessage() . "\n";
    echo $e->getTraceAsString() . "\n";
    $failed++;
} finally {
    DB::rollBack();
    echo "\n======================================================================\n";
    echo "TEST COMPLETE. DATABASE 100% ROLLED BACK & UNTOUCHED.\n";
    echo "TOTAL: Passed: {$passed} | Failed: {$failed}\n";
    echo "======================================================================\n";
}
