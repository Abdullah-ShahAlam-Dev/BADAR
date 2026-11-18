# Master Technical Audit & Architecture Roadmap: Inventory Returns & Inward Ecosystem
**Date:** 18 November 2026  
**System:** PMS Badar (c:\wamp64\www\pms_badar)  
**Branch:** `procurement-module`  
**Latest Baseline Commit:** `900bdd902` (*fix(gatepass): sync gate pass item return to warehouse stock and ledger*)

---

## Executive Summary & Problem Statement

In PMS Badar, the handling of **Returned Items** and **Inward Movements** has become fragmented across three competing, partially disconnected pathways:
1. **Dedicated Inventory Returns** (`/account/inventory-returns`)
2. **GatePass OUT Return Modal** (`/account/gate-pass/{id}`)
3. **Manual Stock In** (`/account/inventory-stock-ins/create` with Reason = `returned_item`)

This fragmentation causes serious business and accounting issues:
- Items returned at the security gate do not create a voucher in `inventory_returns`, leading to "Ghost Returns" that storekeepers cannot see on their main returns dashboard.
- Selecting `returned_item` on the Stock In page is dead/broken because it treats returned assets as new acquisitions and crashes with a duplicate serial number error.
- Business logic (serial status restoration, quantity validation, stock ledger updates, and parent voucher settlements) is duplicated across controllers.

**Objective:**  
Unify all return pathways under a single, centralized, enterprise-grade service: **`StockReturnService`**.

---

## 1. Codebase Writes to `inventory_returns` & `StockManagerService::addStock('return')`

### Static Code Analysis Results

| # | File Path | Method | Line | Operation | Reference Type | Writes to `inventory_returns`? |
| :--- | :--- | :--- | :--- | :--- | :--- | :---: |
| **1** | `Modules/Inventory/Http/Controllers/InventoryReturnController.php` | `store()` | **L-102** | `$return = new InventoryReturn();` | `RET-XXXX` | **YES** |
| **2** | `Modules/Inventory/Http/Controllers/InventoryReturnController.php` | `store()` | **L-193** | `InventoryReturnItem::create([...]);` | Child lines | **YES** |
| **3** | `Modules/Inventory/Http/Controllers/InventoryReturnController.php` | `store()` | **L-218** | `StockManagerService::addStock(..., 'return', ...)` | `RET-XXXX` | **YES** |
| **4** | `Modules/GatePass/Http/Controllers/GatePassApprovalController.php` | `recordReturn()` | **L-252** | `StockManagerService::addStock(..., 'return', ...)`<br>*(Also updates `inventory_stock_out_items.returned_quantity` and status at L232, and serials at L244. Only the `inventory_returns` write is missing)* | `GP-RET-XXXX` | **NO (MISSING)** |
| **5** | `Modules/Inventory/Http/Controllers/InventoryStockInController.php` | `store()` | **L-195** | `StockManagerService::addStock(..., 'stock_in', ...)` | `STKIN-XXXX` | **NO (MISSING)** |

**Key Finding:**  
`inventory_returns` table is written to in only ONE place in the entire codebase: `InventoryReturnController@store`.

---

## 2. Gaps: Stock Increases Without `inventory_returns` Record

### Gap A: GatePass Return (`GatePassApprovalController@recordReturn`)
- **What it updates:** `gate_pass_items.returned_quantity`, `gate_pass_item_returns`, `inventory_stock_out_items.returned_quantity`, serials `status = 'available'`.
- **Ledger/Stock:** Increments warehouse stock (`InventoryProductWarehouse`) and logs `+IN` transaction in `inventory_transactions` (type: `return`, ref: `GP-RET-XXXX`).
- **The Disconnect:** No row is inserted into `inventory_returns` or `inventory_return_items`.
- **Operational Impact:** When store officers audit `/account/inventory-returns`, GatePass returns are completely invisible.

