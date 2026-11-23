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

---

### The Golden Rule of Stock Out Header Status (Zero Mutation Policy)
> [!CRITICAL]
> **`InventoryStockOut` Header Status MUST NEVER BE CHANGED ON RETURN (`status = 'issued'` is IMMUTABLE).**
> Under no circumstances should `StockReturnService` or any return workflow update `inventory_stock_outs.status` to `'returned'`, `'partial_returned'`, or any value other than `'issued'`.

**Why this rule is permanent and non-negotiable:**
1. **UI Blade Badge Breakdown:** Both `Modules/Inventory/Resources/views/stock-out/index.blade.php` (L94-107) and `show.blade.php` (L67-80) only define badge cases for:
   `pending_hod_approval`, `pending_store_approval`, `issued`, and `rejected`.
   Writing any status other than these (e.g. `returned` or `partial_returned`) causes the status badge to render **100% BLANK / EMPTY** on both the listing table and detail view.
2. **Index Filters:** The Stock Out index view filter dropdown (`InventoryStockOutController@index` L53) only filters by `issued`. Changing status causes returned issues to vanish from "Issued" filter results.
3. **Gate Pass Generation Gate:** `GatePassController@createFromStockOut` (L616) strictly checks:
   `if ($stockOut->status !== 'issued') { return Reply::error('Gate Pass can only be created for issued stock.'); }`
   Changing the header status locks out gate pass operations.
4. **Automated Return Reminders:** `SendInventoryAlertsCommand` (L87) queries `whereHas('stockOut', fn($q) => $q->where('status', 'issued'))` to send return reminders to employees. Mutating header status silently kills reminders for unreturned items.
5. **Dropdown Self-Sufficiency:** `InventoryReturnController@create` (L44) and `InventoryStockInController@create` (L107) filter selection dropdowns using:
   `whereRaw('quantity > (returned_quantity + missing_qty + damage_qty)')`
   at the item line level. Fully returned records naturally drop out of dropdown queries without touching the parent header.
6. **ERP Industry Standard (SAP / Oracle / Odoo):** Goods Issue (ISS) is an immutable issuance document. Return workflows are tracked via child line balances (`returned_quantity`) and dedicated return vouchers (`RET-XXXX`, `GP-RET-XXXX`), never by retroactively modifying the original issuance document header.

### The 3 Invocation Points:
1. **`InventoryReturnController@store`:** Form submission from `/account/inventory-returns/create`.
2. **`InventoryStockInController@store`:** Form submission from `/account/inventory-stock-ins/create` when `reason === 'returned_item'`.
3. **`GatePassApprovalController@recordReturn`:** Form submission from GatePass OUT modal by security gate officers.

---

## 7. Edge Cases Matrix

