<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Product;
use App\Models\Team;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\GatePass\Entities\GatePassItem;
use Modules\GatePass\Entities\GatePassRequest;
use Modules\Inventory\Entities\InventoryStockOut;
use Modules\Inventory\Entities\InventoryStockOutItem;
use Modules\Inventory\Entities\InventoryWarehouse;
use Tests\TestCase;

class GatePassMixedReturnIntegrityTest extends TestCase
{
    use DatabaseTransactions;

    protected $company;
    protected $adminUser;
    protected $employeeUser;
    protected $department;
    protected $warehouse;
    protected $productA;
    protected $productB;
    protected $productC;

    protected function setUp(): void
    {
        parent::setUp();

        $this->adminUser = User::whereHas('roles', function ($q) {
            $q->where('name', 'admin');
        })->firstOrFail();

        $this->company = Company::find($this->adminUser->company_id) ?? Company::first();

        $this->employeeUser = User::whereDoesntHave('roles', function ($q) {
            $q->where('name', 'admin');
        })->where('company_id', $this->company->id)->first() ?? User::where('id', '!=', $this->adminUser->id)->first();

        $this->department = Team::firstOrCreate(
            ['company_id' => $this->company->id, 'team_name' => 'Integrity Test Dept']
        );

        $this->warehouse = InventoryWarehouse::firstOrCreate(
            ['company_id' => $this->company->id],
            ['name' => 'Main Test Warehouse ' . uniqid(), 'status' => 'active']
        );

        $this->productA = Product::create([
            'name'        => 'Test Product A ' . uniqid(),
            'price'       => 100,
            'allow_sales' => 1,
        ]);

        $this->productB = Product::create([
            'name'        => 'Test Product B ' . uniqid(),
            'price'       => 200,
            'allow_sales' => 1,
        ]);

        $this->productC = Product::create([
            'name'        => 'Test Product C ' . uniqid(),
            'price'       => 300,
            'allow_sales' => 1,
        ]);
    }

    protected function createMixedStockOut(): array
    {
        $stockOut = InventoryStockOut::create([
            'company_id'    => $this->company->id,
            'issue_number'  => 'ISS-TEST-' . uniqid(),
            'employee_id'   => $this->employeeUser ? $this->employeeUser->id : $this->adminUser->id,
            'department_id' => $this->department->id,
            'status'        => 'released',
            'remarks'       => 'Mixed ISS test',
        ]);

        $soItemA = InventoryStockOutItem::create([
            'stock_out_id'         => $stockOut->id,
            'product_id'           => $this->productA->id,
            'warehouse_id'         => $this->warehouse->id,
            'quantity'             => 5,
            'returnable'           => 1,
            'expected_return_date' => '2026-11-20',
            'status'               => 'released',
        ]);

        $soItemB = InventoryStockOutItem::create([
            'stock_out_id'         => $stockOut->id,
            'product_id'           => $this->productB->id,
            'warehouse_id'         => $this->warehouse->id,
            'quantity'             => 3,
            'returnable'           => 1,
            'expected_return_date' => '2026-11-28',
            'status'               => 'released',
        ]);

        $soItemC = InventoryStockOutItem::create([
            'stock_out_id'         => $stockOut->id,
            'product_id'           => $this->productC->id,
            'warehouse_id'         => $this->warehouse->id,
            'quantity'             => 2,
            'returnable'           => 0,
            'expected_return_date' => null,
            'status'               => 'released',
        ]);

        return [$stockOut, $soItemA, $soItemB, $soItemC];
    }

    protected function createGatePassForStockOut(InventoryStockOut $stockOut, $user = null): GatePassRequest
    {
        $user = $user ?? $this->adminUser;
        $num = GatePassRequest::generateRequestNumber('out', $this->company->id);

        $gp = GatePassRequest::create([
            'company_id'           => $this->company->id,
            'user_id'              => $user->id,
            'request_number'       => $num,
            'request_date'         => now()->toDateString(),
            'type'                 => 'out',
            'return_type'          => 'returnable',
            'expected_return_date' => '2026-11-28',
            'department_id'        => $stockOut->department_id,
            'purpose'              => 'Mixed return test purpose',
            'status'               => 'pending_security',
            'stock_out_id'         => $stockOut->id,
        ]);

        foreach ($stockOut->items as $sItem) {
            GatePassItem::create([
                'gate_pass_request_id' => $gp->id,
                'product_id'           => $sItem->product_id,
                'item_name'            => $sItem->product ? $sItem->product->name : 'Item',
                'quantity'             => $sItem->quantity,
                'unit'                 => 'pcs',
                'remarks'              => $sItem->returnable ? 'Returnable item' : 'Non-returnable item',
            ]);
        }

        return $gp;
    }