### Gap B: Stock In Page (`InventoryStockInController@store` when `reason = 'returned_item'`)
- **What it updates:** `inventory_stock_ins`, `inventory_stock_in_items`.
- **Ledger/Stock:** Increments stock and logs `+IN` transaction, but with transaction type `stock_in` instead of `return`.
- **The Disconnect:** Does NOT create an `InventoryReturn`, does NOT link to any `stock_out_id` or `InventoryStockOutItem`, and does not reduce employee custody.
- **Operational Impact:** Creates unlinked "phantom stock" and fails for any serial-tracked product.

---

## 3. Step-by-Step Flow of `InventoryReturnController`

```
[1. Filter ISS Vouchers] ──> [2. AJAX getIssueItems] ──> [3. Quality Split (Good/Damaged/Missing)]
                                                                   │
┌──────────────────────────────────────────────────────────────────┘
▼
[4. Serial DB Status Update] ──> [5. Create RET-XXXX] ──> [6. Update ISS Item Totals] ──> [7. Restock Good Qty]
```

1. **ISS Pick (`create` L-48..55):**
   Queries `InventoryStockOut` where `status = 'issued'` and has items with `returnable = true` and `quantity > returned_quantity`.
2. **Dynamic Line Load (`getIssueItems` L-65..78):**
   AJAX fetches line items: product details, target warehouse, pending quantity, and serials currently in `status = 'issued'`.
3. **Quality & Quantity Split (`store` L-117..145):**
   Accepts `return_qty` (Good), `missing_qty`, and `damage_qty` per line. Validates that `totalAttempt <= remainingIssued`.
4. **Serial Status Migration (`store` L-165..190):**
   - `good` serials: `status = 'available'`, `warehouse_id = target_warehouse`, `stock_out_item_id = null`.
   - `damaged` serials: `status = 'damaged'`, `warehouse_id = target_warehouse`, `stock_out_item_id = null`.
   - `missing` serials: `status = 'missing'`, `warehouse_id = null`, `stock_out_item_id = null`.
5. **Voucher Generation (`store` L-102..114, L-193..201):**
   Creates `InventoryReturn` (`RET-XXXX`) header and child `InventoryReturnItem` records.
6. **Original Issue (ISS) Voucher Update (`store` L-203..215):**
   Increments `returned_quantity`, `missing_qty`, `damage_qty` on `InventoryStockOutItem`. Sets status to `returned` or `partial_returned`.
7. **Ledger & Stock Restock (`store` L-217..232):**
   Calls `StockManagerService::addStock()` ONLY for `return_qty` (Good condition). Damaged and missing quantities do NOT increase live warehouse inventory.
8. **Current Limitation:**
   Does not check or update linked GatePass requests (`GatePassRequest`).

---

## 4. Analysis of Stock In "Returned Item" (Why It Is Dead)

### Code Execution Trace (`InventoryStockInController@store` L-116..209):
1. Reason dropdown accepts `returned_item`.
2. Form presents generic manual rows (Warehouse, Product, Qty, Serials, Unit Cost).
3. If product has serial tracking enabled, lines 176–183 execute:
   ```php
   $duplicateSerials = InventoryProductSerial::where('product_id', $product->id)
       ->whereIn('serial_number', $serialsArray)
       ->pluck('serial_number')->toArray();

   if (!empty($duplicateSerials)) {
       throw new \Exception("Serial numbers already exist in the system for product '{$product->name}': " . implode(', ', $duplicateSerials));
   }
   ```

### Why It Fails:
1. **Fatal Duplicate Crash on Serials:** Returnable assets (laptops, tools, machinery) already exist in `inventory_product_serials` in `issued` state. The duplicate check treats them as new inputs and throws an unhandled exception.
2. **Disconnected Phantom Stock:** It lacks reference picking (`stock_out_id`). An item added here does not decrement employee responsibility on the original issue voucher.
3. **No Quality Assessment:** Cannot differentiate between good, missing, or damaged items.

---

## 5. GatePass IN vs GatePass OUT Return Modal

