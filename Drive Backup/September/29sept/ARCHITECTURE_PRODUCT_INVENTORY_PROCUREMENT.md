# DEVELOPER ARCHITECTURE & RELATIONSHIP DOCUMENTATION
## Native Product Management, Inventory Module & Procurement Module

**System:** PMS Badar  
**Codebase Path:** `c:\wamp64\www\pms_badar`  
**Database:** MySQL / MariaDB  
**Status:** Complete Technical Audit & Architecture Map  

---

## 1. Single Source of Truth — Product

### Authoritative Model & Database Table
* **Authoritative Model Class:** `App\Models\Product` (`app/Models/Product.php`)
* **Namespace:** `App\Models`
* **Underlying Database Table:** `products`
* **Core Traits Applied:**
  * `App\Traits\HasCompany` — Enforces multi-tenant scoping (`company_id`).
  * `App\Traits\CustomFieldsTrait` — Manages dynamic custom fields.
  * `Modules\Inventory\Traits\InventoryProductTrait` — Connects product directly to inventory warehouses, transactions, and aggregate stock sum.

### Route & Controller Uniformity
Both product entry points in the application utilize the **exact same model and database table**:

| Route URI | Named Route | Controller | Model Used | Table Queried | View Rendered |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `/account/products` | `products.index` | `App\Http\Controllers\ProductController` | `App\Models\Product` | `products` | `products.index` via `ProductsDataTable` |
| `/account/inventory-products` | `inventory-products.index` | `Modules\Inventory\Http\Controllers\InventoryProductController` | `App\Models\Product` | `products` | `products.index` via `ProductsDataTable` |

In `Modules/Inventory/Http/Controllers/InventoryProductController.php`, `create()`, `show()`, and `edit()` redirect directly to native product routes:
```php
public function create() { return redirect()->route('products.create'); }
public function show($id) { return redirect()->route('products.show', $id); }
public function edit($id) { return redirect()->route('products.edit', $id); }
```

### Verification for Duplicate Models or Duplicate Tables
* **`inventory_products` table:** **DOES NOT EXIST** in the live database. Safely dropped and cleaned up by migration `database/migrations/2026_09_28_000015_cleanup_obsolete_inventory_products_table.php`.
* **`inventory_product` table:** **DOES NOT EXIST** in the live database. Dropped by the same migration.
* **`InventoryProduct` model:** **DOES NOT EXIST** anywhere in `app/` or `Modules/Inventory/Entities/`.
* **Conclusion:** `products` is the single source of truth for all products across Native PMS, Inventory, and Procurement.

---

## 2. Product ↔ Warehouse Relationship

### Database Architecture
A Product's relationship to a Warehouse is maintained through a **dual-layer architecture**:
1. **Direct Column (`products.warehouse_id`):** Foreign key constraint `products_warehouse_id_foreign` referencing `inventory_warehouses.id` (`nullOnDelete()`, `onUpdate('cascade')`). Defines the **master assignment / home warehouse**.
2. **Pivot Table (`inventory_product_warehouse`):** Composite linking table containing `id`, `product_id`, `warehouse_id`, `current_stock`, `created_at`, `updated_at`. Holds **warehouse-specific physical inventory balances**.

```
products.warehouse_id  ───────────────┐
                                      ▼
products.id ◄───┐           ┌─► inventory_warehouses.id
                │           │
    inventory_product_warehouse
    ├── product_id (FK) ────┘
    ├── warehouse_id (FK) ──┘
    └── current_stock (INT)
```

### Model Relationships
* **In `App\Models\Product` (`app/Models/Product.php`):**
  ```php
  public function warehouse(): BelongsTo {
      return $this->belongsTo(InventoryWarehouse::class, 'warehouse_id');
  }
  ```
* **In `Modules\Inventory\Traits\InventoryProductTrait` (`Modules/Inventory/Traits/InventoryProductTrait.php`):**
  ```php
  public function warehouses(): BelongsToMany {
      return $this->belongsToMany(InventoryWarehouse::class, 'inventory_product_warehouse', 'product_id', 'warehouse_id')
          ->withPivot('current_stock')
          ->withTimestamps();
  }
  public function getCurrentStockAttribute() {
      return $this->warehouses()->sum('current_stock');
  }
  ```
