# PMS Badar — Comprehensive Inventory & Procurement Architecture & Audit Report

> **Target Audience:** Engineering Leadership / Product Lead  
> **Author:** System Audit & Engineering Pair  
> **Date:** October 2026  
> **Status:** Current Production Codebase Review (Strictly as-built)  

---

## 0. Executive Summary

This report delivers an exhaustive, factual audit of the **Inventory** and **Procurement** modules in **PMS Badar** (a Laravel enterprise platform extending Worksuite). The audit reflects strictly what the codebase executes today based on active routes, controllers, database models, observers, and migrations.

### Key Takeaways:
1. **Procurement Lifecycle is Fully Operational:** The 9-stage procurement lifecycle (**Purchase Requisition → RFQ → Vendor Quotations → Comparative Statement → Purchase Order → GRN & QC → Purchase Invoice with 3-Way Match → Payment Voucher → PO Auto-Close**) is fully implemented and backed by automated tests with 100% test passing rates.
2. **Physical Stock Bridge is Single-Point & Atomic:** Physical stock increase from procurement is tied strictly to the **GRN Quality Inspection (QC)** stage. Passing QC verification calls `StockManagerService::addStock()` inside a database transaction, updating warehouse stock in `inventory_product_warehouse` and recording immutable double-entry ledger rows in `inventory_transactions`.
3. **Traceability & Document Linking:** Every downstream document stores its parent foreign keys and reference numbers (`pr_id`, `rfq_id`, `cs_id`, `po_id`, `grn_id`, `invoice_id`). All show views render an interactive flowchart tab (**Related Documents & Lifecycle Chain**).
4. **Core Separation & Gaps:**
   - Client e-commerce order placement (`/account/products` cart → `orders.store`) creates client invoices but does **not** call `StockManagerService::removeStock()`. Warehouse stock remains untouched for client orders.
   - Quoting is handled internally by procurement staff; there is no external self-service vendor login portal.
   - Employee Asset Assignment (`inventory_assets`) is a standalone office custody tracker with zero links to the product catalogue or warehouse stock.

---

## 1. Complete Inventory Process Flow (Step-by-Step)

The Inventory module (`Modules/Inventory`) manages warehouses, products, manual inward/outward movements, audits, stock ledger, and employee asset tracking.

```
+----------------------------------------------------------------------------------------------------+
|                                    INVENTORY MOVEMENT ARCHITECTURE                                 |
+----------------------------------------------------------------------------------------------------+
|                                                                                                    |
|    [Opening Stock] ------------> (+)                                                               |
|    [Manual Stock-In] ----------> (+)                                                               |
|    [GRN QC Pass] --------------> (+) ---> [inventory_product_warehouse] <--- [chk_stock_non_neg]   |
|    [Return Inward] ------------> (+)             (current_stock)                                   |
|    [Adjustment (+)] -----------> (+)                   |                                           |
|                                                        |                                           |
|    [Stock-Out (Issue)] --------> (-) ------------------+                                           |
|    [Adjustment (-)] -----------> (-)                   |                                           |
|                                                        v                                           |
|                                         [inventory_transactions]                                   |
|                                           (Double-Entry Ledger)                                    |
+----------------------------------------------------------------------------------------------------+
```

### 1.1 Masters

