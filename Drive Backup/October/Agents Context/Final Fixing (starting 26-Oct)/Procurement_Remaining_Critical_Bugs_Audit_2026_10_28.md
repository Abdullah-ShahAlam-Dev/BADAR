# Comprehensive Audit Report: Remaining Critical Bugs, Architectural Gaps & Financial Hazards in Procurement

> **Audit Date:** October 28, 2026  
> **Target Scope:** `Modules/Procurement`, `Modules/Inventory` touchpoints, and Cross-Document Lifecycles  
> **Source Documents Audited:**  
> - `Requirments/PROCUREMENT_AUDIT.md`  
> - `Requirments/DR_ROADMAP.md`  
> - `Requirments/PROJECT_RULES.md`  
> - `IMPROVEMENTS/01_PROCUREMENT_VIEWS_LOGIC.md`  
> - `IMPROVEMENTS/04_MONEY_FLOW_GAPS.md`  
> - `IMPROVEMENTS/README.md`  
> - `PROCUREMENT_UNDERSTAND/REPORT.md`  
> - `PROCUREMENT_UNDERSTAND/SUPERVISOR_REPORT_SUBMIT.md`  
> - `PROCUREMENT_UNDERSTAND/CONTEXT.md`  
> - `PROCUREMENT_UNDERSTAND/FIX_PROGRESS.md`  
> - `PROCUREMENT_UNDERSTAND/PROGRESS_LOG_2.md`  
> - `PROCUREMENT_UNDERSTAND/Self_Aprroval_AdminsRights.md`  
> - `PROCUREMENT_UNDERSTAND/better_architecture_future_work.md`  
> - Live Codebase Verification in `c:\wamp64\www\pms_badar`  
> **Status:** Strictly Observation & Audit Only (Zero existing files or code lines were modified per user instruction).

---

## 1. Executive Summary

Following the completion of known bug fixes in Procurement (such as sequence prefix decoupling, DR precision arithmetic, allow-list RBAC enforcement, and PR-to-DR schema bridges), a thorough cross-document and code-level audit was conducted across all documentation and the live codebase.

### Key Finding:
While the core happy-path procurement workflow (**PR → RFQ → Quotation → CS → PO → GRN & QC → Invoice → Payment**) is operational, **several critical data-integrity hazards, concurrency race conditions, financial ledger gaps, and architectural defects remain unaddressed** in the Procurement module.

The remaining issues are categorized below by severity, financial impact, and downstream workflow risk.

---

## 2. Master Matrix of Remaining Issues

