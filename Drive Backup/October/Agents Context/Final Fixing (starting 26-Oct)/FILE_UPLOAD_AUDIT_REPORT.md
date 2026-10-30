# Procurement Module — File Upload & Serving Mechanism Audit Report

> **Audit Type:** Read-Only Technical Audit (No code changes, no migrations, no file movements applied)  
> **System:** PMS Badar (Worksuite Core + Custom Procurement & WorkOrder Modules)  
> **Date:** October 30, 2026  
> **Target Record:** DR #99 (`DR-00028`) — Reference Document: `"Add Product Form.png"`  
> **Report Author:** Antigravity Engineering

---

## Executive Summary

When viewing uploaded documents in the Procurement module (e.g. clicking the eye icon on DR-00028 at `/account/procurement/dr/99`), the browser opens:
`http://127.0.0.1:8000/user-uploads/f7176ed9263781139eb47e9a7d72e63e.png`
resulting in a **404 Page Not Found** error.

### Key Audit Findings:
1. **The file is NOT lost or corrupted.** The image was successfully uploaded and physically exists on the disk at:  
   `c:\wamp64\www\pms_badar\public\user-uploads\procurement\dr\f7176ed9263781139eb47e9a7d72e63e.png` (73,822 bytes).
2. **The web server serves it correctly at its true path:**  
   Requesting `http://127.0.0.1:8000/user-uploads/procurement/dr/f7176ed9263781139eb47e9a7d72e63e.png` returns **HTTP 200 OK**.
3. **The Root Cause is a Path Disconnect between Upload, Storage, Model, and Blade Views:**
   - `Files::uploadLocalOrS3($file, 'procurement/dr')` uploads the file to `user-uploads/procurement/dr/{hash}`, but returns **only the filename hash** (`f7176ed9263781139eb47e9a7d72e63e.png`), dropping the directory path.
   - The controller/service saves only that bare hash string into `procurement_document_files.file_path`.
   - The Blade view calls `asset_url_local_s3($doc->file_path)`, which prepends `user-uploads/`, generating `http://127.0.0.1:8000/user-uploads/{hash}`. The subfolder `procurement/dr/` is omitted entirely.
   - The web server finds no file at `public/user-uploads/{hash}`, falls through to Laravel router where no matching route exists, resulting in a **404 error**.
4. **Widespread Systemic Impact across Procurement:**
   This is **NOT isolated to DR #99**. The exact same flaw exists in **Purchase Requisitions (PR)**, **Vendor Quotations**, **Purchase Invoices**, **Payment Vouchers**, **Vendor Contracts**, and **WorkOrder Vendor Views**. In 8 out of 9 Procurement blade screens, document links are completely broken and will return 404.

---

## STEP 1: Core Modules Standard Upload Pattern Reference

Worksuite Core implements a strict, uniform pattern for all file uploads.

### 1.1 Architecture & Disk Configuration
- **Configuration (`config/filesystems.php:54-57`):**
  ```php
  'local' => [
      'driver' => 'local',
      'root' => public_path(Files::UPLOAD_FOLDER), // public/user-uploads
  ],
  ```
- **Helper Constant (`app/Helper/Files.php:16`):**
  `const UPLOAD_FOLDER = 'user-uploads';`
- **Default Filesystem:** `local` (`config/filesystems.php:18`, `.env` defaults).
- **Physical Directory:** `public/user-uploads` is a real physical directory inside `public/`.
- **Serving Mechanism:** Because `public/user-uploads` is within the web document root, the web server (Apache `.htaccess` lines 18–20 or PHP dev server) directly serves any matching static file (`RewriteCond %{REQUEST_FILENAME} !-f`). If a requested file does not exist, requests fall back to `index.php` and Laravel routes.

### 1.2 Core Upload Helper Workflow (`app/Helper/Files.php`)
1. Controller calls: `Files::uploadLocalOrS3($file, '<folder-name>/' . $entityId);`
2. `Files::uploadLocalOrS3` does:
   - Validates file type and size (`validateUploadedFile()`).
   - Calls `fileStore($file, $folder)`: Generates a new name via `generateNewFileName()` (`md5(microtime()) . '.' . $ext`), and records metadata in the `file_storage` database table (`path`, `filename`, `size`, `type`, `storage_location`).
   - Calls `Storage::disk('local')->putFileAs($folder, $file, $newName, ['visibility' => 'public'])`.
   - Returns: **`$newName` ONLY** (the 32-character MD5 hash plus extension, e.g. `f7176ed9263781139eb47e9a7d72e63e.png`). It does **not** return the full folder path.

