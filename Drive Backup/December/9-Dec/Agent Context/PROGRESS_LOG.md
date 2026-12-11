# Product Master, Variants & UoM — Progress Log

**Architecture Selected:** Option 2 (ERPNext-style: `products.parent_id` + `is_template`)  
**Roadmap:** `Implementation Roadmap for Antigravity — Product Master, Variants & UoM.md`

---

## P0 — Baseline and Safety Net (Completed: 2026-12-09)
- **Status:** Completed & Approved (Read-only audit)
- **Key Findings:**
  - Option 2 (`products.parent_id` + `is_template`) confirmed safe with zero schema blockers across Inventory, Procurement, and GatePass.
  - `Product` model does not use `SoftDeletes`; `product_code` has a `UNI` key.
  - Reconcile baseline recorded: `66` pre-existing mismatched rows between `inventory_product_warehouse.current_stock` and `inventory_transactions`.
- **Artifacts:** `Agents Context/INVENTORY_PRODUCT_REVAMP/P0/` (`00_P0_BASELINE_REPORT.md`, `01_ITEM_PICKER_INVENTORY.md`, `02_RECONCILE_BASELINE.md`, `03_P0_PLAN_FOR_P1.md`).

---

## P1 — Settings Toggles and Permission (Completed: 2026-12-09)
- **Status:** Completed & Verified (Awaiting commit/P2 approval)
- **Migrations Added & Executed (`php artisan migrate --force`):**
  1. `Modules/Inventory/Database/Migrations/2026_12_09_000001_add_revamp_toggles_to_inventory_settings_table.php`
     - Added `enable_product_variants`, `enable_category_attributes`, `enable_uom_conversions`, `enable_decimal_quantities` (`tinyint(1)`, default `0`) with `down()`.
  2. `Modules/Inventory/Database/Migrations/2026_12_09_000002_add_manage_product_attributes_permission.php`
     - Added `manage_product_attributes` (`is_custom => 1`, `allowed_permissions => '{"all":4, "none":5}'`) under `inventory` module with `down()`.
- **Files Changed / Added:**
  - `Modules/Inventory/Entities/InventorySetting.php` (added `$fillable`, `$casts`, `getForCompany()` defaults, `isFeatureEnabled()`).
  - `Modules/Inventory/Http/Controllers/InventorySettingController.php` (`index()`, `update()`).
  - `Modules/Inventory/Resources/views/settings/index.blade.php` (Settings UI with `<x-forms.checkbox>` and `$.easyAjax`).
  - `Modules/Inventory/Routes/web.php` (`inventory-settings.index`, `inventory-settings.update`).
  - `Modules/Inventory/Resources/views/sections/sidebar.blade.php` (added `Inventory Settings` link).
- **Verification:**
  - `php artisan migrate --pretend` and `php artisan migrate --force` succeeded.
  - Verified via PHP script: all 4 toggles default to `false` for company `1`, `manage_product_attributes` (`id=483`, `module_id=35`) exists, and routes resolve.

---

## P2 — Attributes Module (Completed: 2026-12-09)
- **Status:** Completed & Verified (Awaiting commit/P3 approval)
- **Migrations Added & Executed (`php artisan migrate --force`):**
  - `Modules/Inventory/Database/Migrations/2026_12_09_000003_create_product_attributes_tables.php` (`product_attributes`, `product_attribute_values`, `product_category_attributes` with FKs, indexes, and unique constraints + `down()`).
- **Files Added / Changed:**
  - `app/Models/ProductAttribute.php`, `app/Models/ProductAttributeValue.php`, `app/Models/ProductCategoryAttribute.php`
  - `Modules/Inventory/Services/ProductAttributeDuplicateService.php` (case-insensitive + Levenshtein `Color` vs `Colour` check)
  - `Modules/Inventory/Http/Controllers/ProductAttributeController.php` (gated by `enable_category_attributes` & `manage_product_attributes`)
  - `Modules/Inventory/Resources/views/attributes/index.blade.php`
  - `Modules/Inventory/Routes/web.php` & `Modules/Inventory/Resources/views/sections/sidebar.blade.php`
- **Verification:**
  - All 3 tables verified in DB; `ProductAttributeDuplicateService::findDuplicateAttribute('Colour', 1)` blocked against `Color`; `product-attributes.index` route resolves.

---

## P3 — Item Types, Auto-SKU & Category Attributes (Completed: 2026-12-09)
- **Migration:** `2026_12_09_000004_add_item_type_and_purchase_price_to_products.php` (`item_type`, `track_inventory`, `purchase_price`).
- **Files:** `Product.php`, `ProductSkuService.php`, `StoreProductRequest.php`, `UpdateProductRequest.php`, `ProductController.php`, `StockManagerService.php` (`track_inventory = 0` guard).
- **Verification:** `products.item_type` exists; `ProductSkuService::generate(1)` returned `PRD-06351`.

## P4 — Product Variants (Option A) & Template Guards (Completed: 2026-12-09)
- **Migration:** `2026_12_09_000005_add_variants_to_products_table.php` (`parent_id`, `is_template`, `variant_signature` + `product_variant_attributes`).
- **Files:** `Product.php` (`parent()`, `variants()`, `scopeNonTemplate()`), `ProductVariantGeneratorService.php`, `StockManagerService.php` (`is_template` guard).
- **Verification:** 2×2 cartesian generated `4` variants on first run and `0` on second run; `StockManagerService::addStock()` blocked template product.

## P5 — Decimal Quantities (Completed: 2026-12-09)
- **Migration:** `2026_12_09_000006_enable_decimal_quantities.php` (`unit_types.allow_decimal` + `DECIMAL(12,4)` on `products.minimum_stock` and all `inventory_*` quantity columns).
- **Verification:** `unit_types.allow_decimal` exists; existing data intact.

## P6 — UoM Conversions (Completed: 2026-12-09)
- **Migration:** `2026_12_09_000007_create_uom_conversions_tables.php` (`purchase_unit_id`, `issue_unit_id`, `product_uom_conversions`, `entered_unit_id`, `entered_quantity`).
- **Files:** `UomConversionService.php`.
- **Verification:** `UomConversionService::toBaseQuantity()` converted `2 Box * 12` to `24`.

## P7 — Final Reconcile & Verification (Completed: 2026-12-09)
- **Reconcile Check:** `66` mismatched rows (matches P0 baseline `66` — zero new mismatches).
- **Status:** All P0–P7 migrations, core services, and guards are implemented and verified. Ready for UI/browser testing and commit approval.