    /**
     * Case 1: Admin bina badle save kare -> teeno dates unchanged, C ka returnable 0.
     */
    public function test_admin_save_unchanged_preserves_all_dates_and_non_returnable_flag(): void
    {
        $this->actingAs($this->adminUser);
        [$stockOut, $soA, $soB, $soC] = $this->createMixedStockOut();
        $gp = $this->createGatePassForStockOut($stockOut, $this->adminUser);

        $formattedMax = Carbon::parse('2026-11-28')->format(company()->date_format);

        $response = $this->putJson(route('gate-pass.update', $gp->id), [
            'type'                 => 'out',
            'return_type'          => 'returnable',
            'request_date'         => now()->format(company()->date_format),
            'expected_return_date' => $formattedMax,
            'purpose'              => 'Admin save unchanged',
        ]);

        $response->assertStatus(200);

        $this->assertEquals('2026-11-20', Carbon::parse($soA->fresh()->expected_return_date)->toDateString());
        $this->assertEquals('2026-11-28', Carbon::parse($soB->fresh()->expected_return_date)->toDateString());
        $this->assertNull($soC->fresh()->expected_return_date);
        $this->assertEquals(0, (int)$soC->fresh()->returnable);
    }

    /**
     * Case 2: Admin 30-Nov kare -> A=30, B=30, C date null, C returnable 0.
     */
    public function test_admin_extend_to_30_nov_updates_only_returnable_items(): void
    {
        $this->actingAs($this->adminUser);
        [$stockOut, $soA, $soB, $soC] = $this->createMixedStockOut();
        $gp = $this->createGatePassForStockOut($stockOut, $this->adminUser);

        $newDateFormatted = Carbon::parse('2026-11-30')->format(company()->date_format);

        $response = $this->putJson(route('gate-pass.update', $gp->id), [
            'type'                 => 'out',
            'return_type'          => 'returnable',
            'request_date'         => now()->format(company()->date_format),
            'expected_return_date' => $newDateFormatted,
            'purpose'              => 'Admin extend date to 30 Nov',
        ]);

        $response->assertStatus(200);

        $this->assertEquals('2026-11-30', Carbon::parse($soA->fresh()->expected_return_date)->toDateString());
        $this->assertEquals('2026-11-30', Carbon::parse($soB->fresh()->expected_return_date)->toDateString());
        $this->assertNull($soC->fresh()->expected_return_date);
        $this->assertEquals(0, (int)$soC->fresh()->returnable);
        $this->assertEquals('2026-11-30', Carbon::parse($gp->fresh()->expected_return_date)->toDateString());
    }

    /**
     * Case 3: Admin 25-Nov kare (max 28-Nov se kam) -> reject, kuch write nahi.
     */
    public function test_admin_shorten_to_earlier_date_rejected_without_any_writes(): void
    {
        $this->actingAs($this->adminUser);
        [$stockOut, $soA, $soB, $soC] = $this->createMixedStockOut();
        $gp = $this->createGatePassForStockOut($stockOut, $this->adminUser);

        $earlierDateFormatted = Carbon::parse('2026-11-25')->format(company()->date_format);

        $response = $this->putJson(route('gate-pass.update', $gp->id), [
            'type'                 => 'out',
            'return_type'          => 'returnable',
            'request_date'         => now()->format(company()->date_format),
            'expected_return_date' => $earlierDateFormatted,
            'purpose'              => 'Admin invalid shorten attempt',
        ]);

        $response->assertJson(['status' => 'fail']);

        $this->assertEquals('2026-11-20', Carbon::parse($soA->fresh()->expected_return_date)->toDateString());
        $this->assertEquals('2026-11-28', Carbon::parse($soB->fresh()->expected_return_date)->toDateString());
        $this->assertNull($soC->fresh()->expected_return_date);
        $this->assertEquals(0, (int)$soC->fresh()->returnable);
    }

