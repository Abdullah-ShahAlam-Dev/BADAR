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
- **Standard Input:**
  ```html
  <input type="text" name="my_date" id="my_date" class="form-control date-picker"
      placeholder="{{ __('placeholders.date') }}"
      value="{{ now(company()->timezone)->format(company()->date_format) }}" autocomplete="off" required>
  ```
- **Edit Prefill (Null-Safe):**
  ```php
  value="{{ $model->my_date ? $model->my_date->format(company()->date_format) : '' }}"
  ```
- **JS Initialization:**
  ```javascript
  datepicker('#my_date', { position: 'bl', ...datepickerConfig });
  ```
- **Bootstrap Modal Datepicker Fix:**
  ```css
  .qs-datepicker-container { z-index: 1060 !important; }
  ```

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