* **In `Modules\Inventory\Entities\InventoryWarehouse` (`Modules/Inventory/Entities/InventoryWarehouse.php`):**
  ```php
  public function products(): BelongsToMany {
      return $this->belongsToMany(Product::class, 'inventory_product_warehouse', 'warehouse_id', 'product_id')
          ->withPivot('current_stock')->withTimestamps();
  }
  public function defaultProducts(): HasMany {
      return $this->hasMany(Product::class, 'warehouse_id');
  }
  ```

### Specific Clarifications
* **A. Can a Product exist without a Warehouse?**
  * *Database Level:* The column `products.warehouse_id` is defined as nullable in migration `2026_09_28_000014`.
  * *Application Level:* **No.** Validation rules in both `StoreProductRequest` and `UpdateProductRequest` enforce `'warehouse_id' => 'required|exists:inventory_warehouses,id'`. Additionally, `Product::booted()` provides an automatic fallback to the first active warehouse if empty.
* **B. Is `warehouse_id` required during Product creation?**
  * **Yes.** It is required by request validation, marked with a red asterisk in the UI (`fieldRequired="true"`), and required in the HTML `<select required>`.
* **C. Which warehouse does the Product belong to?**
  * The Product belongs natively to the warehouse stored in `products.warehouse_id`.
* **D. Is warehouse information stored directly on products?**
  * **Yes.** `products.warehouse_id` stores the product's primary/assigned warehouse ID.
* **E. Why is `inventory_product_warehouse` also present?**
  * `products.warehouse_id` stores **product ownership/master assignment**.
  * `inventory_product_warehouse` stores **real-time stock quantities (`current_stock`)** across specific physical locations.
* **F. What is the purpose of each relationship?**
  * `products.warehouse_id` = **Master Assignment** (Home store for requisition, filtering, and default stocking).
  * `inventory_product_warehouse` = **Warehouse-Level Stock Balance** (`current_stock`).
  * `inventory_transactions` = **Historical / Transactional Ledger** (Record of every in/out movement).

---

## 3. Product Create / Edit Flow

```
[Create Product Form]
       │
       ▼ (HTTP POST /account/products)
[StoreProductRequest] ── Validates: name, price, warehouse_id, minimum_stock, preferred_vendor_id, brand
       │
       ▼
[ProductController::store]
       │
       ▼
[Product Model booted() callback] ── Auto-generates product_code (PRD-XXXXX) if empty
       │                             Fallback warehouse_id if empty
       ▼
[DB INSERT: products]
       │
       ▼
[Warehouse Sync] ── InventoryProductWarehouse::firstOrCreate(
                        ['product_id' => $product->id, 'warehouse_id' => $product->warehouse_id],
                        ['current_stock' => 0]
                    )
       │
       ▼
[InventoryLoggerService] ── Logs audit & edit events
```

### Complete Field Lifecycle Mapping

| Business Field | UI Input Name | Request Validation | DB Column (`products`) | Model Attribute | Eloquent Relationship |
| :--- | :--- | :--- | :--- | :--- | :--- |
| **Product Name** | `name` | `required\|unique:products` (scoped to company) | `name` | `$product->name` | — |
| **Product Code** | Auto-generated | Form does not expose raw text; model generates `PRD-00001` if empty | `product_code` | `$product->product_code` | Unique index |
| **Price** | `price` | `required\|numeric` | `price` | `$product->price` | — |
| **Category** | `category_id` | Optional in Form / nullable | `category_id` | `$product->category_id` | `category(): BelongsTo` (`ProductCategory`) |
| **Sub Category** | `sub_category_id` | Optional in Form / nullable | `sub_category_id` | `$product->sub_category_id` | `subCategory(): BelongsTo` (`ProductSubCategory`) |
| **Unit Type** | `unit_type` | Bound from form dropdown | `unit_id` | `$product->unit_id` | `unit(): BelongsTo` (`UnitType`) |
| **Warehouse** | `warehouse_id` | `required\|exists:inventory_warehouses,id` | `warehouse_id` | `$product->warehouse_id` | `warehouse(): BelongsTo` (`InventoryWarehouse`) |
| **Brand** | `brand` | `nullable\|string\|max:191` | `brand` | `$product->brand` | Text column + UI lookup from `ProductBrand` |
| **Minimum Stock** | `minimum_stock` | `required\|integer\|min:0` | `minimum_stock` | `$product->minimum_stock` | Contract threshold column |
| **Preferred Vendor** | `preferred_vendor_id` | `nullable\|exists:vendors,id` | `preferred_vendor_id` | `$product->preferred_vendor_id` | `preferredVendor(): BelongsTo` (`ProcurementVendor`) |
| **Serial Tracking** | `has_serial_tracking` | Checkbox toggle | `has_serial_tracking` | `$product->has_serial_tracking` | Flag for serial enforce rules |