| # | Edge Case | Business Rule | Current State | Target State in Service |
| :---: | :--- | :--- | :--- | :--- |
| **1** | **Partial Return** | Line item status = `partial_returned`; parent ISS header status strictly remains `issued` (immutable). | Functional in Returns page. | Standardized: sets `partial_returned` on both stock out and gate pass items; ISS header untouched (`issued`). |
| **2** | **Serial Tracked Items** | Serials switch status (`issued` $\rightarrow$ `available` / `damaged` / `missing`). No duplicate check. | Works in Returns; crashes in Stock In. | Centralized serial transition using IDs; duplicate creation avoided. |
| **3** | **Damaged / Missing Items** | Missing/Damaged must NOT increase live inventory balance. Serials marked accordingly. | Handled in Returns; basic in GatePass. | Standardized: Only `return_qty` (Good) increments stock; damaged/missing logged for audit/disposal. |
| **4** | **Over-Return** ($Qty > Issued$) | Hard validation exception: Return quantity cannot exceed outstanding issued quantity. | Handled in Returns & GatePass. | Centralized guard clause throwing descriptive exception. |
| **5** | **Non-Returnable Pass Return** | Return blocked strictly. No exception. Admin status override is a separate non-stock flow. | Stock Out enforces `returnable = 1`. Gate Pass ISS ka returnable flag kabhi write nahi karta (Phase 0 ke baad). Return Type server par derive hota hai, admin ke liye bhi locked. | Service verifies `returnable == 1` before allowing return. If false, hard reject. |
| **6** | **Mixed ISS (1+ Returnable, 1+ Non-Returnable)** | Header `Return Type` auto-derived. Return modal aur backend service sirf `returnable == 1` items par chalen. Non-returnable item ki expected date hamesha `null`. | GatePass loops previously forced all items to `returnable = 1` on admin save (Identified bug). | Phase 0 fixes this: zero write to ISS flags, Return modal disables input for non-returnable lines. |
| **7** | **Admin Date Extension** | Sirf Admin date extend kar sake (backend role check). Date sirf `returnable == 1` items par apply ho. Admin header return type ya ISS item returnable flag nahi badal sakta. | Admin previously had uncontrolled override on both type and items. | Backend verifies role; updates expected_return_date ONLY on returnable line items. Non-returnable lines remain untouched. |
| **8** | **Full Return (100% Items Returned)** | Line item status = `returned`; parent ISS header status strictly remains `issued` (immutable). Parent ISS naturally drops out from Return & Stock-In dropdowns via `quantity > returned_quantity` check. Gate Pass auto-closes to `completed`. | Previously attempted to set parent header to `returned`, causing blank badge in UI. | Fixed (Commit `f372f6ab`): Header stays `issued`, items drop out via query calculation, UI badges stay green. |

---

## 8. Risk Matrix & Mitigation

| Risk ID | Risk Description | Severity | Mitigation Strategy |
| :---: | :--- | :---: | :--- |
| **R-1** | **Double Restocking:** An item returned at the gate is re-entered on the Stock In page. | **HIGH** | The first return immediately increments `InventoryStockOutItem.returned_quantity`. The second entry sees 0 pending quantity and is rejected. |
| **R-2** | **Missing Tracking Columns:** `inventory_returns` and `gate_pass_item_returns` lack cross-linking columns. | **MEDIUM** | Migration adding `source_channel`, `gate_pass_id` to `inventory_returns`, and `inventory_return_id` to `gate_pass_item_returns` (Nullable indexes, no rigid foreign keys). |
| **R-3** | **Stock In UI Regression:** Adding return picker disrupts normal `adjustment` entries. | **LOW** | Clean JS toggle: if Reason = `adjustment`, keep manual table; if Reason = `returned_item`, display ISS Reference Picker. |
| **R-4** | **Gate Pass Writes ISS Returnable Flag:** Mixed ISS mein non-returnable item ghalti se returnable ban sakta hai. | **HIGH** | Phase 0 fix (sync loop deletion + server-side derivation) aur service ke andar hard check `stock_out_item.returnable == 1`. |
| **R-5** | **Overwriting Stock Out Header Status:** Mutating `InventoryStockOut.status` to `returned` or `partial_returned` breaks UI badges (blank status in table), breaks index filters, and blocks gate pass creation. | **CRITICAL** | **Zero Mutation Policy in `StockReturnService` Step 5A:** Parent ISS header status is strictly immutable as `'issued'`. Return tracking is managed 100% at line-item and return voucher level. Verified by 47 automated tests. *(Commit: `f372f6ab`)* |

---

## 9. Phased Implementation Roadmap

