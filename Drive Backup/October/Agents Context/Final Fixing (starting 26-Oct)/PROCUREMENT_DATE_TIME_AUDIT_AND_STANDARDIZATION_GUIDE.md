# Procurement Module — Date & Time Standardization Audit & Future Implementation Guide

> **Document Location:** `C:\Users\New User\Desktop\BADAR\Drive Backup\October\Agents Context\Final Fixing (starting 26-Oct)\PROCUREMENT_DATE_TIME_AUDIT_AND_STANDARDIZATION_GUIDE.md`  
> **Audit Date:** October 31, 2026  
> **Author:** Antigravity AI Assistant  
> **Module Scope:** `Modules/Procurement` (Compared against Core Worksuite standard modules: Leaves, Expenses, Invoices, Contracts, Timelogs)  
> **Current Task Status:** Comprehensive Inspection & Architectural Documentation Only (Zero code changes made per user instructions).  
> **Management Decision:** **DEFERRED (Skip for now)** — Postponed to a dedicated polish sprint after core UI alignment & workflows are completed.

---

## 1. Executive Summary

A deep architectural audit of Date and Time handling across the `Modules/Procurement` module was conducted to answer critical architectural questions:
1. *Is the module picking time and date from the user's local PC or from Worksuite company settings?*
2. *Why does the browser show the client's PC format in certain fields despite previous commits?*
3. *What is the exact standard in Worksuite core modules (Leaves, Expenses, Invoices, Timelogs)?*
4. *Should this task be executed now or deferred?*

### The Core Verdict:
- **TIME is 100% Server & Worksuite Synced:** Procurement has no manual user-entered clock inputs (unlike Attendance or Timelogs). All time values represent automated system timestamps (`created_at`, `hod_approved_at`, `action_taken_at`, `invitation_sent_at`). These **already use** `->timezone(company()->timezone)->translatedFormat(company()->date_format . ' ' . company()->time_format)` and dynamically adapt when the admin switches between 12-Hour (`04:30 PM`) and 24-Hour (`16:30`) or changes timezones.
- **DATE Displays & Prints are 100% Worksuite Synced:** Show pages, audit logs, and PDF/Print views already format dates via `translatedFormat(company()->date_format)`.
- **The Issue is Confined to Input Forms & Controller Storage:** Form inputs across PO, PR, RFQ, GRN, Invoices, and Payments utilize native HTML5 `<input type="date">`. Native HTML5 browser inputs bypass application settings and render according to the client PC's Windows operating system locale. Consequently, controllers receive and save raw `YYYY-MM-DD` strings without `Carbon::createFromFormat()`.
- **Strategic Recommendation:** **Skip for now.** Updating all form components right now would alter form element heights, margins, and grid alignments across ~15 views while active UI fine-tuning is underway. The system is functionally stable; standardizing form inputs can be executed cleanly in a dedicated sprint.

---

## 2. Worksuite Core Architecture (The Golden Standard)

To understand how dates and times are meant to function in Worksuite, core modules (`Leaves`, `Invoices`, `Expenses`, `Contracts`, and `Timelogs`) were audited. The Worksuite standard follows a strict 4-layer architecture:

### 2.1 System Settings Layer (`Company` Model & Master Layout)
In Worksuite, the database table `companies` maintains four crucial settings for the active tenant:
- `date_format`: PHP format string (e.g., `d-m-Y`, `m/d/Y`, `d M, Y`, `Y-m-d`).
- `moment_date_format`: Converted JavaScript Moment.js format (e.g., `DD-MM-YYYY`, `MM/DD/YYYY`).
- `time_format`: Time format string (`h:i A`, `h:i a`, or `H:i`).
- `timezone`: Timezone string (e.g., `Asia/Karachi`, `UTC`, `America/New_York`).

