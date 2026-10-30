# Comprehensive Technical Audit: Dropdown & UI Implementation
> **SCOPE:** FOR PROCUREMENT MODULE ONLY  
> *(Note: Work Order module ka record Desktop wali separate file `dropdown_issues.md` mein moojood hai. Yeh file sirf Procurement module ke liye dedicated hai).*

**Module:** Enterprise Procurement Module (`Modules/Procurement`)  
**Focus:** Dropdown Implementations, Known Issues, Worksuite Alignment, & Hover Tooltips  
**Date:** October 2026  

---

## 1. Quick Summary: Pages Completed in Today's Session

Aaj ke session mein Procurement module ke in **7 pages** par kaam mukammal kiya gaya:

| # | Completed Page | File Path | Testing URL | Status & Tech Applied |
| :- | :--- | :--- | :--- | :--- |
| **1** | **Contracts Index** | `contracts/index.blade.php` | `/account/procurement/contracts` | ✅ Aligned (`height-35 f-14 select-picker`), 0% Custom CSS, Zero extra scripts. |
| **2** | **GRN Index** | `grn/index.blade.php` | `/account/procurement/grn` | ✅ Aligned (`height-35 f-14 select-picker`), 0% Custom CSS, Zero extra scripts. |
| **3** | **RFQ Index** | `rfq/index.blade.php` | `/account/procurement/rfq` | ✅ Aligned (`height-35 f-14 select-picker`), 0% Custom CSS, Zero extra scripts. |
| **4** | **CS Index** | `cs/index.blade.php` | `/account/procurement/cs` | ✅ Aligned (`height-35 f-14 select-picker`), Redundant script removed, 0% Custom CSS. |
| **5** | **PO Index** | `po/index.blade.php` | `/account/procurement/po` | ✅ Aligned (`height-35 f-14 select-picker`), Clean Hover Tooltip active, Redundant script removed. |
| **6** | **PO Edit** | `po/edit.blade.php` | `/account/procurement/po/{id}/edit` | ✅ Scoped table boundary lock (`#editPoForm #itemsTable`) for 204-char product names + Hover tooltips. |
| **7** | **PO Create** | `po/create.blade.php` | `/account/procurement/po/create` | ✅ *(Locked / Finalized)* Table boundary lock + CS selector validation toasts. |

---

## 2. Page-by-Page Technical Audit (End se Start)

### 1. Contracts Index (Contracts List)
* **Direct URL:** `http://127.0.0.1:8000/account/procurement/contracts`
* **File Path:** `Modules/Procurement/Resources/views/contracts/index.blade.php`
* **Issue:** Filter card mein raw `input-group-sm` aur 2 raw browser `<select>` (Status & Vendor) the.
* **Technology Applied:**
  * **Search & Filters:** Search `height-35 f-14`, Status `height-35 f-14 select-picker w-100`, Vendor `height-35 f-14 select-picker w-100` with `data-live-search="true" data-size="8"`.
  * **Layout Lock / Crash Analysis:** 
    * **Crash Kyun Nahi Hota:** PO Edit aur Work Order mein crash isliye hua tha kyunki dropdown **HTML Table `<td>` cell** ke andar tha, jahan browser cell ko 2000px tak kheench deta hai. Contracts Index par dropdown **Bootstrap Grid Column (`col-md-3`)** ke andar hai, jo apne container width (25%) ke andar fixed rehta hai aur grid nahi torta.
    * **Truncation:** Bootstrap-Select ka native `.filter-option-inner-inner` lambe vendor names par automatically `...` (ellipsis) laga kar button ke andar truncate kar deta hai.
  * **Hover Status:** ❌ No custom hover listener attached (as intentionally requested).
  * **CSS:** 0% Custom CSS. Pure native Worksuite.

---

### 2. GRN Index (Goods Received Notes)
* **Direct URL:** `http://127.0.0.1:8000/account/procurement/grn`
* **File Path:** `Modules/Procurement/Resources/views/grn/index.blade.php`
* **Issue:** Raw `input-group-sm` aur raw `<select class="form-control form-control-sm">`.
* **Technology Applied:**
  * **Search & Status:** `form-control height-35 f-14` + `select-picker w-100` (`data-display="static" data-dropup-auto="false"`).
  * **Script & CSS:** 0% Custom CSS, Zero custom scripts. Worksuite master layout ka `init()` handle karta hai.
  * **Hover:** Not needed.