| Feature | GatePass OUT Return Modal | GatePass IN (`type = in`) |
| :--- | :--- | :--- |
| **Primary Purpose** | To log the physical re-entry of assets that left on a Returnable Outward Gate Pass and mark the pass **Completed / Closed**. | **[UNCONFIRMED / ON HOLD]** Independent Gate Pass In flow (Currently on hold; out of scope for returns). |
| **Parent Link** | Strongly linked to `GatePassRequest (type = out)` and `InventoryStockOut`. | Unlinked / Independent. |
| **Current Code State**| Functional (records `GP-RET-XXXX`, updates live stock via commit `900bdd902`). | **Incomplete / On Hold:** `GatePassController@store` has no line item persistence when `stock_out_id` is null. Skipped from return service scope. |
| **Operational Rule** | Items returning from a Returnable Outward Pass must be recorded against that pass to close the perimeter audit trail. | GatePass IN is NOT used for returnable outward asset returns. |

---

## 6. Proposed `StockReturnService` Architecture

### Specification
**Location:** `Modules/Inventory/Services/StockReturnService.php`

```php
namespace Modules\Inventory\Services;

use Illuminate\Support\Facades\DB;
use Modules\Inventory\Entities\InventoryReturn;
use Modules\Inventory\Entities\InventoryReturnItem;
use Modules\Inventory\Entities\InventoryStockOut;
use Modules\Inventory\Entities\InventoryStockOutItem;
use Modules\Inventory\Entities\InventoryProductSerial;
use Modules\GatePass\Entities\GatePassRequest;
use Modules\GatePass\Entities\GatePassItem;
use Modules\GatePass\Entities\GatePassItemReturn;
use Modules\GatePass\Entities\GatePassApprovalLog;
use App\Models\Product;
use Exception;

class StockReturnService
{
    /**
     * Centralized execution for all inventory return movements.
     *
     * @param int $stockOutId
     * @param array $items [[product_id, warehouse_id, return_qty, missing_qty, damage_qty, condition, serials]]
     * @param array $meta [date, channel ('store_return'|'stock_in'|'gate_pass'), remarks, attachment, gate_pass_id, user_id]
     * @return InventoryReturn
     */
    public static function processReturn(int $stockOutId, array $items, array $meta = []): InventoryReturn
    {
        return DB::transaction(function () use ($stockOutId, $items, $meta) {
            // 1. Validation & Lock: 
            //    - lockForUpdate() on stock_out_items
            //    - REJECT IMMEDIATELY if stock_out_item.returnable != 1 (Hard block)
            //    - Validate totalAttempt <= remainingIssued
            // 2. Serial status updates (available / damaged / missing)
            // 3. Create InventoryReturn (RET-XXXX) & InventoryReturnItems
            // 4. Update InventoryStockOutItem totals (returned, missing, damage) & status
            // 5. Restock Good Qty via StockManagerService::addStock('return')
            // 6. Auto-settle linked GatePass (if exists) & log approval log
            // 7. Return created voucher
        });
    }
}
```

### Error Handling & Exception Policy:
- **No Blanket `try-catch`:** Expected domain validation errors (e.g. over-return, non-returnable item, duplicate/invalid serial) throw standard `ValidationException` or descriptive domain exceptions that flash clean, user-friendly error banners back to the form.
- **Rollback on Unexpected Errors:** Unexpected database or system faults will cleanly trigger `DB::rollBack()`, write full traces to Laravel system logs, and prevent any partial state corruption.

### The 4 Security Locks & Concurrency Guards:
1. **Lock 1: Master Validation against `stock_out_items`:**
   Validation is NEVER computed against `gate_pass_items`. The single source of truth for remaining returnable balance is ALWAYS:
   `Remaining = stock_out_item.quantity - (returned_quantity + missing_qty + damage_qty)`.
   Items with `returnable != 1` are rejected immediately.
2. **Lock 2: Pessimistic Row Locking (`lockForUpdate()`):**
   `$stockOutItem = InventoryStockOutItem::where('id', $itemId)->lockForUpdate()->first();`
   Prevents concurrent race conditions if Guard and Storekeeper submit returns simultaneously.
3. **Lock 3: Atomic Dual-Counter Sync in Single Transaction:**
   Updates both `stock_out_items.returned_quantity` and `gate_pass_items.returned_quantity` within the exact same `DB::transaction()`.
