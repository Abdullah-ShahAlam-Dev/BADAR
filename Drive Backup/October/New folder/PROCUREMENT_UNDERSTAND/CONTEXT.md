# Context Tracking Master File: PMS Badar

> **Note**: This master document maintains the full architectural, functional, and audit state of the PMS Badar project. Keep this file updated at the conclusion of every investigation, audit, or change. Never delete historical context; mark resolved items with their resolution details.

---

# 1. Project Overview

**PMS Badar** is a Laravel enterprise ERP platform built on top of the Worksuite core, heavily augmented with custom enterprise modules:
- **Procurement Module (`Modules/Procurement`)**: End-to-end procurement lifecycle spanning 9 formal stages:
  1. Purchase Requisitions (PR)
  2. Request for Quotations (RFQ)
  3. Vendor Quotations
  4. Comparative Statements (CS)
  5. Purchase Orders (PO)
  6. Goods Received Notes (GRN) & Quality Inspection (QC)
  7. Purchase Invoices (PINV) & 3-Way Matching
  8. Payment Vouchers (PV)
  9. Document Auto/Manual Closure & Revision Tracking
- **Inventory Module (`Modules/Inventory`)**: Multi-warehouse stock tracking, stock ledger, stock-in, stock-out, returns, asset registry, adjustments, and barcode scanning.
- **Gate Pass Module (`Modules/GatePass`)**: Inward, outward, and returnable gate passes with parent-child linkage.
- **Core Worksuite Modules**: Projects, Tasks, Clients, Invoices, Orders, Estimates, Accounting, HR/Attendance.

---

# 2. Rules & Decisions (Permanent)

1. **No Git Add / Commit by AI**: The user manages git commits and branches manually. The AI must never run `git add`, `git commit`, or push commands.
2. **Strictly 3 Existing Roles**:
   - `Admin`
   - `Employee`
   - `User`
   - *No new roles shall be created.*
3. **Manual PR Only**: Requisitions are created manually by authorized personnel; automated PR trigger on minimum stock threshold is strictly disallowed.
4. **Roles & Permissions Approvals**: Approval gates rely entirely on existing Worksuite Roles & Permissions (e.g. `Approve PR` permission), not arbitrary hardcoded flags or newly invented roles.
5. **Single Vendor Master**: Centralized at `/account/vendors`. The original `/account/vendors` remains the single source of truth with the header metrics/KPI card ported from `/account/procurement/vendors`. Nothing is removed.
6. **Products Keep Home Warehouse**: Each product defines a primary home warehouse (`products.warehouse_id`). Multi-warehouse stock balances are tracked via `inventory_product_warehouse`.
7. **Negative Stock Blocked**: Enforced via DB CHECK constraint `chk_stock_non_negative` on `inventory_product_warehouse` and guarded by `StockManagerService::removeStock()`.

---

# 3. Products & Inventory Audit (/account/products)

### 3.1 Architecture, Routes, Controllers & Views
- **URL**: `http://127.0.0.1:8000/account/products`
- **Route Name**: `products.index`
- **Controller & Method**: `App\Http\Controllers\ProductController@index`
- **Primary Views**:
  - Main listing: `resources/views/products/index.blade.php`
  - DataTable engine: `app/DataTables/ProductsDataTable.php`
  - Modal Views:
    - View product: `resources/views/products/ajax/show.blade.php`
    - Create product: `resources/views/products/ajax/create.blade.php`
    - Edit product: `resources/views/products/ajax/edit.blade.php`
    - Cart modal: `resources/views/products/ajax/cart.blade.php`
    - Empty cart modal: `resources/views/products/ajax/empty_cart.blade.php`
- **Database Tables Holding Stock**:
  - `inventory_product_warehouse`: Holds physical quantity per warehouse in `current_stock` column (`product_id`, `warehouse_id`).
  - `inventory_transactions`: Immutable double-entry stock ledger (`in_qty`, `out_qty`, `transaction_type`, `warehouse_id`, `product_id`).
  - *Note*: `products` table does NOT store live stock balances; it holds `warehouse_id` (home warehouse) and `minimum_stock` (alert threshold).

### 3.2 Product Page Actions & Stock Effects Audit Findings
1. **Internal Roles (Admin, Employee, User)**:
   - On the `/account/products` page, there is **NO** "Buy", "Purchase", "Order", "Add to Cart", "Raise PR", or "Issue" action.
   - Row actions for internal roles are strictly: **View**, **Edit**, **Delete** (`ProductsDataTable.php:116-135`).
   - Quick bulk actions are strictly: **Change Purchase Allow** and **Delete** (`resources/views/products/index.blade.php:178-194`).