---

### 3. RFQ Index (Requests for Quotation)
* **Direct URL:** `http://127.0.0.1:8000/account/procurement/rfq`
* **File Path:** `Modules/Procurement/Resources/views/rfq/index.blade.php`
* **Issue:** Filter bar mein raw Bootstrap `input-group-sm` aur browser-native `<select class="form-control-sm">` laga tha, jo Worksuite ke standard UI design se match nahi kar raha tha.
* **Technology Applied:**
  * **Input Group & Search:** `form-control height-35 f-14` + button `height-35 px-3`
  * **Status Filter:** `form-control height-35 f-14 select-picker w-100` with `data-display="static" data-dropup-auto="false"`
  * **Script Tech:** Zero custom scripts. Worksuite master layout ka `init()` engine isse direct render karta hai.
  * **Hover:** Not needed (options short hain jaise Draft, Published, Evaluated).

---

### 2. CS Index (Comparative Statements)
* **Direct URL:** `http://127.0.0.1:8000/account/procurement/cs`
* **File Path:** `Modules/Procurement/Resources/views/cs/index.blade.php`
* **Issue:** Filter card mein raw browser select aur redundant `@push('scripts')` laga hua tha jo layout ke `init()` ke sath takra sakta tha.
* **Technology Applied:**
  * **Search Input:** `form-control height-35 f-14`
  * **Status Dropdown:** `form-control height-35 f-14 select-picker w-100` with `data-display="static"`
  * **Script Tech:** Zero custom scripts (redundant block removed). Pure 100% Worksuite native.
  * **Hover:** Not needed (Status labels short hain).

---

### 3. PO Index (Purchase Orders List)
* **Direct URL:** `http://127.0.0.1:8000/account/procurement/po`
* **File Path:** `Modules/Procurement/Resources/views/po/index.blade.php`
* **Issue:** 
  1. Filter bar standard Worksuite design tokens (`height-35 f-14`) follow nahi kar raha tha.
  2. Vendor dropdown mein vendor names lambe hone ki wajah se truncate ho jate the aur user ko pura naam dekhne ke liye tooltip chahiye tha.
  3. Redundant `$('.select-picker').selectpicker()` laga hua tha.
* **Technology Applied:**
  * **Search & Filters:** Search `height-35 f-14`, Status `height-35 f-14 select-picker w-100`, Vendor `height-35 f-14 select-picker w-100` with `data-live-search="true" data-size="8"`.
  * **Native Hover Tooltip Handler:**
    ```javascript
    $(document).off('mouseenter', '.bootstrap-select .dropdown-menu li a')
               .on('mouseenter', '.bootstrap-select .dropdown-menu li a', function () {
        if (!$(this).attr('title')) {
            var fullText = $(this).find('span.text').text().trim();
            if (fullText) $(this).attr('title', fullText);
        }
    });

    $(document).off('mouseenter', '.bootstrap-select .dropdown-toggle')
               .on('mouseenter', '.bootstrap-select .dropdown-toggle', function () {
        var selectedText = $(this).find('.filter-option-inner-inner').text().trim();
        if (selectedText && !selectedText.startsWith('--')) {
            $(this).attr('title', selectedText);
        }
    });
    ```
  * **Script Tech:** Redundant `selectpicker()` call remove ki gayi, sirf hover listener aur delete PO handler rakha gaya.

---

### 4. PO Edit (Purchase Order Modification)
* **Direct URL:** `http://127.0.0.1:8000/account/procurement/po/{id}/edit`
* **File Path:** `Modules/Procurement/Resources/views/po/edit.blade.php`
* **Issue:**
  * Ordered Items table ke andar product names 200+ characters lambe hote hain. Native Bootstrap-Select option text table cell `<td>` ko horizontal 2000px tak kheench deta tha (table blowout).
  * Dropdown options lambi hone par pura naam chupta tha.
