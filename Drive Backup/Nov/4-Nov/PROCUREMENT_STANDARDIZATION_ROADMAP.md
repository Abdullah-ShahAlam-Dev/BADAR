# Procurement Module UX & Filter Standardization Roadmap

**Date:** 04 November 2026  
**Repository Branch:** `procurement-module`  
**Standard Reference:** Worksuite Core UX/CSS Standard (`/account/products` & `/account/employees`)

---

## 1. Executive Summary & Architecture Standards

Is roadmap ka maqsad poore **Procurement Module** ke filter bars, data tables, aur action menus ko Worksuite ke core standards ke mutabiq 100% consistent aur unified banana hai.

### Core Architectural Rules:
1. **Silent AJAX Engine:**
   - Filtering aur search ke doraan koi full page reload ya URL query parameter append nahi hota.
   - Shared AJAX engine: `@include('procurement::sections.filter_js')` (with 500ms debounce for search input).
2. **Table Header & Styling Standard (`/account/products` standard):**
   - Pure white background table header with `#99A5B5` text color, 13px font size, 500 font weight, and hairline bottom shadow.
   - Legacy `<thead class="bg-light">` ya `<x-table headType="thead-light">` ko bilkul khatam karke clean `<thead>` istemal karna.
   - Card wrapper: `<div class="d-flex flex-column w-tables rounded mt-3 bg-white procurement-table-wrapper" id="...-table-wrapper">`.
3. **Dropdown Menu Clipping Standard (3-Dots Kebab Fix):**
   - Har index page ke **Line 3** par `@include('procurement::sections.common_css')` mojood hoga.
   - Table responsive div par conditional class:
     `<div class="table-responsive {{ $items->count() ? 'procurement-table-responsive' : '' }}">`
   - Isse jab data mojood ho to `min-height: 320px` apply hoti hai taake 3-dots action menu (`.task_view`) table card ke neeche cut na ho, aur empty hone par table compact rehti hai.
4. **Dropdown Separation Rule (Free-Text Search vs Dropdowns):**
   - Agar kisi field ka dedicated dropdown filter mojood hai (jaise Status, Vendor, Department, Warehouse), to usay free-text search query mein repeat **nahi** kiya jata taake conflicting ya slow queries na banein.
   - Free-text search sirf unique document numbers, notes/content, aur un-filtered relations (items, descriptions) par focus karta hai.
5. **Action Menu & Empty State Standards:**
   - 3-dots kebab icon: `<i class="icon-options-vertical icons"></i>` inside `.task_view`.
   - Empty state component: `<x-cards.no-record-found-list colspan="..." />`.

---

## 2. Module Progress & Status Tracker

| # | Module | Status | Controller | Views / AJAX Table | Verified & Tested |
|---|---|:---:|---|---|:---:|
| 1 | **DR (Demand Requests)** | ✅ Completed | `DemandRequestController.php` | `dr/index.blade.php`, `dr/ajax/table.blade.php` | ✅ Passed |
| 2 | **PR (Purchase Requisitions)** | ✅ Completed | `PurchaseRequisitionController.php` | `pr/index.blade.php`, `pr/ajax/table.blade.php` | ✅ Passed |
| 3 | **RFQ (Request for Quotations)** | ✅ Completed | `RfqController.php` | `rfq/index.blade.php`, `rfq/ajax/table.blade.php` | ✅ Passed |
| 4 | **CS (Comparative Statements)** | ✅ Completed | `ComparativeStatementController.php` | `cs/index.blade.php`, `cs/ajax/table.blade.php` | ✅ Passed |
| 5 | **PO (Purchase Orders)** | ✅ Completed | `PurchaseOrderController.php` | `po/index.blade.php`, `po/ajax/table.blade.php` | ✅ Passed |
| 6 | **GRN (Goods Received Notes)** | ✅ Completed | `GoodsReceivedNoteController.php` | `grn/index.blade.php`, `grn/ajax/table.blade.php` | ✅ Passed |
| 7 | **Invoices (`procurement/invoices`)** | ⏳ **NEXT UP** | `PurchaseInvoiceController.php` | `invoices/index.blade.php` | Pending |
| 8 | **Payments (`procurement/payments`)** | ⏳ Pending | `PaymentVoucherController.php` | `payments/index.blade.php` | Pending |
| 9 | **Contracts (`procurement/contracts`)** | ⏳ Pending | `VendorContractController.php` | `contracts/index.blade.php` | Pending |
| 10 | **Vendors (`account/vendors`)** | ⏳ Pending | Vendor management core | `vendors/index.blade.php`, `vendors/ajax/table.blade.php` | Pending |

---

## 3. Detailed Audit Matrix (Completed Modules: DR to GRN)

All completed modules have passed deep automated audits across 13 strict criteria:

| Audit Parameter | DR | PR | RFQ | CS | PO | GRN |
| :--- | :---: | :---: | :---: | :---: | :---: | :---: |
| **`common_css` at Line 3** | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ |
| **`<x-filters.filter-box>` Standard** | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ |
| **`#search-text-field` Input** | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ |
| **`#reset-filters` Button** | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ |
| **`filter_js` Silent Engine** | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ |
| **Container `.procurement-table-wrapper`** | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ |
| **`@section` / `@endsection` Balanced** | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ |
| **Conditional `.procurement-table-responsive`** | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ |
| **Standard Table Classes (`.table-hover...`)** | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ |
| **Clean `<thead>` (`#99A5B5` typography)** | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ |
| **3-Dots Kebab Menu (`icon-options-vertical`)** | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ |
| **Container `.task_view`** | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ |
| **Empty State `<x-cards.no-record-found-list>`**| ✅ | ✅ | ✅ | ✅ | ✅ | ✅ |

---

## 4. Free-Text Search Scope Per Module

Adhering strictly to the **Dropdown Separation Rule**:

* **DR:** `demand_number`, `purpose`, items (`item_name`). *(Department & Status in dropdowns)*
* **PR:** `pr_number`, `demand_number`, `title`, items (`item_name`). *(Department & Status in dropdowns)*
* **RFQ:** `rfq_number`, `demand_number`, `pr_number`, items (`item_name`). *(Status & Source in dropdowns)*
* **CS:** `cs_number`, `rfq_number`, `pr_number`, items (`item_name`). *(Status in dropdown)*
* **PO:** `po_number`, `rfq_number`, `cs_number`, items (`item_name`). *(Vendor & Status in dropdowns)*
* **GRN:** `grn_number`, `po_number`, `delivery_challan_no`, `gate_pass_number`, items (`item_name`). *(Vendor & Status in dropdowns)*

---

## 5. Recent Git Commits Log (4-Nov-2026)

```text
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

---

## 6. Next Steps (Next Session Plan)

1. **Module 7: Purchase Invoices (`procurement/invoices`):**
   - Controller: `PurchaseInvoiceController.php`
   - Extract table into `invoices/ajax/table.blade.php`.
   - Update `invoices/index.blade.php` to include standard `<x-filters.filter-box>`, silent AJAX engine, conditional `.procurement-table-responsive`, and 3-dots action kebab menu.
   - Run verification test script and commit.
2. **Module 8: Payments (`procurement/payments`):**
   - `PaymentVoucherController.php` & `payments/index.blade.php`.
3. **Module 9: Vendor Contracts (`procurement/contracts`):**
   - `VendorContractController.php` & `contracts/index.blade.php`.
4. **Module 10: Vendors (`account/vendors`):**
   - Final review and full regression testing across all procurement submodules.