2. **Client Portal Role (`client`)**:
   - DataTable exposes an **"Add to Cart"** button (`app/DataTables/ProductsDataTable.php:101-105`), calling `products.add_cart_item` (`ProductController@addCartItem`).
   - Header exposes a **"Cart"** button (`resources/views/products/index.blade.php:167-173`), opening `products.cart` (`ProductController@cart`).
   - In Cart modal (`resources/views/products/ajax/cart.blade.php:270`), client can click **"Place Order"**, calling `orders.store` (`OrderController@store`).
3. **Inventory Stock Effect**:
   - **Does placing an order adjust stock? NO.**
   - In `ProductController@addCartItem`: Only writes to `order_cart`. Does not touch stock.
   - In `OrderController@store` / `OrderObserver@created`: Creates `orders` and `order_items`. Deletes items from `order_cart`. Even when order status is `'completed'` (triggering invoice and payment creation), **`StockManagerService::removeStock()` is NEVER invoked**.
   - `inventory_product_warehouse.current_stock` is **COMPLETELY UNTOUCHED**.
   - No row is written to `inventory_transactions`.
   - The ordering flow is completely warehouse-unaware.

### 3.3 Where Stock is Actually Received, Issued, and Procured
| Operation | Route | Route Name | Controller@Method | Service & DB Stock Effect |
|---|---|---|---|---|
| **Procurement Buy / Receipt** | `/account/procurement/goods-received-notes` | `procurement.goods-received-notes.store` / inspection | `GoodsReceivedNoteController` | `StockManagerService::addStock()` -> Increases `inventory_product_warehouse.current_stock` & logs to `inventory_transactions` |
| **Direct Stock In** | `/account/inventory/stock-ins/create` | `inventory.stock-ins.store` | `InventoryStockInController@store` | `StockManagerService::addStock()` -> Increases `inventory_product_warehouse.current_stock` & logs to `inventory_transactions` |
| **Opening Stock** | `/account/inventory/opening-stocks/create` | `inventory.opening-stocks.store` | `InventoryOpeningStockController@store` | `StockManagerService::addStock()` -> Increases `inventory_product_warehouse.current_stock` & logs to `inventory_transactions` |
| **Direct Stock Out (Issue)** | `/account/inventory/stock-outs/create` | `inventory.stock-outs.store` | `InventoryStockOutController@store` | `StockManagerService::removeStock()` -> Decreases `inventory_product_warehouse.current_stock` & logs to `inventory_transactions` |
| **Stock Adjustment** | `/account/inventory/adjustments/create` | `inventory.adjustments.store` | `InventoryAdjustmentController@store` | `StockManagerService::adjustStock()` -> Adjusts `inventory_product_warehouse.current_stock` & logs to `inventory_transactions` |

### 3.4 Root Cause: Why Client Order Does NOT Reduce Stock
1. **Historical Core Separation**: Worksuite core treated Orders as a purely financial billing & invoicing transaction between Client and Company. It was built without physical inventory tracking.
2. **Missing Service Hook**: When the custom `Modules/Inventory` was built, `StockManagerService::removeStock()` was wired only to manual internal stock-out issues (`InventoryStockOutController`). Neither `OrderController@store`, `OrderObserver@created`, nor `InvoiceController` was ever hooked into `StockManagerService`.
3. **Warehouse Ambiguity**: `StockManagerService::removeStock()` requires `$companyId, $productId, $warehouseId, $quantity`. However, `order_cart`, `orders`, and `order_items` tables contain zero warehouse context (`warehouse_id` is neither requested nor stored). The system literally does not know which of the 5 warehouses to deduct the stock from.
4. **No Dispatch / Fulfillment State**: There is no delivery order, packing slip, or stock-out dispatch stage for client orders.

### 3.5 Inventory Dashboard "Active Assets" Explanation
- **What is it?**: Company / Office internal running equipment (e.g., Laptops, Mobile phones, SIM cards, Access Cards, Printers) assigned to employees for internal office use.
- **Route & Controller**: `/account/inventory-assets` -> `Modules\Inventory\Http\Controllers\InventoryAssetController` (Page Title: "Employee Asset Assignment").
- **Table**: `inventory_assets` (`id`, `company_id`, `employee_id`, `name`, `serial_number`, `assigned_date`, `return_date`, `status`, `remarks`).
- **Dashboard Metric**: Computed in `InventoryController@index` via `InventoryAsset::where('status', 'assigned')->count()`.
- **Why is it 0?**: Currently, no equipment has been registered and assigned to employees in `inventory_assets`. Once assets are entered at `/account/inventory-assets` with status "assigned", the counter reflects live active equipment in employee hands.

