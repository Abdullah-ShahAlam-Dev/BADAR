# Demand Request (DR) Module — Architecture, Pattern Study & Implementation Roadmap

> **Document Location:** `C:\Users\New User\Desktop\Abdullah\New folder\Requirments\DR_ROADMAP.md`  
> **Source of Truth:** Lead's Requirements (`demand_request_requirements.md`)  
> **Functional Visual Reference:** Legacy "Demand Requisition Form" Screenshot  
> **Design System & Architecture:** Worksuite Native ERP Standard (`pms_badar`)  
> **Status:** AUDIT & PLANNING PHASE (Updated with Lead Decisions & Instructions)

---

## 1. Architectural Philosophy & Foundation

The Demand Request (DR) module introduces an internal requisition layer **before** the Purchase Requisition (PR) stage in the PMS Badar procurement and inventory pipeline:

$$\mathbf{DR\ (Demand\ Request)} \longrightarrow \mathbf{PR\ (Purchase\ Requisition)} \longrightarrow \mathbf{RFQ} \longrightarrow \mathbf{CS} \longrightarrow \mathbf{PO} \longrightarrow \mathbf{GRN} \longrightarrow \mathbf{Invoice} \longrightarrow \mathbf{Payment}$$

### End-to-End Demand Request Lifecycle Flow:
1. **Creation (Employee):**
   - Employee opens DR create form. Requester name and department are auto-populated.
   - Employee selects a single warehouse at header level (employees order for their own office/store).
   - The product dropdown on line item rows remains **disabled** until a warehouse is selected.
   - Once a warehouse is chosen, product options load via AJAX. Each option displays its available stock for that warehouse: `Product Name [CODE] (Available: X)` (mirroring the stock-in/stock-out behavioral pattern).
   - Zero-stock products display as `(Available: 0)` and remain visible and selectable (intentional difference from stock-out so Store can raise a PR for unstocked items).
   - When a product is chosen, its available quantity also displays prominently in that row's stock column (badge).
   - If the header warehouse is changed, product options across all rows reload and existing rows refresh their stock quantities.
   - Employee enters remarks (textarea, optional), requested quantity (required), document description (textarea, required), segment (required), optional attachment, and submits. Status becomes `pending_hod_approval`.
2. **Review & Decision (Head of Department):**
   - HOD reviews the DR. HOD can **Approve** (transitions to `pending_store_review`), **Reject** with a mandatory reason (transitions to `rejected`), or **Send Back** with mandatory remarks for corrections (transitions to `sent_back`).
   - The creator can edit and resubmit a sent-back DR, returning it to `pending_hod_approval`.
   - *(Note: Send Back is an extra feature beyond the .md, fully active and mirrored 1:1 from the existing PR/RFQ workflow).*
3. **Fulfillment & Stock Verification (Store Department):**
   - Store Department reviews requested items against physical warehouse stock:
     - **Full Stock Available:** Store issues 100% of items $\longrightarrow$ status becomes `completed`.
     - **Partial Stock Available:** Store issues available stock $\longrightarrow$ status becomes `partially_issued` $\longrightarrow$ Store clicks "Create Purchase Request" for the remaining unfulfilled quantity.
     - **Zero Stock Available:** Store directly clicks "Create Purchase Request" for the entire quantity $\longrightarrow$ status becomes `pending_purchase`.
4. **Downstream Procurement & Final Issuance:**
   - When a PR is created from a DR, the DR transitions to `pending_purchase`.
   - **Crucial Lifecycle Rule:** Store can continue issuing stock on the DR whenever physical items arrive (whether initial review, partial issue, or after GRN in `pending_purchase`).
   - Once all goods physically arrive and Store finishes issuing 100% of requested items, the DR transitions to `completed`.
   - A read-only procurement progress indicator is displayed on the DR page showing the live document trail: $\mathbf{DR} \rightarrow \mathbf{PR} \rightarrow \mathbf{RFQ} \rightarrow \mathbf{PO} \rightarrow \mathbf{GRN}$ (enhancement suggested by user, not in `.md`).

### Strict Engineering Standards
1. **Thin Controllers:** Handlers strictly validate permissions via policies/guards, delegate all business rules to Action/Service classes, and return views or JSON responses.
2. **Dedicated Form Requests:** All input validation (`store`, `update`, `approve`, `reject`, `send_back`, `issue`) resides in dedicated Laravel `FormRequest` classes. Required fields strictly enforced per Section 2 of `.md`.
3. **Dedicated Service Classes:**
   - `DemandRequestService`: Creation, updating, resubmission, and state machine transitions.
   - `DemandRequestFulfillmentService`: Stock verification, multi-stage store issuance across all fulfillment statuses, and inventory deduction via `StockManagerService`.
   - `DemandRequestToPrService`: Automated creation of PRs from unfulfilled DR quantities with bidirectional reference preservation.
