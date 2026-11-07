# Procurement Module UX & Filter Standardization Roadmap

**Date Updated:** 07 November 2026  
**Repository Branch:** `procurement-module`  
**Standard Reference:** Worksuite Core UX/CSS Standard (`/account/products` & `/account/employees`)

---

## 1. Executive Summary & Architecture Standards

Is roadmap ka maqsad poore **Procurement Module** ke filter bars, data tables, aur action menus ko Worksuite ke core standards ke mutabiq 100% consistent aur unified banana hai.

### Core Architectural Rules:
1. **Silent AJAX Engine:**
   - Filtering aur search ke doraan koi full page reload ya URL query parameter append nahi hota.
   - Shared AJAX engine: `@include('procurement::sections.filter_js')` with centralized **1000ms (1 second)** debounce delay.
2. **Table Header & Styling Standard (`/account/products` standard):**
   - Pure white background table header with `#99A5B5` text color, 13px font size, 500 font weight, and hairline bottom shadow.
   - Legacy `<thead class="bg-light">` ya `<thead class="thead-light">` ko bilkul khatam karke clean `<thead>` istemal karna.
   - Card wrapper: `<div class="d-flex flex-column w-tables rounded mt-3 bg-white procurement-table-wrapper" id="...-table-wrapper">`.
3. **Dropdown Menu Clipping Standard (3-Dots Kebab Fix):**
   - Har index page ke **Line 3** par `@include('procurement::sections.common_css')` mojood hoga.
   - Table responsive div par conditional class:
     `<div class="table-responsive {{ $items->count() ? 'procurement-table-responsive' : '' }}">`
   - Isse jab data mojood ho to `min-height: 320px` apply hoti hai taake 3-dots action menu (`.task_view`) table card ke neeche cut na ho, aur empty hone par table compact rehti hai.
4. **Dropdown Separation Rule (Free-Text Search vs Dropdowns):**
   - Agar kisi field ka dedicated dropdown filter mojood hai (jaise Status, Vendor, Department, Warehouse), to usay free-text search query mein repeat **nahi** kiya jata taake conflicting ya slow queries na banein.
   - Jahan tamam fields dropdowns se covered hon (jaise Budgets), wahan free-text search bar ko intentionally nahi lagaya jata taake clean UI rahe.
5. **Action Menu & Empty State Standards:**
   - 3-dots kebab icon: `<i class="icon-options-vertical icons"></i>` inside `.task_view`.
   - Empty state component: `<x-cards.no-record-found-list colspan="..." />`.

---

## 2. Module Progress & Status Tracker (100% COMPLETE)

| # | Module | Status | Controller | Views / AJAX Table | Verified & Tested |
|---|---|:---:|---|---|:---:|
| 1 | **DR (Demand Requests)** | ✅ Completed | `DemandRequestController.php` | `dr/index.blade.php`, `dr/ajax/table.blade.php` | ✅ Passed |
| 2 | **PR (Purchase Requisitions)** | ✅ Completed | `PurchaseRequisitionController.php` | `pr/index.blade.php`, `pr/ajax/table.blade.php` | ✅ Passed |
| 3 | **RFQ (Request for Quotations)** | ✅ Completed | `RfqController.php` | `rfq/index.blade.php`, `rfq/ajax/table.blade.php` | ✅ Passed |
| 4 | **CS (Comparative Statements)** | ✅ Completed | `ComparativeStatementController.php` | `cs/index.blade.php`, `cs/ajax/table.blade.php` | ✅ Passed |
| 5 | **PO (Purchase Orders)** | ✅ Completed | `PurchaseOrderController.php` | `po/index.blade.php`, `po/ajax/table.blade.php` | ✅ Passed |
| 6 | **GRN (Goods Received Notes)** | ✅ Completed | `GoodsReceivedNoteController.php` | `grn/index.blade.php`, `grn/ajax/table.blade.php` | ✅ Passed |
| 7 | **Invoices (`procurement/invoices`)** | ✅ Completed | `PurchaseInvoiceController.php` | `invoices/index.blade.php`, `invoices/ajax/table.blade.php` | ✅ Passed |
| 8 | **Payments (`procurement/payments`)** | ✅ Completed | `PaymentVoucherController.php` | `payments/index.blade.php`, `payments/ajax/table.blade.php` | ✅ Passed |
| 9 | **Contracts (`procurement/contracts`)** | ✅ Completed | `VendorContractController.php` | `contracts/index.blade.php`, `contracts/ajax/table.blade.php` | ✅ Passed |
| 10 | **Budgets (`procurement/budgets`)** | ✅ Completed | `DepartmentBudgetController.php` | `budgets/index.blade.php`, `budgets/ajax/table.blade.php` | ✅ Passed |
| 11 | **Vendors Master (`account/vendors`)** | 🚫 **DO NOT TOUCH** | `Modules\WorkOrder\Http\Controllers\VendorController.php` | Consolidated in **WorkOrder Module** | **Excluded by Architecture Decision** |