In `resources/views/layouts/app.blade.php`, global JavaScript configurations are exposed to all views:
```javascript
var MOMENTJS_TIME_FORMAT = "{{ (companyOrGlobalSetting()->time_format == 'h:i A') ? 'hh:mm A' : ( (companyOrGlobalSetting()->time_format == 'h:i a') ? 'hh:mm a' : 'H:mm') }}";

var datepickerConfig = {
    formatter: (input, date, instance) => {
        // Enforces company date format into the input text field
        input.value = moment(date).format('{{ companyOrGlobalSetting()->moment_date_format }}')
    },
    showAllDates: true,
    customDays: {!! json_encode(\App\Models\GlobalSetting::getDaysOfWeek()) !!},
    customMonths: {!! json_encode(\App\Models\GlobalSetting::getMonthsOfYear()) !!},
    startDay: parseInt("{{ attendance_setting()?->week_start_from }}")
};
```

### 2.2 UI Form Input Layer (Leaves & Expenses Pattern)
Core modules **never** use native `<input type="date">`. They use standard text inputs wired to Worksuite's custom datepicker:

```blade
{{-- resources/views/components/forms/datepicker.blade.php --}}
<x-forms.datepicker fieldId="purchase_date" fieldName="purchase_date"
    :fieldLabel="__('modules.expenses.purchaseDate')" fieldRequired="true"
    :fieldPlaceholder="__('placeholders.date')"
    :fieldValue="\Carbon\Carbon::now(company()->timezone)->format(company()->date_format)" />
```

At the bottom of the blade file, the datepicker is initialized with `datepickerConfig`:
```javascript
const dp1 = datepicker('#purchase_date', {
    position: 'bl',
    ...datepickerConfig
});
```

### 2.3 Time Input Layer (Timelogs Pattern)
When a form requires manual time input (e.g., `TimelogController`):
```blade
<div class="bootstrap-timepicker timepicker">
    <x-forms.text :fieldLabel="__('modules.timeLogs.startTime')"
        fieldName="start_time" fieldId="start_time" fieldRequired="true" />
</div>
```
```javascript
$('#start_time').timepicker({
    @if (company()->time_format == 'H:i')
        showMeridian: false, // 24-hour mode
    @else
        showMeridian: true,  // 12-hour AM/PM mode
    @endif
});
```

### 2.4 Controller Request & Parsing Layer
Because the form submits dates in the company's custom display format (e.g., `31-10-2026`), the controller converts it to MySQL ISO format (`YYYY-MM-DD`):
```php
// Standard pattern in ExpenseController, LeaveController, ContractController:
$model->purchase_date = Carbon::createFromFormat($this->company->date_format, $request->purchase_date)->format('Y-m-d');
```

When time is also present (TimelogController):
```php
$startDateTime = Carbon::createFromFormat($this->company->date_format, $request->start_date, $this->company->timezone)->format('Y-m-d') 
    . ' ' . Carbon::createFromFormat($this->company->time_format, $request->start_time)->format('H:i:s');
$startDateTime = Carbon::parse($startDateTime, $this->company->timezone)->setTimezone('UTC');
```

### 2.5 DataTables & Show Display Layer
When reading from the database for tables or show views:
```php
// Date only:
$row->issue_date->timezone($this->company->timezone)->translatedFormat($this->company->date_format);

// Date and Time:
$row->created_at->timezone($this->company->timezone)->translatedFormat($this->company->date_format . ' ' . $this->company->time_format);
```

---

## 3. Git History Analysis: How Did This Discrepancy Occur?

Two historical commits directly touched Date and Time handling in `Modules/Procurement`:

1. **Commit `14fcdc8a`** *(October 19, 2026)*:  
   `fix(procurement): align all dates and timestamps with Worksuite company settings`  
   - **What was updated:** Show pages, detail views, and print layouts across 56 files were updated to use `translatedFormat(company()->date_format)` and `timezone(company()->timezone)`.
   - **What was overlooked:** In form inputs, default values were changed from `now()->format('Y-m-d')` to `now(company()->timezone)->format('Y-m-d')`, but the input tag remained HTML5 native `<input type="date">`.