4. **Lock 4: Live UI Quantity Bounds:**
   UI input `max` attribute dynamically binds to live remaining issued balance, preventing over-return attempts at the browser level.

### The 3 Invocation Points:
1. **`InventoryReturnController@store`:** Form submission from `/account/inventory-returns/create`.
2. **`InventoryStockInController@store`:** Form submission from `/account/inventory-stock-ins/create` when `reason === 'returned_item'`.
3. **`GatePassApprovalController@recordReturn`:** Form submission from GatePass OUT modal by security gate officers.

---

## 7. Edge Cases Matrix

| # | Edge Case | Business Rule | Current State | Target State in Service |
| :---: | :--- | :--- | :--- | :--- |
| **1** | **Partial Return** | Line item status = `partial_returned`; parent remains open for remaining balance. | Functional in Returns page. | Standardized: sets `partial_returned` on both stock out and gate pass items. |
| **2** | **Serial Tracked Items** | Serials switch status (`issued` $\rightarrow$ `available` / `damaged` / `missing`). No duplicate check. | Works in Returns; crashes in Stock In. | Centralized serial transition using IDs; duplicate creation avoided. |
| **3** | **Damaged / Missing Items** | Missing/Damaged must NOT increase live inventory balance. Serials marked accordingly. | Handled in Returns; basic in GatePass. | Standardized: Only `return_qty` (Good) increments stock; damaged/missing logged for audit/disposal. |
| **4** | **Over-Return** ($Qty > Issued$) | Hard validation exception: Return quantity cannot exceed outstanding issued quantity. | Handled in Returns & GatePass. | Centralized guard clause throwing descriptive exception. |
| **5** | **Non-Returnable Pass Return** | Return blocked strictly. No exception. Admin status override is a separate non-stock flow. | Stock Out enforces `returnable = 1`. Gate Pass ISS ka returnable flag kabhi write nahi karta (Phase 0 ke baad). Return Type server par derive hota hai, admin ke liye bhi locked. | Service verifies `returnable == 1` before allowing return. If false, hard reject. |
| **6** | **Mixed ISS (1+ Returnable, 1+ Non-Returnable)** | Header `Return Type` auto-derived. Return modal aur backend service sirf `returnable == 1` items par chalen. Non-returnable item ki expected date hamesha `null`. | GatePass loops previously forced all items to `returnable = 1` on admin save (Identified bug). | Phase 0 fixes this: zero write to ISS flags, Return modal disables input for non-returnable lines. |
| **7** | **Admin Date Extension** | Sirf Admin date extend kar sake (backend role check). Date sirf `returnable == 1` items par apply ho. Admin header return type ya ISS item returnable flag nahi badal sakta. | Admin previously had uncontrolled override on both type and items. | Backend verifies role; updates expected_return_date ONLY on returnable line items. Non-returnable lines remain untouched. |

---

## 8. Risk Matrix & Mitigation

| Risk ID | Risk Description | Severity | Mitigation Strategy |
| :---: | :--- | :---: | :--- |
| **R-1** | **Double Restocking:** An item returned at the gate is re-entered on the Stock In page. | **HIGH** | The first return immediately increments `InventoryStockOutItem.returned_quantity`. The second entry sees 0 pending quantity and is rejected. |
| **R-2** | **Missing Tracking Columns:** `inventory_returns` and `gate_pass_item_returns` lack cross-linking columns. | **MEDIUM** | Migration adding `source_channel`, `gate_pass_id` to `inventory_returns`, and `inventory_return_id` to `gate_pass_item_returns` (Nullable indexes, no rigid foreign keys). |
| **R-3** | **Stock In UI Regression:** Adding return picker disrupts normal `adjustment` entries. | **LOW** | Clean JS toggle: if Reason = `adjustment`, keep manual table; if Reason = `returned_item`, display ISS Reference Picker. |
| **R-4** | **Gate Pass Writes ISS Returnable Flag:** Mixed ISS mein non-returnable item ghalti se returnable ban sakta hai. | **HIGH** | Phase 0 fix (sync loop deletion + server-side derivation) aur service ke andar hard check `stock_out_item.returnable == 1`. |