### 1.3 Core URL Generation & Download Helpers (`app/Helper/start.php`)
- **`asset_url_local_s3($path)` (`app/Helper/start.php:383-413`):**
  Prepends `Files::UPLOAD_FOLDER . '/'` (`user-uploads/`) to whatever relative `$path` is passed, and executes `url($storageUrl)`.
  > **Crucial Rule:** The `$path` passed into `asset_url_local_s3($path)` must include the module subfolder (e.g. `'ticket-files/' . $id . '/' . $hash`), **never** just the bare `$hash`.
- **`download_local_s3($file, $path)` (`app/Helper/start.php:417-450`):**
  Resolves `public_path(Files::UPLOAD_FOLDER . '/' . $path)` and returns `response()->download(...)` with `$file->filename` (the original client name), preventing users from downloading raw MD5 hashes.

### 1.4 Core Modules Upload Pattern Comparison Table

| Module | Upload Controller & Method | Disk | Physical Folder Path | DB Table & Columns | Model Accessor (`file_url`) | View / Download Method |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| **Tickets** | `TicketFileController@store`<br>([TicketFileController.php#L32](file:///c:/wamp64/www/pms_badar/app/Http/Controllers/TicketFileController.php#L32)) | `local` | `public/user-uploads/ticket-files/{ticket_reply_id}/{hash}` | `ticket_files`<br>• `filename` (orig)<br>• `hashname` (md5)<br>• `ticket_reply_id` | `asset_url_local_s3('ticket-files/' . $this->ticket_reply_id . '/' . $this->hashname)`<br>([TicketFile.php#L56](file:///c:/wamp64/www/pms_badar/app/Models/TicketFile.php#L56)) | View: `view('tasks.files.view')`<br>Download: `download_local_s3(...)`<br>([TicketFileController.php#L75](file:///c:/wamp64/www/pms_badar/app/Http/Controllers/TicketFileController.php#L75)) |
| **Projects** | `ProjectFileController@store`<br>([ProjectFileController.php#L47](file:///c:/wamp64/www/pms_badar/app/Http/Controllers/ProjectFileController.php#L47)) | `local` | `public/user-uploads/project-files/{project_id}/{hash}` | `project_files`<br>• `filename`<br>• `hashname`<br>• `project_id` | `asset_url_local_s3('project-files/' . $this->project_id . '/' . $this->hashname)`<br>([ProjectFile.php#L62](file:///c:/wamp64/www/pms_badar/app/Models/ProjectFile.php#L62)) | View: `{{ $file->file_url }}`<br>Download: `download_local_s3(...)` |
| **Tasks** | `TaskFileController@store`<br>([TaskFileController.php#L48](file:///c:/wamp64/www/pms_badar/app/Http/Controllers/TaskFileController.php#L48)) | `local` | `public/user-uploads/task-files/{task_id}/{hash}` | `task_files`<br>• `filename`<br>• `hashname`<br>• `task_id` | `asset_url_local_s3('task-files/' . $this->task_id . '/' . $this->hashname)`<br>([TaskFile.php#L58](file:///c:/wamp64/www/pms_badar/app/Models/TaskFile.php#L58)) | View: `{{ $file->file_url }}`<br>Download: `download_local_s3(...)` |
| **Employee Docs (HR)** | `EmployeeDocController@store`<br>([EmployeeDocController.php#L51](file:///c:/wamp64/www/pms_badar/app/Http/Controllers/EmployeeDocController.php#L51)) | `local` | `public/user-uploads/employee-docs/{user_id}/{hash}` | `employee_docs`<br>• `name`<br>• `filename` (orig)<br>• `hashname` (md5)<br>• `user_id` | `asset_url_local_s3('employee-docs/' . $this->user_id . '/' . $this->hashname)`<br>([EmployeeDocument.php#L64](file:///c:/wamp64/www/pms_badar/app/Models/EmployeeDocument.php#L64)) | View: `{{ $file->doc_url }}`<br>Download: `download_local_s3(...)`<br>([EmployeeDocController.php#L129](file:///c:/wamp64/www/pms_badar/app/Http/Controllers/EmployeeDocController.php#L129)) |
| **Client Docs** | `ClientDocController@store`<br>([ClientDocController.php#L47](file:///c:/wamp64/www/pms_badar/app/Http/Controllers/ClientDocController.php#L47)) | `local` | `public/user-uploads/client-docs/{user_id}/{hash}` | `client_docs`<br>• `name`<br>• `filename` (orig)<br>• `hashname` (md5)<br>• `user_id` | `asset_url_local_s3('client-docs/' . $this->user_id . '/' . $this->hashname)`<br>([ClientDocument.php#L66](file:///c:/wamp64/www/pms_badar/app/Models/ClientDocument.php#L66)) | View: `{{ $file->doc_url }}`<br>Download: `download_local_s3(...)` |
| **Products** | `ProductFileController@store`<br>([ProductFileController.php#L41](file:///c:/wamp64/www/pms_badar/app/Http/Controllers/ProductFileController.php#L41)) | `local` | `public/user-uploads/products/{hash}` | `product_files`<br>• `filename`<br>• `hashname`<br>• `product_id` | `asset_url_local_s3('products/' . $this->hashname)`<br>([ProductFiles.php#L72](file:///c:/wamp64/www/pms_badar/app/Models/ProductFiles.php#L72)) | View: `{{ $file->file_url }}`<br>Download: `download_local_s3(...)`<br>([ProductFileController.php#L107](file:///c:/wamp64/www/pms_badar/app/Http/Controllers/ProductFileController.php#L107)) |
| **Leads** | `LeadFileController@store`<br>([LeadFileController.php#L60](file:///c:/wamp64/www/pms_badar/app/Http/Controllers/LeadFileController.php#L60)) | `local` | `public/user-uploads/lead-files/{lead_id}/{hash}` | `lead_files`<br>• `filename`<br>• `hashname`<br>• `lead_id` | `asset_url_local_s3('lead-files/' . $this->lead_id . '/' . $this->hashname)`<br>([LeadFiles.php#L62](file:///c:/wamp64/www/pms_badar/app/Models/LeadFiles.php#L62)) | View: `{{ $file->file_url }}`<br>Download: `download_local_s3(...)`<br>([LeadFileController.php#L104](file:///c:/wamp64/www/pms_badar/app/Http/Controllers/LeadFileController.php#L104)) |
| **Contracts** | `ContractFileController@store`<br>([ContractFileController.php#L34](file:///c:/wamp64/www/pms_badar/app/Http/Controllers/ContractFileController.php#L34)) | `local` | `public/user-uploads/contract-files/{contract_id}/{hash}` | `contract_files`<br>• `filename`<br>• `hashname`<br>• `contract_id` | `asset_url_local_s3('contract-files/' . $this->contract_id . '/' . $this->hashname)`<br>([ContractFile.php#L67](file:///c:/wamp64/www/pms_badar/app/Models/ContractFile.php#L67)) | View: `{{ $file->file_url }}`<br>Download: `download_local_s3(...)`<br>([ContractFileController.php#L83](file:///c:/wamp64/www/pms_badar/app/Http/Controllers/ContractFileController.php#L83)) |
| **Invoices** | `InvoiceFilesController@store`<br>([InvoiceFilesController.php#L36](file:///c:/wamp64/www/pms_badar/app/Http/Controllers/InvoiceFilesController.php#L36)) | `local` | `public/user-uploads/invoices/{hash}` | `invoice_files`<br>• `filename`<br>• `hashname`<br>• `invoice_id` | `asset_url_local_s3('invoices/' . $this->hashname)`<br>([InvoiceFiles.php#L58](file:///c:/wamp64/www/pms_badar/app/Models/InvoiceFiles.php#L58)) | View: `{{ $file->file_url }}`<br>Download: `download_local_s3(...)` |

---

## STEP 2: Procurement Module Upload Inventory

Procurement utilizes a single polymorphic/universal attachments table: `procurement_document_files` ([Migration: 2026_09_27_000011#L46](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Database/Migrations/2026_09_27_000011_create_procurement_contract_and_attachment_tables.php#L46)).

Table Columns: `id`, `company_id`, `document_type`, `document_id`, `filename`, `file_path`, `file_size`, `uploaded_by`, `timestamps`.

### Complete Inventory of All Procurement Upload Points

| # | Procurement Entity | Controller / Service Upload Line | Upload Dir Argument | Physical Disk Path | DB `file_path` Saved Value | Blade Input Field & Handler | Blade View Render Link | Current View Status |
| :-: | :--- | :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| **1** | **Demand Request (DR)** | `DemandRequestService::create` & `update`<br>([DemandRequestService.php#L61](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Services/DemandRequestService.php#L61), [#L142](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Services/DemandRequestService.php#L142)) | `'procurement/dr'` | `public/user-uploads/procurement/dr/{hash}` | Bare `$newName` hash only (e.g. `f7176...png`) | `<input type="file" name="attachment">`<br>([create#L99](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Resources/views/dr/create.blade.php#L99), [edit#L107](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Resources/views/dr/edit.blade.php#L107))<br>JS: `$.easyAjax({ file: true })` | `asset_url_local_s3($doc->file_path)`<br>([dr/show.blade.php#L460](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Resources/views/dr/show.blade.php#L460)) | <span style="color:red">**404 NOT FOUND**</span> (Missing `procurement/dr/`) |
| **2** | **Purchase Requisition (PR)** | `PurchaseRequisitionController@store`<br>([PurchaseRequisitionController.php#L306](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Http/Controllers/PurchaseRequisitionController.php#L306)) & `DemandRequestToPrService`<br>([DemandRequestToPrService.php#L198](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Services/DemandRequestToPrService.php#L198)) | `'procurement/pr'` | `public/user-uploads/procurement/pr/{hash}` | Bare `$newName` hash only | `<input type="file" name="attachment">`<br>([create#L263](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Resources/views/pr/create.blade.php#L263), [edit#L269](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Resources/views/pr/edit.blade.php#L269))<br>JS: `FormData` + `$.easyAjax({ file: true })` | `asset_url_local_s3($doc->file_path)`<br>([pr/show.blade.php#L229](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Resources/views/pr/show.blade.php#L229), [pr/edit#L280](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Resources/views/pr/edit.blade.php#L280)) | <span style="color:red">**404 NOT FOUND**</span> (Missing `procurement/pr/`) |
| **3** | **Vendor Quotation** | `VendorQuotationController@store`<br>([VendorQuotationController.php#L206](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Http/Controllers/VendorQuotationController.php#L206)) | `'procurement/quotations/' . $quotation->id` | `public/user-uploads/procurement/quotations/{id}/{hash}` | Bare `$newName` hash only | `<input type="file" name="attachment">`<br>([create#L192](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Resources/views/quotations/create.blade.php#L192))<br>JS: `FormData` + `$.ajax` | `asset_url_local_s3($doc->file_path)`<br>([show.blade.php#L171](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Resources/views/quotations/show.blade.php#L171), [#L177](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Resources/views/quotations/show.blade.php#L177)) | <span style="color:red">**404 NOT FOUND**</span> (Missing `procurement/quotations/{id}/`) |
| **4** | **Purchase Order (PO)** | `PurchaseOrderController@store` & `update`<br>([PurchaseOrderController.php#L302](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Http/Controllers/PurchaseOrderController.php#L302), [#L488](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Http/Controllers/PurchaseOrderController.php#L488)) | `'procurement'` | `public/user-uploads/procurement/{hash}` | Bare `$newName` hash only | Controller checks `$request->hasFile('file')`, but **no `<input type="file">` exists** in `po/create.blade.php` or `po/edit.blade.php`! | `asset_url_local_s3('procurement/' . $doc->file_path)`<br>([po/show.blade.php#L339](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Resources/views/po/show.blade.php#L339)) | Hardcoded `'procurement/'` in Blade would match disk, but **UI input is missing** |
| **5** | **Purchase Invoice** | `PurchaseInvoiceController@store`<br>([PurchaseInvoiceController.php#L308](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Http/Controllers/PurchaseInvoiceController.php#L308)) | `'procurement/invoices/' . $invoice->id` | `public/user-uploads/procurement/invoices/{id}/{hash}` | Bare `$newName` hash only | `<input type="file" name="attachment">`<br>([create#L255](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Resources/views/invoices/create.blade.php#L255))<br>JS: `FormData` + `$.easyAjax({ file: true })` | `asset_url_local_s3($doc->file_path)`<br>([invoices/show.blade.php#L345](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Resources/views/invoices/show.blade.php#L345)) | <span style="color:red">**404 NOT FOUND**</span> (Missing `procurement/invoices/{id}/`) |
| **6** | **Payment Voucher** | `PaymentVoucherController@store`<br>([PaymentVoucherController.php#L182](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Http/Controllers/PaymentVoucherController.php#L182)) | `'procurement/payments/' . $payment->id` | `public/user-uploads/procurement/payments/{id}/{hash}` | Bare `$newName` hash only | `<input type="file" name="attachment">`<br>([create#L147](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Resources/views/payments/create.blade.php#L147))<br>JS: `FormData` + `$.easyAjax({ file: true })` | `asset_url_local_s3($doc->file_path)`<br>([payments/show.blade.php#L252](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Resources/views/payments/show.blade.php#L252)) | <span style="color:red">**404 NOT FOUND**</span> (Missing `procurement/payments/{id}/`) |
| **7** | **Vendor Contract** | `VendorContractController@store` & `update`<br>([VendorContractController.php#L138](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Http/Controllers/VendorContractController.php#L138), [#L200](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Http/Controllers/VendorContractController.php#L200)) | `'procurement/contracts/' . $contract->id` | `public/user-uploads/procurement/contracts/{id}/{hash}` | Bare `$newName` hash only | `<input type="file" name="attachment">`<br>([create#L103](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Resources/views/contracts/create.blade.php#L103), [edit#L105](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Resources/views/contracts/edit.blade.php#L105))<br>JS: `$.easyAjax({ file: true })` | `asset_url_local_s3($doc->file_path)`<br>([contracts/show.blade.php#L140](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Resources/views/contracts/show.blade.php#L140)) | <span style="color:red">**404 NOT FOUND**</span> (Missing `procurement/contracts/{id}/`) |
| **8** | **Vendor Master Docs** | `VendorMasterController@store` & `uploadDocument`<br>([VendorMasterController.php#L133](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Http/Controllers/VendorMasterController.php#L133), [#L284](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Http/Controllers/VendorMasterController.php#L284)) | `'procurement'` | `public/user-uploads/procurement/{hash}` | Bare `$newName` hash only | `<input type="file" name="document">`<br>([create#L137](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Resources/views/vendors/create.blade.php#L137), [show#L251](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Resources/views/vendors/show.blade.php#L251)) | In Procurement: `$doc->file_url`<br>([vendors/show#L138](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Resources/views/vendors/show.blade.php#L138))<br>In WorkOrder: `asset_url_local_s3($doc->file_path)`<br>([WorkOrder show#L216](file:///c:/wamp64/www/pms_badar/Modules/WorkOrder/Resources/views/vendors/ajax/show.blade.php#L216)) | Procurement: <span style="color:green">Works</span> (due to accessor `'procurement/' . $this->file_path`)<br>WorkOrder: <span style="color:red">**404 NOT FOUND**</span> |
| **9** | **RFQ** | None | N/A | N/A | N/A | No file upload field in RFQ views | N/A | N/A |
| **10** | **Comparative Statement (CS)** | None | N/A | N/A | N/A | No file upload field in CS views | N/A | N/A |
| **11** | **Goods Received Note (GRN)** | None | N/A | N/A | N/A | No file upload field in GRN views | N/A | N/A |
| **12** | **Approval Attachments** | None | N/A | N/A | N/A | Approval modals only contain text remarks | N/A | N/A |

---

## STEP 3: DR #99 Root Cause Detailed Trace

### 3.1 Physical Verification of Uploaded File
- **Physical File Status:** The file **exists** on the host.
- **Physical Path:**  
  `C:\wamp64\www\pms_badar\public\user-uploads\procurement\dr\f7176ed9263781139eb47e9a7d72e63e.png`
- **File Properties:** Size: `73,822 bytes`, Date: `10/30/2026 10:05 AM`.
- **Direct HTTP Test:**  
  `HEAD http://127.0.0.1:8000/user-uploads/procurement/dr/f7176ed9263781139eb47e9a7d72e63e.png`  
  **Status Code:** **`200 OK`**.

### 3.2 Database Record Inspection
- **Table: `procurement_document_files` (Row ID: 9):**
  ```sql
  SELECT id, company_id, document_type, document_id, filename, file_path, file_size 
  FROM procurement_document_files WHERE document_id = 99;
  ```
  | id | company_id | document_type | document_id | filename | file_path | file_size |
  | :--- | :--- | :--- | :--- | :--- | :--- | :--- |
  | 9 | 1 | dr | 99 | Add Product Form.png | **`f7176ed9263781139eb47e9a7d72e63e.png`** | 73822 |

- **Table: `file_storage` (Row ID: 576):**
  ```sql
  SELECT id, company_id, path, filename, type, size, storage_location 
  FROM file_storage WHERE filename LIKE 'f7176ed9%';
  ```
  | id | company_id | path | filename | type | size | storage_location |
  | :--- | :--- | :--- | :--- | :--- | :--- | :--- |
  | 576 | 1 | **`procurement/dr`** | **`f7176ed9263781139eb47e9a7d72e63e.png`** | image/png | 73822 | local |

  > [!NOTE]
  > Notice that `file_storage` recorded the complete directory path (`procurement/dr`), proving that the helper knew where it was placing the file. However, `DemandRequestService` only recorded the returned basename into `procurement_document_files.file_path`.

### 3.3 Root Cause Step-by-Step Breakdown (With File & Line References)

```mermaid
sequenceDiagram
    autonumber
    actor User as User Browser
    participant Controller as DemandRequestController
    participant Service as DemandRequestService
    participant Helper as Files::uploadLocalOrS3
    participant DB as MySQL DB
    participant Blade as dr/show.blade.php
    participant Server as Web Server / Laravel

    User->>Controller: Uploads "Add Product Form.png" on DR #99
    Controller->>Service: create($data, $file) (DemandRequestController.php:143)
    Service->>Helper: Files::uploadLocalOrS3($file, 'procurement/dr') (DemandRequestService.php:61)
    Helper->>Helper: Writes to public/user-uploads/procurement/dr/f7176...png
    Helper-->>Service: Returns ONLY hash: "f7176...png" (Files.php:124)
    Service->>DB: INSERT procurement_document_files (file_path = "f7176...png") (DemandRequestService.php:62)
    Note over Service,DB: Subfolder 'procurement/dr/' is lost from file_path!
    User->>Controller: Visits /account/procurement/dr/99
    Controller->>Blade: Renders dr/show.blade.php
    Blade->>Blade: Evaluates asset_url_local_s3($doc->file_path) (dr/show.blade.php:460)
    Note over Blade: asset_url_local_s3 only prepends 'user-uploads/'<br>Result: /user-uploads/f7176...png
    User->>Server: Clicks Eye Icon -> GET /user-uploads/f7176...png
    Server->>Server: Checks public/user-uploads/f7176...png -> File not found!
    Server-->>User: 404 Page Not Found (Laravel Router fallback)
```

1. **Upload Execution (`DemandRequestService.php:61`):**
   ```php
   $path = Files::uploadLocalOrS3($attachment, 'procurement/dr');
   ```
2. **Helper Return Value (`app/Helper/Files.php:124`):**
   `Files::uploadLocalOrS3` executes:
   ```php
   Storage::disk(config('filesystems.default'))->putFileAs($dir, $uploadedFile, $newName, ...);
   return $newName; // Returns "f7176ed9263781139eb47e9a7d72e63e.png"
   ```
3. **Database Insertion (`DemandRequestService.php:67`):**
   ```php
   ProcurementDocumentFile::create([
       ...,
       'file_path' => $path, // Stored: "f7176ed9263781139eb47e9a7d72e63e.png"
   ]);
   ```
4. **URL Generation in Blade (`Modules/Procurement/Resources/views/dr/show.blade.php:460`):**
   ```blade
   <a href="{{ asset_url_local_s3($doc->file_path) }}" target="_blank" class="btn btn-sm btn-outline-primary py-1 px-2 rounded" title="View Document">
       <i class="bi bi-eye"></i>
   </a>
   ```
5. **Helper Resolution (`app/Helper/start.php:405`):**
   `asset_url_local_s3('f7176ed9263781139eb47e9a7d72e63e.png')` executes:
   ```php
   $path = Files::UPLOAD_FOLDER . '/' . $path; // "user-uploads/f7176ed9263781139eb47e9a7d72e63e.png"
   return url($storageUrl); // "http://127.0.0.1:8000/user-uploads/f7176ed9263781139eb47e9a7d72e63e.png"
   ```
6. **Web Server Mismatch:**
   - The file requested: `public/user-uploads/f7176ed9263781139eb47e9a7d72e63e.png` (does not exist).
   - The actual file location: `public/user-uploads/procurement/dr/f7176ed9263781139eb47e9a7d72e63e.png`.
   - Result: 404 Page not found.

### 3.4 Flaw in the Existing Accessor (`ProcurementDocumentFile.php:47-50`)
Even if `dr/show.blade.php` had used the model accessor `{{ $doc->file_url }}`:
```php
public function getFileUrlAttribute(): string
{
    return asset_url_local_s3('procurement/' . $this->file_path);
}
```
This would produce: `http://127.0.0.1:8000/user-uploads/procurement/f7176ed9263781139eb47e9a7d72e63e.png`.  
It would **still result in a 404** because it is missing the `dr/` subfolder!

---

## STEP 4: Comparison & Gap Analysis

### 4.1 Procurement vs Core Worksuite Pattern Gap Table

| Aspect | Core Modules (Tickets, Projects, Tasks) | Procurement Module (Current Implementation) | Why It Breaks in Procurement |
| :--- | :--- | :--- | :--- |
| **Model Structure** | Dedicated model per module (`TicketFile`, `ProjectFile`, etc.) with `const FILE_PATH = '<module-folder>';` | Single universal model (`ProcurementDocumentFile`) handling 8 document types. | `FILE_PATH` is not static; it varies depending on `document_type` and `document_id`. |
| **Database Schema** | Separates original name (`filename`) and hash name (`hashname`). | Uses `filename` and `file_path`. | Column name `file_path` creates false assumption that directory path is stored, but only `$newName` hash is saved. |
| **Folder Organization** | Uniform module-level top folders with ID subfolders: `ticket-files/{id}/`, `project-files/{id}/`. | Inconsistent: some use `procurement/{type}/` (DR, PR), some `procurement/{type}/{id}/` (Quotations, Invoices, Payments, Contracts), some flat `procurement/` (PO, Vendor). | No standardized subfolder convention across controllers. |
| **URL Accessor** | Model has accessor `getFileUrlAttribute()` that appends `FILE_PATH . '/' . $id . '/' . $hashname`. | Accessor in `ProcurementDocumentFile.php:49` hardcodes `'procurement/' . $this->file_path`. | Accessor ignores `document_type` subfolders (`dr`, `pr`, etc.). |
| **Blade Usage** | Always calls `{{ $file->file_url }}`. | 8 out of 9 Blade views bypass accessor and call `asset_url_local_s3($doc->file_path)` directly. | Bypassing the accessor strips even the `'procurement/'` prefix, pointing directly to root `user-uploads/{hash}`. |
| **File Download** | Controller method executes `download_local_s3($file, $path)`, serving original filename and proper headers. | No download routes or controller methods. Blade uses HTML5 `<a href="..." download>`. | Download attribute relies on direct URL (which 404s); even if working, downloads raw MD5 hash names. |

### 4.2 Database Audit of Existing Records

Running `SELECT * FROM procurement_document_files;` reveals only **5 records in total**:

```
+----+------------+---------------+-------------+----------------------------+-------------------------------------+-----------+-------------+
| id | company_id | document_type | document_id | filename                   | file_path                           | file_size | uploaded_by |
+----+------------+---------------+-------------+----------------------------+-------------------------------------+-----------+-------------+
|  2 |          1 | vendor        |          23 | tax_compliance.pdf         | procurement/test_tax_compliance.pdf |      1024 |           1 |
|  4 |          1 | quotation     |           1 |                            | procurement/quotations/1/quote.pdf  |   1048576 |           1 |
|  5 |          1 | quotation     |           3 | vendor1_official_quote.pdf | procurement/quotations/3/quote.pdf  |   1048576 |           1 |
|  6 |          1 | quotation     |           9 | vendor1_official_quote.pdf | procurement/quotations/9/quote.pdf  |   1048576 |           1 |
|  9 |          1 | dr            |          99 | Add Product Form.png       | f7176ed9263781139eb47e9a7d72e63e.png|     73822 |         166 |
+----+------------+---------------+-------------+----------------------------+-------------------------------------+-----------+-------------+
```

- **Rows 2, 4, 5, 6:** Seed/test dummy data inserted during earlier development phases. None of these 4 files physically exist in `public/user-uploads/` (verified via `Test-Path`).
- **Row 9:** The **only real uploaded file** in the entire database. It corresponds to DR #99.
- **Physical disk audit of `public/user-uploads/procurement/`:**  
  Only 1 file exists: `dr/f7176ed9263781139eb47e9a7d72e63e.png`.

> [!IMPORTANT]
> Because only **one real file** has been uploaded in Procurement to date, there is **zero risk of legacy data corruption**, and migration complexity is negligible.

---

## STEP 5: Recommended Fix Plan (Proposal Only — No Code Changed)

To bring the Procurement module into full alignment with the Worksuite Core standard and permanently solve all 404s, we propose a 3-step solution:

### Phase 1: Smart Model Accessor & Backward Compatibility (Single Point of Truth)
Instead of modifying dozens of controllers and risking legacy breakage, make `ProcurementDocumentFile` smart. The model already knows `document_type`, `document_id`, and `file_path`.

Update `Modules/Procurement/Entities/ProcurementDocumentFile.php`:
1. Add a dynamic relative path resolver attribute:
   ```php
   public function getRelativePathAttribute(): string
   {
       // If file_path already contains a directory slash (e.g. legacy seed data), use as is
       if (str_contains($this->file_path, '/')) {
           return ltrim($this->file_path, '/');
       }

       // Resolve subfolder based on document_type
       $folder = match ($this->document_type) {
           'dr'        => 'procurement/dr',
           'pr'        => 'procurement/pr',
           'quotation' => 'procurement/quotations/' . $this->document_id,
           'po'        => 'procurement', // or 'procurement/po' per lead decision
           'invoice'   => 'procurement/invoices/' . $this->document_id,
           'payment'   => 'procurement/payments/' . $this->document_id,
           'contract'  => 'procurement/contracts/' . $this->document_id,
           'vendor'    => 'procurement',
           default     => 'procurement',
       };

       return $folder . '/' . $this->file_path;
   }

   public function getFileUrlAttribute(): string
   {
       return asset_url_local_s3($this->relative_path);
   }
   ```
2. With this accessor:
   - For DR #99: `relative_path` becomes `'procurement/dr/f7176ed9263781139eb47e9a7d72e63e.png'`.
   - `getFileUrlAttribute()` generates `http://127.0.0.1:8000/user-uploads/procurement/dr/f7176ed9263781139eb47e9a7d72e63e.png`.
   - 404 is resolved immediately with 200 OK.

### Phase 2: Standardize Blade Views
Replace all inline calls to `asset_url_local_s3($doc->file_path)` across Procurement Blade views with `$doc->file_url`:
- `dr/show.blade.php:460`: `<a href="{{ $doc->file_url }}" target="_blank">`
- `pr/show.blade.php:229, 239`: `<a href="{{ $doc->file_url }}" target="_blank">`
- `pr/edit.blade.php:280`: `<a href="{{ $doc->file_url }}" target="_blank">`
- `quotations/show.blade.php:171, 177`: `<a href="{{ $doc->file_url }}" target="_blank">`
- `invoices/show.blade.php:345`: `<a href="{{ $doc->file_url }}" target="_blank">`
- `payments/show.blade.php:252`: `<a href="{{ $doc->file_url }}" target="_blank">`
- `contracts/show.blade.php:140`: `<a href="{{ $doc->file_url }}" target="_blank">`
- `po/show.blade.php:339`: `<a href="{{ $doc->file_url }}" target="_blank">`
- `Modules/WorkOrder/Resources/views/vendors/ajax/show.blade.php:216`: `<a href="{{ $doc->file_url }}" target="_blank">`

### Phase 3: Add Secure Download Controller (Core Standard Parity)
Add a universal download route:
- Route: `GET /account/procurement/documents/{id}/download` -> `ProcurementDocumentFileController@download`
- Implementation:
  ```php
  public function download($id)
  {
      $doc = ProcurementDocumentFile::where('company_id', company()->id)->findOrFail($id);
      return download_local_s3($doc, $doc->relative_path);
  }
  ```
- This ensures users downloading attachments get the true file name (e.g. `Add Product Form.png`) instead of `f7176ed9263781139eb47e9a7d72e63e.png`.

### Phase 4: Missing UI Fields
- In `Modules/Procurement/Resources/views/po/create.blade.php` and `edit.blade.php`: Add `<input type="file" name="file">` so users can actually upload PO attachments via the UI, since the backend controller already supports it.

---

## STEP 6: Open Questions for the Lead

Before implementing any fix, please confirm the following design decisions:

1. **Folder Hierarchy Standardization:**  
   Currently, DR and PR use flat subfolders (`procurement/dr`, `procurement/pr`), whereas Quotations, Invoices, Payments, and Contracts use entity ID subfolders (`procurement/invoices/{id}`). PO and Vendor use root `procurement`.  
   *Question:* Should we standardize ALL procurement uploads to use entity subfolders (e.g. `procurement/dr/{dr_id}/`, `procurement/pr/{pr_id}/`, `procurement/po/{po_id}/`) to match Tickets and Projects, or keep the existing folder scheme?
2. **Column Storage Standard (`file_path`):**  
   *Question:* Should `procurement_document_files.file_path` in future uploads store the **full relative path** (e.g. `'procurement/dr/f7176...png'`) or continue storing **just the hashname** (e.g. `'f7176...png'`) with the Model accessor dynamically computing the path? *(Recommended: Let the Model accessor handle it dynamically, which maintains backward compatibility with row 9 and seed data).*
3. **Download Controller vs Static Asset Link:**  
   *Question:* Should we introduce a dedicated download route/controller using `download_local_s3` so downloaded files preserve their original uploaded file name (e.g. `Add Product Form.png`)?
4. **PO Attachment Field:**  
   *Question:* `PurchaseOrderController` already contains upload logic for `$request->hasFile('file')`, but `po/create.blade.php` and `po/edit.blade.php` do not have an `<input type="file">` field. Should we add the upload input to the PO form as part of this fix?

