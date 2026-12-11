# Option A vs Option B — Architecture Impact Analysis

## Definitions
- **Option A (Single-Table Inheritance / ERPNext-style)**: Variants are rows in `products` with `parent_id` (nullable FK -> `products.id`), `is_template` (`tinyint(1)`), `has_variants` (`tinyint(1)`), and `variant_attributes` (JSON or normalized pivot).
- **Option B (Separate `product_variants` table)**: Templates live in `products`; variants live in `product_variants`, requiring `variant_id` (nullable FK) on every stock, ledger, procurement, and gate pass table.

## Impact Comparison Table

| Area / File | Option A (`products.parent_id`) | Option B (`product_variants` + `variant_id`) |
|---|---|---|
| **DB Schema (Inventory)** | **S** — 0 changes to `inventory_*` FK columns; `product_id` already points to `products.id` | **L** — Add `variant_id` to 7+ `inventory_*` tables + composite unique keys |
| **DB Schema (Procurement)** | **S** — 0 changes to 9 `procurement_*_items` tables | **L** — Add `variant_id` to all 9 `procurement_*_items` tables |
| **DB Schema (GatePass)** | **S** — 0 changes to `gate_pass_items` | **M** — Add `variant_id` to `gate_pass_items` & `GatePassBridgeService` |
| **`StockManagerService.php`** | **S** — Works out-of-the-box on `product_id`; add guard blocking `is_template=1` from stock moves | **L** — Every query, `firstOrCreate`, and `InventoryTransaction` must branch on `(product_id, variant_id)` |
| **`StockReturnService.php` & GatePass** | **S** — Zero regression risk to completed Gate Pass-Return linkage | **L** — Must rewrite return matching (`GatePassItem.php:53`) to include `variant_id` |
| **`ProductsDataTable.php` / `ProductController.php`** | **M** — Filter `is_template` / `parent_id` in list; variant generator on template save | **M** — Join `product_variants` for stock/SKU display |
| **Import / Export** | **S** — Existing `ProductsImport`/`ProductsExport` continue working; add optional `parent_sku` | **L** — Separate variant import/export pipelines |

## Recommendation
**Recommend Option A (`products.parent_id` + `is_template`)**.
- **Risk**: Low. Preserves 100% of existing `product_id` foreign keys across Inventory, Procurement, GatePass, and Reports.
- **Effort**: **M** overall (vs **XL** for Option B), with zero regression risk to the completed Gate Pass–Inventory Return linkage.
