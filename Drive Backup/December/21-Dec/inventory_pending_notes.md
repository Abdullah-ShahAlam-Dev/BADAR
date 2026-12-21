# Inventory Module — Pending Audit & Polish Notes (21-Dec)

## 1. Quantity Decimal / Float Formatting
Database columns use `DECIMAL(12,4)` (from migration `2026_12_09_000006_enable_decimal_quantities.php`).
- **`Modules/Inventory/DataTables/AdjustmentsDataTable.php` (line 41):**
  Currently uses `(int) $row->quantity` — truncates decimals (e.g. `2.5` displays as `2`). Change to `(float) $row->quantity`.
- **`Modules/Inventory/DataTables/OpeningStockDataTable.php` (line 31):**
  Currently uses `number_format((float) $row->quantity, 0)` — rounds decimals (e.g. `2.5` displays as `3`). Change to `(float) $row->quantity`.
- **`Modules/Inventory/Resources/views/scanner/index.blade.php` (line 219):**
  Currently outputs `${item.current_stock}` directly in JS — wrap in `parseFloat(item.current_stock)` to strip `.0000`.
- **`Modules/Inventory/Resources/views/ledger/index.blade.php` (lines 149-152):**
  `$tx->in_qty`, `$tx->out_qty`, `$tx->running_balance` still print raw `.0000` (will be handled when migrating `inventory-ledger` to Yajra DataTables).

*(Note: `stock-in/show.blade.php`, `stock-out/show.blade.php`, `returns/show.blade.php`, and all 6 `Reports/*DataTable.php` already use `(float)`.)*

---

## 2. DataTable Column Titles (`D T Row Index` Heading)
In `getColumns()`, Core Worksuite (`app/DataTables/ProductsDataTable.php`) specifies `'title' => '#'` on `DT_RowIndex` and `'title' => ...` on columns. Without `'title'`, Yajra renders `DT_RowIndex` as `"D T Row Index"`.
Files to update:
- `Modules/Inventory/DataTables/WarehousesDataTable.php`
- `Modules/Inventory/DataTables/StockInDataTable.php`
- `Modules/Inventory/DataTables/StockOutDataTable.php`
- `Modules/Inventory/DataTables/ReturnsDataTable.php`
- `Modules/Inventory/DataTables/AssetsDataTable.php`
- `Modules/Inventory/DataTables/AdjustmentsDataTable.php`
- `Modules/Inventory/DataTables/Reports/*.php` (all 6 report DataTables)

---

## 3. `OpeningStock` Remaining UX Items
- **Duplicate DOM IDs:** `opening-stock/index.blade.php` filters and `opening-stock/ajax/create.blade.php` modal both use `#warehouse_id` and `#product_id`. Scope modal selectors to `#opening-stock-form` or use unique IDs.
- **Lock/Unlock UX:** When `inventory_opening_locked` is `true`, "Add Opening Stock" is hidden on `index.blade.php`, and `#toggle-lock-btn` is only inside `ajax/create.blade.php`, so an admin cannot unlock from the index page.

---

## 4. `StockOutDataTable` Status Style (Optional Worksuite Alignment)
- Currently preserves the original 4 pill badges (`Pending HOD`, `Pending Store`, `Issued`, `Rejected`) and `--` for `default`.
- Can be aligned later to Core Worksuite dot + text style (`<i class="fa fa-circle mr-1 ... f-10"></i>`).

---

## 5. Remaining Pages Not Yet on Yajra DataTables
- **`inventory-ledger`** (`/account/inventory-ledger`) — `Stock Ledger` (with `Closing Balance` when filtered by product) + `Document Edit History` tabs.
- **Other Modules without `DataTables/` folder:** `Procurement`, `GatePass`, `WorkOrder`.