* **Technology Applied:**
  * **Scoped Boundary CSS Lock (No layout bleeding):**
    ```css
    #editPoForm #itemsTable .bootstrap-select {
        width: 100% !important;
        max-width: 100% !important;
    }
    #editPoForm #itemsTable .bootstrap-select .dropdown-toggle {
        white-space: nowrap !important;
        overflow: hidden !important;
        text-overflow: ellipsis !important;
        display: block !important;
        max-width: 100% !important;
    }
    ```
  * **Hover Tooltip:** Dropdown menu options aur closed button par dynamic `mouseenter` event listener jo untruncated text browser tooltip mein dikhata hai.
  * **Form Controls:** Dynamic model binding, line validations, zero custom colors.

---

### 5. PO Create (Purchase Order Creation)
* **Direct URL:** `http://127.0.0.1:8000/account/procurement/po/create`
* **File Path:** `Modules/Procurement/Resources/views/po/create.blade.php`
* **Issue:**
  * Direct CS award workflow aur line items table blowout.
  * Missing CS alert aur required fields validation.
* **Technology Applied:**
  * **Scoped CSS:** `#createPoForm #itemsTable` boundary lock (`text-overflow: ellipsis`).
  * **Hover Tooltip:** `mouseenter` handlers on options and toggle button.
  * **Worksuite Standards:** Pure `height-35 f-14` inputs, responsive cards, and SweetAlert2 validation toasts. *(Locked / Untouched file)*.

---

### 6. Work Order Create & Edit (Work Order Module)
* **Direct URLs:** 
  * `http://127.0.0.1:8000/account/work-orders/create`
  * `http://127.0.0.1:8000/account/work-orders/{id}/edit`
* **File Paths:** 
  * `Modules/WorkOrder/Resources/views/work-orders/ajax/create.blade.php`
  * `Modules/WorkOrder/Resources/views/work-orders/ajax/edit.blade.php`
* **Issue:**
  * Table rows ke andar product titles 204 characters lambe the, jis se table scrollbar 3000px break ho jata tha.
  * Worksuite ke native dropdowns mein user ko pata nahi chalta tha ke konsa item select ho raha hai kyunki text cut jata tha.
* **Technology Applied:**
  * **First Inception of Hover Tooltip Handler:** Sab se pehle yahan `mouseenter` tooltip banaya gaya jo text ko span se parh kar HTML `title` assign karta hai.
  * **CSS Truncation:** `#wo-item-list .item-row .bootstrap-select` max-width lock.

---

### 7. Inventory Stock-In & Stock-Out (Inventory Module)
* **Direct URLs:**
  * `http://127.0.0.1:8000/account/inventory/stock-in/create`
  * `http://127.0.0.1:8000/account/inventory/stock-out/create`
* **File Paths:** `Modules/Inventory/Resources/views/...`
* **Issue:**
  * `bootstrap-select` tables ke andar clipping (`overflow: hidden`) ka shikar ho raha tha.
* **Technology Applied:**
  * **Select2 Implementation:** `bootstrap-select` ki jagah Select2 with `dropdownParent: $('body')` implement kiya gaya taake clipping khatam ho aur table borders na tootein.
  * Custom height (35px) aur border classes match kiye gaye Worksuite theme ke sath.

---

## 3. Summary Comparison Table

| Page (End to Start) | Direct URL | Tech Used | Hover Handler? | Custom CSS? |
| :--- | :--- | :--- | :---: | :---: |
| **1. Contracts Index** | `/account/procurement/contracts` | Worksuite `height-35 f-14 select-picker` | ❌ No | ❌ None |
| **2. GRN Index** | `/account/procurement/grn` | Worksuite `height-35 f-14 select-picker` | ❌ No | ❌ None |
| **3. RFQ Index** | `/account/procurement/rfq` | Worksuite `height-35 f-14 select-picker` | ❌ No | ❌ None |
| **4. CS Index** | `/account/procurement/cs` | Worksuite `height-35 f-14 select-picker` | ❌ No | ❌ None |
| **5. PO Index** | `/account/procurement/po` | Worksuite `height-35 f-14 select-picker` | ✅ Yes | ❌ None |
| **6. PO Edit** | `/account/procurement/po/{id}/edit` | Scoped Table Lock + Bootstrap-Select | ✅ Yes | Scoped to Table |
| **7. PO Create** | `/account/procurement/po/create` | Scoped Table Lock + Bootstrap-Select | ✅ Yes | Scoped to Table |
| **8. Work Order** | `/account/work-orders/create` | Scoped Table Lock + Bootstrap-Select | ✅ Yes | Scoped to Table |
| **9. Inventory Stock** | `/account/inventory/stock-in/create` | Select2 (`dropdownParent: body`) | N/A (Select2 Native) | Select2 Skin |

