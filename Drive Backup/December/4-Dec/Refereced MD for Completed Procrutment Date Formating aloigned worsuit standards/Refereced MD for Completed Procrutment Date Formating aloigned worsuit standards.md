# Worksuite-Aligned Date, Time, Filter & Validation Standard (Reference Playbook)

**Created:** 2026-12-04  
**Branch:** `procurement-module`  
**Purpose:** Complete reference guide for any new module or session (e.g., Inventory, GatePass, etc.) so there is no need to re-audit Worksuite core patterns.

---

## 1. Database & Display Rules (Immutable)
- **Database Storage:**
  - `DATE` columns: Always `Y-m-d` (e.g. `2026-12-04`).
  - `TIMESTAMP` / `DATETIME` columns: Always `UTC`.
- **View Display:**
  - **Dates:** `{{ $model->date_field ? $model->date_field->translatedFormat(company()->date_format) : 'N/A' }}`
  - **Timestamps:** `{{ $model->created_at->timezone(company()->timezone)->translatedFormat(company()->date_format . ' ' . company()->time_format) }}`
- **Dynamic Company Format:** Never hardcode `'d-m-Y'`. Always use `company()->date_format` (PHP/Carbon) and `company()->moment_date_format` (JS/Moment).

---

## 2. Form Date Inputs (Create / Edit / Modals)
- **Never use `<input type="date">`** (browser native picker ignores `company()->date_format`).
- **Standard Input (`<x-forms.datepicker>`):**
  ```blade
  <x-forms.datepicker fieldId="my_date" fieldLabel="My Date Label"
      fieldName="my_date" fieldRequired="true"
      :fieldPlaceholder="__('placeholders.date')"
      :fieldValue="now(company()->timezone)->format(company()->date_format)" />
  ```