2. **Commit `2a158fa6`** *(October 23, 2026)*:  
   `fix(dr): synchronize date and time rendering with Worksuite company timezone and locale`  
   - Synchronized Demand Request (`dr/index.blade.php`, `dr/show.blade.php`) timestamps with `company()->timezone` and `company()->date_format`.

### Why Does `<input type="date">` Pick the User's PC Settings?
HTML5 `<input type="date">` is an operating-system-level browser element:
1. Chrome and Edge render the visual placeholder and calendar popup using the **client's local Windows OS region & language settings** (e.g., US Windows displays `mm/dd/yyyy`, UK/PK displays `dd/mm/yyyy`).
2. The browser ignores any CSS or PHP formatting passed into it.
3. When submitted, the browser silently translates the value into standard ISO `YYYY-MM-DD`.
4. Because the browser sent `YYYY-MM-DD`, the backend controllers were written to accept raw `$request->date` directly into MySQL.

---

## 4. Current State Audit: Procurement Module

### 4.1 Time & Timestamps: Status = 100% SYNCED
Procurement does not collect manual user clock inputs. All time data points are system-generated timestamps and are properly mapped to company settings:

| Feature / Location | Implementation | Company Settings Synced? |
| :--- | :--- | :---: |
| **PO Show Page** (`po/show.blade.php:267, 311, 341`) | `$log->action_taken_at->timezone(company()->timezone)->translatedFormat(company()->date_format . ' ' . company()->time_format)` | **YES** |
| **DR Show Page** (`dr/show.blade.php:107, 224, 380`) | `$demandRequest->hod_approved_at->timezone(company()->timezone)->translatedFormat(company()->date_format . ' ' . company()->time_format)` | **YES** |
| **RFQ Show Page** (`rfq/show.blade.php:234`) | `$rfqVendor->invitation_sent_at->timezone(company()->timezone)->translatedFormat(company()->date_format . ' ' . company()->time_format)` | **YES** |
| **Audit Logs** (`sections/audit_logs.blade.php:33, 34`) | Date: `translatedFormat(company()->date_format)`, Time: `translatedFormat(company()->time_format)` | **YES** |
| **Vendor Documents** (`vendors/show.blade.php:143, 230`) | `$doc->created_at->timezone(company()->timezone)->translatedFormat(company()->date_format . ' ' . company()->time_format)` | **YES** |
| **RFQ Deadline Expiry Check** (`rfq/show.blade.php:5`) | `\Carbon\Carbon::parse($rfq->submission_deadline, company()->timezone)->endOfDay()->lt(now(company()->timezone))` | **YES** |

---

### 4.2 Display & Print Dates: Status = 100% SYNCED
All read-only table views and print templates correctly format dates based on `company()->date_format`:

| Document Type | Print / View Path | Code Pattern | Status |
| :--- | :--- | :--- | :---: |
| **Purchase Order** | `po/print.blade.php:10` | `$po->po_date->translatedFormat(company()->date_format)` | **SYNCED** |
| **Purchase Requisition** | `pr/print.blade.php:10` | `$pr->request_date->translatedFormat(company()->date_format)` | **SYNCED** |
| **RFQ** | `rfq/print.blade.php:10` | `$rfq->issue_date->translatedFormat(company()->date_format)` | **SYNCED** |
| **Comparative Statement** | `cs/print.blade.php:10` | `$cs->evaluation_date->translatedFormat(company()->date_format)` | **SYNCED** |
| **Goods Received Note** | `grn/print.blade.php:10` | `$grn->receiving_date->translatedFormat(company()->date_format)` | **SYNCED** |
| **Purchase Invoice** | `invoices/print.blade.php:10` | `$invoice->invoice_date->translatedFormat(company()->date_format)` | **SYNCED** |
| **Disbursement / Payment** | `payments/print.blade.php:10` | `$payment->payment_date->translatedFormat(company()->date_format)` | **SYNCED** |