---

## 4. Inventory Relationship

### Product Identification Across Sub-Features

| Feature | Route | Products Queried | Warehouse Identification | Filter / Constraint Enforced |
| :--- | :--- | :--- | :--- | :--- |
| **Inventory Products** | `/account/inventory-products` | `Product` | `InventoryWarehouse` | DataTable filters by `warehouse_id`, `category_id`, `unit_id`. |
| **Opening Stock** | `/account/inventory-opening-stock` | `Product::whereNotNull('product_code')->where('status', 'active')` | User selects target warehouse | Stock added to `inventory_product_warehouse` via `StockManagerService::addStock`. |
| **Stock In** | `/account/inventory-stock-in/create` | **Strictly filtered by selected warehouse** | Dynamically bound to warehouse row | **AJAX endpoint:** `getWarehouseProducts($warehouseId)`. |
| **Stock Out** | `/account/inventory-stock-out/create` | `Product::whereNotNull('product_code')->where('status', 'active')` | User selects warehouse | Validates `available_stock >= requested_quantity` against `inventory_product_warehouse`. |
| **Stock Adjustments**| `/account/inventory-adjustments/create` | Active products | User selects warehouse | Deductions validate available stock; additions validate serial uniqueness. |

### Warehouse-Strict Product Filtering in Stock In
In manual Stock In, selecting **Warehouse A** ensures only Products assigned to Warehouse A can be selected. Products assigned to **Warehouse B** cannot appear or be saved:

1. **Frontend AJAX Cascade:**  
   In `Modules/Inventory/Resources/views/stock-in/create.blade.php`, changing the warehouse dropdown invokes:
   ```javascript
   var url = "{{ route('inventory-stock-in.get_warehouse_products', ':id') }}".replace(':id', warehouseId);
   $.get(url, function(response) { /* populates product select */ });
   ```
2. **Backend Query Filter:**  
   In `InventoryStockInController::getWarehouseProducts($warehouseId)`:
   ```php
   $products = Product::where('status', 'active')
       ->where('warehouse_id', $warehouseId)
       ->orderBy('name')
       ->get(['id', 'product_code', 'name', 'has_serial_tracking']);
   ```
3. **Backend Server-Side Validation on Submit:**  
   In `InventoryStockInController::store()`:
   ```php
   foreach ($request->items as $item) {
       $isAssigned = Product::where('id', $item['product_id'])
           ->where('warehouse_id', $item['warehouse_id'])
           ->exists();

       if (!$isAssigned) {
           return Reply::error("Product '{$prodName}' is not assigned to warehouse '{$whName}'. Invalid Product-Warehouse combination.");
       }
   }
   ```

---

## 5. Stock Quantity Architecture

### Where Stock Quantity is Stored
* **`products` table:** Does **NOT** store a stock quantity column.
* **`inventory_product_warehouse` table:** **This is the sole authoritative location for current physical stock.**
  * Column: `current_stock` (`INT`).
  * Granularity: per `product_id` and per `warehouse_id`.
* **Global Product Stock:** Computed dynamically via Eloquent accessor `Product::getCurrentStockAttribute()` as `$this->warehouses()->sum('current_stock')`.
* **Historical Movement Ledger:** Tracked in `inventory_transactions`:
  * Columns: `id`, `company_id`, `transaction_type` (`opening`, `stock_in`, `stock_out`, `adjustment`, `return`), `reference_number`, `product_id`, `warehouse_id`, `in_qty`, `out_qty`, `unit_cost`, `remarks`, `added_by`, `timestamps`.
* **Serial Item Tracking:** Tracked in `inventory_product_serials`:
  * Columns: `id`, `company_id`, `product_id`, `warehouse_id`, `serial_number`, `status` (`available`, `reserved`, `issued`, `damaged`, `missing`), `stock_out_item_id`.

---

## 6. Stock In / GRN Relationship

### Comparison: Manual Stock In vs. Procurement GRN

