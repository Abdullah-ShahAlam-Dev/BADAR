# Inventory & Product Module — Read-Only Audit Report

## A. Schema Audit (`products`, `unit_types`, `inventory_*`)

### 1. Core Product & Lookup Tables (Live DB Schema)
- **`products`**:
  - `id` (`int unsigned`, PRI, auto_increment)
  - `product_code` (`varchar(191)`, NULL, UNI)
  - `company_id` (`int unsigned`, NULL, MUL)
  - `name` (`varchar(191)`, NOT NULL)
  - `brand` (`varchar(191)`, NULL)
  - `condition_id` (`bigint unsigned`, NULL, MUL)
  - `barcode_qr_code` (`varchar(191)`, NULL)
  - `price` (`varchar(191)`, NOT NULL) — *Worksuite legacy string type*
  - `taxes` (`varchar(191)`, NULL) — *JSON array of tax IDs*
  - `allow_purchase`, `downloadable` (`tinyint(1)`, NOT NULL, default `'0'`)
  - `category_id`, `sub_category_id`, `warehouse_id`, `preferred_vendor_id`, `unit_id` (`bigint unsigned`, NULL, MUL)
  - `minimum_stock` (`int`, NOT NULL, default `'0'`) — **INTEGER**
  - `status` (`varchar(191)`, NOT NULL, default `'active'`)
  - `has_serial_tracking` (`tinyint(1)`, NOT NULL, default `'0'`)
- **`product_category`**: `id`, `company_id`, `category_name` (`varchar(191)`).
- **`product_sub_category`**: `id`, `company_id`, `category_id` (`bigint unsigned`), `category_name` (`varchar(191)`).
- **`product_brands`**: `id`, `company_id`, `brand_name` (`varchar(191)`).
- **`product_conditions`**: `id`, `company_id`, `condition_name` (`varchar(191)`).
- **`unit_types`**: `id`, `company_id`, `unit_type` (`varchar(191)`), `default` (`tinyint(1)`). *No `allow_decimal` column exists yet.*

### 2. Inventory Tables (Live DB Schema)
All quantity columns across `Modules/Inventory` are **`int`** (blocking decimal quantities for kg, m, L):
- `inventory_product_warehouse.current_stock` (`int`, NOT NULL, default `'0'`)
- `inventory_transactions.in_qty`, `out_qty` (`int`, NOT NULL, default `'0'`)
- `inventory_stock_in_items.quantity` (`int`, NOT NULL)
- `inventory_stock_out_items.quantity`, `returned_quantity`, `missing_qty`, `damage_qty` (`int`, NOT NULL)
- `inventory_return_items.quantity`, `missing_qty`, `damage_qty` (`int`, NOT NULL)
- `inventory_adjustments.quantity` (`int`, NOT NULL)
- `inventory_settings`: `id`, `company_id`, `inventory_opening_locked` (`tinyint(1)`, default `'0'`).

### 3. Validation & UI Decimal Blockers
- **Controllers/Requests**:
  - `app/Http/Requests/Product/StoreProductRequest.php:47` & `UpdateProductRequest.php:47`: `'minimum_stock' => 'required|integer|min:0'`
  - `Modules/Inventory/Http/Controllers/InventoryProductController.php:76,130`: `'minimum_stock' => 'required|integer|min:0'`
  - `Modules/Inventory/Http/Controllers/InventoryAdjustmentController.php:64`: `'quantity' => 'required|integer|min:1'`
  - `Modules/Inventory/Http/Controllers/InventoryOpeningStockController.php:49`: `'quantity' => 'required|integer|min:1'`
  - `Modules/Inventory/Http/Controllers/InventoryStockInController.php:207`: `'items.*.quantity' => 'required|integer|min:1'`
  - `Modules/Inventory/Http/Controllers/InventoryReturnController.php:88-90`: `'items.*.return_qty|missing_qty|damage_qty' => 'required|integer|min:0'`

---

## B. Product Module Audit
- **Model**: `app/Models/Product.php:87-120` uses `HasCompany`, `HasFactory`, `CustomFieldsTrait`, and `InventoryProductTrait` (`Modules/Inventory/Traits/InventoryProductTrait.php:11-73`).
- **Controller**: `app/Http/Controllers/ProductController.php:70-160` handles `create` and `store` using `products.ajax.create`, `StoreProductRequest`, and `user()->permission('add_product')`.
- **Observer**: `app/Observers/ProductObserver.php:13-38` auto-sets `company_id`, `added_by`, `last_updated_by`, and calls `UnitTypeSaveTrait::unitType($product)`.
- **Import/Export**: `app/Imports/ProductsImport.php`, `app/Exports/ProductsExport.php`, `app/DataTables/ProductsDataTable.php` all operate directly on `products` flat rows.