    /**
     * Case 4: Non-admin save kare -> teeno dates unchanged.
     */
    public function test_non_admin_save_leaves_all_dates_unchanged(): void
    {
        [$stockOut, $soA, $soB, $soC] = $this->createMixedStockOut();
        $gp = $this->createGatePassForStockOut($stockOut, $this->employeeUser);

        $this->actingAs($this->employeeUser);

        $attemptDateFormatted = Carbon::parse('2026-11-30')->format(company()->date_format);

        $response = $this->putJson(route('gate-pass.update', $gp->id), [
            'type'                 => 'out',
            'return_type'          => 'returnable',
            'request_date'         => now()->format(company()->date_format),
            'expected_return_date' => $attemptDateFormatted,
            'purpose'              => 'Non-admin save attempt',
        ]);

        // Non-admin request should not mutate item dates
        $this->assertEquals('2026-11-20', Carbon::parse($soA->fresh()->expected_return_date)->toDateString());
        $this->assertEquals('2026-11-28', Carbon::parse($soB->fresh()->expected_return_date)->toDateString());
        $this->assertNull($soC->fresh()->expected_return_date);
        $this->assertEquals(0, (int)$soC->fresh()->returnable);
    }

    /**
     * Case 5: recordReturn -> non-returnable par reject (koi write nahi), returnable par accept.
     */
    public function test_record_return_rejects_non_returnable_item_and_accepts_returnable_item(): void
    {
        $this->actingAs($this->adminUser);
        [$stockOut, $soA, $soB, $soC] = $this->createMixedStockOut();
        $gp = $this->createGatePassForStockOut($stockOut, $this->adminUser);
        $gp->status = 'open';
        $gp->save();

        $itemA = $gp->items->firstWhere('product_id', $this->productA->id);
        $itemC = $gp->items->firstWhere('product_id', $this->productC->id);

        // Attempt return on non-returnable item C
        $responseReject = $this->postJson(route('gate-pass.record-return', $gp->id), [
            'item_ids'   => [$itemC->id],
            'return_qty' => [$itemC->id => 1],
            'settle_qty' => [$itemC->id => 0],
        ]);

        $responseReject->assertJson(['status' => 'fail']);
        $this->assertStringContainsString('non-returnable', $responseReject->json('message'));
        $this->assertEquals(0, (float)$itemC->fresh()->returned_quantity);

        // Attempt return on returnable item A
        $responseAccept = $this->postJson(route('gate-pass.record-return', $gp->id), [
            'item_ids'   => [$itemA->id],
            'return_qty' => [$itemA->id => 1],
            'settle_qty' => [$itemA->id => 0],
        ]);

        $responseAccept->assertStatus(200);
        $this->assertEquals(1, (float)$itemA->fresh()->returned_quantity);
    }

    /**
     * Case 6: recordReturn mixed request (A returnable + C non-returnable) -> poori request reject, A unchanged.
     */
    public function test_record_return_mixed_request_rejects_entire_request_without_partial_writes(): void
    {
        $this->actingAs($this->adminUser);
        [$stockOut, $soA, $soB, $soC] = $this->createMixedStockOut();
        $gp = $this->createGatePassForStockOut($stockOut, $this->adminUser);
        $gp->status = 'open';
        $gp->save();

        $itemA = $gp->items->firstWhere('product_id', $this->productA->id);
        $itemC = $gp->items->firstWhere('product_id', $this->productC->id);

        $response = $this->postJson(route('gate-pass.record-return', $gp->id), [
            'item_ids'   => [$itemA->id, $itemC->id],
            'return_qty' => [
                $itemA->id => 1,
                $itemC->id => 1,
            ],
            'settle_qty' => [
                $itemA->id => 0,
                $itemC->id => 0,
            ],
        ]);

        $response->assertJson(['status' => 'fail']);
        $this->assertStringContainsString('non-returnable', $response->json('message'));

        // Item A must remain untouched (0 returned quantity, zero partial write)
        $this->assertEquals(0, (float)$itemA->fresh()->returned_quantity);
        $this->assertEquals(0, (float)$itemC->fresh()->returned_quantity);
    }

    /**
     * Case 7: stock_out_id null wale manual pass par recordReturn crash na kare.
     */
    public function test_record_return_on_manual_pass_does_not_crash(): void
    {
        $this->actingAs($this->adminUser);

        $num = GatePassRequest::generateRequestNumber('out', $this->company->id);
        $manualGp = GatePassRequest::create([
            'company_id'           => $this->company->id,
            'user_id'              => $this->adminUser->id,
            'request_number'       => $num,
            'request_date'         => now()->toDateString(),
            'type'                 => 'out',
            'return_type'          => 'returnable',
            'expected_return_date' => now()->addDays(7)->toDateString(),
            'department_id'        => $this->department->id,
            'purpose'              => 'Manual pass return test',
            'status'               => 'open',
            'stock_out_id'         => null,
        ]);

        $item = GatePassItem::create([
            'gate_pass_request_id' => $manualGp->id,
            'product_id'           => $this->productA->id,
            'item_name'            => $this->productA->name,
            'quantity'             => 5,
            'unit'                 => 'pcs',
        ]);

        $response = $this->postJson(route('gate-pass.record-return', $manualGp->id), [
            'item_ids'   => [$item->id],
            'return_qty' => [$item->id => 2],
            'settle_qty' => [$item->id => 0],
        ]);

        $response->assertStatus(200);
        $this->assertEquals(2, (float)$item->fresh()->returned_quantity);
    }

