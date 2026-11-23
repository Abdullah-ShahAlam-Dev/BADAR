# Comprehensive Procurement Module Audit

> **Document Location:** `C:\Users\New User\Desktop\Abdullah\New folder\Requirments\PROCUREMENT_AUDIT.md`  
> **Audit Date:** October 20, 2026  
> **Scope:** Full inspection of existing Procurement module (`Modules/Procurement` and related `Modules/Inventory` touchpoints) — controllers, models, migrations, routes, views, permissions, and inter-stage transitions.  
> **Status:** Observation only. No procurement bug fixes are made in this task (out of scope per Project Rule 7).

---

## 1. Executive Summary

A comprehensive architectural and code audit of the Procurement module in `pms_badar` was performed. The module currently implements a 9-stage lifecycle:
$$\text{PR} \longrightarrow \text{RFQ} \longrightarrow \text{Quotations} \longrightarrow \text{CS} \longrightarrow \text{PO} \longrightarrow \text{GRN \& QC} \longrightarrow \text{Purchase Invoice} \longrightarrow \text{Payment Voucher} \longrightarrow \text{PO Auto-Close}$$

While core data integrity (atomic numbering sequences, negative stock checks, and GRN inventory updates) is functioning, several architectural inconsistencies, MVC violations, concurrency hazards, and missing data bridges exist. 

Most critically for our upcoming task, **the existing Purchase Requisition (PR) schema currently has zero awareness of Demand Requests (DR), Warehouses, or Segments**. Bridging DR $\rightarrow$ PR will require dedicated foreign key links and schema enhancements.

---

## 2. Procurement Issue Log

Each issue is tracked below with its ID, date found, location, description, severity, impact on the DR $\rightarrow$ PR link, and status.