| Metric | Manual Stock In (`/account/inventory-stock-in`) | Procurement GRN Quality Inspection (`/account/procurement/grn`) |
| :--- | :--- | :--- |
| **Executing Controller** | `InventoryStockInController::store()` | `GoodsReceivedNoteController::storeInspection()` |
| **Trigger Action** | Storekeeper submits "Record Stock In" form | QC Inspector submits Inspection on GRN |
| **Target Stock Table** | `inventory_product_warehouse` | `inventory_product_warehouse` |
| **Increment Logic** | `$stock->current_stock += $quantity` via `StockManagerService::addStock()` | `DB::table('inventory_product_warehouse')->increment('current_stock', (int)$passed)` |
| **Ledger Entry** | Writes row to `inventory_transactions` (`transaction_type = 'stock_in'`) | Direct increment (does not write to `inventory_transactions`) |
| **Serial Numbers** | Inserts into `inventory_product_serials` (`status = 'available'`) | Not currently captured during GRN inspection |
| **Sync Flag** | N/A (Instant write) | Sets `procurement_inspection_items.inventory_synced = true` |
| **Rejected Stock Handling**| N/A | **Does NOT increase stock.** Rejected quantity remains logged only in `procurement_grn_items.quantity_rejected` and `procurement_inspection_items.rejected_quantity`. |

---

## 7. Procurement ↔ Product Relationship

Every procurement document connects directly to the native `products` table via line-item tables:

```
[Purchase Requisition]
  └─► procurement_pr_items ─────────────────────► products.id
         │
         ▼
[Request For Quotation]
  └─► procurement_rfq_items ────────────────────► products.id
         │
         ▼
[Vendor Quotations]
  └─► procurement_quotation_items ──────────────► products.id
         │
         ▼
[Comparative Statement]
  └─► procurement_cs_items ─────────────────────► products.id
         │
         ▼
[Purchase Order]
  ├── delivery_warehouse_id ────────────────────► inventory_warehouses.id
  └─► procurement_po_items ─────────────────────► products.id
         │
         ▼
[Goods Received Note]
  ├── warehouse_id ─────────────────────────────► inventory_warehouses.id
  └─► procurement_grn_items ────────────────────► products.id
         │
         ▼
[Quality Inspection]
  └─► procurement_inspection_items ─────────────► products.id
         │
         ▼
[Purchase Invoice]
  └─► procurement_invoice_items ────────────────► products.id
         │
         ▼
[Payment Voucher]
  └── invoice_id ───────────────────────────────► procurement_purchase_invoices.id
```

---

## 8. Procurement → Inventory Integration

### Exact Execution Mechanism
* **Controller:** `Modules\Procurement\Http\Controllers\GoodsReceivedNoteController`
* **Method:** `storeInspection(Request $request, $id)`
* **Route:** `POST account/procurement/grn/{id}/inspect` (`procurement.grn.inspect`)
* **Trigger:** Submitting quality inspection results for a GRN in status `pending_inspection`.

### Code Implementation (`GoodsReceivedNoteController.php` lines 225–251)
```php
if ($passed > 0 && $grnItem->product_id) {
    $whId = $grn->warehouse_id;
    $prodId = $grnItem->product_id;

    $stockRow = DB::table('inventory_product_warehouse')
        ->where('product_id', $prodId)
        ->where('warehouse_id', $whId)
        ->first();

    if ($stockRow) {
        DB::table('inventory_product_warehouse')
            ->where('id', $stockRow->id)
            ->increment('current_stock', (int)$passed);
    } else {
        DB::table('inventory_product_warehouse')->insert([
            'product_id'    => $prodId,
            'warehouse_id'  => $whId,
            'current_stock' => (int)$passed,
            'created_at'    => now(),
            'updated_at'    => now(),
        ]);
    }

    $inspectionItem->inventory_synced = true;
    $inspectionItem->save();
}
```

---

## 9. Low Stock → Procurement Relationship

### Audit Result: PARTIALLY IMPLEMENTED (Notification Only)

1. **Current Stock < Minimum Stock → Low Stock Alert:**  
   **IMPLEMENTED.**
   * Evaluated via console command `Modules\Inventory\Console\SendInventoryAlertsCommand` (`php artisan inventory:send-alerts`).
   * Sends `InventoryAlertNotification` to company Admins and Store Managers with link to `account/inventory-products`.