### Phase 0: Gate Pass Integrity Fix (Prerequisite) [STATUS: COMPLETED - 20-Nov-2026]
*(Completed, tested, and verified on local environment across 3 atomic commits)*
- [x] **Controller Sync Loops Deletion:** In `GatePassController@store` and `@update`, permanently removed the loops that forcefully wrote `returnable = 1` to `inventory_stock_out_items`. ISS returnable flags are strictly immutable from Gate Pass. *(Commit: `ad5017034`)*
- [x] **Server-Side Return Type Derivation:** In `GatePassController@store` and `@update`, strictly derived `gate_pass_requests.return_type` directly from stock out items (`$stockOut->items->contains('returnable', 1)`). Request payload for return_type is completely ignored. *(Commit: `ad5017034`)*
- [x] **Admin Date Extension Guard:** Role check ensuring only Admin can update `expected_return_date`, locked to `>= approved_max_date` (enforced on backend and datepicker `minDate`). Date update writes strictly to returnable items (`returnable == 1`). Non-returnable items retain null dates. Audit logs (`date_extended`) added in both `store()` and `update()`. *(Commit: `ad5017034`)*
- [x] **UI Locking & Standardization:** In `create.blade.php` and `edit.blade.php`, `Return Type` is disabled / read-only for all users (including Admin). Expected Return Date is read-only for non-admin. *(Commit: `ad5017034`)*
- [x] **Mixed Pass Auto-Close Fix:** In `GatePassApprovalController@recordReturn`, `$allDone` verification loop filters for returnable items only, enabling mixed passes to auto-close to `completed` with `fully_returned` audit log once all returnable items are returned/settled. *(Commit: `ad5017034`)*
- [x] **HOD Returnable Date Validation:** In `InventoryStockOutController@hodApprove`, pre-validation guard enforces that any item with returnable toggle ON must have a valid `expected_return_date >= today` before any DB write; non-returnable items strictly keep null date. UI datepicker locked to `min="today"` with `required` attribute. *(Commit: `97e1fdbfe`)*
- [x] **Model Line-Level Returnable Helper:** Added `isReturnable()` to `InventoryStockOutItem` and `is_returnable_line` to `GatePassItem` with null-safe fallbacks for manual passes (`stock_out_id == null`), missing products, or data mismatches. *(Commit: `bd4f11687`)*
- [x] **Accessor & UI Hardening:** `GatePassItem::getPendingQuantityAttribute` returns `0.0` for non-returnable items. In `show.blade.php`, Items Tracking displays `<span class="badge badge-secondary">Non-Returnable</span>`, and the Return Modal completely excludes non-returnable rows. *(Commit: `bd4f11687`)*
- [x] **Guard Protection (Return & Settle):** In `GatePassApprovalController@recordReturn`, pre-validation guard rejects both `return_qty > 0` and `settle_qty > 0` on non-returnable items before transaction writes. *(Commit: `bd4f11687`)*
- [x] **SQL Query-Level Missing/Overdue Report Filter:** In `GatePassReportController`, replaced raw request-level query with subquery-level filtering (`whereExists` / `whereNotExists`) and eager loading (`request.stockOut.items`), completely eliminating non-returnable items from Missing / Overdue reports and preventing N+1 queries. *(Commit: `bd4f11687`)*
- [x] **Automated Feature Test Suite:** Maintained comprehensive 12-case test suite (`GatePassMixedReturnIntegrityTest.php` in `18-Nov` backup) verifying mixed ISS immutability, date extensions, rejection rollbacks, dual-line product handling, and report query accuracy.
- [x] **Browser & Database Verification:** Verified live database records (`ISS-00050`, `ISS-00051`, `GP #107`, `GP #108`, `GP #109`) and confirmed 0% false positives/negatives on `/account/gate-pass-report`.

### Phase 1: Database & Central Service Foundation [STATUS: CREATED - NOT WIRED, NOT TESTED] *(Commit: `736fa2e45`)*
- [x] **Migration Rules & Schema Standards:**
  - File: `Modules/Inventory/Database/Migrations/2026_11_20_000001_add_cross_channel_tracking_to_returns_tables.php`
  - Add `source_channel` (`string`, `nullable()`, NO default string; `NULL` signifies Legacy / Unknown; allowed values: `'inventory_return'`, `'gate_pass'`, `'stock_in'`) and `gate_pass_id` (`unsignedBigInteger`, `nullable()`, standard index) to `inventory_returns` table.
  - Add `inventory_return_id` (`unsignedBigInteger`, `nullable()`, standard index) to `gate_pass_item_returns` table.
  - **Strict Constraint:** Use **nullable indexes**, NEVER foreign key constraints (`->foreign()` is strictly prohibited to prevent migration crashes on legacy or orphan data).
  - **Idempotency:** Enforce `if (!Schema::hasColumn('...', '...'))` checks on both `up()` and `down()` methods.
  - **Zero Data Backfill / Zero Destructive DDL:** Do not drop tables, alter existing column types, or run destructive backfill queries.