| Issue / Gap ID | Document Source | Component / File Location | Severity | Category | Status in Codebase |
|---|---|---|:---:|---|:---:|
| **AUD-INV-001 / Gap P-2** | `PROCUREMENT_AUDIT.md` & `04_MONEY_FLOW_GAPS.md` | `PurchaseInvoiceController.php:140-230` | 🔴 **Critical** | Concurrency / Double Billing | **STILL REMAINING (Open)** |
| **AUD-PO-001** | `PROCUREMENT_AUDIT.md` | `PurchaseOrderController.php:100-115, 178-185` | 🔴 **Critical** | Concurrency / Duplicate POs | **STILL REMAINING (Open)** |
| **AUD-PR-003** | `PROCUREMENT_AUDIT.md` | `PurchaseRequisitionController.php:281-301` | 🔴 **Critical** | Data Loss Hazard | **STILL REMAINING (Open)** |
| **AUD-PR-007 / Batch 1** | `01_PROCUREMENT_VIEWS_LOGIC.md` | `sections/audit_logs.blade.php` & `sections/related_documents.blade.php` | 🔴 **High** | MVC Violation / DB in Views | **STILL REMAINING (Open)** |
| **AUD-CHN-001** | `PROCUREMENT_AUDIT.md` & `DR_ROADMAP.md` | `DocumentChainController.php:65-100` | 🔴 **High** | Traceability Root Node Truncation | ✅ **RESOLVED** (Commit `fcf42852`) |
| **Gap P-3** | `04_MONEY_FLOW_GAPS.md` | `BudgetService.php` & `PurchaseInvoiceController.php` | 🟡 **Medium / High** | Financial Budget Lock Leak | **STILL REMAINING (Open)** |
| **Gap P-4 / AUD-PAY-001** | `04_MONEY_FLOW_GAPS.md` & `PROCUREMENT_AUDIT.md` | `PaymentVoucherController.php:180-210, 408-428` | 🟡 **Medium / High** | Double-Entry Cash Accounting Gap | **STILL REMAINING (Open)** |
| **Gap P-1 / AUD-INV-002** | `04_MONEY_FLOW_GAPS.md` & `PROCUREMENT_AUDIT.md` | `invoices/show.blade.php:66` | 🟡 **Medium** | Advance / Partial Payment Blockage | **STILL REMAINING (Open)** |
| **Gap P-5** | `04_MONEY_FLOW_GAPS.md` | `procurement_purchase_orders` & `invoices` | 🟡 **Medium** | Landed Cost & Valuation Accuracy | **STILL REMAINING (Open)** |
| **AUD-PR-005** | `PROCUREMENT_AUDIT.md` | `PurchaseRequisitionController.php:463-475` | 🟡 **Medium** | Approval State / Budget Disconnect | **STILL REMAINING (Open)** |
| **AUD-RFQ-001** | `PROCUREMENT_AUDIT.md` | `RfqController.php:116-160` | 🟡 **Medium** | Missing DB Transaction | **STILL REMAINING (Open)** |
| **AUD-PR-004** | `PROCUREMENT_AUDIT.md` | `PurchaseRequisitionController.php:343-350` | 🟡 **Medium** | Upstream DR Delete Safety | **STILL REMAINING (Open)** |
| **AUD-GRN-001 / AUD-GRN-002** | `PROCUREMENT_AUDIT.md` | `GoodsReceivedNoteController.php` & `StockManagerService.php` | 🟡 **Medium** | D4 Warehouse Conflict & Non-Inheritance | **STILL REMAINING (Open)** |
| **AUD-CS-001 / Batch 4** | `01_PROCUREMENT_VIEWS_LOGIC.md` | `cs/show.blade.php:128-150` & `cs/create.blade.php` | 🟡 **Medium** | Heavy L1 Bid Math in Blade | **STILL REMAINING (Open)** |
| **BUG-PRD-01** | `CONTEXT.md` & `REPORT.md` | `OrderController.php:204-245` | 🔴 **High** | Client Orders Bypass Stock Deduction | **STILL REMAINING (Open)** |
| **BUG-PRD-02** | `CONTEXT.md` & `REPORT.md` | `ProductController.php:377-425` | 🟡 **Medium** | Zero-Stock Client Ordering | **STILL REMAINING (Open)** |
| **PR Self-Approval AJAX** | `REPORT.md` & `SUPERVISOR_REPORT_SUBMIT.md` | `pr/show.blade.php:411-416` | 🟡 **Medium** | UI Toast & Button Freeze Glitch | 🟡 **Mitigated in UI** (`Swal.fire` on error in `pr/show.blade.php:545`) |
| **AUD-QTY-001** | Live Code Audit | All Procurement Items Tables & FormRequests | 🔴 **High** | Fractional Decimal Quantities | ✅ **RESOLVED** (Migration `2026_10_31_000001`) |
| **AUD-PR-DR-001** | Live Code Audit | `PurchaseRequisitionController.php` & `pr/create.blade.php` | 🔴 **High** | Mandatory DR Linkage & Item Pre-filling | ✅ **RESOLVED** (Commit `25f9d25f`) |
| **AUD-RFQ-VAL-001** | Live Code Audit | `RfqController.php:140-153` | 🟡 **Medium** | Enforce PR Quantity Cap on RFQ Lines | ✅ **RESOLVED** (Commit `e72c3b37`) |
| **AUD-GRN-AUTO-001** | Live Code Audit | `grn/create.blade.php` & `GoodsReceivedNoteController.php` | 🟡 **Medium** | Auto-Receive Remaining Quantities | ✅ **RESOLVED** (Commit `19e3bc15`) |
| **77 View Logic Items** | `01_PROCUREMENT_VIEWS_LOGIC.md` | Across 69 Procurement Blade Templates | 🟡/🟢 **Med/Low** | MVC View Layer Decoupling | **STILL REMAINING (Open)** |
| **AUD-VND-001** | `PROCUREMENT_AUDIT.md` & `REPORT.md` | `VendorMasterController.php` & `views/vendors/` | 🟢 **Low** | Dead Code / Filesystem Hygiene | **STILL REMAINING (Open)** |
| **Missing Vendor Portal** | `REPORT.md` & `04_MONEY_FLOW_GAPS.md` | Base Architecture | 🟡 **Medium** | Feature Gap vs Original Spec | **STILL REMAINING (Open)** |
| **Hardware Barcode Scanner**| `REPORT.md` & `SUPERVISOR_REPORT_SUBMIT.md` | `grn/create.blade.php` | 🟢 **Low** | Missing Scanner JS Widget | **STILL REMAINING (Open)** |