2. **Current Stock < Minimum Stock → Automated PR / Procurement Action:**  
   **NOT CURRENTLY IMPLEMENTED.**
   * There is **no automated background job, observer, or listener** that creates a record in `procurement_purchase_requisitions` when stock drops below `minimum_stock`. All PRs must be initiated manually by a user via `PurchaseRequisitionController::store()`.

---

## 10. Database Relationship Map

```
products.warehouse_id                                   → inventory_warehouses.id
products.preferred_vendor_id                            → vendors.id
products.category_id                                    → product_category.id
products.unit_id                                        → unit_types.id
inventory_product_warehouse.product_id                  → products.id
inventory_product_warehouse.warehouse_id                → inventory_warehouses.id
inventory_product_serials.product_id                    → products.id
inventory_product_serials.warehouse_id                  → inventory_warehouses.id
inventory_stock_in_items.product_id                     → products.id
inventory_stock_in_items.warehouse_id                   → inventory_warehouses.id
inventory_stock_in_items.stock_in_id                    → inventory_stock_ins.id
inventory_stock_out_items.product_id                    → products.id
inventory_stock_out_items.warehouse_id                   → inventory_warehouses.id
inventory_stock_out_items.stock_out_id                  → inventory_stock_outs.id
inventory_adjustments.product_id                        → products.id
inventory_adjustments.warehouse_id                      → inventory_warehouses.id
inventory_transactions.product_id                       → products.id
inventory_transactions.warehouse_id                     → inventory_warehouses.id
procurement_pr_items.pr_id                              → procurement_purchase_requisitions.id
procurement_pr_items.product_id                         → products.id
procurement_rfqs.pr_id                                  → procurement_purchase_requisitions.id
procurement_rfq_items.rfq_id                            → procurement_rfqs.id
procurement_rfq_items.product_id                        → products.id
procurement_rfq_items.pr_item_id                        → procurement_pr_items.id
procurement_rfq_vendors.rfq_id                          → procurement_rfqs.id
procurement_rfq_vendors.vendor_id                       → vendors.id
procurement_vendor_quotations.rfq_id                    → procurement_rfqs.id
procurement_vendor_quotations.vendor_id                 → vendors.id
procurement_quotation_items.quotation_id                → procurement_vendor_quotations.id
procurement_quotation_items.product_id                  → products.id
procurement_quotation_items.rfq_item_id                 → procurement_rfq_items.id
procurement_comparative_statements.rfq_id               → procurement_rfqs.id
procurement_comparative_statements.selected_vendor_id   → vendors.id
procurement_comparative_statements.selected_quotation_id → procurement_vendor_quotations.id
procurement_cs_items.cs_id                              → procurement_comparative_statements.id
procurement_cs_items.product_id                         → products.id
procurement_purchase_orders.rfq_id                      → procurement_rfqs.id
procurement_purchase_orders.cs_id                       → procurement_comparative_statements.id
procurement_purchase_orders.vendor_id                   → vendors.id
procurement_purchase_orders.delivery_warehouse_id       → inventory_warehouses.id
procurement_po_items.po_id                              → procurement_purchase_orders.id
procurement_po_items.product_id                         → products.id
procurement_po_items.pr_item_id                         → procurement_pr_items.id
procurement_grns.po_id                                  → procurement_purchase_orders.id
procurement_grns.vendor_id                              → vendors.id
procurement_grns.warehouse_id                           → inventory_warehouses.id
procurement_grn_items.grn_id                            → procurement_grns.id
procurement_grn_items.po_item_id                        → procurement_po_items.id
procurement_grn_items.product_id                        → products.id
procurement_quality_inspections.grn_id                  → procurement_grns.id
procurement_quality_inspections.po_id                   → procurement_purchase_orders.id
procurement_inspection_items.inspection_id              → procurement_quality_inspections.id
procurement_inspection_items.grn_item_id                → procurement_grn_items.id
procurement_inspection_items.product_id                 → products.id
procurement_purchase_invoices.po_id                     → procurement_purchase_orders.id
procurement_purchase_invoices.grn_id                    → procurement_grns.id
procurement_purchase_invoices.vendor_id                 → vendors.id
procurement_invoice_items.invoice_id                    → procurement_purchase_invoices.id
procurement_invoice_items.product_id                    → products.id
procurement_invoice_items.po_item_id                    → procurement_po_items.id
procurement_invoice_items.grn_item_id                   → procurement_grn_items.id
procurement_payments.invoice_id                         → procurement_purchase_invoices.id
procurement_payments.vendor_id                          → vendors.id
procurement_payments.bank_account_id                    → bank_accounts.id
```