- [x] Create `Modules/Inventory/Services/StockReturnService.php` with atomic `processReturn()` logic and the 4 Concurrency Locks. (Hardened with deterministic fallback matching and already-closed GatePass handling). *(Commit: `736fa2e45`)*

### Phase 3: Fulfill Tech Lead Requirement on Stock In Page [STATUS: COMPLETED - 20-Nov-2026] *(Commit: `7cc471b0e`)*
- [x] **Dynamic Stock In UI Separation:** In `stock-in/create.blade.php`, added `#issue-reference-group` and `#return-items-wrapper`. When Reason is switched to `returned_item`, the manual adjustment table and its inputs are dynamically hidden and `disabled` (`prop('disabled', true)`), preventing form payload pollution. When Reason is `adjustment`, the return table is hidden and disabled, leaving existing adjustment flows 100% untouched.
- [x] **ISS AJAX Integration:** Integrated `/account/inventory-returns/get-issue-items/{id}` route dynamically into Stock In. Table rows pass `return_items[${index}][stock_out_item_id]` along with line-by-line `return_qty`, `damage_qty`, `missing_qty`, `condition`, and serial details.
- [x] **Controller Pre-Validation Branching:** In `InventoryStockInController@store`, branched conditionally before generic adjustment validation. If `reason === 'returned_item'`, validates `stock_out_id` and `return_items[...]` payload and routes directly to `StockReturnService::processReturn` with `source_channel = 'stock_in'`. Returns `Reply::redirect` displaying the newly created `RET-XXXXX` voucher number.
- [x] **Domain Exception Isolation:** Created `Modules\Inventory\Exceptions\StockReturnException`. Controller strictly catches `StockReturnException` and displays clean error alerts (`Reply::error`), while unexpected system errors bubble up without blanket swallowing.
- [x] **Strict Line Scoping & Serial Ownership Guards:** In `StockReturnService`, enforced that `stock_out_item_id` must strictly belong to the given `stock_out_id` (blocking cross-voucher line tampering), enforced that all returnable serials are in `issued` status and belong to that line item, and resolved warehouse IDs strictly from database records.
- [x] **Comprehensive Automated Verification:** Verified with 21-case test suite (`StockInReturnServiceTest.php` in `18-Nov` backup) verifying partial return, serial status transition (`issued` -> `available`), non-returnable line rejection, over-return rejection, cross-ISS tampering rejection, unowned serial rejection, and controller simulation with clean database rollback.

### Phase 2: Verification Baseline & Controller Refactoring
- [x] **Step 2A: Browser Baseline Verification:** Captured baseline behavior across partial returns, serial transitions, damaged, and missing items.
- [x] **Step 2B: Refactor to Central Service [STATUS: COMPLETED - 21-Nov-2026] *(Commit: `dd223a714`)*:** Shifted `InventoryReturnController@store` to lean delegator calling `StockReturnService::processReturn` with `source_channel = 'inventory_return'`. Auto-settles linked open Gate Passes with same-product disambiguation guard and quantity capping.
- [x] **Step 2C: Post-Refactor Verification:** Verified parity across returns, serials, and auto-settle workflows.
- [x] **Step 2D: GatePass Refactoring [STATUS: COMPLETED - 20-Nov-2026] *(Commits: `b09a2d910`, `9265b7ca6`)*:** Refactored `GatePassApprovalController@recordReturn` to delegate to `StockReturnService`.
  - When Gate Pass is linked to an ISS (`stock_out_id` present), validates lines against `stock_out_items`, creates `GatePassReturn` (`GP-RET-XXXX`), invokes `StockReturnService::processReturn` with `source_channel = 'gate_pass'`, cross-links `GatePassItemReturn` to both `return_id` and `inventory_return_id`, and logs linked voucher in `GatePassApprovalLog`.
  - When Gate Pass is manual (`stock_out_id` is null), preserves existing manual return fallback.
  - Aligned return voucher naming and ledger references (`inventory_returns.return_number` and `inventory_transactions.reference_number`) to `GP-RET-YYYY-XXXX` when channel is `gate_pass`, while maintaining `RET-XXXX` for store returns.
  - Verified with 12-case automated test suite (`GatePassReturnWireTest.php` in `20-Nov` backup) with 100% assertions passing.