---

# 4. Procurement Module Overview

*Status: NOT AUDITED YET in this session (Previous hardening completed in Phases 1-9; to be systematically verified).*

- **Purchase Requisition (PR)**: Internal demand document. Status: NOT AUDITED YET.
- **Request for Quotation (RFQ)**: Multi-vendor quotation solicitation. Status: NOT AUDITED YET.
- **Vendor Quotation**: Vendor bid submission. Status: NOT AUDITED YET.
- **Comparative Statement (CS)**: Bid comparison and recommendation. Status: NOT AUDITED YET.
- **Purchase Order (PO)**: Binding order sent to vendor. Status: NOT AUDITED YET.
- **Goods Received Note (GRN) & QC**: Inward inspection gate. Increases physical stock upon QC pass. Status: NOT AUDITED YET.
- **Purchase Invoice (PINV)**: Vendor bill with 3-way matching. Status: NOT AUDITED YET.
- **Payment Voucher (PV)**: Accounts payable disbursement. Status: NOT AUDITED YET.

---

# 5. Known Bugs & Audit Findings

| ID | Issue Description | File & Line | Severity | Status |
|---|---|---|---|---|
| **BUG-PRD-01** | **No Stock Deduction on Order Placement**: Placing an order via cart (`orders.store`) creates an Order and Invoice but never calls `StockManagerService::removeStock()`. Stock remains untouched. | `app/Http/Controllers/OrderController.php:204-245`, `app/Observers/OrderObserver.php:33-96` | High | Open |
| **BUG-PRD-02** | **Zero Stock Validation on Order**: Clients can place orders for products with 0 stock or quantities exceeding available stock without warning or restriction. | `app/Http/Controllers/ProductController.php:377-425`, `app/Http/Controllers/OrderController.php:170-174` | Medium | Open |
| **BUG-PRD-03** | **No Procurement / Reorder Action on Products Page**: Admin/Employee/User viewing products (including low stock) have no button or action to raise a PR, issue stock, or order from `/account/products`. | `app/DataTables/ProductsDataTable.php:98-137`, `resources/views/products/index.blade.php:127-160` | Medium | Open |
| **BUG-PRD-04** | **Empty Cart Icon Shown to Non-Clients**: Empty Cart trash button is rendered in the action bar for all users even though non-client roles have no cart capability. | `resources/views/products/index.blade.php:161-165` | Low | Open |
| **BUG-PRD-05** | **Cart & Order Flow Unaware of Warehouses**: `order_cart` and `orders`/`order_items` tables do not record `warehouse_id`, bypassing warehouse tracking rules. | `app/Models/OrderCart.php`, `app/Models/OrderItems.php` | Medium | Open |

---

# 6. Pending Audits / Fix Plan

1. **Procurement Chain Deep-Dive Audit**:
   - Re-verify PR -> RFQ -> CS -> PO -> GRN -> PINV -> PV chain flow against latest schema.
   - Verify approval matrix permissions (`Approve PR`, `manage_purchase_invoice`, `approve_procurement_payment`).
2. **Products Page Enhancement Strategy (Design Alignment Needed)**:
   - Determine if `/account/products` should include a quick "Raise PR" button for Employee/Admin when reviewing products.
   - Determine whether Client Order fulfillment should trigger Stock Out / Dispatch in inventory.
3. **RBAC & Matrix Alignment**:
   - Verify all approval gates respect the strict 3 roles (`Admin`, `Employee`, `User`).

---

# 7. Next Steps

1. Review and align with User on whether Client Orders are intended to deduct warehouse stock automatically or via an approval/dispatch step.
2. Formulate audit scope for Procurement documents (PR, RFQ, CS, PO, GRN).

---

# 8. Inventory Assets Audit (/account/inventory-assets)