---

## 11. Backend Code Map

| Feature | Route | Controller | Request / Validation | Model | Table | Related Models / Tables |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| **Product Create/Edit** | `account/products` | `ProductController` | `StoreProductRequest`, `UpdateProductRequest` | `Product` | `products` | `InventoryWarehouse`, `ProcurementVendor`, `InventoryProductWarehouse` |
| **Inventory Products** | `account/inventory-products` | `InventoryProductController` | Inline `$request->validate()` | `Product` | `products` | `InventoryWarehouse`, `products.index` DataTable |
| **Warehouse** | `account/inventory-warehouses` | `InventoryWarehouseController` | Inline validation | `InventoryWarehouse` | `inventory_warehouses` | `Product`, `InventoryProductWarehouse` |
| **Opening Stock** | `account/inventory-opening-stock` | `InventoryOpeningStockController` | Inline validation | `Product` | `inventory_product_warehouse` | `StockManagerService`, `inventory_transactions` |
| **Stock In** | `account/inventory-stock-in` | `InventoryStockInController` | Inline validation + Product ↔ Warehouse check | `InventoryStockIn`, `InventoryStockInItem` | `inventory_stock_ins`, `inventory_stock_in_items` | `Product`, `InventoryWarehouse`, `InventoryProductWarehouse`, `StockManagerService` |
| **Stock Out** | `account/inventory-stock-out` | `InventoryStockOutController` | Inline validation + Stock availability check | `InventoryStockOut`, `InventoryStockOutItem` | `inventory_stock_outs`, `inventory_stock_out_items` | `Product`, `InventoryProductWarehouse`, `inventory_product_serials` |
| **Stock Adjustment** | `account/inventory-adjustments` | `InventoryAdjustmentController` | Inline validation | `InventoryAdjustment` | `inventory_adjustments` | `Product`, `StockManagerService`, `inventory_product_warehouse` |
| **PR** | `account/procurement/pr` | `PurchaseRequisitionController` | Inline validation | `ProcurementPurchaseRequisition`, `ProcurementPrItem` | `procurement_purchase_requisitions`, `procurement_pr_items` | `Product`, `teams` (departments) |
| **RFQ** | `account/procurement/rfq` | `RfqController` | Inline validation | `ProcurementRfq`, `ProcurementRfqItem` | `procurement_rfqs`, `procurement_rfq_items` | `ProcurementPurchaseRequisition`, `Product`, `ProcurementVendor` |
| **CS** | `account/procurement/cs` | `ComparativeStatementController` | Inline validation | `ProcurementComparativeStatement`, `ProcurementCsItem` | `procurement_comparative_statements`, `procurement_cs_items` | `ProcurementRfq`, `ProcurementVendorQuotation`, `Product` |
| **PO** | `account/procurement/po` | `PurchaseOrderController` | Inline validation | `ProcurementPurchaseOrder`, `ProcurementPoItem` | `procurement_purchase_orders`, `procurement_po_items` | `ProcurementVendor`, `InventoryWarehouse`, `Product` |
| **GRN** | `account/procurement/grn` | `GoodsReceivedNoteController` | Inline validation | `ProcurementGrn`, `ProcurementGrnItem`, `ProcurementQualityInspection`, `ProcurementInspectionItem` | `procurement_grns`, `procurement_grn_items`, `procurement_quality_inspections`, `procurement_inspection_items` | `ProcurementPurchaseOrder`, `InventoryWarehouse`, `InventoryProductWarehouse` |
| **Invoice** | `account/procurement/invoices` | `PurchaseInvoiceController` | Inline validation | `ProcurementPurchaseInvoice`, `ProcurementInvoiceItem` | `procurement_purchase_invoices`, `procurement_invoice_items` | `ProcurementPurchaseOrder`, `ProcurementGrn`, `ProcurementVendor` |
| **Payment** | `account/procurement/payments` | `PaymentVoucherController` | Inline validation | `ProcurementPayment` | `procurement_payments` | `ProcurementPurchaseInvoice`, `BankAccount`, `ProcurementVendor` |

---

## 12. Duplicate / Dead Architecture Audit