- **Edit Prefill (Null-Safe) — depends on whether the Model casts this field:**

  **If Model has `$casts = ['my_date' => 'date']` (or `protected $dates`) — Core Worksuite standard for cast fields (expenses, tasks, projects, employees' `joining_date`/`date_of_birth`/`last_date`):**
  ```blade
  :fieldValue="$model->my_date ? $model->my_date->format(company()->date_format) : ''"
  ```

  **If Model does NOT cast this field (confirmed uncast columns — employees' `probation_end_date`/`notice_period_*`/`internship_end_date`/`contract_end_date`/`marriage_anniversary_date`, and currently Inventory's `InventoryAsset` `assigned_date`/`return_date`):**
  ```blade
  :fieldValue="$model->my_date ? \Carbon\Carbon::parse($model->my_date)->format(company()->date_format) : ''"
  ```

  > **Rule verified against Core Worksuite source:** Cast fields never use `Carbon::parse()` on read (show/edit/table) — direct `->format()`/`->translatedFormat()` works because Eloquent already returns a Carbon instance. Uncast fields MUST use `Carbon::parse()` to avoid a crash (`Call to a member function format() on string`), since the raw DB string is returned as-is.
  >
  > **Save/Controller side is unaffected by casting** — `Carbon::createFromFormat(company()->date_format, $request->my_date)->format('Y-m-d')` is always required at save time regardless of whether the Model casts the field, because form input always arrives as a plain string in the company's display format.
  >
  > **Best practice for new modules:** add `$casts` for every date column at Model-creation time (cleaner reads everywhere — show, edit, DataTables, alerts, date math). The uncast pattern above is a safe fallback, not something to intentionally choose for new modules.

- **JS Initialization:**
  ```javascript
  datepicker('#my_date', { position: 'bl', ...datepickerConfig });
  ```

> **NOTE (added after Inventory module alignment):** `<x-forms.datepicker>` is the correct component-based pattern, confirmed universal across `employees`/`leaves`/`expenses`/`tasks`/`projects`. Raw `<x-forms.label>` + manual `<input>` was an inconsistency found only in Procurement module and should NOT be used as reference for new modules.

### ⚠️ Known Inconsistency — Procurement Module (Not Yet Fixed)
The following Procurement files still use the OLD/WRONG raw `<x-forms.label>` + `<input class="date-picker">` pattern instead of `<x-forms.datepicker>`. These were NOT fixed during the Inventory alignment pass and are flagged here so they are NOT mistaken for a valid reference pattern in future sessions:

- `Modules/Procurement/Resources/views/contracts/create.blade.php` — fields: `start_date`, `end_date`, `renewal_date`
- `Modules/Procurement/Resources/views/contracts/edit.blade.php` — fields: `start_date`, `end_date`, `renewal_date`
- `Modules/Procurement/Resources/views/contracts/show.blade.php` — field: `new_end_date`
- `Modules/Procurement/Resources/views/cs/create.blade.php` — field: `evaluation_date`
- `Modules/Procurement/Resources/views/grn/create.blade.php` — fields: `receiving_date`, `delivery_challan_date`
- `Modules/Procurement/Resources/views/grn/show.blade.php` — field: `inspection_date`
- `Modules/Procurement/Resources/views/invoices/create.blade.php` — fields: `invoice_date`, `due_date`
- `Modules/Procurement/Resources/views/payments/create.blade.php` — field: `payment_date`
- `Modules/Procurement/Resources/views/po/create.blade.php` — fields: `po_date`, `expected_delivery_date`
- `Modules/Procurement/Resources/views/po/edit.blade.php` — fields: `po_date`, `expected_delivery_date`
- `Modules/Procurement/Resources/views/pr/create.blade.php` — fields: `request_date`, `required_date`
- `Modules/Procurement/Resources/views/pr/edit.blade.php` — fields: `request_date`, `required_date`
- `Modules/Procurement/Resources/views/quotations/create.blade.php` — fields: `quotation_date`, `valid_until`
- `Modules/Procurement/Resources/views/rfq/create.blade.php` — fields: `issue_date`, `submission_deadline`
- `Modules/Procurement/Resources/views/rfq/edit.blade.php` — fields: `issue_date`, `submission_deadline`

**Action for future session:** These should eventually be converted to `<x-forms.datepicker>` the same way Inventory's `assets` forms were — this is tracked technical debt, not a pattern to copy.

---

## 3. Controller Validation & Parsing (Worksuite Core Standard)
Verified across 11+ core Worksuite modules (`StoreTask`, `StoreProject`, `StoreEvent`, `Employee/StoreRequest`, `StoreInvoice`, `Contract/StoreRequest`):
- **NO `'date'` validation rule** (fails on `d-m-Y`).
- **NO `try/catch` + `Carbon::parse()` fallback** (causes 500 on invalid input like `"abc"` or silent misparsing).
- **Exact Pattern:**
  ```php
  $companyDateFormat = company() ? company()->date_format : 'Y-m-d';

  $request->validate([
      'required_date_field' => 'required|date_format:"' . $companyDateFormat . '"',
      'optional_date_field' => 'nullable|date_format:"' . $companyDateFormat . '"',
  ]);

  $parsedRequired = Carbon::createFromFormat($companyDateFormat, $request->required_date_field)->format('Y-m-d');

  $parsedOptional = null;
  if ($request->filled('optional_date_field')) {
      $parsedOptional = Carbon::createFromFormat($companyDateFormat, $request->optional_date_field)->format('Y-m-d');
  }
  ```
- **Why this is safe:** Laravel validates `date_format` *before* `Carbon::createFromFormat` runs. Invalid input returns **HTTP 422** (never HTTP 500).

---

## 4. Date Range Filter Bar (`#datatableRange` — Duration)
Worksuite core (`app.blade.php:L330-394`, `projects/index.blade.php:L12-18`) uses a single **Duration** input (`#datatableRange`) with `daterangepicker`, `daterangeLocale`, and `daterangeConfig` (already loaded globally in `layouts/app.blade.php`).

### Two Valid Modes:
1. **Projects / General Reports Mode (Recommended when all records should show on load):**
   - `autoUpdateInput: false` (input starts empty with `@lang('placeholders.dateRange')` = `"Start Date To End Date"`).
   - Default internal range: `start = moment().subtract(89, 'days')`, `end = moment()` (matches `"Last 90 Days"` preset).
   - Manual garbage typing (e.g. `"abc"`) highlights `"Last 90 Days"` in the dropdown and fires **zero** AJAX/500 errors.
2. **Biometric / High-Volume Logs Mode (Prefilled "This Month"):**
   - `start = moment().clone().startOf('month')`, `end = moment()` (e.g. `01-12-2026 To 04-12-2026`).
   - Because it does not match `"This Month"` (`startOf('month')` to `endOf('month')`), `daterangepicker` highlights `"Custom Range"` and opens the 2 calendars.
   - Initial load filters by that range.

### Blade Markup (Exact Core Classes):
```html
<div class="select-box d-flex pr-2 border-right-grey border-right-grey-sm-0">
    <p class="mb-0 pr-2 f-14 text-dark-grey d-flex align-items-center">@lang('app.duration')</p>
    <div class="select-status d-flex">
        <input type="text" class="position-relative text-dark form-control border-0 p-2 text-left f-14 f-w-500 border-additional-grey"
            id="datatableRange" placeholder="@lang('placeholders.dateRange')"
            value="{{ request('start_date') && request('end_date') ? request('start_date') . ' To ' . request('end_date') : '' }}"
            autocomplete="off">
    </div>
    <input type="hidden" name="start_date" id="start_date" value="{{ request('start_date') }}">
    <input type="hidden" name="end_date" id="end_date" value="{{ request('end_date') }}">
</div>
```

---

## 5. Silent AJAX & Validation UX
- **Silent AJAX Table Engine (`procurement::sections.filter_js`):**
  - Uses `<x-filters.filter-box>` (`#filter-form`), `#reset-filters` (`@lang('app.clearFilters')`), and `$.easyAjax` GET.
  - URL stays clean (no `window.history.replaceState` needed).
  - Controller returns:
    ```php
    $this->records = $query->orderByDesc('id')->paginate(20)->appends($request->query());
    if ($request->ajax()) {
        $html = view('module::path.partials.table', $this->data)->render();
        return Reply::dataOnly(['status' => 'success', 'html' => $html]);
    }
    ```
- **422 Error Display:**
  - `$.easyAjax({ container: '#formId', ... })` + `<div class="form-group">` -> **Top-right toast + red border + inline error under field**.
  - Raw `$.ajax` + `Swal.fire` -> **Center Swal popup**.

---

## 6. Completed Procurement Commits (`procurement-module`)
- **UI & Filter Alignment:**
  - `b8f1aa548` — Removed dead `input[type=date]` CSS selectors from PO views
  - `eb544a32a` — PR Report `#datatableRange`
  - `e4c8790de` — Allow typing in PR Report `#datatableRange`
  - `572915b3b` — PR Report `<x-filters.filter-box>` & silent AJAX (`filter_js`)
- **`[Cleanup]` `date_format` Validation & Direct `createFromFormat` (9/9 Controllers):**
  - `dbc5df3b0` `PurchaseInvoiceController`
  - `c3af595a8` `PaymentVoucherController`
  - `4e01ef656` `VendorContractController`
  - `b0c60042c` `PurchaseOrderController`
  - `efeccc55f` `GoodsReceivedNoteController`
  - `55414253b` `PurchaseRequisitionController` + `DemandRequestToPrService`
  - `36005a300` `RfqController`
  - `73c4e8fc0` `VendorQuotationController`
  - `0dd948621` `ComparativeStatementController`
- **Inventory Module (Pending Commit):**
  - `Modules/Inventory/Resources/views/ledger/index.blade.php` — Aligned to `#datatableRange` (ready for test & commit).