---

### 4.3 Form Inputs (Create / Edit Views): Status = NATIVE BROWSER (To Be Standardized Later)
These inputs currently use HTML5 `<input type="date">` and reflect client PC OS locale:

| Document / Form | Blade View Path | Input Fields | Current Code |
| :--- | :--- | :--- | :--- |
| **Purchase Order** | `po/create.blade.php:96, 101`<br>`po/edit.blade.php:49, 53` | `po_date`<br>`expected_delivery_date` | `<input type="date" name="po_date" value="{{ now(company()->timezone)->format('Y-m-d') }}">` |
| **Purchase Requisition** | `pr/create.blade.php:94, 99`<br>`pr/edit.blade.php:65, 70` | `request_date`<br>`required_date` | `<input type="date" name="request_date" value="{{ now(company()->timezone)->format('Y-m-d') }}">` |
| **RFQ** | `rfq/create.blade.php:68, 72`<br>`rfq/edit.blade.php:37, 41` | `issue_date`<br>`submission_deadline` | `<input type="date" name="issue_date" value="{{ now(company()->timezone)->format('Y-m-d') }}">` |
| **Vendor Quotation** | `quotations/create.blade.php:75, 79` | `quotation_date`<br>`valid_until` | `<input type="date" name="quotation_date">` |
| **Comparative Statement**| `cs/create.blade.php:53` | `evaluation_date` | `<input type="date" name="evaluation_date">` |
| **GRN** | `grn/create.blade.php:79, 87`<br>`grn/show.blade.php:229` | `receiving_date`<br>`delivery_challan_date`<br>`inspection_date` | `<input type="date" name="receiving_date">`<br>`<input type="date" name="inspection_date">` |
| **Purchase Invoice** | `invoices/create.blade.php:99, 103` | `invoice_date`<br>`due_date` | `<input type="date" name="invoice_date">` |
| **Payment Voucher** | `payments/create.blade.php:55` | `payment_date` | `<input type="date" name="payment_date">` |
| **Contracts** | `contracts/create.blade.php:56, 61, 66`<br>`contracts/show.blade.php:180` | `start_date`, `end_date`<br>`renewal_date`, `new_end_date` | `<input type="date" name="start_date">` |

---

### 4.4 Controller Request Handling: Status = DIRECT ASSIGNMENT (Coupled with `<input type="date">`)
Because forms send ISO `YYYY-MM-DD`, controllers currently store inputs without `createFromFormat`:

| Controller | Method | Field Names | Current Code |
| :--- | :--- | :--- | :--- |
| `PurchaseOrderController.php` | `store()`, `update()` | `po_date`, `expected_delivery_date` | `'po_date' => $request->po_date` |
| `PurchaseRequisitionController.php` | `store()`, `update()` | `request_date`, `required_date` | `'request_date' => $request->request_date` |
| `RfqController.php` | `store()`, `update()` | `issue_date`, `submission_deadline` | `'issue_date' => $request->issue_date` |
| `VendorQuotationController.php` | `store()` | `quotation_date`, `valid_until` | `'quotation_date' => $request->quotation_date` |
| `GoodsReceivedNoteController.php` | `store()`, `qcPass()` | `receiving_date`, `delivery_challan_date`, `inspection_date` | `'receiving_date' => $request->receiving_date` |
| `PurchaseInvoiceController.php` | `store()` | `invoice_date`, `due_date` | `'invoice_date' => $request->invoice_date` |
| `PaymentVoucherController.php` | `store()` | `payment_date` | `'payment_date' => $request->payment_date` |
| `VendorContractController.php` | `store()`, `renew()` | `start_date`, `end_date`, `renewal_date` | `'start_date' => $request->start_date` |
| `DemandRequestToPrService.php` | `convert()` | `request_date`, `required_date` | `'request_date' => $request->request_date` |

---