    /**
     * Case 8: Same product ki 2 lines (ek returnable, ek non-returnable) -> koi bhi line returnable ho to allow.
     */
    public function test_record_return_allows_when_at_least_one_stock_out_line_is_returnable(): void
    {
        $this->actingAs($this->adminUser);

        $stockOut = InventoryStockOut::create([
            'company_id'    => $this->company->id,
            'issue_number'  => 'ISS-TEST-' . uniqid(),
            'employee_id'   => $this->adminUser->id,
            'department_id' => $this->department->id,
            'status'        => 'released',
            'remarks'       => 'Same product dual line test',
        ]);

        // Line 1: Returnable
        InventoryStockOutItem::create([
            'stock_out_id'         => $stockOut->id,
            'product_id'           => $this->productA->id,
            'warehouse_id'         => $this->warehouse->id,
            'quantity'             => 2,
            'returnable'           => 1,
            'expected_return_date' => '2026-11-28',
            'status'               => 'released',
        ]);

        // Line 2: Non-Returnable for same product
        InventoryStockOutItem::create([
            'stock_out_id'         => $stockOut->id,
            'product_id'           => $this->productA->id,
            'warehouse_id'         => $this->warehouse->id,
            'quantity'             => 3,
            'returnable'           => 0,
            'expected_return_date' => null,
            'status'               => 'released',
        ]);

        $gp = $this->createGatePassForStockOut($stockOut, $this->adminUser);
        $gp->status = 'open';
        $gp->save();

        $itemA = $gp->items->firstWhere('product_id', $this->productA->id);

        $response = $this->postJson(route('gate-pass.record-return', $gp->id), [
            'item_ids'   => [$itemA->id],
            'return_qty' => [$itemA->id => 1],
            'settle_qty' => [$itemA->id => 0],
        ]);

        $response->assertStatus(200);
        $this->assertEquals(1, (float)$itemA->fresh()->returned_quantity);
    }

    /**
     * Case 9: Mixed pass (A, B returnable, C non-returnable): A aur B fully return -> status 'completed', 'fully_returned' log bane.
     */
    public function test_record_return_auto_closes_mixed_pass_when_all_returnable_items_returned(): void
    {
        $this->actingAs($this->adminUser);
        [$stockOut, $soA, $soB, $soC] = $this->createMixedStockOut();
        $gp = $this->createGatePassForStockOut($stockOut, $this->adminUser);
        $gp->status = 'open';
        $gp->save();

        $itemA = $gp->items->firstWhere('product_id', $this->productA->id);
        $itemB = $gp->items->firstWhere('product_id', $this->productB->id);

        $response = $this->postJson(route('gate-pass.record-return', $gp->id), [
            'item_ids'   => [$itemA->id, $itemB->id],
            'return_qty' => [
                $itemA->id => 5,
                $itemB->id => 3,
            ],
            'settle_qty' => [
                $itemA->id => 0,
                $itemB->id => 0,
            ],
        ]);

        $response->assertStatus(200);
        $response->assertJson(['status' => 'success']);

        // Gate pass auto-closed to completed
        $this->assertEquals('completed', $gp->fresh()->status);

        // 'fully_returned' approval log created
        $this->assertDatabaseHas('gate_pass_approval_logs', [
            'gate_pass_request_id' => $gp->id,
            'action'               => 'fully_returned',
        ]);
    }

