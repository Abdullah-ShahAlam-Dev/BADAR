# Gate Pass & Stock Out Module — AI Agent Technical Context Handoff
**Date:** November 14, 2026  
**Project:** PMS Badar (`c:\wamp64\www\pms_badar`)  
**Framework:** Laravel (Worksuite ERP Core)  
**Modules Involved:** `Modules/GatePass`, `Modules/Inventory`  

---

## 1. Quick Start for New Agent / Home Session
When continuing on a home PC or fresh session:
1. `git pull` the latest code from the active working branch.
2. Run `php artisan view:clear` to ensure compiled Blade views are fresh.
3. Review this document before making any changes. **Do not reinvent business logic or re-introduce legacy product modals.**

---

## 2. Core Business Rules & Architecture Overview

### A. Stock Out (`inventory_stock_outs`) ➔ Gate Pass (`gate_pass_requests`) Linkage
* A Gate Pass Outward can be initiated either:
  1. From the Stock Out show page (`/account/inventory-stock-out/{id}`) via a primary button opening the Right Modal:
     `route('gate-pass.create', ['stock_out_id' => $stockOut->id])`
  2. Directly from Gate Pass module (`/account/gate-pass/create`) by picking an Issued Stock Out from a live-search selectpicker.
* **Strict Integrity Rules:**
  * `$gatePass->stock_out_id = $stockOut->id;`
  * `$gatePass->type = 'out';` (Strictly forced in DB; cannot be 'in').
  * `$gatePass->department_id = $stockOut->department_id;` (Strictly derived from DB; cannot be edited by anyone, not even Admin).
  * Line items are **never** manually input on an ISS-linked pass. They are read-only and automatically populated directly from `inventory_stock_out_items`.

### B. HOD Approval & Return Type Decision Matrix
* On the Stock Out, the HOD approves line items as `returnable` (1/0) and optionally sets `expected_return_date`.
* **Non-Admin Users:**
  * Must strictly inherit HOD decision: `return_type = isReturnable ? 'returnable' : 'non-returnable'`.
  * Return Type is rendered as a read-only locked text input (`fieldReadOnly="true"`). Tampering is blocked in both `store()` and `update()`.
* **Admin Role (`in_array('admin', user_roles())`):**
  * Admin has override privileges. Can toggle Return Type and extend `expected_return_date`.
  * When Admin modifies these fields on Create or Edit, `GatePassController` automatically synchronizes the new values back to `inventory_stock_out_items`.

### C. Request Numbering Scheme
* Sequence helper: `GatePassRequest::generateRequestNumber($type, $companyId)`
  * `out` ➔ Prefix: `GP-OUT-YYYY-0001`
  * `in` ➔ Prefix: `GP-IN-YYYY-0001`
* Controller passes both sequence previews (`nextNumberOut` and `nextNumberIn`) to `create.blade.php`.
* JS toggles `#request_number` with 0ms UI delay when Movement Type is switched between "Gate Pass Out" and "Gate Pass In".

### D. RBAC Permission Keys
* `add_gate_pass` — Controls ability to add Gate Passes. Syncs to the "Create Gate Pass" button on `stock-out/show.blade.php`.
* `view_gate_pass` — Controls ability to view Gate Pass details.
* `edit_gate_pass` — Controls ability to edit un-dispatched Gate Passes.
* `approve_gate_pass` — HOD approval step.
* `verify_gate_pass` — Store verification step.
* `authorize_gate_pass` — Security clearance at gate.

---

## 3. Files Modified & Technical Details

### 1. `Modules/GatePass/Http/Controllers/GatePassController.php`
* **`create()`:**
  * Passes `$this->nextNumberOut` and `$this->nextNumberIn`.
  * Passes `$this->departments = Team::all()`.
  * Removed legacy dead queries (`Product::all()`, `User::allEmployees()`).
* **`store(Request $request)`:**
  * Enforces `stock_out_id` validation for `type === 'out'`.
  * Prevents duplicate Gate Passes for the same Stock Out (`GatePassRequest::where('stock_out_id', ...)->first()`).
  * Enforces DB-derived `department_id` and `type = 'out'`.
  * Enforces HOD return status for non-admins; syncs admin changes back to `inventory_stock_out_items`.
  * Creates `GatePassItem` records directly from `InventoryStockOutItem`.
* **`edit($id)`:**
  * Removed legacy `$this->products = Product::all()`.
* **`update(Request $request, $id)`:**
  * Removed mandatory requirement for `product_id` and `quantity` array.
  * Added DB integrity lock for ISS-linked passes (Department, Type, and HOD return decisions).
  * Made safe item sync conditional on `$request->has('product_id')` so existing items are not accidentally deleted.

### 2. `Modules/GatePass/Resources/views/ajax/create.blade.php`
* **Grid Standardization:**
  * **Row 1:** Movement Type (Col 1) | Request Number (Col 2) | Request Date (Col 3)
  * **Row 2:** Department (Col 1) | Return Type (Col 2) | Expected Return Date (Col 3)
  * **Row 3:** From Location (Col 1) | To Location (Col 2)
  * **Row 4:** Purpose / Reason (Textarea with custom placeholder)
  * **Row 5:** Vehicle Number (Col 6) | Driver Name (Col 6)
