# Procurement Module: Architecture & Future Refactoring Roadmap

**Document Creation Date:** 2026-10-17  
**Module:** `Modules/Procurement`  
**Purpose:** Roadmap for consolidating shared frontend scripts, stylesheets, and dynamic item rows across Procurement forms (PR, RFQ, PO, GRN, Invoices), with a detailed audit of where runtime UI issues occur and why.

---

## 1. Context & Problem Statement

Currently, multiple line-item forms (`pr/create`, `pr/edit`, `rfq/create`, `rfq/edit`, `po/create`, `po/edit`) include duplicate frontend code:
1. **Scoped CSS for Selectpicker Dropdowns:**
   - Overriding `.item-row .bootstrap-select .dropdown-menu` (`width: 100% !important`, padding adjustments, etc.) is manually repeated in each view template.
2. **Dynamic Row Management (JS):**
   - Row appending (`#addItemRowBtn`), row removal (`.remove-row-btn`), and re-initializing Bootstrap-select (`.selectpicker()`) are duplicated across blade files.
3. **Form Submission Handlers:**
   - Client-side validation, SweetAlert warnings, button spinners, and AJAX dispatch logic share similar patterns.

While keeping them local to each Blade file provides **isolation and independence** (preventing changes in RFQ from accidentally breaking PR), it violates the **DRY (Don't Repeat Yourself)** principle and leads to UI inconsistencies and bugs when one file is updated while others are missed.

---

## 2. Issues Log & Real-World Case Studies (Where Issues Occur & Why)

### Issue 1: Bootstrap-Select Dropdown Menu Horizontal Overflow (100vw Blowout)
- **Routes / URLs:**
  - `GET /account/procurement/rfq/create` (`route('procurement.rfq.create')`)
  - `GET /account/procurement/rfq/{id}/edit` (`route('procurement.rfq.edit')`)
  - `GET /account/procurement/pr/create` (`route('procurement.pr.create')`)
- **Files Affected:**
  - [rfq/create.blade.php](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Resources/views/rfq/create.blade.php)
  - [rfq/edit.blade.php](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Resources/views/rfq/edit.blade.php)
  - [pr/create.blade.php](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Resources/views/pr/create.blade.php)
- **What Happens (Masla Kya Aya?):**
  - Jab user line item mein "Choose Existing Product" select dropdown par click karta hai, toh `.dropdown-menu` poori browser screen (viewport) par phail kar 100% width le leta hai, bajaye apne column (`col-md-4`) ke andar khulne ke.
- **Why It Happens (Kio Hua?):**
  - Worksuite mein Bootstrap-Select plugin default tor par `min-width: 100%` leta hai, lekin jab options mein lamba text ho ya parent flex grid container ho, toh Bootstrap-select / Popper.js container boundary detect nahi kar paate aur menu screen-wide expand ho jata hai.
  - **Root Architectural Cause:** `pr/create.blade.php` mein local scoped CSS likh kar fix kiya gaya tha, lekin jab `rfq/create.blade.php` ko refactor kiya gaya, toh central CSS file na hone ki wajah se yeh fix inherit nahi hua aur RFQ mein dobara blowout ho gaya.

---

### Issue 2: Scoped CSS Divergence & Inconsistent Select Overrides
- **Routes / URLs:**
  - `GET /account/procurement/po/create` (`route('procurement.po.create')`)
  - `GET /account/procurement/pr/create` (`route('procurement.pr.create')`)
- **Files Affected:**
  - [po/create.blade.php](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Resources/views/po/create.blade.php#L138-L165)
  - [pr/create.blade.php](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Resources/views/pr/create.blade.php#L193-L209)
- **What Happens (Masla Kya Aya?):**
  - Different forms mein dropdowns ki heights, paddings, aur selectors alag alag ho jaate hain.
  - Misaal ke tor par:
    - `pr/create.blade.php` uses selector: `.item-row .bootstrap-select .dropdown-menu` with height `height-35`.
    - `po/create.blade.php` uses selector: `#createPoForm .bootstrap-select .dropdown-menu` with hardcoded `height: 39px !important`.
- **Why It Happens (Kio Hua?):**
  - Har form developer ne apne page par individual form ID ya wrapper class par CSS likhi. Jab design standards badalte hain (e.g. Worksuite 5 standards), toh sab pages par aik jaisi styling maintain rakhna impossible ho jata hai.

---

### Issue 3: Inconsistent Header Grids & Alignment Drifts
- **Routes / URLs:**
  - `GET /account/procurement/pr/create` (6 Columns)
  - `GET /account/procurement/rfq/create` (4 Columns)
- **Files Affected:**
  - [pr/create.blade.php](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Resources/views/pr/create.blade.php#L106-L115)
  - [rfq/create.blade.php](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Resources/views/rfq/create.blade.php#L125-L131)
- **What Happens (Masla Kya Aya?):**
  - Header column alignment aur input data alignment aapas mein out-of-sync ho jati hain:
    - RFQ mein pehle header `Quantity *` right-aligned tha jabke input field left/custom thi.
    - Select dropdown par extra class `mb-1` laga di gayi jabke PR create mein select par koi margin nahi tha.
- **Why It Happens (Kio Hua?):**
  - Blade level par koi shared table component ya macro mojood nahi hai. Har file mein Bootstrap grid `col-md-4`, `px-1`, `font-weight-bold` manual likhna padta hai, jis se human error aur class mismatches generate hotay hain.

---

### Issue 4: Dynamic Row JavaScript Duplication & Desync
- **Routes / URLs:**
  - All form creation routes (`/account/procurement/{pr|rfq|po}/create`)
- **Files Affected:**
  - `$('#addItemRowBtn')` in `pr/create.blade.php`, `rfq/create.blade.php`, `po/create.blade.php`.
- **What Happens (Masla Kya Aya?):**
  - Jab user page load par pehla row dekhta hai, wo Blade template se render hota hai.
  - Jab user "+ Add Another Item" par click karta hai, toh nayi row JavaScript ke template literal (backticks string) se insert hoti hai.
  - Agar Blade file mein koi class update ki jaye (jaise `w-100`, `f-13`, `rounded`), toh JS string mein agar developer update karna bhool jaye, toh dynamically added row purani styling ke sath add hoti hai aur layout break ho jata hai.
- **Why It Happens (Kio Hua?):**
  - Initial row aur Dynamic row ki HTML do alag alag jagahon par maintain ho rahi hai (Server Blade vs Client JS String), jo maintenance aur sync ka bara risk hai.

---

## 3. Proposed Architectural Enhancements (Future Work)

### Phase 1: Shared Stylesheet Extraction
- **Action:** Move the repeated scoped dropdown and item-row styling into a central CSS file:
  - `Modules/Procurement/Resources/assets/css/procurement-items.css` or include directly in the procurement layout.
- **Rules Consolidated:**
  ```css
  /* Central lock for all procurement module line item selectpickers */
  .item-row .bootstrap-select .dropdown-menu {
      max-width: 100% !important;
      width: 100% !important;
  }
  .item-row .bootstrap-select .dropdown-menu li a.dropdown-item {
      padding: 4px 10px !important;
  }
  .item-row .bootstrap-select .dropdown-menu li a span.text {
      padding-right: 0 !important;
  }
  ```

### Phase 2: Shared Dynamic Row & Plugin Controller (JS)
- **Action:** Create a lightweight helper module (`ProcurementItemManager.js`):
  - Handles generic row deletion with SweetAlert confirmation.
  - Automatically re-initializes `.selectpicker()` and other plugins on newly appended rows.
  - Manages row indexing sequentially (`items[0]`, `items[1]`, etc.).
- **Usage Example:**
  ```javascript
  const rfqItemManager = new ProcurementItemManager({
      container: '#itemsTableBody',
      rowTemplate: (index) => renderRfqRow(index),
      onRowAdded: ($row) => { /* custom logic */ },
      onRowRemoved: () => { /* recalculate */ }
  });
  ```

### Phase 3: Blade Partial Components for Line Items
- **Action:** Convert repeated column wrappers and mobile responsive labels into reusable Blade components:
  - `<x-procurement::line-item-row>`
  - `<x-procurement::product-select :products="$products" :selected="$item->product_id ?? null" />`
- **Benefits:**
  - Standardizes classes (`form-control height-35 f-13 select-picker w-100`) across all forms in a single source of truth.
  - Zero divergence between PR, RFQ, PO, and GRN.

### Phase 4: Standardized AJAX Form Submissions
- **Action:** Unify form validation and submission feedback into a shared helper:
  - Handles standard 422 error list rendering with SweetAlert.
  - Controls button loading states (`btn.prop('disabled', true).html(...)`).

---

## 4. Decision Matrix: Shared vs Decoupled

| Layer | Recommended Approach | Justification |
| :--- | :--- | :--- |
| **Dropdown & Row CSS** | **100% Shared** | Styling is identical across all module tables; centralized maintenance is safest. |
| **Row Delete & Select Init** | **Shared Helper** | Generic DOM operations with zero business coupling. |
| **HTML Row Template** | **Decoupled / Partial** | Each form has unique columns (PR: price/total; RFQ: specs/vendors; PO: tax/discount). |
| **Calculation Engine** | **Decoupled per Module** | Calculations (PR budget vs PO tax & discounts) differ significantly. |

---

## 5. Next Steps & Discussion Points
- Align team on implementation timeline during the next sprint refactoring phase.
- Ensure any shared asset is properly bundled or published via Laravel Module asset management.