| Issue ID | Date Found | Location (File / Line) | Description | Severity | Affects DR $\rightarrow$ PR Link? | Status |
|---|---|---|---|---|---|---|
| **AUD-PR-001** | 2026-10-20 | [`procurement_purchase_requisitions` table migration](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Database/Migrations/2026_09_27_000005_create_procurement_pr_tables.php#L13) | **Missing DR Link, Warehouse & Segment in PR Schema:** The `procurement_purchase_requisitions` table does not contain `dr_id`, `dr_number`, `warehouse_id`, or `segment`. The child table `procurement_pr_items` also lacks `dr_item_id`. | 🔴 High | **YES (Direct Impact)** | ✅ **RESOLVED** (Migration `2026_10_21_000003`) |
| **AUD-DR-001** | 2026-10-24 | [`DemandRequestController.php`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Http/Controllers/DemandRequestController.php) & FormRequests | **DR RBAC, Segregation of Duties & Allow-List Enforcement:** Enforced Worksuite allow-list permission checks (`!in_array(...)`), creator edit/delete scoping via `isCreator`, and company scoping in FormRequests. | 🔴 High | **YES (Direct Impact)** | ✅ **RESOLVED** (Commit `058f7d2a`) |
| **AUD-DR-002** | 2026-10-26 | [`DemandRequestItem.php`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Entities/DemandRequestItem.php) & Fulfillment Services | **Float Precision Blockage (Issue Stock 0.1):** Standardized all DR quantity calculations, server-side fulfillment checks, PR generation, and modal JS to 2-decimal rounded comparisons (`qtyGt`, `qtyLt`, etc.) matching MySQL `decimal(12,2)`. | 🔴 High | **YES (Direct Impact)** | ✅ **RESOLVED** (Commit `380523dd`) |
| **AUD-DR-003** | 2026-10-26 | [`DocumentNumberService.php:88-142`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Services/DocumentNumberService.php#L88-L142) | **DocumentNumberService Prefix Decoupling Bug:** Fixed sequence generator ignoring `procurement_settings` custom prefixes & digits for RFQ, PO, GRN, QC, PINV, PAY, CTR. Connected all document types dynamically to `ProcurementSetting`. | 🔴 High | No | ✅ **RESOLVED** (Commit `e1ce191f`) |
| **AUD-PR-002** | 2026-10-20 | [`PurchaseRequisitionController.php:118-127`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Http/Controllers/PurchaseRequisitionController.php#L118-L127) | **Inline Validation & Fat Controller:** PR `store` and `update` perform inline `$request->validate()` and inline array iterations instead of dedicated Laravel `FormRequest` classes (violates MVC standard). | 🟡 Medium | No | Not fixed – out of scope |
| **AUD-PR-003** | 2026-10-20 | [`PurchaseRequisitionController.php:324-343`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Http/Controllers/PurchaseRequisitionController.php#L324-L343) | **Non-Transactional Item Re-sync on Edit:** In `update()`, `$pr->items()->delete()` is executed without a `DB::transaction()`. If subsequent item insertion fails, original line items are permanently lost. | 🔴 High | No | Not fixed – out of scope |
| **AUD-PR-004** | 2026-10-20 | [`PurchaseRequisitionController.php:385-392`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Http/Controllers/PurchaseRequisitionController.php#L385-L392) | **Delete Check Lacks Upstream Source Validation:** PR `destroy()` verifies downstream RFQs and PO items before deleting, but has no check for linked upstream Demand Requests. | 🟡 Medium | **YES (Direct Impact)** | Not fixed – out of scope |
| **AUD-PR-005** | 2026-10-20 | [`PurchaseRequisitionController.php:463-475`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Http/Controllers/PurchaseRequisitionController.php#L463-L475) | **Approval State & Budget Block Disconnect:** PR status is saved to `approved` before `BudgetService::blockBudgetForPr()` is executed. If budget blocking throws an exception, the PR remains approved without budget allocation. | 🟡 Medium | No | Not fixed – out of scope |
| **AUD-PR-006** | 2026-10-20 | [`pr/create.blade.php:193-240`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Resources/views/pr/create.blade.php#L193-L240) | **Custom Embedded CSS in View:** View injects an inline `<style>` block overriding Bootstrap Select dropdown width and padding instead of adhering to core CSS architecture (violates Project Rule 4). | 🟢 Low | No | Not fixed – out of scope |
| **AUD-PR-007** | 2026-10-20 | [`pr/show.blade.php:201-202`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Resources/views/pr/show.blade.php#L201-L202) | **Direct DB Queries & Controller Instantiation in Blade:** The view directly calls `app(DocumentChainController::class)` and `ProcurementAuditLog::where(...)` instead of receiving preloaded data from the controller. | 🔴 High | No | Not fixed – out of scope |
| **AUD-PR-008** | 2026-10-20 | [`pr/show.blade.php:245`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Resources/views/pr/show.blade.php#L245) | **Business Logic Math in Template:** Multi-step budget utilization formula (`$utilizedPercent = min(100, round(...))`) is calculated inside a Blade `@php` block rather than in a presenter/controller. | 🟡 Medium | No | Not fixed – out of scope |
| **AUD-RFQ-001** | 2026-10-20 | [`RfqController.php:116-160`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Http/Controllers/RfqController.php#L116-L160) | **Missing DB Transaction on RFQ Store:** Updating PR status to `converted_to_rfq` and creating RFQ line items and vendors is not enclosed in a `DB::transaction()`. | 🟡 Medium | No | Not fixed – out of scope |
| **AUD-RFQ-002** | 2026-10-20 | [`VendorQuotationController.php:60`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Routes/web.php#L60) | **Redirected Index Route:** Quotations route `/account/procurement/quotations` redirects to RFQ index; quotations cannot be searched or indexed independently. | 🟢 Low | No | Not fixed – out of scope |
| **AUD-CS-001** | 2026-10-20 | [`cs/show.blade.php:128-150`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Resources/views/cs/show.blade.php#L128) | **L1 Price Discovery Algorithm in Blade:** Nested loops perform collection transformations `where('rfq_item_id', ...)->first()` inside the view to discover the lowest vendor bid. | 🟡 Medium | No | Not fixed – out of scope |
| **AUD-PO-001** | 2026-10-20 | [`PurchaseOrderController.php:100-115`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Http/Controllers/PurchaseOrderController.php#L100-L115) | **Race Condition on Single PO Creation:** Generating a PO from an approved CS checks `if ($this->cs->po)` without `lockForUpdate()`. Concurrent submissions can result in multiple POs for the same CS. | 🔴 High | No | Not fixed – out of scope |
| **AUD-PO-002** | 2026-10-20 | [`po/show.blade.php:97, 101`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Resources/views/po/show.blade.php#L97) | **Duplicate Quantity Queries in View:** View executes `$po->items->sum('quantity_ordered')` and `$po->items->sum('quantity_received')` even though the controller already computes `$totalOrdered` and `$totalReceived`. | 🟢 Low | No | Not fixed – out of scope |
| **AUD-GRN-001** | 2026-10-20 | [`GoodsReceivedNoteController.php:265-276`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Http/Controllers/GoodsReceivedNoteController.php#L265) | **D4 Warehouse Rule Pre-validation:** When receiving goods, the D4 rule restricts inward receipt if the product has a different assigned home warehouse, which can cause rejection of centralized bulk purchases. | 🟡 Medium | **YES (Store Fulfillment)** | Not fixed – out of scope |
| **AUD-GRN-002** | 2026-10-21 | [`GoodsReceivedNoteController.php:110, 357-370`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Http/Controllers/GoodsReceivedNoteController.php#L110) | **GRN Warehouse Disconnected from PR Origin:** When inspection passes, `StockManagerService::addStock()` correctly increments `inventory_product_warehouse` for `$grn->warehouse_id`. However, GRN warehouse is manually selected by the user and does NOT inherit from the originating PR/DR. If the receiving user selects a different warehouse, stock lands in the wrong location and cannot fulfill the DR without a manual transfer. | 🟡 Medium | **YES (DR Fulfillment Loop)** | Not fixed – out of scope |
| **AUD-INV-001** | 2026-10-20 | [`PurchaseInvoiceController.php:140-230`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Http/Controllers/PurchaseInvoiceController.php#L140) | **Missing Concurrency Row Lock in Over-Invoicing Check:** Invoicing checks GRN accepted quantity vs total invoiced quantity without `lockForUpdate()` or a database transaction (Gap P-2). | 🔴 High | No | Not fixed – out of scope |
| **AUD-INV-002** | 2026-10-20 | [`invoices/show.blade.php:66`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Resources/views/invoices/show.blade.php#L66) | **Payment Button Hidden for Partial/Advance Workflows:** "Record Payment Voucher" button is hidden unless the invoice is 100% approved, blocking pre-authorized advance payments. | 🟡 Medium | No | Not fixed – out of scope |
| **AUD-PAY-001** | 2026-10-20 | [`PaymentVoucherController.php:180-210`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Http/Controllers/PaymentVoucherController.php#L180) | **Cash Payment Ledger Gap:** Cash payments update invoice balances but do not post credit/debit entries to a petty cash or cash-in-hand accounting ledger (Gap P-4). | 🟡 Medium | No | Not fixed – out of scope |
| **AUD-CHN-001** | 2026-10-20 | [`DocumentChainController.php:65-100`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Http/Controllers/DocumentChainController.php#L65-L100) | **Document Chain Starts at PR:** `traceByReference()` and `traceByTypeAndId()` have no support for Demand Requests (DR). The chain currently treats PR as the root node. | 🔴 High | **YES (Direct Impact)** | ✅ **RESOLVED** (Commit `fcf42852`) |
| **AUD-REP-001** | 2026-10-20 | [`ProcurementReportController.php:48-60`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Http/Controllers/ProcurementReportController.php#L48) | **Reports Lack Demand Request Visibility:** None of the 16 procurement reports track Demand Request volume, store fulfillment rates, or DR $\rightarrow$ PR conversion lag times. | 🟡 Medium | **YES (Reporting)** | Not fixed – out of scope |
| **AUD-VND-001** | 2026-10-20 | [`Modules/Procurement/Http/Controllers/VendorMasterController.php`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Http/Controllers/VendorMasterController.php) | **Orphaned Dead Controller & Views:** Vendor management was consolidated into `Modules/WorkOrder`, but `VendorMasterController.php` (13KB) and `Modules/Procurement/Resources/views/vendors` (5 blade files) remain dead code. | 🟢 Low | No | Not fixed – out of scope |

---

## 3. Docs vs Current Code

Below is the verified audit comparing claims in historical documentation (`FIX_PROGRESS.md`, `REPORT.md`, `01_PROCUREMENT_VIEWS_LOGIC.md`, etc.) with the current live codebase.

### 3.1 Migration Filename Mismatch
- **Document Claim:** `FIX_PROGRESS.md` Section 4.1 lists 12 migrations applied sequentially, including:
  - `2026_09_30_000001_add_foreign_keys_and_cascade_protections.php`
  - `2026_09_30_000002_add_stock_non_negative_check_constraint.php`
  - `2026_09_30_000003_add_unique_company_grn_number_index.php`
  - `2026_09_30_000004_add_unique_company_product_code_index.php`
  - `2026_09_30_000005_add_unique_company_invoice_number_index.php`
  - `2026_09_30_000006_add_unique_company_payment_number_index.php`
- **Actual Codebase:** Those individual files **do not exist** in `Modules/Procurement/Database/Migrations/`. Instead, they were consolidated into:
  - `2026_09_30_000001_create_document_sequences_table.php`
  - `2026_09_30_000002_add_phase1_unique_indexes_and_fk_safety.php`
  - `2026_09_30_000006_add_vendor_warehouse_fk_restrict_safety.php`
- **Verdict:** `FIX_PROGRESS.md` Section 4.1 is stale and reflects an earlier unmerged plan. The database schema itself is intact, but the filenames cited in the doc are inaccurate.

### 3.2 Vendor Master Consolidation & Dead Code
- **Document Claim:** `REPORT.md` (lines 58-59) states all vendor management is consolidated at `/account/vendors` and `/account/procurement/vendors/*` routes will 404.
- **Actual Codebase:** Routes in `Modules/Procurement/Routes/web.php` are indeed commented out. However, `VendorMasterController.php` (13,040 bytes) and the entire view directory `Modules/Procurement/Resources/views/vendors/` (containing `index`, `create`, `edit`, `show`, `rfq_history`) were left behind in the filesystem rather than deleted.
- **Verdict:** Partially stale documentation. Operational routing matches the doc, but clean-up was never executed.

### 3.3 Test Suite Location
- **Document Claim:** `FIX_PROGRESS.md` cites test files running under `tests/Feature/Phase*Test.php`.
- **Actual Codebase:** Core PHPUnit feature tests exist in `tests/Feature/`. However, eleven ad-hoc procedural test runners (e.g. `test_stage3_pr_qa.php` through `test_stage12_reports_qa.php`) exist outside the repository in the parent folder `C:\Users\New User\Desktop\Abdullah\New folder\`.
- **Verdict:** Accurate in that `tests/Feature` is the real test suite; the desktop test files are historical scratch scripts.

### 3.4 Self-Approval Blueprint Execution
- **Document Claim:** `Self_Aprroval_AdminsRights.md` outlines an architectural blueprint to allow Administrators to bypass creator blocks and matrix designated approver gates.
- **Actual Codebase:** Verified in `Modules/Procurement/Services/ProcurementApprovalService.php`. Lines 27-29 and 92-94 contain `if (in_array('admin', user_roles())) { return null; }`.
- **Verdict:** Fully implemented and accurate.

### 3.5 View Refactoring Status
- **Document Claim:** `IMPROVEMENTS/01_PROCUREMENT_VIEWS_LOGIC.md` categorizes 77 view logic findings as "Pending Refactor (Backlog)".
- **Actual Codebase:** Verified. Views (`pr/show.blade.php`, `po/show.blade.php`, `cs/show.blade.php`, `sections/audit_logs.blade.php`) still contain heavy queries, role checks, and inline calculations.
- **Verdict:** Accurately reflects current code state (remains open backlog).

---

## 4. Deep Technical Analysis: D4 Warehouse Rule & Multi-Warehouse Product Conflict

### 4.1 Background & Root Cause
During user testing of multi-warehouse setups, an architectural bottleneck was identified in the existing Inventory module regarding how products and warehouses are linked:
1. **Original Relational Schema:** The database contains an `inventory_product_warehouse` pivot table (`Modules/Inventory/Database/Migrations/2026_07_02_134502_create_inventory_product_warehouse_table.php`) designed to support standard Many-to-Many ($M:N$) relationships: a single product can have distinct stock balances across multiple warehouses (`product_id`, `warehouse_id`, `current_stock`).
2. **Introduction of `products.warehouse_id`:** Migration `2026_09_28_000014_add_warehouse_id_to_products_table.php` added a nullable `warehouse_id` foreign key directly onto the `products` table.
3. **Hard Validation on Product Creation:** On `/account/products/create` ([`resources/views/products/ajax/create.blade.php:140-142`](file:///c:/wamp64/www/pms_badar/resources/views/products/ajax/create.blade.php#L140-L142)), selecting a Warehouse was made mandatory (`fieldRequired="true"`, `required`). As a result, every new product was permanently bound to a single "Home Warehouse" at creation time.
4. **Hardcoded Inward Restriction (D4 Rule):** In commit `a8e74d6` (Sep 30, 2026), a constraint titled `// Warehouse Rule (D4 Enforcement)` was implemented in [`StockManagerService.php:29-38`](file:///c:/wamp64/www/pms_badar/Modules/Inventory/Services/StockManagerService.php#L29-L38):
   ```php
   if (in_array($transactionType, ['opening', 'stock_in', 'return', 'grn', 'adjustment'])) {
       $product = Product::find($productId);
       if ($product && !empty($product->warehouse_id) && (int)$product->warehouse_id !== (int)$warehouseId) {
           $homeWh = InventoryWarehouse::where('id', $product->warehouse_id)->value('name') ?? "Warehouse #{$product->warehouse_id}";
           $targetWh = InventoryWarehouse::where('id', $warehouseId)->value('name') ?? "Warehouse #{$warehouseId}";
           throw new Exception("Warehouse Rule (D4) Violation: Product '{$product->name}' is assigned to warehouse '{$homeWh}', cannot add stock to warehouse '{$targetWh}'.");
       }
   }
   ```
5. **Stock-In Controller Filtering:** [`InventoryStockInController.php:47-50`](file:///c:/wamp64/www/pms_badar/Modules/Inventory/Http/Controllers/InventoryStockInController.php#L47-L50) strictly filters products by `where('warehouse_id', $warehouseId)`, and lines 64–70 return only the assigned warehouse.
6. **GRN Pre-validation:** [`GoodsReceivedNoteController.php:265-276`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Http/Controllers/GoodsReceivedNoteController.php#L265-L276) duplicates this D4 check, throwing a validation error if goods are received into a warehouse different from the product's assigned `warehouse_id`.

### 4.2 The Conflict & Business Impact
- **Catalog Uniqueness vs Warehouse Locking:** The ERP enforces that product names and product codes are unique company-wide. Duplicate products cannot be created.
- **The Breakdown:** Once a product (e.g. "Dell Inspiron 15") is created and tied to Warehouse A, it is impossible to stock it into Warehouse B. The product does not appear in Warehouse B's Stock-In dropdown, and attempting to force stock-in throws a fatal D4 exception.
- **Verdict:** This is an architectural conflict / logical bug in the existing Inventory module. The pivot table `inventory_product_warehouse` exists precisely to track multi-warehouse stock, but the D4 rule artificially constrains products to a 1:1 relationship with a single warehouse.

### 4.3 Does This Affect the Demand Request (DR) Module?
**NO. The DR module is completely unaffected and will function without issues:**
1. **DR Employee Create / Edit:** The DR product dropdown query uses a `LEFT JOIN inventory_product_warehouse` across all active catalog products. It does **NOT** filter by `products.warehouse_id`. Any employee at any warehouse can select any product and see their warehouse's available stock (or `Available: 0` if unstocked).
2. **HOD Review & Approval:** Workflow state transitions require no inventory operations.
3. **Store Stock Issuance:** Stock issuance calls [`StockManagerService::removeStock()`](file:///c:/wamp64/www/pms_badar/Modules/Inventory/Services/StockManagerService.php#L117). **Verification confirms `removeStock()` does NOT contain the D4 rule.** It only checks whether `inventory_product_warehouse.current_stock >= requested_quantity`. Existing stock can be issued seamlessly.
4. **Store PR Creation:** If stock is 0 or insufficient, Store generates a PR for the remainder.
5. **Downstream GRN (Existing Issue):** The D4 restriction only affects the downstream GRN step in the existing procurement module if a product is received into a warehouse different from its initial creator warehouse (`AUD-GRN-001`). Per Project Rule 7, existing procurement bugs remain segregated and will not be modified during DR feature development.

### 4.4 Proposed Future Solution (For QA & Lead Review)
When the QA team and Tech Lead schedule the inventory refactoring, the clean solution is:
1. **Decouple Catalog from Warehouse:** On `/account/products/create`, make `warehouse_id` optional or rename it to `default_warehouse_id` (used only for initial stock suggestion, not as a permanent locking FK).
2. **Allow Universal Stock-In:** In `InventoryStockInController@getWarehouseProducts`, remove `where('warehouse_id', $warehouseId)` so all active catalog products appear in the Stock-In dropdown for any warehouse.
3. **Remove D4 Exception:** In `StockManagerService::addStock()` and `GoodsReceivedNoteController`, remove the D4 exception so `InventoryProductWarehouse::firstOrCreate(['product_id' => ..., 'warehouse_id' => ...])` can dynamically create and maintain stock balances in whichever warehouse receives the items.

### 4.5 GRN Stock Inward & Warehouse Disconnect Verification (Impact on DR Loop)
- **Codebase Verification:** When a Goods Received Note inspection passes in [`GoodsReceivedNoteController.php:357-370`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Http/Controllers/GoodsReceivedNoteController.php#L357-L370), the system executes:
  ```php
  StockManagerService::addStock(
      company()->id,
      $grnItem->product_id,
      $grn->warehouse_id,
      $passed,
      'grn',
      $grn->grn_number,
      $unitCost,
      "GRN received from PO #{$grn->po_number}. " . ($itemData['defect_reasons'] ?? ''),
      user()->id,
      $serialsArray,
      'procurement_grn',
      $grn->id
  );
  ```
  Inside [`StockManagerService.php:46-51`](file:///c:/wamp64/www/pms_badar/Modules/Inventory/Services/StockManagerService.php#L46-L51), this executes:
  ```php
  $stock = InventoryProductWarehouse::firstOrCreate([
      'product_id' => $productId,
      'warehouse_id' => $warehouseId,
  ]);
  $stock->current_stock += $quantity;
  $stock->save();
  ```
  **Verdict:** GRN **DOES** successfully increment `inventory_product_warehouse.current_stock` for `$grn->warehouse_id`.

- **The Identified Gap (Affecting DR Completion Flow):**
  In the current Procurement schema, neither `procurement_purchase_requisitions` nor `procurement_purchase_orders` carry `warehouse_id` (logged as `AUD-PR-001`). When creating a GRN on [`grn/create.blade.php`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Resources/views/grn/create.blade.php), the warehouse is manually selected by the user (`$request->warehouse_id`) rather than inheriting from the originating PR/DR.
  If the receiving user selects a warehouse different from the originating DR's warehouse:
  1. Stock will land in that different warehouse, meaning the originating DR will show 0 available stock in its intended warehouse and cannot be issued to the employee without a manual inter-warehouse transfer.
  2. If the product's assigned `products.warehouse_id` does not match the GRN's selected warehouse, the D4 pre-validation rule in `GoodsReceivedNoteController.php:272` will reject the receipt.
  *Note:* Phase 1 adds `warehouse_id` to PR, enabling future downstream inheritance. The existing GRN form behavior is out of scope and will not be modified.

---

## 5. Reference Pages with Custom CSS (Inventory Module)

Per project guidelines, the following reference pages from `Modules/Inventory` contain custom `<style>` blocks and non-standard CSS overrides. They serve as references for **functional behavior only**. The Demand Request (DR) module must **NOT** replicate any of this custom styling, but rather adhere strictly to native Worksuite CSS and components (these existing styles must not be fixed or modified during DR work):

| Page / File | Line(s) | Description of Custom Styling | Severity | Action for DR |
|---|---|---|---|---|
| [`Modules/Inventory/Resources/views/stock-out/create.blade.php`](file:///c:/wamp64/www/pms_badar/Modules/Inventory/Resources/views/stock-out/create.blade.php#L160-L205) | L160–205 | Injects `<style>` block overriding Select2 `.select2-selection--single` height, padding, borders, and line heights. | 🟡 Medium | Reference for AJAX lookup behavior only. DR must use standard Worksuite selectpicker components without custom CSS. |
| [`Modules/Inventory/Resources/views/stock-in/create.blade.php`](file:///c:/wamp64/www/pms_badar/Modules/Inventory/Resources/views/stock-in/create.blade.php#L145-L180) | L145–180 | Injects `<style>` block overriding Select2 `.select2-selection--single` styling inside line-item tables. | 🟡 Medium | Reference for dynamic dropdown behavior only. DR must use native Worksuite form controls. |
| [`Modules/Inventory/Resources/views/index.blade.php`](file:///c:/wamp64/www/pms_badar/Modules/Inventory/Resources/views/index.blade.php#L179-L188) | L179–188 | Injects `<style>` block with custom `.rounded-lg`, `.shadow-sm`, and pulse keyframe animations. | 🟢 Low | Out of scope; do not copy to DR. |
| [`Modules/Inventory/Resources/views/opening-stock/create.blade.php`](file:///c:/wamp64/www/pms_badar/Modules/Inventory/Resources/views/opening-stock/create.blade.php#L4-L20) | L4–20 | Injects `<style>` block for layout sizing and custom table header backgrounds. | 🟢 Low | Out of scope; do not copy to DR. |
| [`Modules/Inventory/Resources/views/adjustments/create.blade.php`](file:///c:/wamp64/www/pms_badar/Modules/Inventory/Resources/views/adjustments/create.blade.php#L4-L20) | L4–20 | Injects `<style>` block overriding selectpicker dropdown styling. | 🟢 Low | Out of scope; do not copy to DR. |
| [`Modules/Procurement/Resources/views/pr/create.blade.php`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Resources/views/pr/create.blade.php#L193-L209) | L193–209 | Injects `<style>` block with 3 custom CSS overrides on line-item bootstrap-select dropdowns (detailed below). | 🟢 Low | Reference page for functional workflow only. DR uses native bootstrap-select attributes (`data-container="body"`, `data-width="100%"`) and Worksuite grid utilities with zero custom CSS. |

### 5.1 PR Create Custom CSS Dropdown Rules Analysis (`pr/create.blade.php:193-209`)
1. `.item-row .bootstrap-select .dropdown-menu { max-width: 100% !important; width: 100% !important; }`
   - **Real problem covered:** Bootstrap-Select's default CSS specifies `min-width: 100%` without a `max-width`, which caused long product names (up to 204 characters) to stretch the dropdown menu across the entire screen (1400px+) and break table cell boundaries.
2. `.item-row .bootstrap-select .dropdown-menu li a.dropdown-item { padding: 4px 10px !important; }`
   - **Real problem covered:** Bootstrap 4's default dropdown item padding is `1.5rem` (24px) on each side (48px total horizontal space), which wasted significant room inside narrow table columns.
3. `.item-row .bootstrap-select .dropdown-menu li a span.text { padding-right: 0 !important; }`
   - **Real problem covered:** Worksuite's global `main.css:16395` forces an additional `20px` right padding on `.dropdown-item span`, which combined with the 24px item padding and vertical scrollbar caused early text truncation (`...`) despite available whitespace.

---

## 6. Conclusion & DR Impact

1. **Schema Extension is Mandatory:** A migration adding `dr_id` and `dr_number` to `procurement_purchase_requisitions`, and `dr_item_id` to `procurement_pr_items`, is essential before PR creation can be automated from DR.
2. **Document Chain Integration:** `DocumentChainController` must be updated to register `dr` as the root document of the procurement chain.
3. **Inventory Service Reuse:** `StockManagerService::removeStock()` is already proven and production-tested; the DR store issuance workflow should reuse this service directly rather than duplicating inventory logic.
4. **D4 Independence:** The DR module architecture is fully independent of the D4 warehouse conflict, ensuring smooth development and testing across all 8 phases.

---

## 7. Resolution Register & Verified Fix History

### 7.1 AUD-PR-001: Schema Extension for DR $\rightarrow$ PR Link
* **Status:** ✅ **RESOLVED & IMPLEMENTED** (Migration `2026_10_21_000003`)
* **Details:** Added `dr_id`, `dr_number`, `warehouse_id`, and `segment_id` to `procurement_purchase_requisitions`, and `dr_item_id` & `remarks` to `procurement_pr_items`. Fully tested and operational.

### 7.2 AUD-DR-001: DR RBAC, Segregation of Duties & Allow-List Enforcement
* **Status:** ✅ **RESOLVED & VERIFIED** (Commit `058f7d2a`)
* **Details:** Enforced Worksuite allow-list checks (`!in_array(...)`), creator edit/delete scoping via `isCreator`, and company scoping in FormRequests. Verified that when permissions are toggled OFF in Worksuite UI, `permission_type_id = 5` (`'none'`) strictly blocks unauthorized users.

### 7.3 AUD-DR-002: DR Quantity Comparison 2-Decimal Precision Bug
* **Status:** ✅ **RESOLVED & VERIFIED** (Commit `380523dd`)
* **Details:** Fixed binary floating-point subtraction issue (`0.10` max issuable being blocked when entering `0.1`). Implemented centralized 2-decimal rounded comparison helpers (`DemandRequestItem::qtyGt`, `qtyLt`, `qtyEq`, etc.) matching MySQL's `decimal(12,2)` column definition.

### 7.4 AUD-DR-003: DocumentNumberService Prefix Decoupling Bug
* **Status:** ✅ **RESOLVED & VERIFIED** (Commit `e1ce191f`)
* **Details:** Fixed sequence generator ignoring `procurement_settings` custom prefixes & digits for RFQ, PO, GRN, QC, PINV, PAY, CTR. Connected all document types dynamically to `ProcurementSetting` instance with single fetch and prefix normalization (`rtrim($prefix, '-') . '-'`).

### 7.5 AUD-DR-004: DR Prefix & Digits Configuration in Procurement Settings
* **Status:** ✅ **RESOLVED & VERIFIED** (Commit `038332f6` & Migration `2026_10_26_000001_enhance_procurement_settings_for_dr.php`)
* **Details:** Added `dr_prefix` (default `'DR-'`) and `dr_digits` (default `5`) columns to `procurement_settings` table as an enhancement to migration `2026_09_27_000003`. Consolidated full lifecycle alignment with DR ordered first across `ProcurementSetting` model fillable/defaults, `ProcurementSettingController` validation and update handler, `settings/index.blade.php` UI inputs at the top of the prefixes grid, and `DocumentNumberService::formatNumber` switch cases. Fortified backend validation in `ProcurementSettingController::update` with `required|integer|min:3|max:10` and defensive zero-fallback casting across all document types. Tested and verified in atomic transaction.

### 7.6 AUD-DOC-001: Document Number Period & Digit Inconsistency Analysis
* **Status:** ✅ **RESOLVED & IMPLEMENTED** (Commit 2329af3a)
* **Resolution Details:**
  1. Standardized all procurement document numbering to {PREFIX}-{YYYY}-{5 DIGITS} (DR, PR, RFQ, CS, PO, GRN, QC, PINV, PAY, CTR).
  2. Synchronized sequence period with company timezone via 
ow(company()->timezone)->format('Y') per Project Rule 9.
  3. Replaced PR's monthly YYYYMM format with annual YYYY, preventing monthly sequence fragmentations.
  4. Added annual period to DR format for complete lifecycle chain alignment.
  5. Upgraded CS and Quotation padding from 4 digits to standard 5 digits for uniform DataTables badge width and natural SQL sorting.
  6. Fortified indExistingMaxNumber() regex to maintain seamless backwards compatibility with legacy numbers.
* **Affected Document Types:**
  - **PR (Purchase Requisition):** Generates `PR-YYYYMM-XXXXX` (Period: `now()->format('Ym')`, dynamic digits default 5).
  - **RFQ, PO, GRN, QC, PINV, PAY, CTR:** Generate `PREFIX-YYYY-XXXXX` (Period: `now()->format('Y')`, dynamic digits default 5).
  - **CS (Comparative Statement) & QTN (Quotation):** Generate `CS-YYYY-XXXX` / `QTN-YYYY-XXXX` (Period: `now()->format('Y')`, hardcoded 4 digits, hardcoded prefixes, not connected to `procurement_settings`).
  - **DR (Demand Request):** Generates `DR-XXXXX` (No period, dynamic digits default 5, deliberate design matching internal inventory movement numbers like `ADJ-`, `STKIN-`, `ISS-`).
* **Root Cause & History:**
  - The period format split (`pr` -> `Ym` vs others -> `Y`) was present from the initial commit (`a8e74d6b`, Sep 30, 2026).
  - The 4-digit hardcoded format for CS/QTN was also in the initial commit (`a8e74d6b`, Sep 30, 2026) and was not migrated when RFQ/PO/GRN were connected to `procurement_settings` in commit `e1ce191f`.
* **Standardization Blueprint (If Lead Decides to Unify Later):**
  1. *Period Unification:* In `DocumentNumberService::getDefaultPeriod()`, unify `pr` to `now()->format('Y')` (or all to `Ym`).
  2. *CS/QTN Settings Integration:* Add `cs_prefix`, `cs_digits`, `quotation_prefix`, and `quotation_digits` to `procurement_settings` table and connect them dynamically in `DocumentNumberService::formatNumber()`.
  3. *DR Period (Optional):* If DR is also required to reset annually, add `dr` to `getDefaultPeriod()` and concatenate `` in `case 'dr'`.

### 7.7 AUD-CHN-001: Universal Document Chain Root Node Integration for Demand Requests (DR)
* **Status:** ✅ **RESOLVED & VERIFIED** (Commit `fcf42852`, `cba5e628`, `7a0ef160`)
* **Details:** `DocumentChainController.php` was extended to register Demand Requests (`dr`) as the universal root node of the procurement lifecycle chain.
  - Implemented `buildChainFromDr(\Modules\Procurement\Entities\DemandRequest $dr)` which inspects linked PR and recursively maps downstream documents (`DR -> PR -> RFQ -> Quotations -> CS -> PO -> GRN -> Invoice -> Payment`).
  - Added `'dr'` handler in `traceByTypeAndId()` to load DR node directly.
  - Added DR lookup in `traceByReference()` so searching any `DR-XXXXX` reference immediately loads the entire lifecycle.
  - Added Quotation Card and unified view buttons across `chain.index` and `sections/related_documents.blade.php`.

### 7.8 AUD-QTY-001: Procurement Quantities Standardized to Integer Across Schema & Controllers
* **Status:** ✅ **RESOLVED & VERIFIED** (Migration `2026_10_31_000001_convert_procurement_quantities_to_integer.php`, Commits `7b123f1b`, `611642dc`, `007bec51`)
* **Details:** All quantity columns across all procurement tables (`procurement_pr_items`, `procurement_rfq_items`, `procurement_quotation_items`, `procurement_po_items`, `procurement_grn_items`, `procurement_inspection_items`, `procurement_invoice_items`) were migrated from `decimal(12,2)` to unsigned `integer`.
  - Added safe auto-rounding for legacy fractional data prior to altering schema.
  - Standardized FormRequest validations to `integer|min:1`.
  - Added global input integer mask event listener preventing decimal inputs in UI.

### 7.9 AUD-PR-DR-001: Mandatory DR Linkage and Dynamic Pre-filling on PR Creation
* **Status:** ✅ **RESOLVED & VERIFIED** (Commit `25f9d25f`, `b549fdca`, `6868c810`)
* **Details:** Enforced mandatory linkage of approved Demand Requests during PR creation.
  - Added dynamic AJAX DR picker with live item synchronization.
  - Clickable DR number badges in PR views directing users to upstream Demand Requests.
  - Added DR source column and search filter to Requisition index table.