---

## 4. Remaining Issues & Action Items (Pending Authorization)

Yeh woh tamam pages hain jahan raw browser dropdowns ya non-standard classes maujood hain aur next session mein authorization milne par fix kiye ja sakte hain:

### A. Index & Reporting Pages (Filter Cards)

#### 1. Vendor Directory (Vendor Master)
* **Direct URL:** `http://127.0.0.1:8000/account/procurement/vendors`
* **File Path:** `Modules/Procurement/Resources/views/vendors/index.blade.php`
* **Current Issue:** 
  * 3 filter dropdowns (`Category`, `Status`, `Is Blacklisted`) raw browser `<select class="form-control form-control-sm">` use kar rahe hain without `select-picker`.
  * Search input par `form-control-sm` laga hai.
* **Proposed Fix:** Search input ko `height-35 f-14` aur dropdowns ko `height-35 f-14 select-picker` par align karna.

#### 2. Budgets Directory
* **Direct URL:** `http://127.0.0.1:8000/account/procurement/budgets`
* **File Path:** `Modules/Procurement/Resources/views/budgets/index.blade.php`
* **Current Issue:** Filter card ke dropdowns (`Department` aur `Fiscal Year`) par `form-control-sm` laga hua hai bajaye Worksuite standard `height-35 f-14` ke.
* **Proposed Fix:** Dropdowns ko standard `height-35 f-14 select-picker` banana.

#### 3. Vendor Ledger Statement (Reports)
* **Direct URL:** `http://127.0.0.1:8000/account/procurement/reports/vendor-ledger`
* **File Path:** `Modules/Procurement/Resources/views/reports/vendor-ledger.blade.php`
* **Current Issue:** Vendor select dropdown raw browser `<select name="vendor_id" class="form-control">` hai without live search.
* **Proposed Fix:** `height-35 f-14 select-picker` with `data-live-search="true" data-size="8"` add karna.

#### 4. Purchase Requisition Report (Reports)
* **Correct Direct URL:** `http://127.0.0.1:8000/account/procurement/reports/pr` *(Note: Route `reports/pr` hai, `reports/pr-report` nahi hai is liye 404 aa raha tha)*
* **File Path:** `Modules/Procurement/Resources/views/reports/pr-report.blade.php`
* **Current Issue:** Status aur Department filter dropdowns raw `<select class="form-control form-control-sm">` use kar rahe hain.
* **Proposed Fix:** Native `height-35 f-14 select-picker` lagana.

---

### B. Form / Creation Pages

#### 5. Record Payment Voucher
* **Direct URL:** `http://127.0.0.1:8000/account/procurement/payments/create`
* **File Path:** `Modules/Procurement/Resources/views/payments/create.blade.php`
* **Current Issue:** Form dropdowns (`vendor_id`, `invoice_id`, `payment_type`, `payment_method`, `bank_account_id`) raw `<select class="form-control">` hain.
* **Proposed Fix:** `select-picker` class aur `data-live-search="true"` lagana.

#### 6. Create Purchase Requisition (PR Create)
* **Direct URL:** `http://127.0.0.1:8000/account/procurement/pr/create`
* **File Path:** `Modules/Procurement/Resources/views/pr/create.blade.php`
* **Current Issue:** Top general information mein Priority dropdown raw `<select name="priority" class="form-control form-control-sm">` hai.
* **Proposed Fix:** `form-control select-picker` class lagana.