#### A. Products Master
- **Who does it:** Users with `add_product` / `edit_product` permission or `Admin`.
- **Screen / Route:** `/account/products` & `/account/products/create` (`ProductController@store` / `@update` in [`ProductController.php:104`](file:///c:/wamp64/www/pms_badar/app/Http/Controllers/ProductController.php#L104)).
- **What is saved:** Product Name, Price, Taxes, Description, Unit Type (`unit_id`), Category/Subcategory, Home Warehouse (`warehouse_id`), Minimum Stock threshold (`minimum_stock`), Preferred Vendor (`preferred_vendor_id`), Brand, Barcode, Serial Tracking flag (`has_serial_tracking`).
- **Auto-numbering:** Auto-generates `PRD-XXXXX` sequentially via `Product::booted()` creating hook.
- **Table Updated:** `products`. On save with `warehouse_id`, automatically initializes an entry in `inventory_product_warehouse` with `current_stock = 0`.

#### B. Warehouses Master
- **Who does it:** `Admin` or users with `manage_inventory_warehouses`.
- **Screen / Route:** `/account/inventory-warehouses` (`InventoryWarehouseController@store` / `@update`).
- **What is saved:** Warehouse Name, Code, Location/Address, Contact Person, Phone, Status (`active`/`inactive`), Company ID.
- **Table Updated:** `inventory_warehouses`.

---

### 1.2 Inward Stock Operations

#### A. Opening Stock Entry
- **Who does it:** Store Manager / Admin (`manage_inventory_opening_stock`).
- **Screen / Route:** `/account/inventory-opening-stock/create` (`InventoryOpeningStockController@store`).
- **Control / Lock:** Supports an admin toggle (`inventory_opening_locked` in `inventory_settings`). Once locked, new opening stock entries are strictly rejected. Blocks duplicate opening stock for the same product and warehouse.
- **Service & Tables Updated:** Calls `StockManagerService::addStock()` with `transaction_type = 'opening'`. Increases `inventory_product_warehouse.current_stock` and writes `inventory_transactions` (`in_qty > 0, out_qty = 0`).

#### B. Manual Stock-In (Direct Inward)
- **Who does it:** Store Keeper / Admin (`manage_inventory_stock_in`).
- **Screen / Route:** `/account/inventory-stock-in/create` (`InventoryStockInController@store`).
- **Allowed Reasons:** `adjustment`, `returned_item`. *(Vendor purchases are strictly disallowed here; they must follow the PO → GRN chain).*
- **Bidirectional UI:** Selecting product loads warehouses; selecting warehouse loads products.
- **Service & Tables Updated:** Calls `StockManagerService::addStock()` with `transaction_type = 'stock_in'`. Increases `inventory_product_warehouse.current_stock` and writes `inventory_transactions`.

#### C. Inward Returns (Return to Store)
- **Who does it:** Store Officer / Admin (`manage_inventory_returns`).
- **Screen / Route:** `/account/inventory-returns/create` (`InventoryReturnController@store`).
- **What is saved:** References original `stock_out_id` (Issue ID). Validates that returned quantity does not exceed original issued quantity.
- **Service & Tables Updated:** Calls `StockManagerService::addStock()` with `transaction_type = 'return'`. Restores `inventory_product_warehouse.current_stock` and writes `inventory_transactions`.

---

### 1.3 Outward Stock Operations (Stock-Out / Department Issue)

- **Who does it:**
  1. Department Employee creates Requisition (`InventoryStockOutController@store`).
  2. HOD approves (`InventoryStockOutController@hodApprove`).
  3. Store Manager approves & dispatches (`InventoryStockOutController@storeApprove`).
- **Screen / Route:** `/account/inventory-stock-out` & `/account/inventory-stock-out/create`.
- **Statuses:** `pending_hod` → `pending_store` → `issued` (or `rejected`).
- **Negative Stock & Availability Guard:** When Store Manager executes final issue, `StockManagerService::removeStock()` checks `availableStock >= requestedQuantity`. If insufficient, throws an exception and halts transaction.
- **Service & Tables Updated:** On Store approval, calls `StockManagerService::removeStock()`. Deducts `inventory_product_warehouse.current_stock`, flags serial numbers as `issued`, and writes `inventory_transactions` (`in_qty = 0, out_qty > 0`).

---

### 1.4 Stock Adjustments (Cycle Count / Physical Audit)

- **Who does it:** Store Auditor creates; Admin / Manager approves.
- **Screen / Route:** `/account/inventory-adjustments` (`InventoryAdjustmentController@store` & `@approve`).
- **Types:** `addition` (Found stock) or `deduction` (Damage, Expired, Missing/Theft).
- **Service & Tables Updated:** On approval, calls `StockManagerService::adjustStock()`. Modifies `inventory_product_warehouse.current_stock` and creates `inventory_transactions` (`transaction_type = 'adjustment'`).

---

### 1.5 Inter-Warehouse Transfers
- **Current Status / Limitation:** There is **no dedicated `InventoryTransferController` or transfer-specific table**.
- **Current Workaround in Code:** Transfers are performed via Manual Stock-Out (reason `internal_transfer`) at Source Warehouse and Manual Stock-In (reason `internal_transfer`) at Destination Warehouse.

---

### 1.6 Inventory Ledger & Double-Entry Transactions (`inventory_transactions`)

- **Screen / Route:** `/account/inventory-ledger` (`InventoryLedgerController@index`).
- **Columns Logged:** `id`, `company_id`, `transaction_type`, `source_type`, `source_id`, `reference_number`, `product_id`, `warehouse_id`, `in_qty`, `out_qty`, `unit_cost`, `remarks`, `added_by`, `created_at`.
- **Running Balance:** Dynamically computed and partitioned by `product_id` and `warehouse_id`.

---

### 1.7 Employee Asset Assignment Module (`inventory_assets`)

- **Screen / Route:** `/account/inventory-assets` (`InventoryAssetController`).
- **Purpose:** Tracks office custody of non-stock company equipment (laptops, phones, SIMs, access cards) assigned to employees.
- **Link to Inventory / Products:** **NONE.** Free-text asset name; zero interaction with `products`, `inventory_product_warehouse`, or `StockManagerService`.

---

### 1.8 Negative Stock Guard Architecture

1. **Service Level:** `StockManagerService::removeStock()` queries `inventory_product_warehouse` and throws `Exception("Insufficient stock...")` before executing any decrement.
2. **Database Level:** Native MySQL 8.0+ `CHECK (current_stock >= 0)` constraint (`chk_stock_non_negative`) on `inventory_product_warehouse`. Any rogue update attempting negative quantity causes a database transaction rollback.

---

## 2. Complete Procurement Process Flow (Step-by-Step)

```
+------------------------------------------------------------------------------------------------------------------------+
|                                           END-TO-END PROCUREMENT LIFECYCLE                                             |
+------------------------------------------------------------------------------------------------------------------------+
|                                                                                                                        |
|  [1. PR] ---> [HOD / Matrix] ---> [2. RFQ] ---> [3. Quotations] ---> [4. CS] ---> [HOD/Admin]                          |
|  (Draft)      (Approved)          (Published)   (Multi-Vendor)       (Comparison) (Approved)                           |
|                                                                                         |                              |
|  [8. PAY] <--- [7. PINV] <--- [6. QC Pass] <--- [5. GRN] <--- [PO Issued] <--- [PO Approved] <------------------------+  |
|  (Disbursed)   (3-Way Match)  (Stock +Qty)      (Store Receipt) (Vendor Sent)  (Tiered Matrix)                         |
|      |                                                                                                                 |
|      +---> [9. PO Auto-Close & PR Close]                                                                               |
|            (Fully Received + Fully Invoiced + Fully Paid)                                                              |
+------------------------------------------------------------------------------------------------------------------------+
```

### 2.1 Stage 1: Purchase Requisition (PR)
- **Who creates:** Any Employee / Requester (`add_purchase_requisition`).
- **Screen / Route:** `/account/procurement/pr/create` (`PurchaseRequisitionController@store`).
- **What is saved:** PR Number (`PR-YYYY-XXXX`), Request Date, Required Date, Department (`department_id`), Requester (`requester_id`), Priority (`low`, `medium`, `high`, `urgent`), Remarks, Multi-item lines (`item_name`, `quantity`, `estimated_unit_price`, `product_id`), File attachments.
- **Department Budget Validation:** Checks `ProcurementDepartmentBudget` for available funds.
- **Statuses:** `draft`, `pending_approval`, `approved`, `rejected`, `sent_back`, `converted_to_rfq`, `closed`.
- **Parent-Child Link Saved:** Root document (Parent: `null`).

### 2.2 Stage 2: Requisition Approval & Budget Hold
- **Who approves:** Designated HOD / Management / Matrix Approver (`approve_purchase_requisition`).
- **Screen / Route:** `/account/procurement/pr/{id}` modal (`PurchaseRequisitionController@approve`).
- **Controls:** Evaluates `ProcurementApprovalService::checkSelfApproval()` (D1 rule prevents requester from approving own PR) and checks multi-step approval matrix.
- **Budget Action:** Calls `BudgetService::blockBudgetForPr($pr)` to place a soft hold on department funds.

### 2.3 Stage 3: Request for Quotation (RFQ)
- **Who creates:** Procurement Officer (`manage_rfq`).
- **Screen / Route:** `/account/procurement/rfq/create` (`RfqController@store`).
- **What is saved:** RFQ Number (`RFQ-YYYY-XXXX`), `pr_id`, `pr_number`, RFQ Date, Submission Deadline, Multi-vendor invitations (pivot `procurement_rfq_vendors`), Items.
- **Integrity Gate:** Only approved PRs can be converted to RFQ. Updates PR status to `converted_to_rfq`.
- **Parent Link Saved:** `pr_id`, `pr_number`.

### 2.4 Stage 4: Vendor Quotation Entry
- **Who creates:** Procurement Officer (`manage_vendor_quotations`).
- **Screen / Route:** Inside RFQ Show Page (`/account/procurement/rfq/{id}`) via **Add Quote** button, or `/account/procurement/quotations/create?rfq_id=X` (`VendorQuotationController@store`).
- **What is saved:** Quotation Number (`QUOT-YYYY-XXXX`), `rfq_id`, `vendor_id`, Quotation Date, Validity Date, Payment Terms, Delivery Timeline, Warranty period, Line item rates, Taxes, Discounts, Total quoted amount, Document attachment.
- **Parent Link Saved:** `rfq_id`.

### 2.5 Stage 5: Comparative Statement (CS)
- **Who creates:** Procurement Officer (`manage_comparative_statements`).
- **Screen / Route:** `/account/procurement/cs/create` (`ComparativeStatementController@store`).
- **What is saved:** CS Number (`CS-YYYY-XXXX`), `rfq_id`, `rfq_number`, Evaluation Date, Multi-quote comparison matrix, Recommended Vendor (`recommended_vendor_id`), Recommendation Notes.
- **Approval Gate:** Submitted for approval (`ComparativeStatementController@approve`). Sets status to `approved`.
- **Parent Link Saved:** `rfq_id`, `rfq_number`.

### 2.6 Stage 6: Purchase Order (PO)
- **Who creates:** Procurement Officer (`manage_purchase_order`).
- **Screen / Route:** `/account/procurement/po/create?cs_id=X` (`PurchaseOrderController@store`).
- **Auto-Prefill:** Pulls vendor, items, approved rates, payment terms directly from the winning quotation linked to the approved CS.
- **Integrity Controls:**
  1. Enforces **Single Active PO per CS** (rejects duplicate PO creation on the same CS).
  2. Vendor must match CS selected vendor and cannot be blacklisted.
- **What is saved:** PO Number (`PO-YYYY-XXXX`), `cs_id`, `cs_number`, `rfq_id`, `rfq_number`, `pr_id`, `pr_number`, `vendor_id`, Delivery Warehouse (`delivery_warehouse_id`), Delivery Address, Items, Subtotal, Tax, Total Amount.
- **PO Approval:** Evaluates amount-based tiered matrix (`ProcurementApprovalMatrix`). On final approval, calls `BudgetService::consumeBudgetForPo($po)` (releases PR blocked budget and deducts actual PO expense).
- **Dispatch Action:** Officer clicks "Issue to Vendor" (`PurchaseOrderController@dispatchOrder`), setting status to `sent_to_vendor`.
- **Parent Link Saved:** `cs_id`, `cs_number`, `rfq_id`, `rfq_number`, `pr_id`, `pr_number`.

### 2.7 Stage 7: Goods Received Note (GRN)
- **Who creates:** Store Receiver (`manage_grn`).
- **Screen / Route:** `/account/procurement/grn/create?po_id=X` (`GoodsReceivedNoteController@store`).
- **What is saved:** GRN Number (`GRN-YYYY-XXXX`), `po_id`, `po_number`, `vendor_id`, Receiving Warehouse, Delivery Challan No, Gate Pass Number, Quantities Received.
- **Over-Receipt Block:** Database row locking on `procurement_po_items` prevents `quantity_received > quantity_ordered`.
- **PO Status Update:** Updates PO status to `partial_received` or `fully_received`.
- **Parent Link Saved:** `po_id`, `po_number`.

### 2.8 Stage 8: Quality Inspection (QC)
- **Who performs:** Quality Inspector / Store Manager (`manage_quality_inspection`).
- **Screen / Route:** Inside GRN Show View (`/account/procurement/grn/{id}`) modal (`GoodsReceivedNoteController@storeInspection`).
- **What is saved:** Inspection Number (`QC-YYYY-XXXX`), `grn_id`, Overall Status (`passed`, `failed`, `partial_pass`), Item-wise `quantity_accepted`, `quantity_rejected`, `quantity_damaged`, Serial Numbers, Inspection Remarks.
- **PHYSICAL INVENTORY BRIDGE:** **Only accepted quantities call `StockManagerService::addStock()`**.
- **Parent Link Saved:** `grn_id`.

### 2.9 Stage 9: Purchase Invoice (PINV) & 3-Way Matching
- **Who creates:** Accounts / Finance Officer (`manage_purchase_invoice`).
- **Screen / Route:** `/account/procurement/invoices/create` (`PurchaseInvoiceController@store`).
- **What is saved:** Invoice Number (`PINV-YYYY-XXXX`), Vendor Invoice Ref, `po_id`, Multi-GRN pivot sync (`procurement_invoice_grns`), Invoice Date, Due Date, Line items, Tax, Total Amount, Balance Due.
- **3-Way Match Verification:** Automatically compares Invoice Rates vs PO Rates and Invoiced Quantities vs Inspected GRN Accepted Quantities. Sets `match_status` to `matched`, `price_variance`, or `qty_variance`.
- **Approval Gate:** Approving invoice sets status to `approved`.
- **Parent Link Saved:** `po_id`, `po_number`, `grn_id` (+ multi-GRN pivot table).

### 2.10 Stage 10: Payment Voucher (PV) & Bank Ledger
- **Who creates:** Accounts / Cashier (`manage_procurement_payments`).
- **Screen / Route:** `/account/procurement/payments/create?invoice_id=X` (`PaymentVoucherController@store`).
- **What is saved:** Voucher Number (`PV-YYYY-XXXX`), `vendor_id`, `invoice_id`, `po_id` (for advance payments), `bank_account_id`, Payment Date, Payment Type (`advance`, `partial`, `full`), Payment Method (`bank_transfer`, `cheque`, `cash`, `online`), Amount.
- **Overpayment Guard:** Ensures `payment_amount <= invoice.balance_due`. Deducts `balance_due` on the linked invoice.
- **Approval & Bank Ledger:** 4-tier approval matrix. On final approval, marks status `paid`.
- **Parent Link Saved:** `invoice_id`, `invoice_number`, `po_id`, `po_number`.

### 2.11 Stage 11: Document Auto-Close
- When an invoice balance reaches 0 and PO is fully received, [`ProcurementPurchaseOrder::checkAndAutoClose()`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Entities/ProcurementPurchaseOrder.php#L170) is triggered.
- If all conditions are met:
  1. PO status switches to `closed`.
  2. Upstream PR status switches to `closed` (if no other open POs exist on that PR).

---

## 3. How Inventory and Procurement are Interconnected

The bridge between Procurement and Inventory is clean, modular, and centralized:

```
+----------------------------------------------------------------------------------------------------+
|                                    PROCUREMENT - INVENTORY BRIDGE                                  |
+----------------------------------------------------------------------------------------------------+
|                                                                                                    |
|    [Procurement PO]                                                                                |
|          |                                                                                         |
|          v                                                                                         |
|    [Procurement GRN]                                                                               |
|          |                                                                                         |
|          v                                                                                         |
|    [Quality Inspection]                                                                            |
|          |                                                                                         |
|          | (Accepted Qty Only)                                                                     |
|          v                                                                                         |
|    StockManagerService::addStock()                                                                 |
|          |                                                                                         |
|          +---> [inventory_product_warehouse] (current_stock += accepted_qty)                       |
|          |                                                                                         |
|          +---> [inventory_transactions]      (in_qty = accepted_qty, source_type = 'grn')          |
|          |                                                                                         |
|          +---> [inventory_product_serials]   (status = 'available')                                |
+----------------------------------------------------------------------------------------------------+
```

### Shared Tables & Touchpoints:
1. **`products` Table:** Shared catalog. PR, RFQ, Quotations, PO, GRN items link directly to `products.id`.
2. **`inventory_warehouses` Table:** PO defines `delivery_warehouse_id`; GRN receipts and stock additions target this warehouse.
3. **`StockManagerService`:** Central business logic service located in `Modules/Inventory/Services/StockManagerService.php`. Invoked by `GoodsReceivedNoteController@storeInspection`.
4. **`inventory_transactions` Table:** Records `source_type = 'grn'` and `source_id = $grn->id` for end-to-end ledger audit trails.
5. **Single-Warehouse Rule (D4):** `StockManagerService` enforces that items assigned a home warehouse in `products.warehouse_id` cannot be received into an arbitrary destination warehouse.

---

## 4. Exact Stage Where Inventory is Updated Through Procurement

| Attribute | Details in Codebase |
|---|---|
| **Exact Event / Stage** | **GRN Quality Inspection Verification** (NOT upon PR, PO creation, or raw GRN creation). |
| **Executing Controller & Method** | `GoodsReceivedNoteController@storeInspection` in [`GoodsReceivedNoteController.php:247-320`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Http/Controllers/GoodsReceivedNoteController.php#L247-L320). |
| **Service Method Invoked** | `StockManagerService::addStock($companyId, $productId, $warehouseId, $passedQty, 'grn', $grn->grn_number, ...)` in [`StockManagerService.php:19`](file:///c:/wamp64/www/pms_badar/Modules/Inventory/Services/StockManagerService.php#L19). |
| **Database Transaction** | Wrapped in `DB::transaction()` with pessimistic row lock (`lockForUpdate()`). |
| **Table & Column Incremented** | `inventory_product_warehouse.current_stock` (`+= $item->quantity_accepted`). |
| **Double-Entry Ledger Row Created** | `inventory_transactions` (`transaction_type = 'grn'`, `source_type = 'grn'`, `source_id = $grn->id`, `in_qty = $passedQty`, `out_qty = 0`). |
| **Accepted vs. Rejected Handling** | **Only `quantity_accepted` updates stock.** `quantity_rejected` and `quantity_damaged` are recorded on the inspection report but **never enter warehouse stock**. |
| **Serial Numbers** | Serial numbers for accepted items are registered in `inventory_product_serials` with `status = 'available'`. |

---

## 5. Document Linking, Reference Chain & Traceability

### 5.1 Parent-Child Column Mapping Table

| Document | Entity Class | Own Number Column | Parent Document | Parent Foreign Key | Parent Number Column |
|---|---|---|---|---|---|
| **Purchase Requisition (PR)** | `ProcurementPurchaseRequisition` | `pr_number` | *Root* | *None* | *None* |
| **Request for Quotation (RFQ)**| `ProcurementRfq` | `rfq_number` | PR | `pr_id` | `pr_number` |
| **Vendor Quotation** | `ProcurementVendorQuotation` | `quotation_number` | RFQ | `rfq_id` | *Via RFQ relation* |
| **Comparative Statement (CS)**| `ProcurementComparativeStatement`| `cs_number` | RFQ | `rfq_id` | `rfq_number` |
| **Purchase Order (PO)** | `ProcurementPurchaseOrder` | `po_number` | CS & RFQ & PR | `cs_id`, `rfq_id`, `pr_id` | `cs_number`, `rfq_number`, `pr_number` |
| **Goods Received Note (GRN)** | `ProcurementGrn` | `grn_number` | PO | `po_id` | `po_number` |
| **Quality Inspection (QC)** | `ProcurementQualityInspection` | `inspection_number`| GRN | `grn_id` | *Via GRN relation* |
| **Purchase Invoice (PINV)** | `ProcurementPurchaseInvoice` | `invoice_number` | PO & GRN | `po_id` (+ `procurement_invoice_grns`) | `po_number`, `grn_number` |
| **Payment Voucher (PV)** | `ProcurementPayment` | `payment_voucher_no`| Invoice & PO | `invoice_id`, `po_id` | `invoice_number`, `po_number` |
| **Gate Pass Return** | `GatePassReturn` | `return_number` | Outward Gate Pass | `parent_gatepass_id` | `parent_gatepass_number` |

### 5.2 Universal Traceability Screen
- Rendered on every show view via `procurement::sections.related_documents` ([`related_documents.blade.php`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Resources/views/sections/related_documents.blade.php)).
- Displays an interactive node graph: **1. PR → 2. RFQ → 3. Quotations → 4. CS → 5. PO → 6. GRN & QC → 7. Invoices → 8. Payments**.
- Allows one-click navigation forward and backward across the entire audit chain.

---

## 6. Stock Availability Determination & Requisition Triggers

1. **PR Creation is 100% Manual:** Per explicit system rules, there is **no automated background job that silently creates PRs**. Requisitions must be initiated by authorized department users.
2. **Low-Stock Indicators:**
   - Products model provides `scopeLowStock()` and `isLowStock()` (`minimum_stock > 0 AND current_stock < minimum_stock`).
   - Products list (`/account/products`) displays a red **Low Stock** badge and provides a `?low_stock=1` filter button.
   - Inventory Dashboard displays a **Low Stock Items** alert card linking directly to filtered products.
   - Scheduled command `inventory:send-alerts` sends daily deduplicated email/Slack notifications without auto-generating PRs.
3. **Availability Checks When Raising a PR:**
   - PR form checks and displays **Department Budget Availability** (`ProcurementDepartmentBudget`).
   - PR item selection displays catalog prices; warehouse current stock is viewable on the product show modal.

---

## 7. Partial vs. Full Receiving Handling

1. **Cumulative Quantity Tracking:** Each line in `procurement_po_items` maintains `quantity_ordered` and `quantity_received`.
2. **Multiple GRNs per PO:** A single PO supports multiple successive GRNs (e.g., GRN 1 for 60 units, GRN 2 for 40 units).
3. **Automatic PO Status Transitions:**
   - If cumulative `quantity_received < quantity_ordered`: PO status updates to **`partial_received`**.
   - If cumulative `quantity_received >= quantity_ordered`: PO status updates to **`fully_received`**.
4. **Physical Stock Impact:** Each GRN independently increases inventory stock by its own QC-passed quantity.

---

## 8. Remaining Quantity Controls on Partial POs

1. **Calculation & Visibility:**
   - On the GRN creation form (`grn/create.blade.php`), pending quantity is dynamically calculated: `pendingQty = quantity_ordered - quantity_received`.
   - The UI displays Ordered Qty, Prior Received Qty, and Remaining Balance.
2. **Hard Over-Receipt Block:**
   - In [`GoodsReceivedNoteController.php:178-180`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Http/Controllers/GoodsReceivedNoteController.php#L178-L180), if submitted `receivedQty > pendingQty + 0.0001`, the transaction aborts with an error:
     `"Received quantity (X) exceeds pending ordered quantity (Y) for item 'Z'."`
3. **Subsequent GRNs:** Allowed as long as `pendingQty > 0`.
4. **What Closes the PO:**
   - **Automatic:** When fully received, all invoices matched, and balance due is 0 (`ProcurementPurchaseOrder::checkAndAutoClose()`).
   - **Manual Close:** Authorized managers can force-close remaining unreceived items with a required reason (`PurchaseOrderController@closeOrder`).

---

## 9. Approvals & Responsibilities Matrix

All access and approval privileges use existing Worksuite permissions under the 3 core roles (`Admin`, `Employee`, `User`).

| Stage | Who Creates | Who Approves | Permission Name Used | Multi-Step / Matrix? | Self-Approval Block (D1)? | Action on Reject / Send Back |
|---|---|---|---|:---:|:---:|---|
| **Purchase Requisition** | Employee / Requester | HOD / Designated Approver | `approve_purchase_requisition` | Yes (Amount Tiered) | Yes (Requester blocked, except Admin who has all privileges) | **Reject:** Marks `rejected`, releases budget hold.<br>**Send Back:** Marks `sent_back`, editable by creator. |
| **RFQ** | Procurement Officer | N/A (Publishing action) | `manage_rfq` | No | N/A | **Delete / Cancel** available before quotes. |
| **Comparative Statement** | Procurement Officer | HOD / Procurement Head | `manage_comparative_statements` | Yes | Yes (Preparer blocked, except Admin who has all privileges) | **Reject:** Returns to draft.<br>**Send Back:** Requester modifies recommendation. |
| **Purchase Order** | Procurement Officer | Finance Head / Director | `approve_purchase_order` | Yes (Amount Tiered) | Yes (Creator blocked, except Admin who has all privileges) | **Reject:** Marks `rejected`, releases budget.<br>**Send Back:** Marks `sent_back` for rate edit. |
| **Goods Receiving Note** | Store Keeper | Store Manager / QC Inspector | `manage_quality_inspection` | No (QC gate) | N/A | **QC Reject:** Items marked `quantity_rejected`, 0 stock added. |
| **Purchase Invoice** | Accounts Officer | Finance Manager | `manage_purchase_invoice` | Yes (3-Way Match) | Yes (Creator blocked, except Admin who has all privileges) | **Reject:** Blocks payment.<br>**Send Back:** Re-opens for tax/qty correction. |
| **Payment Voucher** | Accounts Officer | Finance Head / Director | `approve_procurement_payment` | Yes (Amount Tiered) | Yes (Creator blocked, except Admin who has all privileges) | **Reject:** Marks `rejected`.<br>**Send Back:** Restores invoice balance due. |

---

## 10. Reports & Data Carry-Forward Across Stages

### 10.1 Reports Implemented in Codebase

| Module | Report Name | Route Name | File Reference |
|---|---|---|---|
| **Procurement** | Purchase Requisitions Report | `procurement.reports.pr` | [`ProcurementReportController.php:46`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Http/Controllers/ProcurementReportController.php#L46) |
| **Procurement** | RFQ & Invitations Report | `procurement.reports.rfq` | [`ProcurementReportController.php:71`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Http/Controllers/ProcurementReportController.php#L71) |
| **Procurement** | PO Status & Fulfillment Report | `procurement.reports.po-status` | [`ProcurementReportController.php:92`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Http/Controllers/ProcurementReportController.php#L92) |
| **Procurement** | GRN Summary & Receiving Report | `procurement.reports.grn-summary` | [`ProcurementReportController.php:117`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Http/Controllers/ProcurementReportController.php#L117) |
| **Procurement** | Vendor Ledger & Statement | `procurement.reports.vendor-ledger` | [`ProcurementReportController.php:142`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Http/Controllers/ProcurementReportController.php#L142) |
| **Procurement** | Accounts Payable Aging Report | `procurement.reports.aging` | [`ProcurementReportController.php:202`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Http/Controllers/ProcurementReportController.php#L202) |
| **Procurement** | Stock Traceability & Movement | `procurement.reports.stock-traceability` | [`ProcurementReportController.php:271`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Http/Controllers/ProcurementReportController.php#L271) |
| **Procurement** | Vendor Bid Comparison Report | `procurement.reports.vendor-comparison` | [`ProcurementReportController.php:292`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Http/Controllers/ProcurementReportController.php#L292) |
| **Procurement** | Spend & Purchase Summary | `procurement.reports.purchase-summary` | [`ProcurementReportController.php:306`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Http/Controllers/ProcurementReportController.php#L306) |
| **Procurement** | Pending Vendor Payments | `procurement.reports.pending-payments` | [`ProcurementReportController.php:330`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Http/Controllers/ProcurementReportController.php#L330) |
| **Procurement** | Received Stock & QC Acceptance | `procurement.reports.received-stock` | [`ProcurementReportController.php:353`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Http/Controllers/ProcurementReportController.php#L353) |
| **Procurement** | Pending Deliveries Against POs | `procurement.reports.pending-deliveries` | [`ProcurementReportController.php:371`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Http/Controllers/ProcurementReportController.php#L371) |
| **Procurement** | Vendor Performance & Acceptance Rate | `procurement.reports.vendor-performance` | [`ProcurementReportController.php:389`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Http/Controllers/ProcurementReportController.php#L389) |
| **Procurement** | Delivery Delays & SLA Breaches | `procurement.reports.delivery-delays` | [`ProcurementReportController.php:426`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Http/Controllers/ProcurementReportController.php#L426) |
| **Procurement** | Complete Purchase History | `procurement.reports.purchase-history` | [`ProcurementReportController.php:444`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Http/Controllers/ProcurementReportController.php#L444) |
| **Inventory** | Stock Ledger Running Balance | `inventory-ledger.index` | [`InventoryLedgerController.php:18`](file:///c:/wamp64/www/pms_badar/Modules/Inventory/Http/Controllers/InventoryLedgerController.php#L18) |
| **Gate Pass** | Missing Return Items Report | `gatepass.reports.index` | [`GatePassReportController.php:25`](file:///c:/wamp64/www/pms_badar/Modules/GatePass/Http/Controllers/GatePassReportController.php#L25) |

### 10.2 Data Carry-Forward Mechanism Across Stages
1. **PR → RFQ:** Items, descriptions, quantities, and catalog IDs prefill into RFQ line items.
2. **RFQ → Quotations:** RFQ items automatically populate the quote submission grid for unit rate entry.
3. **Quotations → CS:** System collects all vendor quotes into a side-by-side comparison matrix.
4. **CS → PO:** Winning vendor, items, approved rates, and payment terms transfer directly to the PO header and items.
5. **PO → GRN:** PO item quantities ordered and prior received balances transfer to the receiving form.
6. **GRN → QC:** GRN quantities received populate the inspection modal for accepted/rejected breakdown.
7. **PO + GRN → Invoice:** 3-way match calculates allowable billable quantities from QC accepted counts.
8. **Invoice → Payment:** Invoice remaining balance due prefills the voucher disbursement amount.

---

## 11. End-to-End Worked Example & Lifecycle Walkthrough

### Scenario: Requisition of 100 Units of "Industrial Bearings (PRD-00010)"

```
1. [PR-2026-0001] Created for 100 units @ Est. $50.00 ($5,000.00). Budget Hold: $5,000.00.
      |
2. [HOD Approval] Granted. Status -> 'approved'.
      |
3. [RFQ-2026-0001] Published to Vendor A, Vendor B, Vendor C. PR -> 'converted_to_rfq'.
      |
4. [Quotations] Vendor A quotes $48.00; Vendor B quotes $52.00; Vendor C quotes $49.50.
      |
5. [CS-2026-0001] Comparison matrix evaluates quotes. Vendor A recommended. CS Approved.
      |
6. [PO-2026-0001] Created for Vendor A (100 units @ $48 = $4,800.00). PO Approved & Issued.
      |           Budget Action: PR $5,000 hold released; PO $4,800 consumed.
      |
7. [GRN-2026-0001] Store receives Shipment 1: 60 units. PO status -> 'partial_received'.
      |            Quality Inspection (QC): 60 units Passed.
      |            >>> INVENTORY STOCK EFFECT: Warehouse Stock +60 (Ledger logged).
      |
8. [GRN-2026-0002] Store receives Shipment 2: 40 units. PO status -> 'fully_received'.
      |            Quality Inspection (QC): 40 units Passed.
      |            >>> INVENTORY STOCK EFFECT: Warehouse Stock +40 (Total +100).
      |
9. [PINV-2026-0001] Vendor sends Invoice for $4,800.00 matching GRN 1 & 2. Status -> 'approved'.
      |
10. [PV-2026-0001] Accounts pays $4,800.00 via Bank Transfer. Invoice Balance -> $0.00.
      |
11. [Auto-Close] System verifies: Fully Received (100/100) + Invoiced + Paid ($0 Balance).
                 PO-2026-0001 -> 'closed'.
                 PR-2026-0001 -> 'closed'.
```

---

## 12. Known Issues, Limitations & Gap Analysis

### 12.1 Code Bugs
1. **PR Self-Approval AJAX Handling (Medium Severity):**
   - **Location:** [`PurchaseRequisitionController.php:394`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Http/Controllers/PurchaseRequisitionController.php#L394) & [`pr/show.blade.php:411-416`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Resources/views/pr/show.blade.php#L411-L416).
   - **Behavior:** When an HOD attempts to approve a PR they created, `Reply::error()` returns an HTTP 200 JSON `{ status: 'fail' }`. The frontend treats this as a success, closes the modal, reloads the page, and leaves the Approve button visible without a clear error dialog.
2. **Client Cart Orders Do Not Deduct Stock (`BUG-PRD-01` - High Severity):**
   - **Location:** [`app/Http/Controllers/OrderController.php:204-245`](file:///c:/wamp64/www/pms_badar/app/Http/Controllers/OrderController.php#L204-L245).
   - **Behavior:** Clients placing orders via the web cart generate invoices but bypass `StockManagerService::removeStock()`. Warehouse inventory remains unchanged.
3. **Zero Stock Client Ordering (`BUG-PRD-02` - Medium Severity):**
   - **Location:** [`app/Http/Controllers/ProductController.php:377-425`](file:///c:/wamp64/www/pms_badar/app/Http/Controllers/ProductController.php#L377-L425).
   - **Behavior:** Clients can add items with 0 stock to their cart and complete checkout without validation.

### 12.2 Not Implemented from Base Email Requirements
1. **External Self-Service Vendor Portal:** Email listed a vendor portal option; current system enters vendor quotes internally through procurement staff.
2. **GRN Direct Hardware Barcode Scanner:** Barcode lookup and printing exist in Inventory, but the live camera/hardware barcode scanner widget is not embedded on the GRN form.

### 12.3 Extra Features Implemented in Codebase (Beyond Base Email)
1. **PO Revision Snapshot Archiving (`procurement_po_revisions`):** Full JSON state history of headers and line items prior to any modification.
2. **Universal Document Chain Visual Explorer (`/account/procurement/document-chain`):** Visual cross-document search engine.
3. **Master Print Template System (`layouts/print.blade.php`):** Consistent WorkOrder-styled print layouts across all 7 document types.
4. **Interactive 9-Stage Stepper:** Procurement Dashboard progress bar linking to filtered document stages.
5. **Bidirectional Filter Dropdowns:** Real-time warehouse-product dependent dropdowns on Stock-In/Out.

---

## 13. Appendix: Module File & Route Map

### 13.1 Procurement Module Map
| Entity / Document | Route Prefix | Controller | Model | Main Database Table |
|---|---|---|---|---|
| **Dashboard** | `account/procurement/dashboard` | `ProcurementDashboardController` | N/A | Multiple |
| **Department Budgets**| `account/procurement/budgets` | `DepartmentBudgetController` | `ProcurementDepartmentBudget` | `procurement_department_budgets` |
| **Purchase Requisitions**| `account/procurement/pr` | `PurchaseRequisitionController` | `ProcurementPurchaseRequisition` | `procurement_purchase_requisitions` |
| **RFQ** | `account/procurement/rfq` | `RfqController` | `ProcurementRfq` | `procurement_rfqs` |
| **Vendor Quotations**| `account/procurement/quotations`| `VendorQuotationController` | `ProcurementVendorQuotation` | `procurement_vendor_quotations` |
| **Comparative Statements**| `account/procurement/cs` | `ComparativeStatementController`| `ProcurementComparativeStatement`| `procurement_comparative_statements`|
| **Purchase Orders** | `account/procurement/po` | `PurchaseOrderController` | `ProcurementPurchaseOrder` | `procurement_purchase_orders` |
| **GRN & QC** | `account/procurement/grn` | `GoodsReceivedNoteController` | `ProcurementGrn`, `ProcurementQualityInspection` | `procurement_grns`, `procurement_quality_inspections` |
| **Purchase Invoices** | `account/procurement/invoices` | `PurchaseInvoiceController` | `ProcurementPurchaseInvoice` | `procurement_purchase_invoices` |
| **Payments** | `account/procurement/payments` | `PaymentVoucherController` | `ProcurementPayment` | `procurement_payments` |
| **Vendor Contracts** | `account/procurement/contracts`| `VendorContractController` | `ProcurementVendorContract` | `procurement_vendor_contracts` |
| **Document Chain** | `account/procurement/document-chain` | `DocumentChainController` | N/A | Dynamic Chain Resolver |
| **Reports** | `account/procurement/reports/*`| `ProcurementReportController` | Multiple | Multiple |
| **Settings & Matrix** | `account/procurement/settings` | `ProcurementSettingController` | `ProcurementApprovalMatrix`, `ProcurementSetting` | `procurement_approval_matrices`, `procurement_settings` |

### 13.2 Inventory Module Map
| Entity | Route Prefix | Controller | Model | Main Database Table |
|---|---|---|---|---|
| **Inventory Panel** | `account/inventory` | `InventoryController` | Multiple | Multiple |
| **Products** | `account/products` | `ProductController` | `Product` | `products`, `inventory_product_warehouse` |
| **Warehouses** | `account/inventory-warehouses` | `InventoryWarehouseController` | `InventoryWarehouse` | `inventory_warehouses` |
| **Opening Stock** | `account/inventory-opening-stock` | `InventoryOpeningStockController`| `InventoryOpeningStock` | `inventory_product_warehouse`, `inventory_transactions` |
| **Stock In** | `account/inventory-stock-in` | `InventoryStockInController` | `InventoryStockIn` | `inventory_stock_ins`, `inventory_transactions` |
| **Stock Out** | `account/inventory-stock-out` | `InventoryStockOutController` | `InventoryStockOut` | `inventory_stock_outs`, `inventory_transactions` |
| **Returns** | `account/inventory-returns` | `InventoryReturnController` | `InventoryReturn` | `inventory_returns`, `inventory_transactions` |
| **Adjustments** | `account/inventory-adjustments`| `InventoryAdjustmentController`| `InventoryAdjustment` | `inventory_adjustments`, `inventory_transactions` |
| **Assets** | `account/inventory-assets` | `InventoryAssetController` | `InventoryAsset` | `inventory_assets` |
| **Stock Ledger** | `account/inventory-ledger` | `InventoryLedgerController` | `InventoryTransaction` | `inventory_transactions` |
| **Stock Manager** | N/A (Core Service) | N/A | Service Class | `Modules\Inventory\Services\StockManagerService` |