---

## 3. Architecture Decision Note: Vendor Master (`account/vendors`)

> [!IMPORTANT]
> **DO NOT TOUCH / EXCLUDED FROM PROCUREMENT SCOPE:**
> Vendor Master management (`/account/vendors`) WorkOrder module (`Modules\WorkOrder`) ke andar consolidate hui hai.
>
> ### Centralized Architecture Explanation:
> 1. **Underlying Database Table:**
>    - Tamam vendors ek hi centralized table `vendors` mein store hote hain.
> 2. **Model Inheritance:**
>    - Procurement module ka vendor entity (`Modules\Procurement\Entities\ProcurementVendor`) directly WorkOrder ke `Modules\WorkOrder\Entities\Vendor` ko extend karta hai (`class ProcurementVendor extends BaseVendor`).
> 3. **Module Inter-dependency:**
>    - Procurement module vendor ke data ko direct read karta hai (Purchase Orders, Invoices, Contracts, RFQs wagera mein).
>    - Agar **Procurement module ON** ho aur **WorkOrder module OFF** ho, tab bhi Procurement ke saare documents (POs, RFQs, Invoices) bilkul normal chalte hain kyunki `vendors` database table common aur shared hai.
>    - Lekin `/account/vendors` ka controller aur full CRUD interface WorkOrder module ki routing (`Modules\WorkOrder\Routes\web.php`) ke tehat registered hai.
>    - Isliye WorkOrder module ke files ko chheRey baghair Procurement ka poora pipeline 100% complete ho chuka hai.

---

## 4. Git Commits Log (Standardization Milestone)

```text
407add37 - feat(procurement): align Department Budgets to Worksuite filter standard, Product table styling, and silent AJAX
e3690638 - feat(procurement): align Contracts to Worksuite filter standard, Product table styling, and silent AJAX
b1e76ceb - feat(procurement): align Payments to Worksuite filter standard, Product table styling, and silent AJAX
7883c9d3 - feat(procurement): align Invoices to Worksuite filter standard, Product table styling, and silent AJAX
79f755e4 - fix(procurement): standardize conditional table-responsive syntax on PO and GRN
5f0d6fc7 - feat(procurement): align GRN to Worksuite filter standard, Product table styling, and silent AJAX
874adae3 - feat(procurement): align PO to Worksuite filter standard, Product table styling, and silent AJAX
056800c7 - fix(procurement): add CS dropdown min-height fix with conditional class
65150a8a - fix(procurement): add RFQ dropdown min-height fix and standardize PR empty state
a8d7949a - feat(procurement): align CS to Worksuite filter standard, Product table styling, and silent AJAX
240d1d96 - fix(procurement): prevent action dropdown menu clipping on DR and PR tables
b3bb7547 - feat(procurement): align RFQ to Worksuite filter standard, Product table styling, and silent AJAX
b5fedc3a - perf(procurement): remove redundant department search from DR & PR free-text bars
9c336abb - feat(procurement): align DR & PR table headers and multi-relation search to Product/Employee standard
fb531ca7 - feat(procurement): align purchase requisitions (PR) to Worksuite filter standard and silent AJAX
9fef455c - feat(procurement): create shared filter_js and align DR pilot
```