---

## 9. Phased Implementation Roadmap

### Phase 0: Gate Pass Integrity Fix (Prerequisite) [STATUS: PENDING]
*(Must be completed and browser-verified before Phase 1, as the return service relies on clean returnable flags)*
- [ ] **Controller Sync Loops Deletion:** In `GatePassController@store` (L210–221) and `@update` (L397–410), permanently remove the loop that writes to `inventory_stock_out_items.returnable`. Gate Pass must NEVER modify the returnable flag of an issued Stock Out.
- [ ] **Server-Side Return Type Derivation:** In `GatePassController@store` and `@update`, strictly derive `gate_pass_requests.return_type` from database stock out items (`$stockOut->items->contains('returnable', 1) ? 'returnable' : 'non-returnable'`). Completely ignore `$request->return_type`.
- [ ] **Admin Date Extension Guard:** Backend check ensuring only Admin (`in_array('admin', user_roles())`) can update `expected_return_date`. Date update applies strictly to items where `returnable == 1`. Non-returnable items remain with `expected_return_date = null`.
- [ ] **UI Locking:** In `create.blade.php` and `edit.blade.php`, render `Return Type` as disabled / read-only for all users (including Admin). Auto-filled from ISS.
- [ ] **Return Modal Hardening:** In `show.blade.php`, non-returnable items display a disabled `<span class="badge badge-secondary">Non-Returnable</span>` with no quantity input box.
- [ ] **Approval Guard:** In `GatePassApprovalController@recordReturn`, add server-side validation rejecting any return submission on non-returnable items.
- [ ] **Automated Feature Test:** Create and run `tests/Feature/GatePassMixedReturnIntegrityTest.php` testing mixed ISS passes and date extension.
- [ ] **Browser Verification:** Manually test create, edit, and view of mixed Gate Passes in browser before starting Phase 1.

### Phase 1: Database & Central Service Foundation
- [ ] **Migration Rules:**
  - Create migration adding `source_channel` (string, `nullable()`, NO default string; `NULL` signifies Legacy / Unknown) and `gate_pass_id` (`nullable()`, unsignedBigInteger with standard index) to `inventory_returns` table.
  - Add `inventory_return_id` (`nullable()`, unsignedBigInteger with standard index) to `gate_pass_item_returns` table.
  - Strict Rule: Use **nullable indexes**, NOT foreign key constraints (prevents migration crashes on legacy or orphan data).
  - Ensure migration is idempotent using `Schema::hasColumn()` checks and includes a complete `down()` method.
- [ ] Create `Modules/Inventory/Services/StockReturnService.php` with atomic `processReturn()` logic and the 4 Concurrency Locks.

### Phase 2: Verification Baseline & Controller Refactoring
- [ ] **Step 2A: Browser Baseline Verification:** Test existing `InventoryReturnController` directly in browser (Partial return, serial items, damaged, missing) to capture baseline behavior.
- [ ] **Step 2B: Refactor to Central Service:** Shift `InventoryReturnController@store` to call `StockReturnService`.
- [ ] **Step 2C: Browser Post-Refactor Verification:** Re-verify all 4 test cases to ensure 100% parity.
- [ ] **Step 2D: GatePass Refactoring:** Refactor `GatePassApprovalController@recordReturn` to delegate to `StockReturnService`.

### Phase 3: Fulfill Tech Lead Requirement on Stock In Page
- [ ] Update `stock-in/create.blade.php`: Add ISS Reference Picker dropdown (active when Reason = `returned_item`) and reuse `/account/inventory-returns/get-issue-items/{id}` AJAX loader.
- [ ] Update `InventoryStockInController@store`: Route `reason === 'returned_item'` to `StockReturnService`.

### Phase 4: UI Enhancements & End-to-End Verification
- [ ] Update `inventory-returns/index.blade.php`: Display channel badges (`Gate Pass (GP-OUT-XXXX)` vs `Store / Warehouse`).
- [ ] End-to-end verification (Partial returns, serial items, damaged/missing items, and ledger accuracy).