- [x] **Step 2E: StockOut Header Status Immortality & ERP Standard Alignment [STATUS: COMPLETED - 22-Nov-2026] *(Commit: `f372f6ab`)*:**
  - Removed all mutations to `InventoryStockOut.status` inside `StockReturnService` Step 5A. Parent ISS header status is preserved permanently as `'issued'`.
  - Eliminates blank status badge bug on `stock-out/index.blade.php` and `show.blade.php`.
  - Preserves GatePass generation and automated inventory reminder alerts.
  - Verified with 47-assertion master test suite (`MasterEndToEndReturnIntegrityTest.php` in `22-Nov` backup) covering initial state, Gate Pass returns, Store returns, Stock In returns, damage/missing settlements, and security tampering rejection.
- [x] **Step 2F: Dead Code Cleanup in GatePass Approval Controller [STATUS: COMPLETED - 22-Nov-2026] *(Commit: `7c5bcfa1`)*:**
  - Removed unreachable dead code blocks in `GatePassApprovalController@recordReturn` Branch 2 (the dead `if ($gatePass->stock_out_id)` check and redundant stock increment).
  - Kept manual Gate Pass fallback clean and isolated.
- [x] **Step 2G: Cross-Module Safety & Graceful Decoupling Guards [STATUS: COMPLETED - 23-Nov-2026] *(Commit: `da063b0a`)*:**
  - Added `class_exists(GatePassRequest::class)` guards in `StockReturnService.php` at Line 93 (GatePass resolution) and Line 420 (Step 5B GatePass auto-close).
  - Ensures if GatePass module is uninstalled, disabled, or removed, Inventory Store Returns and Stock In returns continue processing warehouse inventory without crashing.
  - Verified with 59 automated test assertions passing 100%.

### Phase 4: UI Enhancements & End-to-End Verification
- [ ] Update `inventory-returns/index.blade.php`: Display channel badges (`Gate Pass (GP-OUT-XXXX)` vs `Store / Warehouse`).
- [ ] End-to-end verification (Partial returns, serial items, damaged/missing items, and ledger accuracy).

### Phase 5: Date, Time & Timezone Worksuite Core Alignment
- [ ] **Objective:** Align all Gate Pass timestamp and date presentations with Worksuite core settings (`company()->timezone`, `company()->time_format`, `company()->date_format`) replacing hardcoded formats and eliminating UTC timezone mismatch.
- [ ] **Scope & Target Locations:**
  1. `Modules/GatePass/Resources/views/ajax/show.blade.php` (Line 468): Approval History badge format from hardcoded `format('H:i')` to `->timezone(company()->timezone)->translatedFormat(company()->time_format)`.
  2. `Modules/GatePass/Resources/views/ajax/show.blade.php` (Line 472): Approval History date from `format(company()->date_format)` to `->timezone(company()->timezone)->translatedFormat(company()->date_format)`.
  3. `Modules/GatePass/Resources/views/ajax/show.blade.php` (Line 440): Returned & Settled Items History table from `format(company()->date_format . ' H:i')` to `->timezone(company()->timezone)->translatedFormat(company()->date_format . ' ' . company()->time_format)`.
  4. `Modules/GatePass/Resources/views/ajax/show.blade.php` (Line 162): Child Return Entries table from hardcoded `format('d M Y, h:i A')` to `->timezone(company()->timezone)->translatedFormat(company()->date_format . ' ' . company()->time_format)`.
  5. `Modules/GatePass/Resources/views/print.blade.php` (Line 137): Print footer from `now()->format('d-M-Y H:i')` to `now()->timezone(company()->timezone)->translatedFormat(company()->date_format . ' ' . company()->time_format)`.