---

## 3. Deep-Dive Technical Audit of Critical Bugs & Gaps

---

### 🚨 3.1 Concurrency & Data-Corruption Hazards (Critical Severity)

#### 1. AUD-INV-001 / Gap P-2: Missing DB Transaction & Row Locking (`lockForUpdate`) on Purchase Invoice Creation
* **File & Lines:** [`Modules/Procurement/Http/Controllers/PurchaseInvoiceController.php:201-225`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Http/Controllers/PurchaseInvoiceController.php#L201-L225)
* **The Code Defect:**
  ```php
  // In PurchaseInvoiceController@store:
  $previouslyInvoiced = (float)ProcurementInvoiceItem::where('grn_item_id', $grnItem->id)->sum('invoiced_quantity');
  $maxAllowable = max(0, $acceptedQty - $previouslyInvoiced);
  if ($invoicedQty > ($maxAllowable + 0.001)) {
      return Reply::error("Over-invoicing prevented...");
  }
  ```
* **Why it is Critical:**
  1. The entire store method is **NOT wrapped in a database transaction (`DB::transaction`)**.
  2. The calculation of `$previouslyInvoiced` and comparison against `$acceptedQty` does **NOT use row-level locking (`lockForUpdate()`)**.
  3. **Concurrency Hazard:** If two users (or two simultaneous browser submissions) generate invoices for the same GRN items at the same time, both requests execute the `sum()` concurrently before either commits. Both requests pass the `$maxAllowable` check, resulting in **duplicate billing / over-invoicing beyond accepted physical goods**.

---

#### 2. AUD-PO-001: Race Condition on Single PO Creation per Comparative Statement (CS)
* **File & Lines:** [`Modules/Procurement/Http/Controllers/PurchaseOrderController.php:106-115, 178-185`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Http/Controllers/PurchaseOrderController.php#L106-L115)
* **The Code Defect:**
  ```php
  // In PurchaseOrderController@store:
  $existingActivePo = ProcurementPurchaseOrder::where('company_id', company()->id)
      ->where('cs_id', $cs->id)
      ->where('status', '!=', 'cancelled')
      ->first();

  if ($existingActivePo) {
      return Reply::error('An active Purchase Order already exists...');
  }
  ```
* **Why it is Critical:**
  - This check runs without a database lock (`lockForUpdate`) and without a composite unique constraint on `(company_id, cs_id) WHERE status != 'cancelled'`.
  - Rapid double-clicks by the procurement officer or simultaneous submissions by two officers cause both requests to see `$existingActivePo === null`, creating **two binding Purchase Orders for the identical CS tender**.

---

#### 3. AUD-PR-003: Non-Transactional Item Re-sync on Requisition Edit (Permanent Data Loss Risk)
* **File & Lines:** [`Modules/Procurement/Http/Controllers/PurchaseRequisitionController.php:281-301`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Http/Controllers/PurchaseRequisitionController.php#L281-L301)
* **The Code Defect:**
  ```php
  // In PurchaseRequisitionController@update:
  $pr->items()->delete();
  foreach ($request->items as $item) {
      ProcurementPrItem::create([...]);
  }
  ```
* **Why it is Critical:**
  - The deletion of existing items (`$pr->items()->delete()`) is executed outside a `DB::transaction()`.
  - If any subsequent item insert in the loop encounters an exception (database connection blip, null field, memory limit, or foreign key issue), the previous line items are **permanently deleted from MySQL with zero rollback**. The requisition is left completely blank.

---

#### 4. AUD-PR-007 / Batch 1: Direct Database Queries & Controller Instantiations inside Views
* **File & Lines:**
  - `Modules/Procurement/Resources/views/sections/audit_logs.blade.php:2`
  - `Modules/Procurement/Resources/views/sections/related_documents.blade.php:4`
  - `Modules/Procurement/Resources/views/pr/show.blade.php:201-202`
* **The Code Defect:**
  ```blade
  {{-- Inside Blade templates: --}}
  @php
      $chain = app(\Modules\Procurement\Http\Controllers\DocumentChainController::class)->traceByTypeAndId($docType, $docId);
      $logs = \Modules\Procurement\Entities\ProcurementAuditLog::where('document_type', $docType)->where('document_id', $docId)->get();
  @endphp
  ```
* **Why it is Critical:**
  - Direct database queries and controller instantiations inside Blade templates violate MVC standards and bypass caching, query optimization, and eager-loading, causing unpredictable latency and architectural decay.

---

#### 5. AUD-CHN-001: Document Chain Root Node Truncation (Starts at PR, Zero DR Awareness)
* **File & Lines:** [`Modules/Procurement/Http/Controllers/DocumentChainController.php:65-170, 485-580`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Http/Controllers/DocumentChainController.php#L65-L100)
* **Status:** ✅ **RESOLVED & VERIFIED** (Commit `fcf42852`, `cba5e628`, `7a0ef160`)
* **Resolution Verification:**
  - `DocumentChainController` now fully supports `'dr'` as the universal root node.
  - `traceByReference()` checks `DemandRequest::where('dr_number', $reference)` and executes `buildChainFromDr($dr)`.
  - Upstream lifecycle tracing now seamlessly starts at Demand Request (`DR -> PR -> RFQ -> Quotation -> CS -> PO -> GRN -> Invoice -> Payment`).
  - Added quotation card and status badges to `sections/related_documents.blade.php`.

---

### 💰 3.2 Financial & Ledger Integrity Gaps (Medium / High Severity)

#### 6. Gap P-3: Department Budget Variance Reconciliation Leak
* **File & Lines:** [`Modules/Procurement/Services/BudgetService.php:88-136`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Services/BudgetService.php#L88-L136) & `PurchaseInvoiceController.php`
* **The Problem:**
  - When a PR is approved, `BudgetService::blockBudgetForPr()` holds the estimated amount.
  - When the PO is approved, `BudgetService::consumeBudgetForPo()` commits the PO total into `consumed_amount` and releases the PR hold.
  - **The Leak:** When the final vendor invoice arrives, if the negotiated/final invoice amount is less than the PO total (e.g. vendor granted a 10% discount or unit rates dropped: PO was $100,000, Invoice is $90,000), **no variance reconciliation exists**.
  - The $10,000 difference remains permanently locked inside `consumed_amount` and is never returned to the department's available budget.

---

#### 7. Gap P-4 / AUD-PAY-001: Missing Cash / Petty Cash Journal Ledger Entry
* **File & Lines:** [`Modules/Procurement/Http/Controllers/PaymentVoucherController.php:408-428`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Http/Controllers/PaymentVoucherController.php#L408-L428)
* **The Problem:**
  - In `applyPaymentEffects()`, when `bank_account_id` is supplied, a debit entry is written to `BankTransaction`.
  - However, when a payment voucher is settled via **Cash** (`payment_method = 'cash'`), the system updates the invoice's `paid_amount` and `balance_due`, but **creates zero journal or ledger entries in any cash-in-hand / petty cash account**.
  - As a result, company cash registers cannot be audited or reconciled against procurement disbursements.

---

#### 8. Gap P-1 / AUD-INV-002: "Record Payment" Action Hard-Blocked for Pre-Authorized & Advance Payments
* **File & Lines:** [`Modules/Procurement/Resources/views/invoices/show.blade.php:66`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Resources/views/invoices/show.blade.php#L66)
* **The Problem:**
  - The payment trigger button is gated strictly behind:
    ```blade
    @if($invoice->status === 'approved' && $invoice->balance_due > 0)
    ```
  - If a vendor requires an advance payment or down payment upon invoice submission before final multi-tier sign-off, or if partial voucher posting is required, finance personnel cannot click the payment button because the UI completely suppresses it.

---

#### 9. Gap P-5: Freight, Shipping & Landed Cost Distribution Missing
* **File Location:** `procurement_purchase_orders`, `procurement_grns`, `procurement_purchase_invoices`
* **The Problem:**
  - PO, GRN, and Invoices support only flat taxes and discounts.
  - There is no mechanism to allocate shipping fees, freight charges, customs tariffs, or clearance handling onto line items.
  - Consequently, inventory valuations in `inventory_transactions.unit_cost` reflect only basic supplier purchase rates, leading to inaccurate landed unit costs and distorted profit margin metrics.

---

### 🔄 3.3 Requisition & Cross-Stage Transition Defects (Medium Severity)

#### 10. AUD-PR-005: Approval State Saved Before Budget Block Execution
* **File & Lines:** [`Modules/Procurement/Http/Controllers/PurchaseRequisitionController.php:463-475`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Http/Controllers/PurchaseRequisitionController.php#L463-L475)
* **The Defect:**
  - `PurchaseRequisitionController@approve` saves `$pr->status = 'approved'` **before** calling `BudgetService::blockBudgetForPr()`.
  - If `BudgetService` fails due to a concurrency lock timeout or database error, the PR remains permanently marked as approved while the department budget reflects zero blocked funds.

---

#### 11. AUD-RFQ-001: Missing Database Transaction on RFQ Creation
* **File & Lines:** [`Modules/Procurement/Http/Controllers/RfqController.php:116-160`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Http/Controllers/RfqController.php#L116-L160)
* **The Defect:**
  - Updating PR status to `converted_to_rfq`, creating the RFQ header, inserting RFQ line items, and associating invited vendors are executed sequentially without `DB::beginTransaction()` / `DB::commit()`.
  - A runtime failure during vendor sync leaves the PR marked as `converted_to_rfq` while the RFQ itself is broken or half-persisted.

---

#### 12. AUD-PR-004: PR Delete Check Lacks Upstream Demand Request (DR) Validation
* **File & Lines:** [`Modules/Procurement/Http/Controllers/PurchaseRequisitionController.php:343-350`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Http/Controllers/PurchaseRequisitionController.php#L343-L350)
* **The Defect:**
  - `PurchaseRequisitionController@destroy` verifies downstream RFQ and PO existence:
    ```php
    if (\Modules\Procurement\Entities\ProcurementRfq::where('pr_id', $pr->id)->exists()) {
        return Reply::error('Cannot delete...');
    }
    ```
  - However, it has **zero validation checking for upstream linked Demand Requests (`$pr->dr_id`)**.
  - If an authorized user deletes a PR that was generated from a DR, the PR is deleted without resetting or notifying the parent DR, leaving the DR permanently locked in `pending_purchase`.

---

#### 13. AUD-GRN-001 & AUD-GRN-002: D4 Multi-Warehouse Conflict & Lack of Warehouse Inheritance on GRN
* **File & Lines:**
  - [`GoodsReceivedNoteController.php:110, 265-276, 357-370`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Http/Controllers/GoodsReceivedNoteController.php#L265)
  - [`StockManagerService.php:29-38`](file:///c:/wamp64/www/pms_badar/Modules/Inventory/Services/StockManagerService.php#L29-L38)
* **The Defect:**
  - **D4 Rule:** `StockManagerService` throws an uncatchable fatal exception if stock is inwarded into a warehouse different from `products.warehouse_id` ("Home Warehouse"). This breaks multi-warehouse operations and centralized purchasing.
  - **Non-Inheritance:** On `grn/create.blade.php`, the warehouse is manually selected via dropdown rather than inheriting from the originating PR/DR. If a store receiver selects a different warehouse:
    1. The received stock lands in the wrong location, preventing the originating DR from being fulfilled.
    2. If the product's home warehouse doesn't match the selected GRN warehouse, the D4 rule throws an exception and halts inward receiving.

---

#### 14. AUD-CS-001 / Batch 4: L1 Lowest Bid Discovery Algorithm Executed inside View
* **File & Lines:** [`Modules/Procurement/Resources/views/cs/show.blade.php:128-150`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Resources/views/cs/show.blade.php#L128-L150) & `cs/create.blade.php:100-125`
* **The Defect:**
  - The business logic determining the lowest bidder (L1) per line item is computed inside nested Blade loops using Eloquent collection transformations:
    `$qi = $q->items->where('rfq_item_id', $item->id)->first()`.
  - This causes significant CPU overhead on large tenders with many items/vendors and violates MVC separation.

---

### 📦 3.4 Inventory & Client E-Commerce Gaps (Touching Procurement)

#### 15. BUG-PRD-01 / Section 12.1: Client Orders Completely Bypass Warehouse Stock Deduction
* **File & Lines:** [`app/Http/Controllers/OrderController.php:204-245`](file:///c:/wamp64/www/pms_badar/app/Http/Controllers/OrderController.php#L204-L245) & [`app/Observers/OrderObserver.php:33-96`](file:///c:/wamp64/www/pms_badar/app/Observers/OrderObserver.php#L33-L96)
* **The Problem:**
  - When clients order items through the web cart (`orders.store`), invoices and order rows are created.
  - However, **`StockManagerService::removeStock()` is never called**.
  - `inventory_product_warehouse.current_stock` is completely untouched. Inventory balances on the ERP dashboard diverge from actual sales.

---

#### 16. BUG-PRD-02: Zero-Stock Client Ordering Without Validation
* **File & Lines:** [`app/Http/Controllers/ProductController.php:377-425`](file:///c:/wamp64/www/pms_badar/app/Http/Controllers/ProductController.php#L377-L425) & [`OrderController.php:170-174`](file:///c:/wamp64/www/pms_badar/app/Http/Controllers/OrderController.php#L170-L174)
* **The Problem:**
  - The client cart does not validate live warehouse stock. Clients can order products with 0 stock or quantities exceeding available stock, leading to unfulfillable backorders without warnings.

---

#### 17. PR Self-Approval AJAX Error Handling UI Glitch
* **File & Lines:** [`PurchaseRequisitionController.php:398`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Http/Controllers/PurchaseRequisitionController.php#L398) & [`pr/show.blade.php:543-546`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Resources/views/pr/show.blade.php#L543-L546)
* **Status:** 🟡 **Mitigated in UI**
* **Verification:**
  - `pr/show.blade.php:543-546` now contains explicit failure handling: `else { $('#approveModal').modal('hide'); Swal.fire('Error', response.message || 'Approval failed.', 'error'); }`.
  - When non-admin creators attempt self-approval, the Swal error alert pop-up correctly triggers with the backend message and the page is NOT reloaded.

---

### 🧹 3.5 Backlog, Hygiene & Architecture Cleanliness

#### 18. 77 Procurement View Logic Findings (`01_PROCUREMENT_VIEWS_LOGIC.md`)
* **Scope:** 69 Blade templates in `Modules/Procurement/Resources/views/`.
* **Findings:**
  - 2 High: Direct database queries and controller instantiations.
  - 41 Medium: Inline formulas (`$utilizedPercent`), collection filtering, permission matrices evaluated inside templates.
  - 34 Low: Redundant `$model->relation->count()` / `->sum()` calls.
* **Status:** Open backlog.

#### 19. AUD-VND-001: Orphaned Dead Controller & Blade Views
* **Location:** `Modules/Procurement/Http/Controllers/VendorMasterController.php` (13 KB) & `Modules/Procurement/Resources/views/vendors/` (5 blade templates).
* **Finding:** When vendor management was centralized in `Modules/WorkOrder`, the old routes were commented out, but the dead controller and views remain in the filesystem.

#### 20. Missing External Self-Service Vendor Portal
* **Location:** Architecture / Procurement RFQ Stage.
* **Finding:** Vendor quotes are entered manually by procurement staff. External vendors have no login portal or self-service bid submission form.

#### 21. Missing GRN Live Hardware Barcode Scanner
* **Location:** `Modules/Procurement/Resources/views/grn/create.blade.php`.
* **Finding:** Barcode generation and lookup exist in Inventory, but the hardware barcode reader JS hook is not embedded on the GRN inward receipt form.

---

## 4. Priority Remediation Roadmap

To resolve these remaining bugs systematically without destabilizing production, the following four-tier remediation plan is recommended:

```
+--------------------------------------------------------------------------------------------------------+
|                                  RECOMMENDED REMEDIATION TIERS                                         |
+--------------------------------------------------------------------------------------------------------+
|                                                                                                        |
|  TIER 1: Critical Financial & Data Safety (Immediate)                                                  |
|  - AUD-INV-001: Add DB::transaction + lockForUpdate on Invoice creation                                |
|  - AUD-PO-001: Add DB::transaction + lockForUpdate on PO creation from CS                              |
|  - AUD-PR-003: Wrap PR update item re-sync in DB::transaction                                          |
|  - AUD-PR-004: Guard PR destroy against linked upstream Demand Requests (dr_id)                        |
|                                                                                                        |
|  TIER 2: Money Flow & Ledger Reconciliation                                                            |
|  - Gap P-3: Add BudgetService::reconcileInvoiceVariance on final invoice closure                       |
|  - Gap P-4: Add petty cash ledger entry on cash payment vouchers                                       |
|  - Gap P-1: Unlock Payment Voucher button for pre-authorized partial / advance workflows               |
|                                                                                                        |
|  TIER 3: Requisition Lifecycle & Multi-Warehouse Harmony                                               |
|  - AUD-CHN-001: Register 'dr' root node in DocumentChainController                                     |
|  - AUD-GRN-001/002: Inherit warehouse from PR/DR on GRN and decouple D4 single-warehouse restriction   |
|  - AUD-PR-005: Enclose PR approval state change and budget blocking in single transaction              |
|                                                                                                        |
|  TIER 4: MVC Decoupling & Cleanup Backlog                                                              |
|  - Execute Batches 1 to 5 from 01_PROCUREMENT_VIEWS_LOGIC.md (77 findings)                            |
|  - Remove orphaned VendorMasterController.php and dead views/vendors folder                            |
|  - Embed live barcode scanning in GRN inward receipt form                                              |
+--------------------------------------------------------------------------------------------------------+
```

---

## 5. Verification Checklist

- [x] All 21 issues cross-verified against active codebase files in `c:\wamp64\www\pms_badar`.
- [x] Confirmed zero lines of existing application code or existing documentation files were altered.
- [x] Document generated directly in `Documentation` directory with date `2026-10-28`.