4. **Zero Custom CSS / Zero Inline Styles:** All UI elements reuse native Worksuite design tokens, utility classes, and components. Reference pages (`stock-in`, `stock-out`) serve for **functional behavior only**; none of their custom `<style>` blocks or inline styles may be copied (see [`PROCUREMENT_AUDIT.md`](file:///C:/Users/New%20User/Desktop/Abdullah/New%20folder/Requirments/PROCUREMENT_AUDIT.md#L163)).
5. **No Procurement Bug Fixing:** Existing Procurement defects remain segregated in `PROCUREMENT_AUDIT.md`.
6. **Send Back (Fully Active — Mirrored from PR/RFQ):** Send Back is fully active, mirroring the existing PR/RFQ send-back implementation (`PurchaseRequisitionController@sendBack` and `pr/show.blade.php:67-71`). Governed by separate permission `send_back_demand_request`. When sent back from `pending_hod_approval`, status becomes `sent_back` with mandatory remarks. The employee edits and resubmits the document, returning it to `pending_hod_approval`. Creator cannot send back their own DR unless Admin.
7. **Warehouse Scope (Confirmed User Business Decision):** One DR belongs to **ONE** warehouse, selected at header level. Employees order for their own office/store location. `warehouse_id` lives on `demand_requests` only (not on line items). The requirement `.md` does not state this explicitly; it is a confirmed business decision by the user.
8. **Dropdown Quantity & Warehouse Gating (Lead's Instruction, Required):** Product dropdown remains disabled until a header warehouse is selected. Each `<option>` displays available quantity for that warehouse `(Available: X)` mirroring stock-in/stock-out. Once selected, available quantity also displays in the row. Changing header warehouse reloads options and refreshes existing rows.
9. **Zero-Stock Products Policy (Intentional Difference from Stock-Out):** Out-of-stock products remain visible and selectable (`Available: 0`) so Store can identify shortages and raise a PR.
10. **Separate Action Permissions & Strict Worksuite RBAC Mirroring:** Mirror existing PR/PO permission structure (`approve_demand_request`, `reject_demand_request`, `send_back_demand_request`, `issue_demand_request`). Admin has every privilege. Non-admin creators cannot self-approve (`$isCreator = !in_array('admin', user_roles()) && ...`). All 8 active permissions registered in ONE migration; no extra permissions invented.
11. **Centralized HOD Approval Scope:** For now, any user with approval/rejection/send-back permission (or Admin) can view and act on DRs across ALL departments. Centralized in ONE query scope (`DemandRequest::scopeAccessibleForApproval`) and ONE service method (`DemandRequestService::canUserApproveOrReject`) for seamless future department scoping.
12. **Status & Procurement Progress Indicator:** Store can issue stock and create sequential PRs in `pending_store_review`, `partially_issued`, and `pending_purchase`. Once 100% issued, DR transitions to `completed`. Read-only procurement progress indicator (DR $\rightarrow$ PR $\rightarrow$ RFQ $\rightarrow$ PO $\rightarrow$ GRN) on DR page (user enhancement).

---

## 2. Worksuite Pattern Study (Mirroring Strategy)

To ensure native visual and operational consistency with Worksuite, each component of the Demand Request module is directly mirrored from an established pattern in the codebase.

```
+-------------------------------------------------------------------------------------------------------------------------+
|                                             WORKSUITE PATTERN MIRRORING MAP                                             |
+-------------------------------------------------------------------------------------------------------------------------+
| Feature Component      | Mirrored Source Page in Worksuite / PMS Badar     | Technical & Architectural Rationale        |
+------------------------+---------------------------------------------------+--------------------------------------------+
| 1. DR List Page        | Modules/Procurement/Resources/views/pr/index      | Standard card filters, stat counters,      |
|                        |                                                   | responsive table, action dropdown menus.   |
+------------------------+---------------------------------------------------+--------------------------------------------+
| 2. DR Create Form      | Modules/Procurement/Resources/views/pr/create &   | Header details card, dynamic multi-product |
|                        | resources/views/products/ajax/create.blade.php    | line items, native form components.        |
+------------------------+---------------------------------------------------+--------------------------------------------+
| 3. Textarea Fields     | resources/views/products/ajax/create.blade.php    | Form-group with <x-forms.label> and        |
|    (Description &      | Lines 231-237 (description) &                     | <textarea class="form-control"> exactly    |
|    Product Remarks)    | Lines 239-241 (x-forms.textarea remarks)          | matching Products create markup & classes. |
+------------------------+---------------------------------------------------+--------------------------------------------+
| 4. Segment Modal &     | resources/views/products/ajax/create.blade.php    | 1:1 Brand pattern mirror: select dropdown  |
|    Dropdown (+ Add)    | Lines 151-168 & products/brand/create.blade.php   | with append button opening AJAX popup modal|
|    (No Extra Perm)     | & app/Http/Controllers/ProductBrandController     | to add/edit/delete Segment master records. |
|                        |                                                   | Note: Brand has NO separate permission;    |
|                        |                                                   | governed by add/edit_demand_request.       |
+------------------------+---------------------------------------------------+--------------------------------------------+
| 5. Warehouse & Stock   | Modules/Inventory/Http/Controllers/               | Dropdown disabled until warehouse chosen.  |
|    Product Linkage     | InventoryStockOutController@getWarehouseProducts  | AJAX options show (Available: X). Row also |
|    (Dropdown + Row)    | & stock-out/create.blade.php                      | shows stock badge after selection. Changing|
|                        |                                                   | warehouse reloads options & refreshes rows.|
|                        |                                                   | Zero-stock selectable. Zero custom CSS.    |
+------------------------+---------------------------------------------------+--------------------------------------------+
| 6. Detail / Show View  | Modules/Procurement/Resources/views/pr/show &     | Document header banner, status badges,     |
|                        | Modules/Inventory/Resources/views/stock-out/show  | role-based action toolbar, item grid.      |
+------------------------+---------------------------------------------------+--------------------------------------------+
| 7. Separate Action     | Modules/Procurement/Http/Controllers/             | Separate active permissions for approve,   |
|    Permissions         | PurchaseRequisitionController & migration         | reject, send back, and store issuance;     |
|    (Active Send Back)  | 2026_10_12_000001_register_separate_...          | button logic mirrored directly from gates. |
|                        | & pr/show.blade.php:67-71                         | Full active parity with PR/RFQ.            |
+------------------------+---------------------------------------------------+--------------------------------------------+
| 8. Status Badges       | ProcurementPurchaseRequisition::getStatusBadge    | Bootstrap 4/5 badges with Bootstrap Icons  |
|                        |                                                   | (bi-*), consistent colors and typography.  |
+------------------------+---------------------------------------------------+--------------------------------------------+
| 9. Attachments Upload  | App\Helper\Files::uploadLocalOrS3 &               | Central file storage handler; S3 & local   |
|                        | ProcurementDocumentFile entity                    | disk abstraction; multi-tenant security.   |
+------------------------+---------------------------------------------------+--------------------------------------------+
| 10. Stock Issuance     | Modules/Inventory/Services/StockManagerService::  | Enforces non-negative DB check constraint; |
|                        | removeStock                                       | atomic double-entry ledger in transactions.|
+------------------------+---------------------------------------------------+--------------------------------------------+
| 11. DR -> PR Link      | Modules/Procurement/Http/Controllers/             | Pre-fills downstream document from parent; |
|                        | RfqController@create (?pr_id=...)                 | passes parent foreign key and item lines.  |
+------------------------+---------------------------------------------------+--------------------------------------------+
| 12. Document Chain &   | Modules/Procurement/Http/Controllers/             | Interactive SVG lifecycle node flowchart;  |
|     Progress Indicator | DocumentChainController & dashboard/index         | DR placed as Step 1 before PR. Read-only   |
|                        |                                                   | procurement progress indicator on DR show. |
+------------------------+---------------------------------------------------+--------------------------------------------+
| 13. Print PDF View     | Modules/Procurement/Resources/views/layouts/print | Standardized 840px container, dynamic logo |
|     (OPTIONAL)         | & pr/print.blade.php                              | and branding. Marked OPTIONAL (not in .md).|
+------------------------+---------------------------------------------------+--------------------------------------------+
```

---

## 3. Detailed Component Standards & Field Definitions

### 3.1 Field Types & Native Markup Specifications
All fields strictly conform to Section 2 of `demand_request_requirements.md`. All legacy screenshot fields (`Inv-Unit`, `Ref #`, `Code Type`, `Process`, `Factor`, `Actual Unit Qty`, `Packing Unit`, `In-Transit Qty`, `Over All Stock`) and pricing/rates are **excluded**.

1. **Employee Name (Header):** Automatically populated from the logged-in user (`user()->name`), readonly input with `class="form-control height-35 f-14 bg-light font-weight-bold"`.
2. **Department (Header):** Selected from available departments (`teams` table). Pre-selected to user's assigned department (`user()->employeeDetail->department_id`) if available. **(Required in validation: `required|exists:teams,id`)**
3. **Warehouse (Header — Confirmed User Business Decision):**
   - **Business Rule:** One DR belongs to **ONE** warehouse, selected at the header level. Employees order for their own office/store location.
   - **Database Storage:** `warehouse_id` lives strictly on `demand_requests` (header level) only, and is **NOT** duplicated on `demand_request_items`.
   - **Validation:** **(Required in validation: `required|exists:inventory_warehouses,id`)**
   - **Note on Requirements Document:** The requirement `.md` states *"User will select the required warehouse from the available list"* but does not explicitly declare whether it is header-level or line-level. This single-header scope is a **confirmed business decision by the user**.
4. **Segment (Header):** Mirrored 1:1 from the **Brand** field on Products create:
   - Worksuite `<x-forms.input-group>` containing `<select name="segment_id" id="segment_id" class="form-control select-picker" data-live-search="true">`.
   - `<x-slot name="append">`: An `+ Add` button (`#add-segment`) that opens an AJAX modal (`procurement::dr.segment.create`) to add, edit, or delete segments without reloading the page.
   - **Validation:** **(Required in validation: `required|exists:procurement_segments,id`)**
5. **Document Description (Header):** Full-width textarea field mirroring `resources/views/products/ajax/create.blade.php`:
   ```blade
   <div class="col-md-12">
       <div class="form-group my-3">
           <x-forms.label fieldId="description" :fieldLabel="'Document Description'" :fieldRequired="true">
           </x-forms.label>
           <textarea name="description" id="description" rows="4" class="form-control"
               placeholder="Enter the purpose or description of the demand" required></textarea>
       </div>
   </div>
   ```
   - **Validation:** **(Required in validation: `required|string|max:2000`)**
6. **Reference Document (Header):** Optional file attachment upload using Worksuite file styling, processed via `Files::uploadLocalOrS3` and saved to `procurement_document_files`. **(Explicitly Optional in validation: `nullable|file|mimes:pdf,doc,docx,jpg,jpeg,png|max:20480`)**
7. **Line Items Grid:**
   - **Product Dropdown (Warehouse-Gated & Stock-Display Options):** The product `<select>` remains disabled on all rows until a header warehouse is selected (placeholder: *"Select a warehouse first"*). Once a warehouse is chosen, product options load via AJAX with available stock formatted as `Product Name [CODE] (Available: X)` (mirroring the stock-in/stock-out pattern). **(Required in validation: `items.*.product_id => required|exists:products,id`)**
   - **Zero-Stock Selectability:** Products with zero stock display as `(Available: 0)` and remain visible and selectable (intentional difference from stock-out) so Store can raise a PR for them.
   - **Line Item Stock Indicator:** When a product is selected in a row, its available quantity also displays prominently in that row's stock column (badge).
   - **Header Warehouse Change Dynamic Cascade:** Changing the header warehouse automatically reloads dropdown options across all rows and refreshes the displayed stock in existing rows.
   - **Product Remarks:** Textarea field on each line item (mirroring Products create remarks styling):
     ```blade
     <textarea name="items[0][remarks]" class="form-control f-13" rows="2"
         placeholder="Specific remarks for this product"></textarea>
     ```
     - **Validation:** **(Optional in validation: `items.*.remarks => nullable|string|max:1000`)**
   - **Quantity Demanded:** **(Required numeric input: `items.*.quantity => required|numeric|min:0.01`)**.

---

### 3.2 Product ↔ Warehouse Linkage & Dropdown Quantity Specification

#### A. Lead's Required Flow (Dropdown Options + Row Indicator)
Per lead instructions, the product selection and stock display follow a comprehensive two-stage mechanism:
1. **Initial State (Warehouse Gating):** The Product dropdown on all line item rows stays **disabled** until the user selects a warehouse in the header card (displaying a helpful placeholder: *"Select a warehouse first"*).
2. **Warehouse Selected $\rightarrow$ Dropdown Options Stock Display:**
   - As soon as a warehouse is selected, an AJAX call loads all active products for that warehouse.
   - Each option in the product `<select>` displays its current available quantity for that warehouse, mirroring the stock-in/stock-out behavioral pattern:
     ```html
     <option value="12" data-stock="45">Laptop Dell Inspiron [PRD-00012] (Available: 45)</option>
     <option value="15" data-stock="0">Lanyard Blue [PRD-00015] (Available: 0)</option>
     ```
3. **Product Chosen $\rightarrow$ Row Indicator:**
   - Once a product is selected in a row, its available quantity also displays prominently in that row's stock column:
     - Stock $> 0$: `<span class="badge badge-success py-1 px-2">Available: 45</span>`
     - Stock $= 0$: `<span class="badge badge-danger py-1 px-2">Available: 0 (Out of stock)</span>`
4. **Header Warehouse Change $\rightarrow$ Automatic Cascade:**
   - If the user changes the warehouse at the header, the product options for all rows are automatically reloaded with the new warehouse's stock quantities, and all existing rows refresh their row stock indicators to match the new warehouse.

#### B. Zero-Stock Products Policy (Intentional Difference from Stock-Out)
- **Stock-Out Behavior:** On `account/inventory-stock-out/create`, the query filters `WHERE current_stock > 0`, completely hiding out-of-stock products from the dropdown.
- **Demand Request Behavior (Intentional Difference):** In Demand Requests, **zero-stock products MUST remain visible and selectable** (`(Available: 0)`). An employee must be allowed to demand an out-of-stock product so that the Store Department can identify the shortage and initiate a Purchase Request (PR) for it.

#### C. Code Reused from Existing Stock-In / Stock-Out Pages (Behavioral Only)
- Reuses the database query pattern from `InventoryStockOutController@getWarehouseProducts` (adapted with `LEFT JOIN` and `COALESCE(current_stock, 0)`):
  ```php
  DB::table('products')
      ->leftJoin('inventory_product_warehouse', function($join) use ($warehouseId) {
          $join->on('inventory_product_warehouse.product_id', '=', 'products.id')
               ->where('inventory_product_warehouse.warehouse_id', '=', $warehouseId);
      })
      ->where('products.company_id', company()->id)
      ->where('products.status', 'active')
      ->select(
          'products.id',
          'products.name',
          'products.product_code',
          DB::raw('COALESCE(inventory_product_warehouse.current_stock, 0) as current_stock')
      )
      ->orderBy('products.name')
      ->get();
  ```
- Reuses the AJAX client-side event logic from `stock-out/create.blade.php` for dynamic dropdown repopulation and `data-stock` binding.
- **Strict Guard:** No custom CSS or inline styles from `stock-out/create.blade.php` (such as the Select2 overrides on lines 160–205) will be used. Only standard Worksuite Bootstrap-Select classes and markup will be applied.

---

### 3.3 Centralized Scoping Architecture (HOD Approval & Store Fulfillment)

Per user instruction, the authorization and document visibility models for both HOD approval and Store fulfillment are centralized as follows:

1. **HOD Approval Scope (`scopeAccessibleForApproval`):**
   - **Current Operating Scope:** Any user holding the `approve_demand_request` or `reject_demand_request` permission (or `Admin`) can view and act on Demand Requests across **ALL** departments.
   - **Centralized Scope on Model:** `DemandRequest::scopeAccessibleForApproval($query, $user)`
   - **Authorization Method on Service:** `DemandRequestService::canUserApproveOrReject($user, $dr)`
   - **Future Department Restriction Pathway:** If the business later decides that an HOD should only approve requests for their own department, that rule will be activated in that **single scope and method** with two simple additions:
     1. In `scopeAccessibleForApproval`: add `$query->where('department_id', $user->employeeDetail->department_id)` when the user is not an Admin.
     2. In `canUserApproveOrReject`: add `if (!in_array('admin', user_roles($user)) && $user->employeeDetail->department_id !== $dr->department_id) { return false; }`.

2. **Store Fulfillment Scope (`scopeAccessibleForStore`):**
   - **Current Operating Scope:** Any user holding the `issue_demand_request` permission (or `Admin`) can view and fulfill Demand Requests across **ALL** warehouses.
   - **Centralized Scope on Model:** `DemandRequest::scopeAccessibleForStore($query, $user)`
   - **Requirement .md Note & Lead Assumption:** The requirement `.md` states that after HOD approval, *"the request is forwarded to the relevant Store/Warehouse for stock verification and fulfillment"*. In our current architecture, since users are not yet mapped to specific warehouses in a formal storekeeper assignment schema, all Store users can view and fulfill DRs across all warehouses. If the business later decides that a storekeeper should only see DRs for their assigned warehouse, that rule will be activated in that **single scope** (`scopeAccessibleForStore`) without modifying any controller or view. *(Note to Lead: This is an operational assumption to communicate).*

---

### 3.4 Status Lifecycle & Multi-Stage Procurement Flow

1. **Valid Demand Request Statuses (8 Active Statuses):**
   - `draft`: Being prepared by employee (editable & deletable by creator).
   - `pending_hod_approval`: Submitted by employee, awaiting HOD decision.
   - `sent_back`: Sent back to employee by HOD with mandatory remarks for corrections. Creator edits and resubmits, returning it to `pending_hod_approval`.
   - `rejected`: Rejected by HOD (with mandatory rejection reason, terminal).
   - `pending_store_review`: Approved by HOD, under review by Store Department for fulfillment.
   - `partially_issued`: Store has issued some items from available warehouse stock.
   - `pending_purchase`: PR created for unavailable/remaining quantities; awaiting procurement arrival.
   - `completed`: 100% of requested items have been physically issued to the employee (terminal).

2. **Fulfillment & Lifecycle Flow (Resolving the `pending_purchase` Store Issuance Gap):**
   - When Store creates a PR for remaining quantities, the DR transitions to `pending_purchase`.
   - **Crucial Multi-Stage Issuance Rule:** Store Department can issue stock whenever physical items become available—whether during initial review (`pending_store_review`), after partial issue (`partially_issued`), or after goods arrive via GRN while in `pending_purchase`.
   - Both **"Issue Stock"** and **"Create Purchase Request"** remain accessible across all three fulfillment statuses (`pending_store_review`, `partially_issued`, `pending_purchase`):
      - **"Issue Stock":** Enabled whenever eligible status and permission pass, unissued demanded quantity remains (`has_unissued_items`), AND at least one item has $\text{issuable} = \min(\text{need}, \text{stock}) > 0$.
      - **"Create Purchase Request":** Enabled whenever eligible status and both store/PR permissions pass, AND at least one item has $\text{purchasable} = \max(0, \text{need} - \text{stock} - \text{coveredByPR}) > 0$. Multiple sequential PRs are fully supported up to remaining shortage.
   - **Dynamic PR Coverage Calculation (No Static Counter Column):**
     - We do **NOT** store a static counter `quantity_pr_created` on `demand_request_items`.
     - *Rationale:* If a generated PR is subsequently rejected or cancelled downstream in Procurement, a static stored counter would permanently lock those quantities, preventing Store from ever re-ordering them.
     - Instead, `quantity_covered_by_pr` is calculated dynamically via an Eloquent relationship/accessor from `procurement_pr_items.dr_item_id`, counting only PRs whose status is NOT `rejected` and NOT `cancelled`:
       ```php
       // In DemandRequestItem model:
       public function getQuantityCoveredByPrAttribute()
       {
           return (float) $this->prItems()
               ->whereHas('purchaseRequisition', fn($q) => $q->whereNotIn('status', ['rejected', 'cancelled']))
               ->sum('quantity');
       }
       public function getUncoveredQuantityAttribute()
       {
           return max(0, (float)$this->quantity_demanded - (float)$this->quantity_issued - $this->quantity_covered_by_pr);
       }
       ```
   - **Definitive Status Transitions on Stock Issue:**
     - If all items are 100% issued ($\sum \text{quantity\_issued} == \sum \text{quantity\_demanded}$) $\longrightarrow$ Status becomes `completed`.
     - Else if PR quantity is still outstanding or in progress ($\sum \text{quantity\_covered\_by\_pr} > 0$) $\longrightarrow$ Status remains in / transitions to `pending_purchase`.
     - Else (some items issued from available shelf stock, no PR initiated yet) $\longrightarrow$ Status transitions to `partially_issued`.
   - **Definitive Status Transitions on PR Creation:**
     - Status transitions to `pending_purchase` (and stays `pending_purchase` until final store stock issuance completes the DR).

3. **Read-Only Procurement Progress Indicator (User Enhancement):**
   - On the DR detail page (`dr/show.blade.php`), a read-only progress indicator banner will display the linked procurement trail:
     $$\mathbf{DR-XXXX} \longrightarrow \mathbf{PR-XXXX} \longrightarrow \mathbf{RFQ-XXXX} \longrightarrow \mathbf{PO-XXXX} \longrightarrow \mathbf{GRN-XXXX}$$
   - This component directly reuses the Phase 7 Document Chain graph logic (`DocumentChainController`) to render a visual stepper showing live procurement statuses (e.g. *"PR Approved"*, *"PO Issued"*, *"GRN Received"*).
   - **Note on Requirements Document:** This progress indicator is an **enhancement suggested by the user**, not explicitly mandated in the `.md`.

---

### 3.5 Permissions Architecture & Worksuite Pattern Mirroring

To guarantee 1:1 structural consistency with existing Procurement pages (PR, PO, Invoices), DR permissions and button visibility mirror the exact Worksuite standard:

1. **Permission Definitions (Registered in ONE Migration — 8 Permissions Total):**
   - All 8 active DR permissions are registered together in a single migration file (`2026_10_21_000004_register_demand_request_permissions.php`):
     - `view_demand_request` (Type: all / added / owned / both / none) — list and view DRs
     - `add_demand_request` (Type: all / none) — create DR
     - `edit_demand_request` (Type: all / added / none) — edit draft / sent-back DR
     - `delete_demand_request` (Type: all / added / none) — delete draft DR
     - `approve_demand_request` (Type: all / none) — HOD approval action and button visibility
     - `reject_demand_request` (Type: all / none) — HOD rejection action and button visibility
     - `send_back_demand_request` (Type: all / none) — HOD send back action and button visibility (mirrors `sendback_purchase_requisition`)
     - `issue_demand_request` (Type: all / none) — Store stock fulfillment & PR generation
   - **Segment Master Permission Finding (Mirroring Brand 1:1):**
     - Investigation of `resources/views/products/ajax/create.blade.php:151-168` and `app/Http/Controllers/ProductBrandController.php` reveals that Brand has **no dedicated permission wrapper** (there is no `manage_product_brands` permission). Brand modal access is governed implicitly by the parent page permission (`add_product` / `edit_product`).
     - Therefore, mirroring Brand 1:1, we do **NOT** invent a non-standard `manage_procurement_segments` permission. Segment creation via modal is governed implicitly by the user's `add_demand_request` / `edit_demand_request` permission.
   - **Admin Privileges:**
     - Admin has every privilege unconditionally across all DR actions, exactly as on PR, PO, and GRN pages.

2. **Controller Authorization Mirroring (Single Definition per Action):**
   - To ensure that changing permission logic (e.g. if the lead later wishes to combine permissions) only requires updating **ONE place**, permissions are resolved once in controller properties or shared helper:
   ```php
   // In DemandRequestController:
   $this->canApprove  = in_array('admin', user_roles()) || user()->permission('approve_demand_request') == 'all';
   $this->canReject   = in_array('admin', user_roles()) || user()->permission('reject_demand_request') == 'all';
   $this->canSendBack = in_array('admin', user_roles()) || user()->permission('send_back_demand_request') == 'all';
   $this->canIssue    = in_array('admin', user_roles()) || user()->permission('issue_demand_request') == 'all';
   ```

3. **Button Visibility & Creator Rule Mirroring (`dr/show.blade.php`):**
   - Directly mirrors the verified Worksuite standard from [`pr/show.blade.php:44-76`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Resources/views/pr/show.blade.php#L44-L76).
   - **Creator / Admin Rule Alignment:** `$isCreator` is defined as `!in_array('admin', user_roles()) && ($demandRequest->employee_id == user()->id || $demandRequest->added_by == user()->id)`.
     - When the user **IS an Admin**, `!in_array('admin', user_roles())` is `false`, so `$isCreator` is `false`. **An Admin creator is never blocked from approving, rejecting, or sending back their own document.**
     - When the user is a **non-admin employee**, `$isCreator` is `true`, so `!$isCreator` is `false`. **A non-admin creator is strictly blocked from self-approving or sending back.**
   ```blade
   {{-- Requester Resubmit Action for Draft / Sent-Back --}}
   @if(in_array($demandRequest->status, ['draft', 'sent_back']) && (in_array('admin', user_roles()) || $demandRequest->employee_id == user()->id))
       <button type="button" class="btn btn-success btn-sm rounded mr-2 mb-1 shadow-sm" id="submitForApprovalBtn">
           <i class="bi bi-send mr-1"></i>Submit for Approval
       </button>
   @endif

   {{-- HOD Actions --}}
   @if($demandRequest->status == 'pending_hod_approval')
       @php
           $isCreator = !in_array('admin', user_roles()) && ($demandRequest->employee_id == user()->id || $demandRequest->added_by == user()->id);
           $hasAnyAction = ($canApprove || ($canReject ?? false) || ($canSendBack ?? false));
       @endphp

       @if($isCreator && $hasAnyAction)
           <small class="text-muted mr-2 align-self-center f-12 font-italic">
               <i class="bi bi-info-circle mr-1"></i>You created this document. Ask your HOD or another approver to act on it.
           </small>
       @endif

       @if($canApprove && !$isCreator)
           <button type="button" class="btn btn-primary btn-sm rounded mr-2 mb-1 shadow-sm" id="approveBtn">
               <i class="bi bi-check2-circle mr-1"></i>Approve
           </button>
       @endif

       @if(($canSendBack ?? false) && !$isCreator)
           <button type="button" class="btn btn-warning btn-sm rounded mr-2 mb-1 text-white shadow-sm" data-toggle="modal" data-target="#sendBackModal">
               <i class="bi bi-arrow-counterclockwise mr-1"></i>Send Back
           </button>
       @endif

       @if(($canReject ?? false) && !$isCreator)
           <button type="button" class="btn btn-danger btn-sm rounded mr-2 mb-1 shadow-sm" data-toggle="modal" data-target="#rejectModal">
               <i class="bi bi-x-circle mr-1"></i>Reject
           </button>
       @endif
   @endif

   {{-- Store Department Actions (Available in pending_store_review, partially_issued AND pending_purchase) --}}
    @if($canIssue ?? false)
        <button type="button" class="btn btn-primary btn-sm rounded mr-2 mb-1 shadow-sm" data-toggle="modal" data-target="#issueStockModal">
            <i class="bi bi-box-arrow-right mr-1"></i>Issue Stock
        </button>
    @endif
    @if($canCreatePr ?? false)
        <a href="{{ route('procurement.pr.create', ['dr_id' => $demandRequest->id]) }}" class="btn btn-outline-primary btn-sm rounded mr-2 mb-1 shadow-sm">
            <i class="bi bi-cart-plus mr-1"></i>Create Purchase Request
        </a>
    @endif
   ```

4. **Controller Action Guarding (Single Place per Action):**
   ```php
   public function approve(Request $request, $id)
   {
       abort_403(!$this->canApprove);
       $dr = DemandRequest::where('company_id', company()->id)->findOrFail($id);
       abort_403($dr->status !== 'pending_hod_approval');
       if (!in_array('admin', user_roles()) && ($dr->employee_id == user()->id || $dr->added_by == user()->id)) {
           return Reply::error('You cannot approve your own demand request.');
       }
       ...
   }

   public function reject(RejectDemandRequestRequest $request, $id)
   {
       abort_403(!$this->canReject);
       $dr = DemandRequest::where('company_id', company()->id)->findOrFail($id);
       abort_403($dr->status !== 'pending_hod_approval');
       if (!in_array('admin', user_roles()) && ($dr->employee_id == user()->id || $dr->added_by == user()->id)) {
           return Reply::error('You cannot reject your own demand request.');
       }
       ...
   }

   public function sendBack(Request $request, $id)
   {
       abort_403(!$this->canSendBack);
       $request->validate(['reason' => 'required|string|max:1000']);
       $dr = DemandRequest::where('company_id', company()->id)->findOrFail($id);
       abort_403($dr->status !== 'pending_hod_approval');
       if (!in_array('admin', user_roles()) && ($dr->employee_id == user()->id || $dr->added_by == user()->id)) {
           return Reply::error('You cannot send back your own demand request.');
       }

       $dr->status = 'sent_back';
       $dr->rejection_reason = $request->reason;
       $dr->save();

       \Modules\Procurement\Services\ProcurementAuditService::log($dr, 'sent_back', ['status' => 'pending_hod_approval'], ['status' => 'sent_back', 'reason' => $request->reason]);

       \Modules\Procurement\Entities\ProcurementApprovalLog::create([
           'company_id'      => company()->id,
           'document_type'   => 'dr',
           'document_id'     => $dr->id,
           'step_order'      => 1,
           'approver_id'     => user()->id,
           'action'          => 'sent_back',
           'remarks'         => $request->reason,
           'action_taken_at' => now(),
       ]);

       return Reply::success('Demand Request sent back to employee with remarks.');
   }

   public function issueStock(IssueDemandRequestStockRequest $request, $id)
   {
       abort_403(!$this->canIssue);
       ...
   }

   public function submit(Request $request, $id)
   {
       $dr = DemandRequest::where('company_id', company()->id)->findOrFail($id);
       abort_403(!in_array('admin', user_roles()) && $dr->employee_id != user()->id);
       abort_403(!in_array($dr->status, ['draft', 'sent_back']));

       $oldStatus = $dr->status;
       $dr->status = 'pending_hod_approval';
       if ($oldStatus === 'sent_back') {
           $dr->rejection_reason = null; // Clear send-back remarks on resubmit so active document is fresh (history preserved in approval logs)
       }
       $dr->save();

       $action = ($oldStatus === 'sent_back') ? 'resubmitted' : 'submitted';
       \Modules\Procurement\Services\ProcurementAuditService::log($dr, $action, ['status' => $oldStatus], ['status' => 'pending_hod_approval']);

       return Reply::success('Demand Request submitted for HOD approval.');
   }
   ```

---

## 4. Implementation Roadmap (Phases)

### Phase 1: Database Schema, Migrations & Eloquent Models
- **Objective:** Establish normalized, high-integrity database tables for Demand Requests, Segment Master, and bridge downstream Procurement tables.
- **Scope:**
  1. Create `procurement_segments` table:
     - `id`, `company_id` (foreign key to `companies`), `name` (string), `status` (enum: `active`, `inactive`), timestamps.
     - Composite unique index on `(company_id, name)`.
  2. Create `demand_requests` table:
     - `id`, `company_id` (foreign key), `dr_number` (unique scoped to company), `employee_id` (foreign key to `users`), `department_id` (foreign key to `teams`), `warehouse_id` (foreign key to `inventory_warehouses`, header level only), `segment_id` (foreign key to `procurement_segments`, nullable, set null on delete), `description` (text).
     - **Status Column Definition (Mirrored 1:1 from Existing Procurement Tables):**
       - Inspection of `procurement_purchase_requisitions` (`2026_09_27_000005_create_procurement_pr_tables.php:31-33`) and `procurement_purchase_orders` (`2026_09_27_000008_create_procurement_po_tables.php:49-51`) reveals that Worksuite defines status columns using indexed enums:
         ```php
         $table->enum('status', [
             'draft', 'pending_hod_approval', 'sent_back', 'rejected', 'pending_store_review', 'partially_issued', 'pending_purchase', 'completed'
         ])->default('draft')->index();
         ```
       - `demand_requests.status` mirrors this exact type and includes all 8 active statuses.
     - `hod_approved_by` (foreign key to `users`, nullable), `hod_approved_at` (nullable timestamp), `rejection_reason` (text, nullable), soft deletes, timestamps.
  3. Create `demand_request_items` table:
     - `id`, `demand_request_id` (foreign key, cascade delete), `product_id` (foreign key to `products`, nullable, set null on delete), `item_name`, `remarks` (text, nullable), `quantity_demanded` (decimal: 12, 2), `quantity_issued` (decimal: 12, 2, default 0), timestamps.
     - *(Note: Neither `status` nor `quantity_pr_created` is stored as a column on `demand_request_items`; instead, item state (`item_status`: `issued`, `partially_issued`, `pr_created`, `pending`), `quantity_covered_by_pr`, and `uncovered_quantity` are exposed dynamically via Eloquent accessors. Performance note: List pages that display items must load the PR-covered quantity using an eager-loaded subquery or `withSum`, avoiding N+1 queries per item)*.
  4. Create `demand_request_issue_logs` table:
     - Tracks partial/full stock issuances: `id`, `demand_request_id`, `demand_request_item_id`, `warehouse_id`, `quantity_issued`, `issued_by`, `inventory_transaction_id` (nullable foreign key to `inventory_transactions`), timestamps.
  5. Schema Bridge on `procurement_purchase_requisitions`:
     - Add `dr_id` (nullable foreign key to `demand_requests`, set null on delete).
     - Add `dr_number` (nullable string).
     - Add `warehouse_id` (nullable foreign key to `inventory_warehouses`, set null on delete).
     - Add `segment_id` (nullable foreign key to `procurement_segments`, set null on delete).
  6. Schema Bridge on `procurement_pr_items`:
     - Add `dr_item_id` (nullable foreign key to `demand_request_items`, set null on delete).
     - Add `remarks` (nullable text) if not already existing, to preserve line item remarks copied from originating DR.
  7. Register `dr` sequence counter in `document_sequences` table.
  8. Create Eloquent Models:
     - `ProcurementSegment` (with `HasCompany` trait, relationships to DRs and PRs).
     - `DemandRequest` (with `HasCompany`, `SoftDeletes`, relationships, status badge accessor supporting all 8 statuses, sequence generator, centralized approval scope `scopeAccessibleForApproval`, and centralized store scope `scopeAccessibleForStore`).
     - `DemandRequestItem` (with casts, relationships to product, DR, and PR items, dynamic accessors `quantity_covered_by_pr`, `uncovered_quantity`, `remaining_quantity_to_issue`, and dynamic `item_status` accessor replacing stored enum).
      - **Performance Note (N+1 Prevention & Single Source of Truth):** In DR list pages and datatables, item PR-covered quantities are loaded using an eager-loaded subquery (`withSum` on `prItems`), avoiding separate queries in a loop. Note: `quantity_issued` is maintained directly on `demand_request_items` as the single source of truth updated atomically by `DemandRequestFulfillmentService`, avoiding redundant `withSum` queries on `issueLogs`.
     - `DemandRequestIssueLog` (with relationships to user, warehouse, transaction).
     - Update `ProcurementPurchaseRequisition` and `ProcurementPrItem` relationships.
- **Files to Create / Modify:**
  - `Modules/Procurement/Database/Migrations/2026_10_21_000001_create_procurement_segments_table.php`
  - `Modules/Procurement/Database/Migrations/2026_10_21_000002_create_demand_requests_tables.php`
  - `Modules/Procurement/Database/Migrations/2026_10_21_000003_add_dr_and_segment_columns_to_pr_tables.php`
  - `Modules/Procurement/Entities/ProcurementSegment.php`
  - `Modules/Procurement/Entities/DemandRequest.php`
  - `Modules/Procurement/Entities/DemandRequestItem.php`
  - `Modules/Procurement/Entities/DemandRequestIssueLog.php`
  - `Modules/Procurement/Entities/ProcurementPurchaseRequisition.php`
  - `Modules/Procurement/Entities/ProcurementPrItem.php`
  - `Modules/Procurement/Services/DocumentNumberService.php`
- **Dependencies:** Core Worksuite migrations (`companies`, `users`, `teams`, `products`, `inventory_warehouses`, `document_sequences`).
- **Requirement Mapping:** Requirements Sections 2, 6, 7, 8.
- **Verification:** Execute `php artisan migrate`, verify database schema, test foreign keys, test sequence generation preview.

---

### Phase 2: RBAC & Permissions Integration
- **Objective:** Register granular, separate Worksuite permissions for Demand Requests mirroring the PR/PO pattern in a single migration (8 active permissions total).
- **Scope:**
  1. Register all 8 active DR permissions in `permissions` table linked to `module_name = 'procurement'` in **ONE migration file** (`2026_10_21_000004_register_demand_request_permissions.php`):
     - `view_demand_request` (Type: all / added / owned / both / none) — list and view DRs
     - `add_demand_request` (Type: all / none) — create DR
     - `edit_demand_request` (Type: all / added / none) — edit draft / sent-back DR
     - `delete_demand_request` (Type: all / added / none) — delete draft DR
     - `approve_demand_request` (Type: all / none) — HOD approval action and button visibility
     - `reject_demand_request` (Type: all / none) — HOD rejection action and button visibility
     - `send_back_demand_request` (Type: all / none) — HOD send back action and button visibility (mirrors `sendback_purchase_requisition`)
     - `issue_demand_request` (Type: all / none) — Store stock fulfillment & PR generation
     - *(Note: No `manage_procurement_segments` permission — Brand master has no dedicated permission in Worksuite and is governed by parent page `add_product`/`edit_product`. Mirroring Brand 1:1, Segment creation via modal is governed by `add_demand_request`/`edit_demand_request`).*
  2. Seed default permissions for Admin (full access across all 8 actions, matching Worksuite standard).
  3. Ensure permissions appear automatically in the Worksuite Roles & Permissions UI (`/account/role-permissions`).
- **Files to Create / Modify:**
  - `Modules/Procurement/Database/Migrations/2026_10_21_000004_register_demand_request_permissions.php`
- **Dependencies:** Phase 1 migrations, core `permissions` and `permission_role` tables.
- **Requirement Mapping:** Requirements Section 4, 5, 7, Project Rule 6.
- **Verification:** Verify permissions table rows, test non-admin permission gates (403), verify UI visibility on Roles & Permissions screen.

---

### Phase 3: Segment Master 1:1 Brand Pattern & DR Employee Create/Edit/Resubmit Flow
- **Objective:** Build the Segment popup modal, employee Demand Request creation and editing views with strict validation, and create/submit/resubmit audit logs.
- **Scope:**
  1. **Segment Master (1:1 ProductBrand Mirror):**
     - Controller: `ProcurementSegmentController` (`create`, `store`, `update`, `destroy` returning refreshed `<option>` HTML).
     - FormRequest: `StoreProcurementSegmentRequest`.
     - Modal View: `Modules/Procurement/Resources/views/dr/segment/create.blade.php` (mirroring `products/brand/create.blade.php`: table with inline contenteditable editing, delete via SweetAlert, `<x-form>` with `<x-forms.text>`, AJAX save).
  2. **Demand Request Controller & Form Requests:**
     - Thin `DemandRequestController`: `index`, `create`, `store`, `edit`, `update`, `destroy`, `submit`.
     - FormRequests with **Strict Required Field Rules**:
       - `StoreDemandRequestRequest` & `UpdateDemandRequestRequest`:
         - `warehouse_id`: Required (`required|exists:inventory_warehouses,id`)
         - `department_id`: Required (`required|exists:teams,id`)
         - `description`: Required Document Description (`required|string|max:2000`)
         - `segment_id`: Required (`required|exists:procurement_segments,id`)
         - `items`: Required array (`required|array|min:1`)
         - `items.*.product_id`: Required (`required|exists:products,id`)
         - `items.*.quantity`: Required numeric (`required|numeric|min:0.01`)
         - `attachment`: Explicitly Optional (`nullable|file|mimes:pdf,doc,docx,jpg,jpeg,png|max:20480`) — stored in `procurement_document_files` table (`document_type = 'dr'`), mirroring PR attachment pattern exactly
         - `items.*.remarks`: Optional (`nullable|string|max:1000`)
       - Editing permitted when DR is in `draft` or `sent_back`.
  3. **Demand Request Service & Audit Trail (Built in this phase):**
     - `DemandRequestService`: Handles atomic persistence, `DocumentNumberService` sequence generation, centralized authorization checks (`canUserApproveOrReject`), and attachment uploads via `Files::uploadLocalOrS3`.
     - **Audit Trail Logging on Create / Submit / Resubmit:**
       - On draft creation: `ProcurementAuditService::log($dr, 'created', [], ['status' => 'draft', 'dr_number' => $dr->dr_number]);`
       - On initial submit: `ProcurementAuditService::log($dr, 'submitted', ['status' => 'draft'], ['status' => 'pending_hod_approval']);`
       - On sent-back resubmit: `ProcurementAuditService::log($dr, 'resubmitted', ['status' => 'sent_back'], ['status' => 'pending_hod_approval']);`
  4. **Warehouse ↔ Product Live Stock Endpoint:**
     - `GET /account/procurement/dr/warehouse-products/{warehouseId}`
     - Returns active products with `COALESCE(current_stock, 0)` so zero-stock items remain selectable.
  5. **Views:**
     - `dr/index.blade.php`: List page with summary cards, filters (status including `sent_back`, warehouse, department, date), search, and datatable.
     - `dr/create.blade.php`: Employee create form:
       - Auto-filled employee name and department.
       - Single header warehouse picker (employees order for their own office/store; confirmed user decision, not stated in .md).
       - Product dropdown on line item rows remains **disabled** until warehouse is selected.
       - Selecting warehouse loads product options via AJAX with stock: `Product Name [CODE] (Available: X)` mirroring stock-in/stock-out.
       - Zero-stock products display `(Available: 0)` and remain visible and selectable (intentional difference from stock-out so Store can raise a PR).
       - Selecting a product in a row also displays the available quantity in that row's stock column (badge).
       - Changing header warehouse reloads options across all rows and refreshes existing rows.
       - Segment picker with `+ Add` modal button (1:1 Brand pattern).
       - Description textarea (matching Products create, required).
       - Multi-item table with Product Remarks textarea (optional) and numeric quantity demanded (required).
     - `dr/edit.blade.php`: Edit draft and sent-back DRs. If `sent_back`, displays prominent alert banner with approver's remarks (`$demandRequest->rejection_reason`).
- **Files to Create / Modify:**
  - `Modules/Procurement/Http/Controllers/ProcurementSegmentController.php`
  - `Modules/Procurement/Http/Requests/StoreProcurementSegmentRequest.php`
  - `Modules/Procurement/Resources/views/dr/segment/create.blade.php`
  - `Modules/Procurement/Http/Controllers/DemandRequestController.php`
  - `Modules/Procurement/Http/Requests/StoreDemandRequestRequest.php`
  - `Modules/Procurement/Http/Requests/UpdateDemandRequestRequest.php`
  - `Modules/Procurement/Services/DemandRequestService.php`
  - `Modules/Procurement/Resources/views/dr/index.blade.php`
  - `Modules/Procurement/Resources/views/dr/create.blade.php`
  - `Modules/Procurement/Resources/views/dr/edit.blade.php`
  - `Modules/Procurement/Routes/web.php`
- **Dependencies:** Phase 1, Phase 2.
- **Requirement Mapping:** Requirements Section 2, Section 3 (Step 1), Section 7.
- **Verification:** Create segment via modal without page refresh; verify product dropdown is disabled before warehouse selection; select warehouse and verify product dropdown displays stock inside options; verify zero-stock products selectable; submit DR and verify validation errors for missing required fields; test editing and resubmitting a sent-back DR; verify draft create, submit, and resubmit audit logs written in `procurement_audit_logs`.

---

### Phase 4: HOD Review, Approval, Rejection & Send Back Workflow
- **Objective:** Deliver Head of Department review, approval, rejection, and send-back workflow with exact Worksuite RBAC mirroring and approval audit logging.
- **Scope:**
  1. Detailed View `dr/show.blade.php`:
     - Requester identity, department, warehouse, segment, document description textarea output, reference attachments.
     - Line items table: Product Code, Name, Remarks textarea output, Requested Quantity, and Current Available Warehouse Stock.
     - Status timeline card and approval history.
     - If `sent_back`, renders warning banner displaying the send-back remarks and shows "Submit for Approval" button for the creator.
  2. Separate HOD Decision Actions & Permissions (Guarded in ONE place):
     - `approve(Request $request, $id)`: Governed by `$this->canApprove`. Transitions status from `pending_hod_approval` to `pending_store_review`.
     - `reject(RejectDemandRequestRequest $request, $id)`: Governed by `$this->canReject`. Requires rejection reason; transitions status to `rejected`.
     - `sendBack(Request $request, $id)`: Governed by `$this->canSendBack` (`send_back_demand_request`). Requires mandatory remarks (`max:1000`); transitions status to `sent_back`.
  3. Shared Authorization Logic & Admin Creator Privilege:
     - Creator self-approval restriction: Requester cannot self-approve, reject, or send back **unless Admin** (`$isCreator = !in_array('admin', user_roles()) && ...`), matching `pr/show.blade.php:52` 1:1.
     - Centralized check in `DemandRequestService::canUserApproveOrReject()`.
  4. Audit Trail Logging (Built in this phase):
     - On approval: `ProcurementAuditService::log($dr, 'approved', ['status' => 'pending_hod_approval'], ['status' => 'pending_store_review']);`
     - On rejection: `ProcurementAuditService::log($dr, 'rejected', ['status' => 'pending_hod_approval'], ['status' => 'rejected', 'reason' => $request->reason]);`
     - On send back: `ProcurementAuditService::log($dr, 'sent_back', ['status' => 'pending_hod_approval'], ['status' => 'sent_back', 'reason' => $request->reason]);`
     - Record row in `procurement_approval_logs` (`document_type = 'dr'`).
- **Files to Create / Modify:**
  - `Modules/Procurement/Http/Controllers/DemandRequestController.php` (`show`, `approve`, `reject`, `sendBack`)
  - `Modules/Procurement/Http/Requests/ApproveDemandRequestRequest.php`
  - `Modules/Procurement/Http/Requests/RejectDemandRequestRequest.php`
  - `Modules/Procurement/Resources/views/dr/show.blade.php`
  - `Modules/Procurement/Services/ProcurementApprovalService.php` (support `'dr'` document type)
- **Dependencies:** Phase 3.
- **Requirement Mapping:** Requirements Section 3 (Step 2), Section 4, Section 7.
- **Verification:** Submit DR, verify non-HOD user is blocked (403), verify non-admin creator cannot self-approve or send back, verify Admin creator CAN act, verify approval advances status to `pending_store_review`, verify reject records reason and marks `rejected`, verify send-back records remarks and marks `sent_back`, verify approval/rejection/send-back audit logs in `procurement_audit_logs`.

---

### Phase 5: Store Department Stock Issuance & Multi-Stage Inventory Integration
- **Objective:** Enable Store Department to verify physical stock, issue items across all fulfillment stages (including after goods arrival in `pending_purchase`), automatically update warehouse inventory, and log stock issuance events.
- **Scope:**
  1. Store Review Interface on `dr/show.blade.php`:
     - Governed by `$this->canIssue` (defined in one place as `in_array('admin', user_roles()) || user()->permission('issue_demand_request') == 'all'`).
     - **Multi-Stage Availability (Resolving the `pending_purchase` Gap):** Accessible whenever the DR is in `pending_store_review`, `partially_issued`, **OR `pending_purchase`**.
     - Displays live stock in selected warehouse for each requested product.
      - "Issue Stock" action modal: lists only items with available warehouse stock ($\text{issuable} = \min(\text{need}, \text{stock}) > 0$), allowing specifying quantity to issue capped at $\text{issuable}$.
  2. Service Execution (`DemandRequestFulfillmentService::issueStock`):
     - Validates that issued quantity $\le$ available stock and $\le$ remaining unissued demanded quantity.
     - Executes `StockManagerService::removeStock()`:
       - Atomically deducts `inventory_product_warehouse.current_stock`.
       - Database check constraint `chk_stock_non_negative` guards against negative balances.
       - Writes immutable double-entry ledger record in `inventory_transactions` (`transaction_type = 'dr_issue'`, `source_type = 'demand_request'`, `source_id = $dr->id`).
       - Writes audit entry in `inventory_audit_logs`.
     - Updates `demand_request_items.quantity_issued`.
     - Records row in `demand_request_issue_logs`.
  3. Automatic Status Transitions on Stock Issue:
     - If all items are 100% issued ($\sum \text{quantity\_issued} == \sum \text{quantity\_demanded}$) $\longrightarrow$ Status transitions to `completed`.
     - Else if PR quantity is still outstanding or in progress ($\sum \text{quantity\_covered\_by\_pr} > 0$ or PR exists for remaining quantity) $\longrightarrow$ Status remains in / transitions to `pending_purchase`.
     - Else (items partially issued from store stock, no PR initiated yet) $\longrightarrow$ Status transitions to `partially_issued`.
  4. Audit Trail Logging (Built in this phase):
     - `ProcurementAuditService::log($dr, 'stock_issued', ['issued_items' => $issuedSummary], ['quantity_issued' => $totalIssued, 'status' => $dr->status]);`
- **Files to Create / Modify:**
  - `Modules/Procurement/Services/DemandRequestFulfillmentService.php`
  - `Modules/Procurement/Http/Requests/IssueDemandRequestStockRequest.php`
  - `Modules/Procurement/Http/Controllers/DemandRequestController.php` (`issueStock`)
  - `Modules/Procurement/Resources/views/dr/modals/issue_stock_modal.blade.php`
- **Dependencies:** Phase 4, `StockManagerService`.
- **Requirement Mapping:** Requirements Section 3 (Step 3), Section 5, Section 7, Clarification Note.
- **Verification:** Issue stock from warehouse in `pending_store_review`, verify `inventory_product_warehouse` decreases; create PR for remainder so DR becomes `pending_purchase`; receive goods into warehouse and issue remaining stock from `pending_purchase`; verify DR transitions seamlessly to `completed`; verify `procurement_audit_logs` record created for `stock_issued`.

---

### Phase 6: Automated Purchase Request (PR) Generation from DR
- **Objective:** Enable Store user to create Purchase Requests for unavailable or remaining quantities across all fulfillment stages, supporting multiple sequential PRs and preserving complete document traceability.
- **Scope:**
  1. "Create Purchase Request" Trigger on DR:
      - **Multi-Stage Availability (Resolving the `pending_purchase` Gap):** Accessible when DR is in `pending_store_review`, `partially_issued`, **OR `pending_purchase`** as long as purchasable shortage remains:
        $$\text{Purchasable} = \max(0, \text{Quantity Demanded} - \text{Quantity Issued} - \text{Live Stock} - \text{Quantity Covered by PR}) > 0$$
      - Governed by Store permission (`issue_demand_request == 'all'` or Admin) and PR add permission (`add_purchase_requisition != 'none'` or Admin).
     - Supports generating multiple sequential PRs against the same DR (e.g. for different product lines or separate buyers) up to the unfulfilled limit.
     - Clicking button redirects to PR create route: `route('procurement.pr.create', ['dr_id' => $dr->id])`.
  2. PR Create Controller & View Adaptation:
     - `PurchaseRequisitionController@create` detects `dr_id`:
       - Loads parent DR with line items.
       - Pre-populates PR header: Department (`department_id`), Warehouse (`warehouse_id`), Segment (`segment_id`), Document Description.
        - Pre-populates Line Items table with **only items with purchasable shortage** ($\text{Purchasable} = \max(0, \text{Demanded} - \text{Issued} - \text{Live Stock} - \text{Covered by PR}) > 0$).
       - Copies product remarks from DR items into `procurement_pr_items.remarks`.
        - Line item purchase quantity is **EDITABLE by the Store user**, defaulted to `purchasable_quantity`, with validation enforcing a maximum equal to `purchasable_quantity` (Store is not forced to order 100% of the remainder at once).
       - Displays prominent banner: *"Generating Purchase Requisition against Demand Request #DR-XXXXX"*.
  3. PR Store Linkage & DR Status Lifecycle:
     - Saves `dr_id` and `dr_number` on `procurement_purchase_requisitions`.
     - Saves `warehouse_id` and `segment_id` on `procurement_purchase_requisitions`.
     - Saves `dr_item_id` on `procurement_pr_items`.
     - DR status updates to `pending_purchase`.
     - Links `procurement_pr_items.dr_item_id` to `demand_request_items.id` (dynamically updating `quantity_covered_by_pr` without storing a fragile static counter).
     - **Status Lifecycle Rule:** The DR **remains in `pending_purchase`** while the PR progresses through RFQ $\rightarrow$ CS $\rightarrow$ PO $\rightarrow$ GRN in Procurement. Once goods arrive at the warehouse via GRN and Store completes stock issuance on the DR, the DR transitions to `completed`.
  4. Audit Trail Logging (Built in this phase):
     - On PR creation:
       - `ProcurementAuditService::log($dr, 'pr_created', [], ['pr_id' => $pr->id, 'pr_number' => $pr->pr_number, 'status' => 'pending_purchase']);`
       - `ProcurementAuditService::log($pr, 'created_from_dr', [], ['dr_id' => $dr->id, 'dr_number' => $dr->dr_number]);`
  5. Bidirectional Navigation & Read-Only Procurement Progress Indicator:
     - DR Show view renders badge and link to generated PR: *"Linked Purchase Requisition: PR-00045"*.
     - PR Show view renders badge and link to originating DR: *"Originating Demand Request: DR-00012"*.
     - DR Show view renders the read-only procurement progress indicator ($\mathbf{DR} \rightarrow \mathbf{PR} \rightarrow \mathbf{RFQ} \rightarrow \mathbf{PO} \rightarrow \mathbf{GRN}$) reusing the Phase 7 document chain graph logic. *(Note: This progress indicator is an enhancement suggested by the user, not in the .md).*
- **Files to Create / Modify:**
  - `Modules/Procurement/Http/Controllers/PurchaseRequisitionController.php` (`create`, `store`)
  - `Modules/Procurement/Resources/views/pr/create.blade.php` (pre-fill adaptation)
  - `Modules/Procurement/Resources/views/pr/show.blade.php` (linked DR banner)
  - `Modules/Procurement/Resources/views/dr/show.blade.php` (linked PR button, badge & progress indicator)
- **Dependencies:** Phase 5.
- **Requirement Mapping:** Requirements Section 3 (Step 3), Section 5, Section 6, Clarification Note.
- **Verification:** Create DR where store has 0 stock, click "Create PR", verify PR pre-fills exact remaining items and quantities, submit PR, verify PR links back to DR, DR status updates to `pending_purchase`, verify second PR can be generated for remaining uncovered items, verify DR remains in `pending_purchase` until goods receipt and final issuance completes the document.

---

### Phase 7: Dashboard Integration, Document Chain & Print Layout (Viewing & Integration Only)
- **Objective:** Integrate Demand Request into the Procurement Dashboard, 9-stage lifecycle graph, render the completed audit trail view, and provide an optional print layout.
- **Scope:**
  1. **Procurement Dashboard (`procurement.dashboard`):**
     - Update **Lifecycle Stepper**: Add **DR** as Step 1 before PR:
       $$\mathbf{1.\ DR} \longrightarrow \mathbf{2.\ PR} \longrightarrow \mathbf{3.\ RFQ} \longrightarrow \mathbf{4.\ Quotes} \longrightarrow \mathbf{5.\ CS} \longrightarrow \mathbf{6.\ PO} \longrightarrow \mathbf{7.\ GRN} \longrightarrow \mathbf{8.\ Invoice} \longrightarrow \mathbf{9.\ Payment}$$
     - Update **Pending Action Items**:
       - Add `Pending DR Approvals` card (linked to `procurement.dr.index?status=pending_hod_approval`).
       - Add `Pending Store Review` card (linked to `procurement.dr.index?status=pending_store_review`).
     - Update `ProcurementDashboardController` with DR counts.
  2. **Universal Document Chain Integration & Read-Only Progress Indicator:**
     - Update `DocumentChainController@traceByReference` to recognize `DR-` prefix.
     - Update `DocumentChainController@traceByTypeAndId` for type `'dr'`.
      - Attachments & Downloads: DR attachments mirror the existing PR pattern via `procurement_document_files` (`document_type = 'dr'`), which is a `VARCHAR(50)` column requiring zero migration modifications.
     - Update `related_documents.blade.php`: Add **Demand Request (DR)** as Step 0 (root node) in the visual lifecycle flowchart.
     - Reuse document chain graph engine to render the read-only procurement progress indicator on `dr/show.blade.php` (user enhancement).
  3. **Audit Trail Viewing Integration:**
     - Note: All underlying audit trail log entries (`created`, `submitted`, `resubmitted`, `approved`, `rejected`, `sent_back`, `stock_issued`, `pr_created`) are already implemented directly in Phases 3, 4, 5, and 6. Phase 7 only connects the UI viewing component (`sections/audit_logs.blade.php`) to `dr/show.blade.php` so users can inspect the complete timeline.
  4. **Standard Master Print View — OPTIONAL (Last, Non-Blocking):**
     - *Note on Requirements Document:* The requirement `.md` does not mention a print layout. Therefore, `dr/print.blade.php` is strictly **OPTIONAL** and will be built last after all core functional workflows are verified.
     - Create `dr/print.blade.php` extending `layouts.print.blade.php`.
     - Company branding, metadata, item grid, stock status, and signature blocks (Requester, HOD, Store Manager).
- **Files to Create / Modify:**
  - `Modules/Procurement/Http/Controllers/ProcurementDashboardController.php`
  - `Modules/Procurement/Resources/views/dashboard/index.blade.php`
  - `Modules/Procurement/Http/Controllers/DocumentChainController.php`
  - `Modules/Procurement/Resources/views/sections/related_documents.blade.php`
  - `Modules/Procurement/Resources/views/dr/print.blade.php` *(OPTIONAL - built last)*
  - `Modules/Procurement/Services/ProcurementAuditService.php`
- **Dependencies:** Phase 6.
- **Requirement Mapping:** Requirements Section 7, Section 8.
- **Verification:** Check dashboard stepper and count cards; view PR, PO, GRN show pages and trace backwards to DR; view DR and trace forwards to PO/Payment; inspect complete timeline in audit log section. Test optional print preview if generated.

---

### Phase 8: Comprehensive QA, Verification & Mandatory Cleanup
- **Objective:** Validate end-to-end reliability and enforce workspace hygiene.
- **Scope:**
  1. Automated Feature Test Suite:
     - Create `tests/Feature/DemandRequestWorkflowTest.php`:
       - Test 1: Employee creates DR draft and submits for approval (verifying zero-stock items selectable, required fields enforced).
       - Test 2: HOD approval, rejection, and send-back permission gating (including self-approval restriction, separate permissions, Admin creator bypass, sent-back edit and resubmit flow).
       - Test 3: Store department stock issuance with inventory deduction via `StockManagerService` and double-entry ledger check across `pending_store_review`, `partially_issued`, and `pending_purchase`.
       - Test 4: Direct PR generation from partially fulfilled DR (remaining uncovered quantity verification, multiple sequential PR support, `pending_purchase` status persistence).
       - Test 5: End-to-end document chain trace from DR to PO.
       - Test 6: Audit trail verification confirming events logged across all lifecycle transitions (`created`, `submitted`, `sent_back`, `resubmitted`, `approved`, `stock_issued`, `pr_created`).
  2. Mandatory Cleanup (Project Rule 2):
     - Delete any temporary test runners, debug scripts, or scratch files.
     - Confirm `git status` shows zero extraneous or dirty files.
- **Files to Create / Verify / Delete:**
  - `tests/Feature/DemandRequestWorkflowTest.php`
  - Final cleanup verification.
- **Dependencies:** All previous phases.
- **Requirement Mapping:** Project Rules 1, 2, 7, 8.
- **Verification:** Run `php artisan test --filter=DemandRequestWorkflowTest`, verify 100% green assertions, verify clean repository.

---

## 5. Open Questions

### Question 1: Multiple PRs from a Single DR vs. Single-Batch PR (Resolved Rule)
- **Context:** If a Demand Request has multiple unavailable products (e.g. Item A is out of stock, Item B is out of stock), can the Store Department create multiple sequential PRs against the same DR?
- **Resolved Business Decision:** Multiple PRs are fully supported across `pending_store_review`, `partially_issued`, and `pending_purchase`. Each PR can only take the quantity not already covered by earlier PRs:
  $$\text{Uncovered Quantity} = \text{Quantity Demanded} - \text{Quantity Issued} - \text{Quantity Covered by PR}$$
  Tracked dynamically via `procurement_pr_items.dr_item_id` counting active PRs (`status NOT IN ('rejected', 'cancelled')`) through Eloquent accessor `uncovered_quantity` (rather than a stored counter, ensuring that if a PR is rejected or cancelled downstream, that quantity automatically unlocks for Store fulfillment). Once $\text{Uncovered Quantity} == 0$, no further PRs can be generated for that item.

### Question 2: GRN Warehouse Disconnect & Lack of PR Origin Inheritance (`AUD-GRN-002`)
- **Context:** In `GoodsReceivedNoteController.php:357-370`, when a GRN inspection passes, `StockManagerService::addStock()` correctly increments `inventory_product_warehouse.current_stock` for `$grn->warehouse_id`. However, the existing PR and PO tables do not currently carry `warehouse_id`, so the warehouse on `grn/create.blade.php` is manually selected by the user.
- **Impact on DR Completion Loop:** If the receiving storekeeper selects a warehouse different from the originating DR's warehouse, the received stock lands in that different warehouse. Consequently, the originating DR will still show 0 available stock in its intended warehouse and cannot be fulfilled without a manual stock transfer.
- **Recommendation for Lead:** In Phase 1, we add `warehouse_id` to PR. Downstream GRN inheritance can be addressed by the QA/lead team in a future procurement update (out of scope for DR development per Project Rule 7).

---

## 6. Requirement Coverage Checklist

### Table 1: Line-by-Line Requirement Coverage Matrix
Every requirement from Sections 1 through 8 and the final clarification note of `demand_request_requirements.md` is mapped line-by-line below:

| # | Section | Short Quote from Requirements | Phase | Status | Technical Implementation Details |
|---|---|---|---|---|---|
| 1 | **Sec 1** | *"employees can raise Demand Requests for required items, obtain HOD approval, and forward approved requests to the Store Department for fulfillment."* | Phase 3, 4, 5 | **Planned** | Full 3-party workflow: Employee create/submit $\rightarrow$ HOD approve/reject/send back $\rightarrow$ Store review/issue. |
| 2 | **Sec 1** | *"If the requested items are unavailable in the store, the Store Department will initiate the Purchase Request process."* | Phase 6 | **Planned** | Store user clicks "Create Purchase Request" which pre-fills PR with unissued, uncovered quantities. |
| 3 | **Sec 2** | *"Employee Name: Automatically populated from the logged-in user's profile."* | Phase 3 | **Planned** | Header field auto-populated from `user()->name`, rendered readonly. |
| 4 | **Sec 2** | *"Warehouse: User will select the required warehouse from the available list."* | Phase 1, 3 | **Planned** | Header-level dropdown from `inventory_warehouses` table; required; gates product dropdown. |
| 5 | **Sec 2** | *"Department: User will select the relevant department."* | Phase 1, 3 | **Planned** | Header-level dropdown from `teams` table; required; defaults to employee's assigned department. |
| 6 | **Sec 2** | *"Document Description: User will enter the purpose or description of the demand."* | Phase 1, 3 | **Planned** | Header-level full-width textarea (mirroring Products create); required. |
| 7 | **Sec 2** | *"Segment: User will select the relevant segment."* | Phase 1, 3 | **Planned** | Header-level dropdown linked to `procurement_segments`; required; includes 1:1 Brand popup modal (`+ Add`). |
| 8 | **Sec 2** | *"Product: User will select the required product from the Product Master."* | Phase 1, 3 | **Planned** | Multi-item grid selectpicker from `products` table; required; gated by selected warehouse. |
| 9 | **Sec 2** | *"Product Remarks: User can enter specific remarks for each product."* | Phase 1, 3 | **Planned** | Per-row textarea in line items grid; optional (`nullable`). |
| 10 | **Sec 2** | *"Quantity: User will enter the required quantity for each product."* | Phase 1, 3 | **Planned** | Per-row numeric input (`step="0.01"`, `min="0.01"`); required. |
| 11 | **Sec 2** | *"Available Stock: The system will display the current available quantity of each selected product in the selected warehouse."* | Phase 3 | **Planned** | Displayed inside product option text (`Available: X`) and dynamic badge on row selection. |
| 12 | **Sec 2** | *"Reference Document: User can attach a supporting or reference document, if applicable. This field will be optional."* | Phase 1, 3 | **Planned** | File upload processed via `Files::uploadLocalOrS3` into `procurement_document_files` (`document_type = 'dr'`, mirroring PR architecture); explicitly optional. |
| 13 | **Sec 3** | *"Step 1: Employee Creates Demand Request - Enters required details, selects products and quantities, checks available stock, and optionally attaches reference documents."* | Phase 3 | **Planned** | `dr/create.blade.php` implementation with live AJAX stock lookup and draft/submit actions. |
| 14 | **Sec 3** | *"Step 2: HOD Approval - The request is forwarded to the relevant Head of Department for approval or rejection."* | Phase 4 | **Planned** | Transitions status to `pending_hod_approval`; separate approve, reject, and send-back buttons on `dr/show.blade.php`. |
| 15 | **Sec 3** | *"Step 3: Store Department Review - After HOD approval, the request is forwarded to the relevant Store/Warehouse for stock verification and fulfillment."* | Phase 5 | **Planned** | Transitions status to `pending_store_review`; storekeeper views actual live warehouse stock. |
| 16 | **Sec 3** | *"Stock Available: Store issues the requested items, updates inventory, and completes the process."* | Phase 5 | **Planned** | Issue modal executes `StockManagerService::removeStock()`; available in `pending_store_review`, `partially_issued`, and `pending_purchase`. Status updates to `completed` when 100% issued. |
| 17 | **Sec 3** | *"Stock Unavailable: Store initiates a Purchase Request for the unavailable items through the Procurement Module."* | Phase 6 | **Planned** | Store initiates PR for remaining purchasable shortage ($\text{Purchasable} = \max(0, \text{Demanded} - \text{Issued} - \text{Stock} - \text{Covered by PR})$) across `pending_store_review`, `partially_issued`, and `pending_purchase`. Status transitions to `pending_purchase`. |
| 18 | **Sec 4** | *"Once the employee submits the Demand Request, it must be forwarded to the relevant HOD."* | Phase 3, 4 | **Planned** | Status transitions to `pending_hod_approval`, visible on HOD dashboard and list view. |
| 19 | **Sec 4** | *"The HOD must be able to review all request details, including products, quantities, department, warehouse, and remarks."* | Phase 4 | **Planned** | Comprehensive read-only details view on `dr/show.blade.php`. |
| 20 | **Sec 4** | *"The HOD must be able to approve or reject the request."* | Phase 4 | **Planned** | Separate `approve`, `reject`, and `sendBack` controller actions and permissions; rejection and send-back require reason. |
| 21 | **Sec 4** | *"Only approved requests should be forwarded to the Store Department."* | Phase 4, 5 | **Planned** | Status must be `pending_store_review`, `partially_issued`, or `pending_purchase` for store fulfillment actions to be accessible. |
| 22 | **Sec 4** | *"The system must maintain the approval status and record of the approving user."* | Phase 1, 4 | **Planned** | Recorded on `demand_requests.hod_approved_by`, `hod_approved_at`, and `procurement_approval_logs`. |
| 23 | **Sec 5** | *"Review the requested products and quantities."* | Phase 5 | **Planned** | Line items grid on `dr/show.blade.php` shows demanded, issued, and remaining quantities. |
| 24 | **Sec 5** | *"Verify actual available stock in the selected warehouse."* | Phase 3, 5 | **Planned** | Dynamic stock badge and live stock lookup query against `inventory_product_warehouse`. |
| 25 | **Sec 5** | *"Issue the items if sufficient stock is available."* | Phase 5 | **Planned** | Issue Stock modal validates requested $\le$ available stock and $\le$ remaining demanded quantity; active across fulfillment stages. |
| 26 | **Sec 5** | *"Update inventory automatically after issuing the items."* | Phase 5 | **Planned** | `StockManagerService::removeStock()` updates `inventory_product_warehouse` and posts `inventory_transactions`. |
| 27 | **Sec 5** | *"Mark the Demand Request as completed once all requested items have been issued."* | Phase 5 | **Planned** | Status automatically updates to `completed` when 100% of line item quantities are issued (including from `pending_purchase`). |
| 28 | **Sec 5** | *"If an item is unavailable, initiate a Purchase Request for the required quantity."* | Phase 6 | **Planned** | "Create Purchase Request" button pre-populates PR with remaining purchasable shortage ($\max(0, \text{Demanded} - \text{Issued} - \text{Stock} - \text{Covered by PR})$). |
| 29 | **Sec 6** | *"Allow the Store user to create a Purchase Request directly from the approved Demand Request."* | Phase 6 | **Planned** | Trigger on `dr/show.blade.php` routes to `procurement.pr.create?dr_id=...`. |
| 30 | **Sec 6** | *"Automatically retrieve the relevant Demand Request reference number."* | Phase 6 | **Planned** | PR header pre-fills `dr_id` and `dr_number`, rendered in top alert banner. |
| 31 | **Sec 6** | *"Retrieve the product details, required quantity, remarks, department, segment, and warehouse where applicable."* | Phase 1, 6 | **Planned** | PR create form pre-populates matching fields from parent DR, including copying product remarks into `procurement_pr_items.remarks`. |
| 32 | **Sec 6** | *"Allow the Store user to specify the quantity required for purchase."* | Phase 6 | **Planned** | PR line item quantity defaults to remaining purchasable shortage ($\max(0, \text{Demanded} - \text{Issued} - \text{Stock} - \text{Covered by PR})$), and is fully EDITABLE by Store user with max = purchasable quantity. |
| 33 | **Sec 6** | *"Maintain a link between the original Demand Request and the Purchase Request."* | Phase 1, 6 | **Planned** | Stored on `procurement_purchase_requisitions.dr_id` and `procurement_pr_items.dr_item_id`. |
| 34 | **Sec 6** | *"Forward the Purchase Request into the defined Procurement approval and purchasing workflow."* | Phase 6 | **Planned** | Standard PR lifecycle advances through existing PR approval $\rightarrow$ RFQ $\rightarrow$ CS $\rightarrow$ PO $\rightarrow$ GRN. |
| 35 | **Sec 7** | *"Available stock must be displayed against each product based on the selected warehouse."* | Phase 3 | **Planned** | Warehouse-filtered product dropdown shows stock; row selection renders available badge. |
| 36 | **Sec 7** | *"Inventory quantities must update when items are issued."* | Phase 5 | **Planned** | Atomic deduction in `inventory_product_warehouse` with non-negative check constraint. |
| 37 | **Sec 7** | *"The system must prevent unauthorized users from approving requests or issuing stock."* | Phase 2, 4, 5 | **Planned** | Strict Worksuite RBAC: `approve_demand_request`, `reject_demand_request`, `send_back_demand_request`, `issue_demand_request`. Non-admin creator blocked from self-approval. |
| 38 | **Sec 7** | *"All requests must have unique document numbers and trackable statuses."* | Phase 1, 3 | **Planned** | Atomic company-scoped `DR-XXXXX` sequence via `DocumentNumberService`; unique database index. |
| 39 | **Sec 7** | *"The system must maintain a complete audit trail of submissions, approvals, rejections, stock issuance, and Purchase Request creation."* | Phase 3, 4, 5, 6, 7 | **Planned** | Event logging written directly into each phase via `ProcurementAuditService::log()` (`created`, `submitted`, `sent_back`, `resubmitted`, `approved`, `rejected`, `stock_issued`, `pr_created`); viewed in Phase 7. |
| 40 | **Sec 7** | *"The system must support multiple products within a single Demand Request."* | Phase 1, 3 | **Planned** | Parent-child relational schema: `demand_requests` $\rightarrow$ `demand_request_items` (1:N). |
| 41 | **Sec 8** | *"Draft: Demand Request is being prepared."* | Phase 1, 3 | **Planned** | Active status; editable and deletable by requester. |
| 42 | **Sec 8** | *"Pending HOD Approval: Submitted and awaiting HOD decision."* | Phase 1, 3, 4 | **Planned** | Active status; locked from editing; approvable/rejectable/send-back by HOD or Admin. |
| 43 | **Sec 8** | *"Rejected: Rejected by the HOD."* | Phase 1, 4 | **Planned** | Active status; terminal; mandatory rejection reason displayed. |
| 44 | **Sec 8** | *"Pending Store Review: Approved by HOD and forwarded to Store."* | Phase 1, 4, 5 | **Planned** | Active status; unlocked for Store stock fulfillment and PR generation. |
| 45 | **Sec 8** | *"Partially Issued: Some requested quantities have been issued."* | Phase 1, 5 | **Planned** | Active status; indicates partial stock issue; PR can be created for remaining items. |
| 46 | **Sec 8** | *"Pending Purchase: Purchase is required for unavailable quantities."* | Phase 1, 6 | **Planned** | Active status; PR created; DR remains in this status while procurement completes; Store can issue received stock directly from this status. |
| 47 | **Sec 8** | *"Completed: All requested items have been issued."* | Phase 1, 5 | **Planned** | Active status; terminal; 100% of items issued to requester. |
| 48 | **Note** | *"Important clarification for development: If a product is partially available in the Store, the system should ideally issue the available quantity and create a Purchase Request only for the remaining quantity."* | Phase 5, 6 | **Planned** | Store issues available quantity $\rightarrow$ DR becomes `partially_issued` $\rightarrow$ "Create PR" takes only unissued, uncovered remainder. |

> **Coverage Audit Summary:** **Uncovered Requirements: 0.** Every single functional, field, workflow, status, and control requirement from `demand_request_requirements.md` is 100% covered across Phases 1 through 8.

---

### Table 2: Items Intentionally NOT Built (Out-of-Scope / Excluded by Rule)
Nothing from `demand_request_requirements.md` is included in this table. The following items are explicitly excluded based on client instructions and strict project rules:

| Item | Source of Confusion | Reason Excluded from Scope | Handling in Roadmap |
|---|---|---|---|
| **Legacy Screenshot Grid Fields** (`Inv-Unit`, `Ref #`, `Code Type`, `Process`, `Factor`, `Actual Unit Qty`, `Packing Unit`, `In-Transit Qty`, `Over All Stock`) | Legacy system screenshot | Not in `demand_request_requirements.md`. Legacy UI is a functional reference only; Worksuite architecture is the standard. | Excluded from database schema, form inputs, and views. |
| **Pricing, Rates, and Line Total Calculations** | Legacy system screenshot | Not in `demand_request_requirements.md`. Demand Requests capture demand quantity only; pricing is discovered downstream during RFQ/CS. | Excluded from DR schema and UI. |

---

### Table 3: Extra Features Beyond the .md (Mirrors PR/RFQ)
The following active features are built to maintain 1:1 functional consistency with the existing Worksuite Procurement module, even though not explicitly mandated in `demand_request_requirements.md`:

| Feature | Source Pattern in PMS Badar | Purpose & Business Value | Technical Implementation |
|---|---|---|---|
| **Send Back Workflow (`sent_back`) & Permission (`send_back_demand_request`)** | `PurchaseRequisitionController@sendBack`, `pr/show.blade.php:67-71`, and `2026_10_12_000001_register_separate_procurement_approval_permissions.php` | Allows HOD to return a request with remarks for minor employee corrections without requiring a hard rejection and recreating the document from scratch. | Fully active: `send_back_demand_request` permission, `POST dr/{id}/send-back` route, `#sendBackModal` UI, `sent_back` status enum, employee edit/resubmit flow (`dr/edit.blade.php`), and approval log history. |
| **Read-Only Procurement Progress Stepper** | `DocumentChainController` & `pr/show.blade.php` | Visually informs the employee of downstream progress ($\mathbf{DR} \rightarrow \mathbf{PR} \rightarrow \mathbf{RFQ} \rightarrow \mathbf{PO} \rightarrow \mathbf{GRN}$) directly from the DR show page. | Reuses Phase 7 SVG lifecycle engine; rendered on `dr/show.blade.php`. |