---

## C. Identity Usage
Every stock, ledger, procurement, and gate pass table identifies items strictly by `product_id` (`int unsigned` FK to `products.id`):
- **Inventory**: `inventory_product_warehouse`, `inventory_transactions`, `inventory_stock_in_items`, `inventory_stock_out_items`, `inventory_return_items`, `inventory_adjustments`, `inventory_product_serials`.
- **Procurement**: `DemandRequestItem`, `ProcurementPrItem`, `ProcurementRfqItem`, `ProcurementQuotationItem`, `ProcurementCsItem`, `ProcurementPoItem`, `ProcurementGrnItem`, `ProcurementInspectionItem`, `ProcurementInvoiceItem`.
- **GatePass**: `GatePassItem` (`product_id` -> `Product::class`, `GatePassBridgeService.php:93`).

---

## D. Stock Engine
- `Modules/Inventory/Services/StockManagerService.php:19-175`:
  - `addStock()` enforces Warehouse Rule (D4) (`lines 31-38`), updates `inventory_product_warehouse` via `firstOrCreate` (`lines 46-51`), inserts `InventoryProductSerial` (`lines 54-66`), writes `InventoryTransaction` (`lines 69-82`), and logs `InventoryAuditLog` (`lines 88-102`).
  - `removeStock()` checks `inventory_product_warehouse.current_stock >= $quantity` (`lines 132-141`), deducts stock (`lines 144-145`), updates serials to `issued` (`lines 148-155`), and writes `InventoryTransaction` (`lines 158-170`).
  - **Concurrency gap**: Neither `addStock()` nor `removeStock()` uses `->lockForUpdate()` on `InventoryProductWarehouse`.
  - **UoM hook point**: `StockManagerService::addStock()` and `removeStock()` are the single choke points where UoM conversion to base quantity should occur.

---

## E. Procurement & GatePass Integration
- `Modules/Procurement/Services/DemandRequestFulfillmentService.php:10,124` calls `StockManagerService::removeStock()`.
- `Modules/GatePass/Services/GatePassBridgeService.php:93` and `GatePassItem.php:33,53` link `product_id` and `InventoryReturn` via `StockReturnService`.

---

## F. UI Patterns (`resources/views/products/ajax/create.blade.php`)
- Uses `<x-forms.*>` components, `select-picker` (`bootstrap-select` with `data-live-search="true"`), and `$.easyAjax` for form submission and dependent dropdowns (`#product_category_id` change -> `#sub_category_id` refresh at `lines 358-380`).
- Inline add-button popup pattern: `#add-category` (`line 57, 474`) and `#add-unit-type` (`line 132, 498`) open a modal via `MODAL_LG` / `$.ajaxModal`, save to DB, and refresh the `select-picker`.

---

## G. Settings & Permissions
- `Modules/Inventory/Entities/InventorySetting.php:8-33` provides per-company DB settings (`getForCompany($companyId)`), currently storing `inventory_opening_locked`.
- Product permissions use Worksuite's `user()->permission('add_product')` (`ProductController.php:70`).

---

## H. Data Quality (Read-Only Live DB Snapshot)
- Total products: **4,092**
- Missing `product_code`: **0**
- Missing `barcode_qr_code`: **4,092** (100%)
- Missing `unit_id`: **3,115** (76.1%)
- Missing `category_id`: **3,239** (79.2%)
- Duplicate case-insensitive product names / categories / unit_types: **0**

---

## I. Gap Matrix vs 7 Business Goals
| Goal | Current Status | Key Gap |
|---|---|---|
| 1. Category tree (deeper than 2 levels) | **Incomplete** | Only 2-level (`product_category` -> `product_sub_category`) |
| 2. SKU (auto-generate + barcode) | **Incomplete** | `product_code` exists, no auto-gen; `barcode_qr_code` 100% empty |
| 3. Variations (template -> variants) | **Missing** | Flat `products` table only |
| 4. Category-driven attributes + inline add | **Missing** | No attribute/value schema or category mapping |
| 5. UoM conversions & decimal qty | **Defective / Missing** | All qty columns `int`; no `allow_decimal` or conversion table |
| 6. Item types (`stockable`, `service`, etc.) | **Missing** | No `item_type` or `track_inventory` flag |
| 7. End-to-end flow (Stock/GP/Procurement) | **Regression-test-needed** | All flows assume flat `product_id` |