### 8.1 Architecture, Routes, Controllers, Models & Database Schema
- **URL**: `http://127.0.0.1:8000/account/inventory-assets` and `/account/inventory-assets/create`
- **Route Name**: `inventory-assets.index`, `inventory-assets.create`, `inventory-assets.store`, `inventory-assets.edit`, `inventory-assets.update`, `inventory-assets.destroy`
  - Defined in: [`Modules/Inventory/Routes/web.php:54`](file:///c:/wamp64/www/pms_badar/Modules/Inventory/Routes/web.php#L54)
- **Controller**: [`Modules\Inventory\Http\Controllers\InventoryAssetController`](file:///c:/wamp64/www/pms_badar/Modules/Inventory/Http/Controllers/InventoryAssetController.php#L12)
- **Model**: [`Modules\Inventory\Entities\InventoryAsset`](file:///c:/wamp64/www/pms_badar/Modules/Inventory/Entities/InventoryAsset.php#L10)
- **Migration**: [`Modules/Inventory/Database/Migrations/2026_07_02_134510_create_inventory_assets_table.php:14-28`](file:///c:/wamp64/www/pms_badar/Modules/Inventory/Database/Migrations/2026_07_02_134510_create_inventory_assets_table.php#L14-L28)
- **Table**: `inventory_assets`
  - Columns:
    - `id` (bigint unsigned PK)
    - `company_id` (foreign key -> `companies.id`)
    - `employee_id` (foreign key -> `users.id`)
    - `name` (varchar 255 - Free text asset name)
    - `serial_number` (varchar 255 unique nullable)
    - `assigned_date` (date)
    - `return_date` (date nullable)
    - `status` (enum/string: `assigned`, `returned`, `missing`, `damaged` - default `assigned`)
    - `remarks` (text nullable)
    - `timestamps` (`created_at`, `updated_at`)
- **Foreign Key / Entity Links**:
  - `product_id`: **NONE** (No column exists).
  - `warehouse_id`: **NONE** (No column exists).
  - Only links to `users` (`employee_id`) and `companies` (`company_id`).

### 8.2 Inventory Stock & Ledger Impact
- **Does assigning or updating an asset touch `inventory_product_warehouse`? NO.**
- **Does it write to `inventory_transactions`? NO.**
- **Does it call `StockManagerService`? NO.**
- In `InventoryAssetController@store`, `@update`, and `@destroy`, the controller only mutates `inventory_assets` records and writes audit logs via `InventoryLoggerService::logAudit()`. Physical warehouse stock balances and ledger quantities remain 100% untouched.

### 8.3 Asset Registry & Master Tables
- **Is "Asset Name" free text only? YES.**
  - `create.blade.php:28`: `<input type="text" class="form-control" name="name" placeholder="e.g. Dell Latitude Laptop, SIM Card, iPhone" required>`
  - `InventoryAssetController.php:57`: `'name' => 'required|string'`
- **Is there any master table of assets or categories? NO.** There is no asset master, asset catalogue, or asset category table.

### 8.4 Return / Unassign Lifecycle
- **Is there a return/unassign flow? YES.**
  - In `InventoryAssetController@edit` / `update` ([`InventoryAssetController.php:98-117`](file:///c:/wamp64/www/pms_badar/Modules/Inventory/Http/Controllers/InventoryAssetController.php#L98-L117)), status can be changed from `assigned` to `returned`, `missing`, or `damaged` along with a `return_date`.
- **Does returning an asset restore warehouse inventory stock? NO.** It only updates the `status` and `return_date` columns in `inventory_assets`. It does not return items to any warehouse.

### 8.5 Connections to Products, GRN, Stock-In / Stock-Out
- **Connection to `products` table**: **NONE.** (No foreign key, no relation).
- **Connection to `GoodsReceivedNote` (GRN)**: **NONE.**
- **Connection to `Stock-In` / `Stock-Out`**: **NONE.**

### 8.6 Client Product Cart & Sellable/Asset Flags
- **Does client cart on `/account/products` list ALL products?**
  - In [`app/DataTables/ProductsDataTable.php:231-233`](file:///c:/wamp64/www/pms_badar/app/DataTables/ProductsDataTable.php#L231-L233), clients see all products where `products.allow_purchase == 1`.
- **Existing field to mark products as non-sellable / internal / asset**:
  - `products.allow_purchase`: `1` = Sellable (allowed for purchase by clients in cart), `0` = Not Allowed for Purchase (hidden from client cart / disallowed).
  - There is currently no dedicated boolean flag named `is_asset` or `is_internal` on `products`.

---

# 9. Email Requirements Cross-Check (Section by Section Audit)

| Section | Item | Status | Where (route/page/file:line) | Note |
|---|---|---|---|---|
| **1. Vendor Management** | Vendor Master Fields (code, NTN, contact, bank, status) | **DONE** | [`app/Models/Vendor.php:38-70`](file:///c:/wamp64/www/pms_badar/app/Models/Vendor.php#L38-L70), `/account/vendors` | Centralized at `/account/vendors` with auto vendor code generation (`VND-XXXXX`). |
| 1. Vendor Management | Vendor Documents Upload | **DONE** | [`VendorController.php:340-375`](file:///c:/wamp64/www/pms_badar/app/Http/Controllers/VendorController.php), `vendors/show.blade.php` | Document uploads and deletions enabled. |
| 1. Vendor Management | Blacklist Vendor Option | **DONE** | [`VendorController.php:290-315`](file:///c:/wamp64/www/pms_badar/app/Http/Controllers/VendorController.php), `vendors/show.blade.php` | Blacklist modal with reason; blocks RFQ, Quotation, PO, and Payment selection. |
| 1. Vendor Management | Vendor Performance & Rating System | **DONE** | [`Vendor.php:120-155`](file:///c:/wamp64/www/pms_badar/app/Models/Vendor.php), `vendors/show.blade.php` | Dynamic KPI cards (POs, On-time rate, QC rejection rate) + inline 1-5 star rating. |
| **2. Item / Product Master** | Centralized Product Fields (Code, Unit, Min Stock, Vendor) | **DONE** | [`app/Models/Product.php:96-114`](file:///c:/wamp64/www/pms_badar/app/Models/Product.php#L96-L114), `/account/products` | Includes `product_code` (`PRD-XXXXX`), `minimum_stock`, `preferred_vendor_id`, and `brand`. |
| 2. Item / Product Master | Duplicate Product Block & Store Controls | **DONE** | [`StoreProductRequest.php:30-45`](file:///c:/wamp64/www/pms_badar/app/Http/Requests/Product/StoreProductRequest.php#L30-L45) | Unique validation on `(company_id, product_code)`; permission gates on add/edit. |
| **3. Purchase Requisition (PR)** | Requisition Workflow (Draft → HOD Approval → Procurement) | **DONE** | [`PurchaseRequisitionController.php:127-142`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Http/Controllers/PurchaseRequisitionController.php#L127-L142), `/account/procurement/pr` | Multi-step approval with authorization audit trail. |
| 3. Purchase Requisition (PR) | Fields (PR Number, Department, Priority, Items, Attachments) | **DONE** | [`ProcurementPurchaseRequisition.php:19-32`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Entities/ProcurementPurchaseRequisition.php#L19-L32) | PR-YYYY-XXXX numbering, department binding, line items with estimated rates. |
| 3. Purchase Requisition (PR) | Statuses (Draft, Pending Approval, Approved, Rejected, Converted to RFQ, Closed) | **DONE** | [`ProcurementPurchaseRequisition.php:83-92`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Entities/ProcurementPurchaseRequisition.php#L83-L92) | Full status mapping, status badges, and transitions supported. |
| 3. Purchase Requisition (PR) | Budget Check & Approval History | **DONE** | [`PurchaseRequisitionController.php:115-125`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Http/Controllers/PurchaseRequisitionController.php#L115-L125), `BudgetService.php` | Real-time department budget validation before submission + approval logs timeline. |
| **4. Approval Workflow Engine** | Multi-level, Amount-based Matrix & Designated Approver | **DONE** | [`ProcurementApprovalMatrix.php:55-74`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Entities/ProcurementApprovalMatrix.php#L55-L74), `ProcurementApprovalService.php` | Tiered amount steps with optional designated user/role enforcement. |
| 4. Approval Workflow Engine | Send Back & Self-Approval Prevention | **DONE** | [`ProcurementApprovalService.php:19-65`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Services/ProcurementApprovalService.php#L19-L65) | Requesters cannot approve own docs (D1); single-step approval rule (D2); Send Back route (except Admin, who has all privileges). |
| 4. Approval Workflow Engine | Escalations & Notifications | **DONE** | [`EscalateApprovalsCommand.php`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Console/EscalateApprovalsCommand.php), `Kernel.php` | Daily scheduled escalation checks for overdue approval steps. |
| **5. RFQ** | Fields (RFQ Number, PR Reference, Vendor List, Required Date) | **DONE** | [`ProcurementRfq.php:19-35`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Entities/ProcurementRfq.php#L19-L35), `/account/procurement/rfq` | Auto RFQ-YYYY-XXXX numbering, PR linkage, multi-vendor pivot selection. |
| 5. RFQ | Multiple Vendors & Deadline Validation | **DONE** | [`RfqController.php:95-145`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Http/Controllers/RfqController.php#L95-L145) | Multiple vendor invitations, deadline check before receiving quotes. |
| 5. RFQ | Vendor Portal Option | **MISSING** | - | Quotes are entered internally by procurement officers; no external vendor login portal. |
| **6. Vendor Quotations** | Quote Entry & Fields (Unit Price, Qty, Tax, Delivery, Warranty) | **DONE** | [`VendorQuotationController.php:85-145`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Http/Controllers/VendorQuotationController.php#L85-L145), `/account/procurement/quotations/create` | Entered inside RFQ Show view (`/account/procurement/rfq/{id}`) via "Add Quote" button or direct URL picker. |
| 6. Vendor Quotations | Attachment Upload & Multi-quote Compare | **DONE** | [`quotations/create.blade.php`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Resources/views/quotations/create.blade.php), `rfq/show.blade.php` | Quotation document attachments stored and rendered. |
| **7. Comparative Statement (CS)** | System Generated Bid Comparison & Auto Lowest Highlight | **DONE** | [`ComparativeStatementController.php:80-160`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Http/Controllers/ComparativeStatementController.php#L80-L160), `/account/procurement/cs` | Grid matrix comparing vendor rates, highlighting lowest price, delivery & warranty. |
| 7. Comparative Statement (CS) | Recommendation & Approval Workflow | **DONE** | [`ProcurementComparativeStatement.php`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Entities/ProcurementComparativeStatement.php), `cs/show.blade.php` | Recommended vendor selection with HOD/Management approval gate. |
| **8. Purchase Order (PO)** | PO Fields, Numbering & Linked Quotation/CS | **DONE** | [`PurchaseOrderController.php:71-138`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Http/Controllers/PurchaseOrderController.php#L71-L138), `/account/procurement/po` | Prefills vendor and item rates from approved CS quotation; PO-YYYY-XXXX numbering. |
| 8. Purchase Order (PO) | Statuses (Draft, Approved, Sent to Vendor, Partial/Fully Received, Closed, Cancelled) | **DONE** | [`ProcurementPurchaseOrder.php:140-168`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Entities/ProcurementPurchaseOrder.php#L140-L168) | Full lifecycle status progression and badges. |
| 8. Purchase Order (PO) | PDF Generate, Revision History & Dispatch | **DONE** | [`po/print.blade.php`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Resources/views/po/print.blade.php), `PurchaseOrderController.php:626-665` | Worksuite-branded print PDF; snapshot archiving in `procurement_po_revisions`. |
| **9. Goods Received Note (GRN)** | Store Receipt Fields (PO Ref, Received Qty, Warehouse) | **DONE** | [`GoodsReceivedNoteController.php:120-198`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Http/Controllers/GoodsReceivedNoteController.php#L120-L198), `/account/procurement/grn` | GRN-YYYY-XXXX numbering, PO row locking, over-receipt prevention. |
| 9. Goods Received Note (GRN) | Barcode Scanning | **PARTIAL** | `Modules/Inventory/Http/Controllers/InventoryBarcodeController.php` | Barcode generator/lookup exists in Inventory module; direct hardware barcode scanner JS hook on GRN create page is not yet embedded. |
| 9. Goods Received Note (GRN) | Auto Inventory & Ledger Update | **DONE** | [`GoodsReceivedNoteController.php:260-310`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Http/Controllers/GoodsReceivedNoteController.php#L260-L310) | `StockManagerService::addStock()` increases warehouse stock and logs double-entry transaction. |
| **10. Quality Inspection** | QC Inspection Verification (Passed, Failed, Partial Pass) | **DONE** | [`GoodsReceivedNoteController.php:247-320`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Http/Controllers/GoodsReceivedNoteController.php#L247-L320), `grn/show.blade.php` | Conducted directly inside GRN Show view via "Perform QC Inspection" modal. Only passed quantities sync to stock. |
| **11. Purchase Invoice Module** | Vendor Invoice Entry & 3-Way Matching | **DONE** | [`PurchaseInvoiceController.php:130-220`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Http/Controllers/PurchaseInvoiceController.php#L130-L220), `/account/procurement/invoices` | Matches PO rates and inspected GRN quantities; flags `matched`, `price_variance`, `qty_variance`. |
| 11. Purchase Invoice Module | Multi-GRN Consolidation & Duplicate Check | **DONE** | [`procurement_invoice_grns`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Entities/ProcurementPurchaseInvoice.php), `PurchaseInvoiceController.php` | Invoices can combine multiple GRNs; composite unique check on `(company_id, invoice_number)`. |
| **12. Payment Management** | Payment Types (Advance, Partial, Full) & Vouchers | **DONE** | [`PaymentVoucherController.php:79-195`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Http/Controllers/PaymentVoucherController.php#L79-L195), `/account/procurement/payments` | PV-YYYY-XXXX numbering, bank account binding, invoice balance auto-deduction. |
| 12. Payment Management | Outstanding Tracking, Aging & Approval | **DONE** | [`ProcurementReportController.php:200-265`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Http/Controllers/ProcurementReportController.php#L200-L265), `PaymentVoucherController.php` | Real-time aging buckets (Current, 1-30, 31-60, 61-90, 90+ days) and payment approval gate. |
| **13. Contract Management** | Long-term Vendor Agreements & Expiry Tracking | **DONE** | [`VendorContractController.php`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Http/Controllers/VendorContractController.php), `/account/procurement/contracts` | Contract value, start/end date, renewal modal, and scheduled expiry warnings. |
| **14. Inventory Integration** | Direct PO → GRN → Physical Inventory Increase | **DONE** | [`GoodsReceivedNoteController.php:280-305`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Http/Controllers/GoodsReceivedNoteController.php#L280-L305) | Full synchronization with `inventory_product_warehouse` and `inventory_transactions`. |
| **15. Budget Control** | Allocation, Consumption & Over-budget Warning | **DONE** | [`BudgetService.php`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Services/BudgetService.php), `/account/procurement/budgets` | PR blocks budget, PO consumes and releases PR hold; non-blocking D3 warning alerts. |
| **16. Approval Matrix** | PR, PO, Payment Tiered Approvals | **DONE** | [`ProcurementSettingController.php:60-95`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Http/Controllers/ProcurementSettingController.php#L60-L95), `/account/procurement/settings` | Configurable approval matrix with min/max amount thresholds per document type. |
| **17. Reports** | All 15 Comprehensive Procurement, Financial & Inventory Reports | **DONE** | [`ProcurementReportController.php:38-460`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Http/Controllers/ProcurementReportController.php#L38-L460), `/account/procurement/reports` | All reports implemented (PR, RFQ, PO, GRN, Ledger, Aging, Traceability, Spend, Delays, etc.). |
| **18. Notifications & Alerts** | Due Dates, Escalations, Payments & Expiry Alerts | **DONE** | `Modules/Procurement/Notifications/*`, `Kernel.php` | Daily scheduled console commands triggering in-app and email notifications. |
| **19. Roles & Permissions** | 3-Role Alignment (Admin, Employee, User) | **DONE** | `Modules/Procurement/Http/Controllers/*` | Enforced strictly across 10 controllers using Worksuite permissions without creating new roles. |
| **20. Important Controls** | Duplicate Blocks, DB Check Constraints, Audit Logs & Traceability | **DONE** | [`ProcurementAuditService.php`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Services/ProcurementAuditService.php), `2026_09_30_000001-12 migrations` | Field-level audit trail, unique indexes, MySQL non-negative check constraint. |
| **21. Complete Flow** | PR → RFQ → Quote → CS → PO → GRN → QC → Invoice → Payment | **DONE** | Full Module Suite | End-to-end multi-document lifecycle executed and verified by automated feature tests. |
| **Doc Relation: Traceability** | Parent ID + Number + Type stored on every document | **DONE** | `pr_id`, `pr_number`, `rfq_id`, `rfq_number`, `cs_id`, `cs_number`, `po_id`, `po_number`, `grn_id`, `invoice_id` | Every entity stores its upstream parent references. |
| **Doc Relation: UI** | "Related Documents & Lifecycle Chain" tab on show views | **DONE** | [`sections/related_documents.blade.php`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Resources/views/sections/related_documents.blade.php) | Flowchart nodes with live document badges and clickable links on all 8 show views. |
| **Doc Relation: Auto-Update** | PO status auto-update (partial_received / fully_received) | **DONE** | [`GoodsReceivedNoteController.php:200-210`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Http/Controllers/GoodsReceivedNoteController.php#L200-L210) | Automatically updates PO status based on cumulative received vs ordered quantities. |
| **Doc Relation: Closing Control**| PO & PR auto-close and manual closure controls | **DONE** | [`ProcurementPurchaseOrder.php:170-220`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Entities/ProcurementPurchaseOrder.php#L170-L220), `PurchaseOrderController.php:670-710` | Auto-closes on fully received + matched invoice + fully paid; manual close with reason. |
| **Doc Relation: Gate Pass** | Outward GP and Return entries linkage (`GP-RET-YYYY-XXXX`) | **DONE** | [`GatePassReturn.php`](file:///c:/wamp64/www/pms_badar/Modules/GatePass/Entities/GatePassReturn.php), `GatePassRequest.php` | Parent gate pass reference with pending item quantity tracking and return history. |

---

### 9.1 Lead Extra Changes / Extras (Not in Email, Implemented in Codebase)
1. **PO Revision Snapshot Archiving (`procurement_po_revisions`)**: Snapshots entire header and item JSON payloads upon revision creation (`PurchaseOrderController@createRevision`).
2. **Universal Document Chain Hub (`/account/procurement/document-chain`)**: Standalone interactive visual lifecycle search and explorer (`DocumentChainController.php`).
3. **Master Print Template System (`layouts/print.blade.php`)**: Dynamically branded PDF print views across all 7 procurement document types matching WorkOrder branding (`#1a1a2e`).
4. **Interactive 9-Stage Stepper on Procurement Dashboard (`dashboard/index.blade.php`)**: Clickable visual progress bar linking to filtered document stages.
5. **Bidirectional Inventory Dropdowns (Stock-In / Stock-Out)**: Selecting product filters warehouses and selecting warehouse filters products without extra fields.

### 9.2 Approval Architecture Decision (Lead Alignment)
1. **Admin Privilege:** Wherever a user has the `'admin'` role (`in_array('admin', user_roles())`), that user has ALL rights across the Procurement module. An Admin is never blocked by D1 (creator self-approval), D2 (multi-step repeat approval), or Approval Matrix designated-approver checks.
2. **Non-Admin Employees:** Non-admin users are strictly governed by their assigned permissions in Worksuite's Roles & Permissions screen (`approve_purchase_requisition`, `approve_purchase_order`, etc.), D1 self-approval prevention, D2 single-step restriction, and amount-based matrix routing.

### 9.3 Independent Action Permissions Architecture (Production Fix - 12 Oct 2026)
Separated permissions for Approve, Reject, and Send Back per document type via standard Worksuite Roles & Permissions migration (`2026_10_12_000001_register_separate_procurement_approval_permissions.php`):
- **Full Confirmed Permission List (31 Total across Procurement)**:
  - **PR**: `view_purchase_requisition`, `manage_purchase_requisition`, `approve_purchase_requisition`, `reject_purchase_requisition`, `sendback_purchase_requisition`
  - **RFQ**: `view_rfq`, `manage_rfq`
  - **CS**: `view_comparative_statement`, `manage_comparative_statement`, `approve_comparative_statement`, `reject_comparative_statement`, `sendback_comparative_statement`
  - **PO**: `view_purchase_order`, `manage_purchase_order`, `approve_purchase_order`, `reject_purchase_order`, `sendback_purchase_order`
  - **GRN**: `view_grn`, `manage_grn`, `inspect_grn`
  - **Invoice**: `view_purchase_invoice`, `manage_purchase_invoice`, `approve_purchase_invoice`, `reject_purchase_invoice`, `sendback_purchase_invoice`
  - **Payment**: `view_procurement_payment`, `manage_procurement_payment`, `approve_procurement_payment`, `reject_procurement_payment`, `sendback_procurement_payment`
  - **Contracts & Budgets**: `manage_procurement_contracts`, `manage_procurement_budgets`
- **UI Logic Standard**:
  - Buttons (`Approve`, `Send Back`, `Reject`) evaluated independently per action:
    - Button displays ONLY if user has that specific action's permission (`user()->permission('<perm>') == 'all'` or `in_array('admin', user_roles())`) AND is NOT creator.
    - If user holds action permission but IS creator (non-admin): button hidden, displays single standardized notice: `"You created this document. Ask your HOD or another approver to act on it."`
    - If user lacks permission: button hidden, no notice shown.
- **Backend Guard Standard**:
  - Every controller action (`approve`, `reject`, `sendBack`) strictly verifies its own permission (`abort_403`) and executes `ProcurementApprovalService::checkSelfApproval($doc, $type, user())`.

### 9.4 Known Limitations / Cosmetic
- Roles & Permissions screen orders permissions by permissions.id ASC (no sort column, no orderBy in Module::customPermissions). Procurement permissions appear scattered because reject/sendback were added later (IDs 441-451). Recruitment (module 'recruit') shows the same behaviour (manage_job_category, view_dashboard at bottom). Not a functional bug.
- Safe future fix: add sort_order column (not touching IDs) + orderBy in Module::customPermissions(). Do NOT re-sequence IDs (breaks permission_role / user_permissions references).
- Approve/Reject are currently separate permissions; can be merged later by changing permission checks only.