* **ACTIVE:** `App\Models\Product`, `products`, `inventory_product_warehouse`, `inventory_warehouses`, `vendors`.
* **LEGACY:** `products.taxes` (JSON string array), `products.allow_purchase`.
* **OBSOLETE:** `inventory_products` table (dropped), `inventory_product` table (dropped), `InventoryProduct` model (does not exist).
* **UNREFERENCED:** Migration `2026_09_28_000015_cleanup_obsolete_inventory_products_table.php` (irreversible cleanup).

---

## 13. Data Flow Examples

### Example 1: Product "PENCIL" → Warehouse C2 → Stock In → Inventory Quantity
1. Product "PENCIL" (`id = 45`) is created with `warehouse_id = 3` (Warehouse C2). `inventory_product_warehouse` has `current_stock = 0`.
2. User selects "Warehouse C2" at `/account/inventory-stock-in/create`.
3. AJAX `GET /account/inventory-stock-in/get-warehouse-products/3` queries:
   ```sql
   SELECT id, product_code, name, has_serial_tracking FROM products WHERE status = 'active' AND warehouse_id = 3 ORDER BY name ASC;
   ```
4. User selects "PENCIL", Quantity = 50.
5. On submit, `StockManagerService::addStock(...)` executes:
   ```sql
   UPDATE inventory_product_warehouse SET current_stock = current_stock + 50, updated_at = NOW() WHERE product_id = 45 AND warehouse_id = 3;
   ```
   Ledger row created in `inventory_transactions` (`in_qty = 50`, `transaction_type = 'stock_in'`).
6. Stock for PENCIL in Warehouse C2 is now **50**.

### Example 2: Product → PR → RFQ → PO → GRN → Accepted Quantity → Inventory Increase
1. Department Head creates PR (`PR-202609-00001`) with Product 45, Quantity = 100.
2. RFQ issued, Vendor A submits Quotation ($1.50/unit).
3. CS approved, PO (`PO-2026-0001`) created with `delivery_warehouse_id = 3`.
4. Goods arrive: GRN (`GRN-2026-0001`) recorded with `warehouse_id = 3`. Status = `pending_inspection`. (Inventory does not change).
5. Quality Inspection submitted: 90 passed, 10 rejected.
6. `GoodsReceivedNoteController::storeInspection()` executes:
   ```sql
   UPDATE inventory_product_warehouse SET current_stock = current_stock + 90, updated_at = NOW() WHERE product_id = 45 AND warehouse_id = 3;
   ```
   `procurement_inspection_items.inventory_synced` set to `1`.
7. Stock for Product 45 in Warehouse C2 increases by **90**. The 10 rejected units do not increase stock.

### Example 3: Product Assigned to Main Warehouse → C2 Selected in Stock In
1. Product "HAMMER" (`id = 80`) has `warehouse_id = 1` (Main Warehouse).
2. Storekeeper selects "Warehouse C2" (`id = 3`) in Stock In form.
3. AJAX filter executes:
   ```sql
   SELECT id, product_code, name FROM products WHERE status = 'active' AND warehouse_id = 3;
   ```
   "HAMMER" does not appear in the dropdown.
4. Server-side validation in `InventoryStockInController::store()` checks:
   ```php
   Product::where('id', 80)->where('warehouse_id', 3)->exists(); // returns false
   ```
   Aborts with: `"Product 'PRD-00080 - HAMMER' is not assigned to warehouse 'Warehouse C2'. Invalid Product-Warehouse combination."`

---

## 14. Architecture Summary & Recommendations

* **Confirmed Architecture:** Integrated Modular Architecture centered on single source of truth `products` and `App\Models\Product`.
* **Stock Source:** Authoritative physical balances are stored exclusively in `inventory_product_warehouse.current_stock`.
* **Procurement Integration:** Triggered during GRN Quality Inspection (`GoodsReceivedNoteController::storeInspection`). Only accepted quantities are credited to `inventory_product_warehouse`.
* **Gap / Recommendation 1:** Update `GoodsReceivedNoteController::storeInspection` to call `StockManagerService::addStock(...)` instead of raw `DB::table()->increment()`, ensuring GRN receipts write to the `inventory_transactions` ledger.
* **Gap / Recommendation 2:** Low stock alerts are currently notification-only (`inventory:send-alerts`). Automated PR generation requires an optional trigger.