    /**
     * Case 10: Mixed pass (A, B returnable, C non-returnable): Sirf A return -> status 'open' rahe.
     */
    public function test_record_return_keeps_status_open_when_only_partial_returnable_items_returned(): void
    {
        $this->actingAs($this->adminUser);
        [$stockOut, $soA, $soB, $soC] = $this->createMixedStockOut();
        $gp = $this->createGatePassForStockOut($stockOut, $this->adminUser);
        $gp->status = 'open';
        $gp->save();

        $itemA = $gp->items->firstWhere('product_id', $this->productA->id);

        $response = $this->postJson(route('gate-pass.record-return', $gp->id), [
            'item_ids'   => [$itemA->id],
            'return_qty' => [$itemA->id => 5],
            'settle_qty' => [$itemA->id => 0],
        ]);

        $response->assertStatus(200);
        $response->assertJson(['status' => 'success']);

        // Gate pass must remain open
        $this->assertEquals('open', $gp->fresh()->status);

        // 'partial_return' log created, not 'fully_returned'
        $this->assertDatabaseHas('gate_pass_approval_logs', [
            'gate_pass_request_id' => $gp->id,
            'action'               => 'partial_return',
        ]);
        $this->assertDatabaseMissing('gate_pass_approval_logs', [
            'gate_pass_request_id' => $gp->id,
            'action'               => 'fully_returned',
        ]);
    }

    /**
     * Case 11: Non-returnable item par settle_qty > 0 reject, koi write nahi.
     */
    public function test_record_return_rejects_settle_qty_on_non_returnable_item(): void
    {
        $this->actingAs($this->adminUser);
        [$stockOut, $soA, $soB, $soC] = $this->createMixedStockOut();
        $gp = $this->createGatePassForStockOut($stockOut, $this->adminUser);
        $gp->status = 'open';
        $gp->save();

        $itemC = $gp->items->firstWhere('product_id', $this->productC->id);

        $response = $this->postJson(route('gate-pass.record-return', $gp->id), [
            'item_ids'      => [$itemC->id],
            'return_qty'    => [$itemC->id => 0],
            'settle_qty'    => [$itemC->id => 1],
            'settle_status' => [$itemC->id => 'damaged'],
        ]);

        $response->assertJson(['status' => 'fail']);
        $this->assertStringContainsString('non-returnable', $response->json('message'));

        // Zero write on item C
        $this->assertEquals(0, (float)$itemC->fresh()->returned_quantity);
        $this->assertEquals(0, (float)$itemC->fresh()->settled_quantity);
        $this->assertDatabaseMissing('gate_pass_item_returns', [
            'gate_pass_item_id' => $itemC->id,
        ]);
    }

    /**
     * Case 12: Report missing query mixed pass mein non-returnable item na de.
     */
    public function test_report_missing_query_excludes_non_returnable_items_on_mixed_pass(): void
    {
        $this->actingAs($this->adminUser);
        [$stockOut, $soA, $soB, $soC] = $this->createMixedStockOut();
        $gp = $this->createGatePassForStockOut($stockOut, $this->adminUser);
        $gp->status = 'open';
        $gp->save();

        // Query GatePassItem with report controller query logic
        $missingQuery = GatePassItem::whereHas('request', function ($q) {
                $q->where('return_type', 'returnable')
                    ->whereIn('status', ['open', 'completed']);
            })
            ->whereRaw('(quantity - returned_quantity - settled_quantity) > 0')
            ->where(function ($q) {
                $q->whereHas('request', function ($rq) {
                    $rq->whereNull('stock_out_id');
                })
                ->orWhereExists(function ($sub) {
                    $sub->select(\DB::raw(1))
                        ->from('inventory_stock_out_items')
                        ->join('gate_pass_requests', 'gate_pass_requests.stock_out_id', '=', 'inventory_stock_out_items.stock_out_id')
                        ->whereColumn('gate_pass_requests.id', 'gate_pass_items.gate_pass_request_id')
                        ->whereColumn('inventory_stock_out_items.product_id', 'gate_pass_items.product_id')
                        ->where('inventory_stock_out_items.returnable', 1);
                })
                ->orWhereNotExists(function ($sub) {
                    $sub->select(\DB::raw(1))
                        ->from('inventory_stock_out_items')
                        ->join('gate_pass_requests', 'gate_pass_requests.stock_out_id', '=', 'inventory_stock_out_items.stock_out_id')
                        ->whereColumn('gate_pass_requests.id', 'gate_pass_items.gate_pass_request_id')
                        ->whereColumn('inventory_stock_out_items.product_id', 'gate_pass_items.product_id');
                });
            })
            ->where('gate_pass_request_id', $gp->id);

        $items = $missingQuery->get();

        // Returnable items A & B must be present
        $this->assertTrue($items->contains('product_id', $this->productA->id));
        $this->assertTrue($items->contains('product_id', $this->productB->id));

        // Non-returnable item C must be excluded
        $this->assertFalse($items->contains('product_id', $this->productC->id));
    }
}