### 4.5 Report Query Filters & Minor Bug
In `ProcurementReportController.php`:
- Lines 59, 105, 130: `$query->whereBetween('request_date', [$request->start_date, $request->end_date])` relies on raw strings.
- **Bug Identified:** Line 81 in `rfqReport()` executes:
  ```php
  $query->whereBetween('rfq_date', [$request->start_date, $request->end_date]);
  ```
  The table `procurement_rfqs` does not contain an `rfq_date` column; the column is named `issue_date`. Submitting this date filter triggers an SQL error. *(Noted for resolution during the future standardization sprint).*

---

## 5. Architectural Comparison Matrix

| Component | Worksuite Core Standard | Procurement (Current) | Procurement (Target - Future Sprint) |
| :--- | :--- | :--- | :--- |
| **System Time Display** | `timezone(company()->timezone)->translatedFormat(company()->date_format . ' ' . company()->time_format)` | `timezone(company()->timezone)->translatedFormat(company()->date_format . ' ' . company()->time_format)` | Already 100% Compliant |
| **Show / Print Dates** | `translatedFormat(company()->date_format)` | `translatedFormat(company()->date_format)` | Already 100% Compliant |
| **Form Date Inputs** | `<x-forms.datepicker>` (renders `<input type="text">`) | `<input type="date">` (renders browser OS element) | `<x-forms.datepicker>` + `...datepickerConfig` |
| **Form Value Defaults** | `now(company()->timezone)->format(company()->date_format)` | `now(company()->timezone)->format('Y-m-d')` | `now(company()->timezone)->format(company()->date_format)` |
| **Controller Ingestion** | `Carbon::createFromFormat(company()->date_format, $request->date)->format('Y-m-d')` | Direct assignment: `$request->date` | `Carbon::createFromFormat(company()->date_format, $request->date)->format('Y-m-d')` |
| **Report Date Filtering**| `Carbon::createFromFormat(company()->date_format, $request->startDate)->toDateString()` | Raw strings: `[$request->start_date, $request->end_date]` | `Carbon::createFromFormat` + `toDateString()` |

---

## 6. Future Implementation Roadmap (When Ready to Execute)

When management grants the go-ahead to align Procurement form inputs with Worksuite standards, follow these sequential steps:

### Phase 1: Blade Views Migration (Form Inputs)
1. Replace native `<input type="date">` with `<x-forms.datepicker>`:
   ```blade
   <x-forms.datepicker fieldId="po_date" fieldName="po_date"
       :fieldLabel="__('PO Date')" fieldRequired="true"
       :fieldValue="$po->po_date ? $po->po_date->format(company()->date_format) : now(company()->timezone)->format(company()->date_format)" />
   ```
2. In the `@push('scripts')` section of each create/edit blade file, initialize the picker:
   ```javascript
   const dp1 = datepicker('#po_date', {
       position: 'bl',
       ...datepickerConfig
   });
   ```

### Phase 2: Controllers Update (Request Ingestion)
Update controllers to parse the incoming date string according to `company()->date_format` before saving:
```php
'po_date' => Carbon::createFromFormat(company()->date_format, $request->po_date)->format('Y-m-d'),
'expected_delivery_date' => $request->filled('expected_delivery_date') 
    ? Carbon::createFromFormat(company()->date_format, $request->expected_delivery_date)->format('Y-m-d') 
    : null,
```

### Phase 3: Reports & Filter Corrections
1. In `ProcurementReportController.php`, parse input dates via `Carbon::createFromFormat(company()->date_format, ...)->toDateString()`.
2. Fix the column name in `rfqReport()` from `rfq_date` to `issue_date`.

---

## 7. Decision & Status Record

- **Action Taken Today:** Full codebase audit, git history review, and creation of this technical specification.
- **Code Modifications:** None (Zero files touched).
- **Current System Status:** Functional, stable, and ready for ongoing UI styling and operational use.
- **Target Execution Window:** Dedicated refinement sprint after all primary procurement workflows and layout adjustments are finalized.