* **JS Behavior:**
  * When selecting ISS: Locks Department to read-only text, locks Return Type for non-admin, loads verified items table.
  * When clearing ISS or switching to "Gate Pass In": Unlocks Department dropdown, unlocks Return Type, hides ISS reference container, switches request number prefix to `GP-IN-`.

### 3. `Modules/GatePass/Resources/views/ajax/edit.blade.php`
* Synchronized 100% with `create.blade.php` layout and locking behavior.
* **Purged 91 lines of legacy custom code:**
  * Removed `$productOptionsHtml` raw PHP string builder.
  * Removed `+ Add Another Item` dynamic row generator.
  * Removed `+ Create Product` button.
  * Removed `products.create` modal JavaScript and modal-over-modal logic.
* Line items now render as a clean, read-only verified table. If no items exist (e.g. Inward pass), renders a clean alert: `"No line items recorded for this Gate Pass."`

### 4. `Modules/Inventory/Http/Controllers/InventoryStockOutController.php`
* Added `$this->canCreateGatePass` and `$this->canViewGatePass` checking standard `add_gate_pass` and `view_gate_pass` permissions.

### 5. `Modules/Inventory/Resources/views/stock-out/show.blade.php`
* "Create Gate Pass" button opens Right Modal (`route('gate-pass.create', ['stock_out_id' => $stockOut->id])`).
* Guarded by `$canCreateGatePass` permission (automatically hides if role has permission set to `none`).
* Removed dead `#generate-gate-pass-btn` click handler.

---

## 4. NEXT TASK TO COMPLETE: Gate Pass Show / Detail View (`ajax/show.blade.php`)

### Problem Statement:
The current Gate Pass Show view (`/account/gate-pass/{id}`) contains legacy, un-styled elements that look unaligned with Worksuite ERP standards:
1. **Typography is washed out:** Uses `text-lightest` which is hard to read. Should use standard Worksuite typography:
   * Labels: `<p class="text-muted f-12 text-uppercase mb-1">Label</p>`
   * Values: `<h6 class="font-weight-bold text-dark mb-0">Value</h6>`
2. **Ugly Boxed Containers:**
   * Movement Locations and Transport & Driver are enclosed in an ad-hoc `<div class="bg-light p-3 rounded mb-4 border">` with pills that look out of place. Should be clean grid columns inside the main details card.
   * "Related Documents & Return Entries" card renders a bulky 30% screen placeholder when no documents exist: *"No child return documents (GP-RET) have been recorded for this gate pass yet."* Should only display when child documents actually exist.
3. **Items Tracking Table Gaudy / Misleading Colors:**
   * Shows table title: `Items Tracking (Sent / Returned / Settled / Pending)`.
   * For passes in `pending_hod`, `pending_store`, etc. (before exit clearance), it displays `Returned Qty: 0.00` in bright green and `Settled Qty: 0.00` in bright yellow. This looks like a ledger error before the items have even left the warehouse!
   * Should display a clean **"Line Items"** table (Product, Quantity, Unit, Serials, Remarks) matching Create/Edit.
   * Return tracking progress should only be highlighted once the pass is actually dispatched (`status === 'open'` or `status === 'completed'`).
4. **Empty State Bug on Inward Passes:**
   * When viewing passes without items (like `GP-IN-XXXX`), the table header renders over a completely blank `<tbody>`. Needs an empty state row or alert.

### Reference Architecture to Match:
Match the styling of: `Modules/Inventory/Resources/views/stock-out/show.blade.php`
* Outer: `<div class="card border-0 shadow-sm rounded-lg mb-4">`
* Labels: `text-muted f-12 text-uppercase mb-1`
* Values: `font-weight-bold text-dark mb-0`
* Items Card: `<div class="card border-0 shadow-sm rounded-lg">` with `<h5 class="font-weight-bold text-dark mb-0">` in header.

---

## 5. Verification Commands for the Next Agent
To verify environment and views quickly:
```powershell
# 1. Clear compiled views
php artisan view:clear

# 2. Check PHP syntax on touched controllers
php -l Modules/GatePass/Http/Controllers/GatePassController.php
php -l Modules/Inventory/Http/Controllers/InventoryStockOutController.php

# 3. Test Blade renders without errors
php artisan tinker --execute="auth()->login(App\Models\User::first()); echo view('gatepass::ajax.create', ['departments' => App\Models\Team::all(), 'stockOuts' => collect(), 'nextNumber' => 'GP-OUT-2026-0035', 'nextNumberOut' => 'GP-OUT-2026-0035', 'nextNumberIn' => 'GP-IN-2026-0005'])->render() ? 'CREATE OK' : 'FAIL';"
php artisan tinker --execute="auth()->login(App\Models\User::first()); echo view('gatepass::ajax.edit', ['gatePass' => Modules\GatePass\Entities\GatePassRequest::first(), 'departments' => App\Models\Team::all()])->render() ? 'EDIT OK' : 'FAIL';"
```
