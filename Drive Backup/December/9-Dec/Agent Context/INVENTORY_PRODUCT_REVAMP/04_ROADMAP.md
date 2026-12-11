# Implementation Roadmap (P0–P5)

> **Note**: PHPUnit is broken project-wide; validate each phase with `php artisan` / read-only PHP verification scripts and browser checks.

## Phase P0: Foundation, Settings Toggles & Decimal Quantities
- **Migrations (Additive)**:
  - Add `enable_product_variants`, `enable_category_attributes`, `enable_uom_conversions`, `enable_decimal_quantities` (all `tinyint(1)` default `0`) to `inventory_settings`.
  - Add `allow_decimal` (`tinyint(1)` default `0`) to `unit_types`.
  - Widen `int` quantity columns in `inventory_product_warehouse`, `inventory_transactions`, `inventory_stock_in_items`, `inventory_stock_out_items`, `inventory_return_items`, `inventory_adjustments`, and `products.minimum_stock` to `decimal(12,4)`.
- **Touched Files**: `InventorySetting.php`, `StockManagerService.php` (add `lockForUpdate()`), validation rules when `allow_decimal` is enabled.
- **Estimate**: 2–3 days.

## Phase P1: Item Types, SKU Auto-Gen & Barcode
- **Migrations**: Add `item_type`, `track_inventory`, `purchase_price` to `products`.
- **Touched Files**: `ProductController.php`, `StoreProductRequest.php`, `UpdateProductRequest.php`, `products/ajax/create.blade.php`.
- **Estimate**: 2 days.

## Phase P2: Category Tree & Category-Driven Attributes + Inline Add
- **Migrations**: Add `parent_id` to `product_category`; create `product_attributes`, `product_attribute_values`, `product_category_attributes`; add `manage_product_attributes` permission.
- **Touched Files**: `ProductCategoryController.php`, new `ProductAttributeController.php`, `products/ajax/create.blade.php` (reusing `#add-unit-type` modal pattern + duplicate detection).
- **Estimate**: 3–4 days.

## Phase P3: Product Variations (Option A: `parent_id` + `is_template`)
- **Migrations**: Add `parent_id`, `is_template` to `products`; create `product_variant_attributes`.
- **Touched Files**: `Product.php`, `ProductController.php`, `ProductsDataTable.php`, `StockManagerService.php` (block `is_template=1` from stock moves).
- **Estimate**: 3–4 days.

## Phase P4: UoM Conversions
- **Migrations**: Add `purchase_unit_id`, `issue_unit_id` to `products`; create `product_uom_conversions`.
- **Touched Files**: `StockManagerService.php` (convert to base UoM on `addStock`/`removeStock`), Stock In/Out/GRN views.
- **Estimate**: 3 days.

## Phase P5: End-to-End Regression & Data Cleanup
- **Regression Checklist**:
  - Gate Pass <-> Inventory Return linkage (`GatePassBridgeService`, `StockReturnService`, serial returns).
  - Procurement PR -> RFQ -> CS -> PO -> GRN -> `StockManagerService::addStock`.
  - `ProductsImport` / `ProductsExport` / `ProductsDataTable`.
- **Estimate**: 2 days.
