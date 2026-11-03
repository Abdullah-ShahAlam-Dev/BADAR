# Procurement File Upload Standards & Screen Mapping

> **System:** PMS Badar (Worksuite Core 5.3.11 Architecture)  
> **Module:** Procurement & WorkOrder  
> **Topic:** File Upload Component Architecture (Single File `<x-forms.file>` Dropify vs Multi-File `<x-forms.file-multiple>` Dropzone)  
> **Documentation Directory:** `C:\Users\New User\Desktop\BADAR\Drive Backup\October\Agents Context\Documentation\`  
> **Date:** November 2, 2026  

---

## 1. Architectural Philosophy

Worksuite Core establishes two distinct UX and technical patterns for file uploads:

### Pattern A: Single File Upload (`Dropify.js` / `<x-forms.file>`)
* **When to Use:** When a transaction has exactly **one primary legal, financial, or verification document** (e.g., an official Tax Invoice, Bank Cheque scan, Signed Contract Agreement, or Vendor NTN certificate).
* **Component:** `<x-forms.file fieldId="..." fieldName="..." :fieldLabel="..." :fieldValue="..." allowedFileExtensions="..." />`
* **Underlying Engine:** Dropify (`resources/js/custom.js` & `resources/scss/custom.scss`).
* **UX Characteristics:** Compact drop area, live thumbnail preview, file format validation, file size limit indicators, one-click file removal/replacement (`{name}_delete = "yes"`), and pre-populated existing file preview in edit mode (`:fieldValue="$model->file_url"`).
* **Submission Mechanism:** 1-step direct form submission via AJAX (`file: true` with FormData). No separate background uploader or auxiliary controllers required.

### Pattern B: Multi-File Upload (`Dropzone.js` / `<x-forms.file-multiple>`)
* **When to Use:** When a transaction acts as a **container or work request** where the user needs to attach multiple documents, technical specifications, drawings, photos, or quotations (e.g., Demand Request [DR], Purchase Requisition [PR], Tickets, Tasks, Projects).
* **Component:** `<x-forms.file-multiple fieldId="..." fieldName="file" :fieldLabel="..." />`
* **Underlying Engine:** Dropzone.js.
* **UX Characteristics:** Large drag-and-drop dropzone box, multi-file queue previews with progress bars and individual file remove links.
* **Submission Mechanism:** 2-step asynchronous flow:
  1. Primary form submit saves the main entity and returns the created/updated model ID.
  2. Dropzone queue processes via AJAX to attach all queued files to `procurement_document_files`.

---

## 2. Procurement Module Screen Mapping

| # | Screen / Transaction | Blade Template | Component | Type | Business Justification |
|---|---|---|---|---|---|
| 1 | **Demand Request (DR)** | `Modules/Procurement/Resources/views/dr/create.blade.php`<br>`Modules/Procurement/Resources/views/dr/edit.blade.php` | `<x-forms.file-multiple>` (**Dropzone**) | **Multi-File** | User requests multiple products; each item may require technical spec sheets, BOQ docs, blueprints, or sample images. |
| 2 | **Purchase Requisition (PR)** | `Modules/Procurement/Resources/views/pr/create.blade.php`<br>`Modules/Procurement/Resources/views/pr/edit.blade.php` | `<x-forms.file-multiple>` (**Dropzone**) | **Multi-File** | Allows attaching multiple vendor quote sheets, comparative estimates, or department justifications. |
| 3 | **Vendor Quotations** | `Modules/Procurement/Resources/views/quotations/create.blade.php` | `<x-forms.file>` (**Dropify**) | **Single File** | Exactly 1 official signed/stamped PDF quotation received from the selected vendor. |
| 4 | **Purchase Order (PO)** | `Modules/Procurement/Resources/views/po/create.blade.php`<br>`Modules/Procurement/Resources/views/po/edit.blade.php` | `<x-forms.file>` (**Dropify**) | **Single File** | Exactly 1 authorized, signed & stamped PO copy scan or standard PO terms document. |
| 5 | **Purchase Invoices** | `Modules/Procurement/Resources/views/invoices/create.blade.php` | `<x-forms.file>` (**Dropify**) | **Single File** | Exactly 1 original vendor Tax Invoice / Bill scan copy for accounting audit trail. |
| 6 | **Payment Voucher** | `Modules/Procurement/Resources/views/payments/create.blade.php` | `<x-forms.file>` (**Dropify**) | **Single File** | Exactly 1 payment proof: Cheque photo, bank transfer advice slip, or deposit receipt. |
| 7 | **Vendor Contracts** | `Modules/Procurement/Resources/views/contracts/create.blade.php`<br>`Modules/Procurement/Resources/views/contracts/edit.blade.php` | `<x-forms.file>` (**Dropify**) | **Single File** | Exactly 1 legally binding contract agreement document, SLA, or NDA. |
| 8 | **Vendor Master** | `Modules/Procurement/Resources/views/vendors/create.blade.php`<br>`Modules/Procurement/Resources/views/vendors/show.blade.php` | `<x-forms.file>` (**Dropify**) | **Single File** | Exactly 1 Tax Registration (NTN/STRN), SECP Certificate, or Company Profile. (Aligned with `WorkOrder::vendors`). |

---

## 3. Storage & Serving Standards

* **Base Public Directory:** `public/user-uploads/`
* **Procurement Subfolder Structure:**
  - DR: `public/user-uploads/procurement/dr/`
  - PR: `public/user-uploads/procurement/pr/`
  - Quotations: `public/user-uploads/procurement/quotations/{id}/`
  - Purchase Orders: `public/user-uploads/procurement/`
  - Invoices: `public/user-uploads/procurement/invoices/{id}/`
  - Payments: `public/user-uploads/procurement/payments/{id}/`
  - Contracts: `public/user-uploads/procurement/contracts/{id}/`
  - Vendors: `public/user-uploads/procurement/`
* **Model Accessor:** Always use `$doc->file_url` via `Modules\Procurement\Entities\ProcurementDocumentFile::getFileUrlAttribute()`.
* **Blade Helper:** Never use `asset_url_local_s3($doc->file_path)` directly when `$doc->file_path` contains only the hashname. Always use `{{ $doc->file_url }}`.

---

## 4. App Settings Integration (Dynamic Restrictions)

All file upload components in Worksuite Core are linked directly to **App Settings &rarr; File Upload Settings** (`/account/settings/file-upload-setting`):

1. **Global Settings Source (`global_settings` table):**
   - `allowed_file_types`: Comma-separated MIME types and extensions (e.g., `image/*, application/pdf, .docx, .xlsx`).
   - `allowed_file_size`: Maximum allowed size in Megabytes (MB).
   - `allow_max_no_of_files`: Maximum number of files allowed simultaneously in Dropzone.

2. **Frontend Layer (Dropzone - Multi-File):**
   - Initialized with `acceptedFiles: DROPZONE_FILE_ALLOW`, `maxFilesize: DROPZONE_MAX_FILESIZE`, and `maxFiles: DROPZONE_MAX_FILES`.
   - If an admin removes an extension (e.g., `.png` or `.pdf`) from App Settings, Dropzone immediately rejects the file upon selection with error: *"You can't upload files of this type."*

3. **Frontend Layer (Dropify - Single File):**
   - Standardized using Worksuite Core's universal business document standard:
     `allowedFileExtensions="txt pdf doc xls xlsx docx rtf png jpg jpeg svg"`.
   - Exactly identical to Core Payments (`payments/ajax/create.blade.php`), Orders (`orders/offline/index.blade.php`), Expenses (`expenses/ajax/create.blade.php`), and Employee Documents (`employees/ajax/documents.blade.php`).
   - Dropify automatically restricts file selection to business documents and images on the client side.

4. **Backend Security Layer (Worksuite Core Standard):**
   - Standardized on Worksuite Core's central helper `Files::uploadLocalOrS3()`, exactly like `TicketFileController`, `TaskFileController`, `ProductController`, and `ExpenseController`.
   - Controllers (`Quotation`, `Payment`, `Invoice`, `VendorMaster`, `Contract`) use clean `'nullable|file'` validation rules without artificial `max:10240` or rigid `mimes:` limits.
   - Security blacklist validation (`Files::validateUploadedFile()`) strictly blocks malicious executable scripts (`.php`, `.sh`, `.htaccess`, `.xml`) with `ApiException` at the server level. Zero duplicate custom validation loops in controllers.

---

## 5. Document Display & Action Standards Across All Show Pages

To maintain 100% uniformity across all Procurement entity details/show pages, attachments are displayed with **both** `[ 👁 View ]` and `[ ⬇ Download ]` action buttons side-by-side using native Worksuite & Bootstrap 4 utility classes (zero custom CSS):

```html
<div class="d-flex align-items-center flex-shrink-0">
    <!-- 1. View Document (Opens in new browser tab) -->
    <a href="{{ $doc->file_url }}" target="_blank" class="btn btn-sm btn-outline-primary py-1 px-2 rounded mr-1" title="View Document">
        <i class="bi bi-eye"></i>
    </a>
    <!-- 2. Download Document (Forces direct browser download) -->
    <a href="{{ $doc->file_url }}" download class="btn btn-sm btn-outline-secondary py-1 px-2 rounded" title="Download">
        <i class="bi bi-download"></i>
    </a>
</div>
```

### Audit & Original State vs Standardized State:
| Page | Blade Template | Original State Before Standardization | Current Standardized State |
|---|---|---|---|
| **Demand Request (DR)** | `dr/show.blade.php` | Only had `[ 👁 View ]` icon | **BOTH** `[ 👁 View ]` + `[ ⬇ Download ]` |
| **Purchase Order (PO)** | `po/show.blade.php` | **Neither!** (Only text filename, no action buttons at all) | **BOTH** `[ 👁 View ]` + `[ ⬇ Download ]` |
| **Purchase Requisition (PR)** | `pr/show.blade.php` | Only had `[ ⬇ Download ]` icon | **BOTH** `[ 👁 View ]` + `[ ⬇ Download ]` |
| **Vendor Quotations** | `quotations/show.blade.php` | Only had `[ ⬇ Download ]` icon | **BOTH** `[ 👁 View ]` + `[ ⬇ Download ]` |
| **Purchase Invoices** | `invoices/show.blade.php` | Only had `[ ⬇ Download ]` icon | **BOTH** `[ 👁 View ]` + `[ ⬇ Download ]` |
| **Payment Vouchers** | `payments/show.blade.php` | Only had `[ ⬇ Download ]` icon | **BOTH** `[ 👁 View ]` + `[ ⬇ Download ]` |
| **Vendor Contracts** | `contracts/show.blade.php` | Only had `[ ⬇ Download ]` icon | **BOTH** `[ 👁 View ]` + `[ ⬇ Download ]` |
| **Vendor Master** | `vendors/show.blade.php` | Only had `[ ⬇ Download ]` + `[ 🗑 Delete ]` | **BOTH** `[ 👁 View ]` + `[ ⬇ Download ]` + `[ 🗑 Delete ]` |


---

## 6. Automated Test Suite Verification

A comprehensive automated test suite (`scratch/test_procurement_uploads.php`) was executed covering end-to-end file upload life-cycles, disk paths, DB relations, App Settings validation, and Blade template audits:

* **Total Test Assertions:** 62
* **Passed:** 62
* **Failed:** 0

### Verification Coverage:
1. **App Settings Restrictions:** Verified dynamic fetch of `allowed_file_types` (e.g. PDF, Word, Excel, Images, STL), `allowed_file_size` (1000 MB), and `allow_max_no_of_files` (10).
2. **DR Multi-Upload Lifecycle:** Valid PDF upload &rarr; DB record created &rarr; disk file verified (`public/user-uploads/procurement/dr/...`) &rarr; `$doc->file_url` verified &rarr; live delete verified &rarr; malicious `.php` upload blocked via `Files::uploadLocalOrS3`.
3. **PR Multi-Upload Lifecycle:** Valid PDF upload &rarr; DB record &rarr; disk file (`public/user-uploads/procurement/pr/...`) &rarr; URL verified &rarr; live delete verified &rarr; malicious `.sh` upload blocked via `Files::uploadLocalOrS3`.
4. **PO Single-File Lifecycle:** Upload to `public/user-uploads/procurement/` verified; URL accessor verified; disk cleanup verified.
5. **Invoices Single-File Lifecycle:** Upload to `public/user-uploads/procurement/invoices/{id}/` verified; URL accessor verified.
6. **Quotations Single-File Lifecycle:** Upload to `public/user-uploads/procurement/quotations/{id}/` verified; URL accessor verified.
7. **Payments Single-File Lifecycle:** Upload to `public/user-uploads/procurement/payments/{id}/` verified; URL accessor verified.
8. **Contracts Single-File Lifecycle:** Upload to `public/user-uploads/procurement/contracts/{id}/` verified; URL accessor verified.
9. **Vendor Documents Lifecycle:** Upload & delete via `VendorController` verified.
10. **Blade Template Audit:** All 9 show blade templates scanned and confirmed containing both `[ 👁 View ]` (`bi-eye`) and `[ ⬇ Download ]` (`bi-download`) buttons.
11. **Worksuite Standard Dropify Audit:** All 9 single-file blade templates audited and verified containing standard `allowedFileExtensions="txt pdf doc xls xlsx docx rtf png jpg jpeg svg"`.
