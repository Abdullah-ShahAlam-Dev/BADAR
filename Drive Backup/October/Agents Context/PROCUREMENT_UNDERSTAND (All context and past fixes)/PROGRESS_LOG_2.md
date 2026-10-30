# PROGRESS LOG

---

## 2026-10-16 — AUDIT: Procurement Sidebar Per-Permission Visibility Bug

### Objective
Audit-only (no file changes). Identify why disabling a single Procurement
sub-permission (e.g. view_comparative_statement / manage_comparative_statement)
still shows that sub-link in the sidebar.

---

### 1. Files Examined

| File | Role |
|---|---|
| resources/views/sections/menu.blade.php | Main app sidebar (HR, Finance, Work, etc.) |
| Modules/Procurement/Resources/views/sections/sidebar.blade.php | Procurement nav injected via @includeIf (menu.blade.php:314) |
| Modules/Inventory/Resources/views/sections/sidebar.blade.php | Reference module — correct pattern |
| Modules/Recruit/Resources/views/sections/sidebar.blade.php | Reference module — correct pattern (:permission prop) |
| resources/views/components/sub-menu-item.blade.php | Blade component that renders each nav link |
| app/View/Components/SubMenuItem.php | PHP class — $permission defaults to true |
| Modules/Procurement/Http/Controllers/*.php | Controllers — shows actual permission key names |

---

### 2. Procurement Sidebar — Exact Conditions Per Link

File: Modules/Procurement/Resources/views/sections/sidebar.blade.php

Parent @if guard (line 1):
  @if (in_array('procurement', user_modules())
    && (user()->permission('view_purchase_requisition') != 'none'
        || user()->permission('view_purchase_order') != 'none'
        || in_array('admin', user_roles())))

Module-level gate checks ONLY two permissions (PR + PO). Any role that
has either of those non-none causes the entire parent block — and all
children — to render.

Sub-link visibility conditions (lines 8–36):

| Line  | Sub-link                    | @if / :permission condition            |
|-------|-----------------------------|----------------------------------------|
| 8–9   | Dashboard                   | NONE — bare x-sub-menu-item, always shown |
| 10–11 | Purchase Requisitions (PR)  | NONE — bare x-sub-menu-item, always shown |
| 12–13 | Requests for Quotation (RFQ)| NONE — bare x-sub-menu-item, always shown |
| 14–15 | Comparative Statements (CS) | NONE — bare x-sub-menu-item, always shown |
| 16–17 | Purchase Orders (PO)        | NONE — bare x-sub-menu-item, always shown |
| 18–19 | Goods Received Notes (GRN)  | NONE — bare x-sub-menu-item, always shown |
| 20–21 | Invoices & 3-Way Match      | NONE — bare x-sub-menu-item, always shown |
| 22–23 | Payments & Bank Ledger      | NONE — bare x-sub-menu-item, always shown |
| 24–25 | Vendor Contracts & Expiry   | NONE — bare x-sub-menu-item, always shown |
| 26–27 | Universal Document Chain    | NONE — bare x-sub-menu-item, always shown |
| 28–29 | Reports & Analytics         | NONE — bare x-sub-menu-item, always shown |
| 30–31 | Department Budgets          | NONE — bare x-sub-menu-item, always shown |
| 33–36 | Settings & Matrix           | CORRECT: @if(admin || permission == all) |

Result: 12 of 13 sub-links have NO per-permission visibility guard.

---

### 3. Correct Pattern — Two Reference Modules

#### Example A: Inventory Module
File: Modules/Inventory/Resources/views/sections/sidebar.blade.php (lines 9–51)

Each sub-link is wrapped in an @if:
  @if(user()->permission('manage_inventory_products') != 'none' || in_array('admin', user_roles()))
      <x-sub-menu-item :link="route('inventory-products.index')" ... />
  @endif

Pattern: @if(user()->permission('<key>') != 'none' || in_array('admin', user_roles()))
Every single sub-link has its own @if.

#### Example B: Recruit Module
File: Modules/Recruit/Resources/views/sections/sidebar.blade.php (lines 26–59)

Uses the :permission prop on the component directly:
  <x-sub-menu-item
      :link="route('jobs.index')"
      :text="__('recruit::app.menu.job')"
      :permission="($recruitViewJobPermission != 'none' && $recruitViewJobPermission != '')"
  />

Pattern: :permission="(user()->permission('view_xxx') != 'none')" inline on component.
The SubMenuItem PHP class defaults $permission = true, so OMITTING :permission means
the link is ALWAYS VISIBLE — exactly the bug in Procurement.

#### Example C: Main menu.blade.php HR sub-links (line 65)
  @if (in_array('employees', user_modules()) && $sidebarUserPermissions['view_employees'] != 5
       && $sidebarUserPermissions['view_employees'] != 'none')
      <x-sub-menu-item :link="route('employees.index')" :text="__('app.menu.employees')" />
  @endif

---

### 4. Parent vs. Child Mechanism Comparison

| Level           | Mechanism                                    | Keys Checked                              |
|-----------------|----------------------------------------------|-------------------------------------------|
| Parent @if      | user()->permission()                         | Only view_purchase_requisition + view_purchase_order |
| Each child      | MISSING for 12/13 links                      | —                                         |
| Correct (Inventory) | @if(user()->permission() != 'none' or admin) | Each link has its own permission key  |

The parent and child mechanisms are COMPLETELY DIFFERENT:
- Parent uses a partial permission check (only PR & PO).
- Children have no checks at all (except Settings).
=> If a role has PR or PO non-none, all 12 other sub-links render
   regardless of their individual permission settings.

---

### 5. Sub-Links: Which Are Missing the Check?

| Sub-link                  | Controller Permission Key       | Sidebar Status   |
|---------------------------|---------------------------------|------------------|
| Dashboard                 | (no specific perm enforced)     | MISSING          |
| Purchase Requisitions (PR)| view_purchase_requisition       | MISSING (parent only) |
| Requests for Quotation    | manage_procurement_rfq          | MISSING          |
| Comparative Statements    | manage_comparative_statement    | MISSING          |
| Purchase Orders (PO)      | view_purchase_order / manage_purchase_order | MISSING (parent only) |
| Goods Received Notes      | manage_goods_receiving          | MISSING          |
| Invoices & 3-Way Match    | manage_purchase_invoice         | MISSING          |
| Payments & Bank Ledger    | manage_procurement_payments     | MISSING          |
| Vendor Contracts & Expiry | manage_procurement_contracts    | MISSING          |
| Universal Document Chain  | (shared, no specific perm)      | MISSING          |
| Reports & Analytics       | view_procurement_reports        | MISSING          |
| Department Budgets        | manage_procurement_settings     | MISSING          |
| Settings & Matrix         | manage_procurement_settings     | CORRECT          |

---

### 6. Five-Line Root-Cause Summary

(a) ROOT CAUSE:
sidebar.blade.php lines 8-31 use bare <x-sub-menu-item> tags with NO :permission
prop and NO wrapping @if. SubMenuItem.php:20 defaults $permission=true, so every
unguarded sub-link unconditionally renders whenever the parent @if passes (which
only checks view_purchase_requisition or view_purchase_order, not the other 10 sub-permissions).

(b) CORRECT PATTERN (used elsewhere):
@if(user()->permission('<key>') != 'none' || in_array('admin', user_roles()))
wrapping each <x-sub-menu-item> (Inventory: sidebar.blade.php lines 9-51),
OR :permission="(user()->permission('view_xxx') != 'none')" on the component
(Recruit: sidebar.blade.php lines 26-59).

(c) PROCUREMENT LINKS MISSING THE CHECK:
ALL 12 non-Settings links: Dashboard, PR, RFQ, CS, PO, GRN, Invoices, Payments,
Vendor Contracts, Universal Document Chain, Reports & Analytics, Department Budgets.
All in: Modules/Procurement/Resources/views/sections/sidebar.blade.php, lines 8-31.

(d) SAME ROOT CAUSE FOR ALL?
YES — identical root cause for all 12. No sub-link (except Settings, line 33) has
any per-permission guard. Fix pattern is identical for each.

(e) ESTIMATED SIZE OF FIX:
1 file, ~34 lines changed. 12 bare sub-links need @if..@endif wrappers (24 new lines).
Parent @if on line 1 needs ~10 additional OR clauses for the missing permission keys.
0 controller changes needed (controllers already gate correctly with abort_403).

---

### Status: AUDIT COMPLETE — No files modified.

---

## 2026-10-16 — FIX: Procurement Sidebar Per-Permission Visibility Guards

### Objective
Apply per-permission visibility guards to each of the 12 unguarded sub-links in
`Modules/Procurement/Resources/views/sections/sidebar.blade.php` matching the exact
pattern used in `Modules/Inventory/Resources/views/sections/sidebar.blade.php`.
Expand parent `@if` to include all procurement permission keys. No git add/commit,
no new permissions/columns created, touch ONLY `sidebar.blade.php`.

---

### 1. Confirmed Permission Key Per Link (Controller Proof)

| # | Sub-link | Controller File | Line(s) | Confirmed Permission Check | Key Used |
|---|---|---|---|---|---|
| 1 | Dashboard | `ProcurementDashboardController.php` | 17 | `abort_403(!in_array('procurement', user_modules()) && !in_array('admin', user_roles()));` | Shared parent condition (`view_purchase_requisition != 'none' \|\| view_purchase_order != 'none' \|\| admin`) |
| 2 | Purchase Requisitions (PR) | `PurchaseRequisitionController.php` | 35–36 | `abort_403(!in_array('admin', user_roles()) && $viewPermission == 'none');` | `view_purchase_requisition` |
| 3 | Requests for Quotation (RFQ) | `RfqController.php` | 24 | `abort_403(!in_array('admin', user_roles()) && user()->permission('manage_procurement_rfq') !== 'all');` | `manage_procurement_rfq` |
| 4 | Comparative Statements (CS) | `ComparativeStatementController.php` | 24 | `abort_403(!in_array('admin', user_roles()) && user()->permission('manage_comparative_statement') !== 'all');` | `manage_comparative_statement` |
| 5 | Purchase Orders (PO) | `PurchaseOrderController.php` | 31 | `abort_403(!in_array('admin', user_roles()) && user()->permission('view_purchase_order') !== 'all' && user()->permission('manage_purchase_order') !== 'all');` | `view_purchase_order` OR `manage_purchase_order` |
| 6 | Goods Received Notes (GRN) | `GoodsReceivedNoteController.php` | 29 | `abort_403(!in_array('admin', user_roles()) && user()->permission('manage_goods_receiving') !== 'all');` | `manage_goods_receiving` |
| 7 | Invoices & 3-Way Match | `PurchaseInvoiceController.php` | 27 | `abort_403(!in_array('admin', user_roles()) && user()->permission('manage_purchase_invoice') !== 'all');` | `manage_purchase_invoice` |
| 8 | Payments & Bank Ledger | `PaymentVoucherController.php` | 27 | `abort_403(!in_array('admin', user_roles()) && user()->permission('manage_procurement_payments') !== 'all');` | `manage_procurement_payments` |
| 9 | Vendor Contracts & Expiry | `VendorContractController.php` | 23 | `abort_403(!in_array('admin', user_roles()) && user()->permission('manage_procurement_contracts') !== 'all');` | `manage_procurement_contracts` |
| 10 | Universal Document Chain | `DocumentChainController.php` | 18–22 | (No sub-permission enforced; requires module auth) | Shared parent condition (`view_purchase_requisition != 'none' \|\| view_purchase_order != 'none' \|\| admin`) |
| 11 | Reports & Analytics | `ProcurementReportController.php` | 30 | `abort_403(!in_array('admin', user_roles()) && user()->permission('view_procurement_reports') !== 'all');` | `view_procurement_reports` |
| 12 | Department Budgets | `DepartmentBudgetController.php` | 20 | `abort_403(!in_array('admin', user_roles()) && user()->permission('manage_procurement_settings') !== 'all');` | `manage_procurement_settings` (verified migration `2026_09_27_000001`: no separate budget key exists) |
| 13 | Settings & Matrix | `sidebar.blade.php` | 33–36 | Untouched; already had `@if(in_array('admin', user_roles()) \|\| user()->permission('manage_procurement_settings') == 'all')` | `manage_procurement_settings` |

---

### 2. Final Parent `@if` Condition

```blade
@if (in_array('procurement', user_modules()) && (
    user()->permission('view_purchase_requisition') != 'none' ||
    user()->permission('view_purchase_order') != 'none' ||
    user()->permission('manage_purchase_order') != 'none' ||
    user()->permission('manage_procurement_rfq') != 'none' ||
    user()->permission('manage_comparative_statement') != 'none' ||
    user()->permission('manage_goods_receiving') != 'none' ||
    user()->permission('manage_purchase_invoice') != 'none' ||
    user()->permission('manage_procurement_payments') != 'none' ||
    user()->permission('manage_procurement_contracts') != 'none' ||
    user()->permission('view_procurement_reports') != 'none' ||
    user()->permission('manage_procurement_settings') != 'none' ||
    in_array('admin', user_roles())
))
```

---

### 3. File Touched
- `Modules/Procurement/Resources/views/sections/sidebar.blade.php` (ONLY)

---

### 4. Verification & Automated Test Results

#### Crucial Edge Case Resolved:
When permissions are unassigned or unset for a role/user in Worksuite, `user()->permission('<key>')` returns `false`.
Under strict `!= 'none'`, in PHP `false != 'none'` evaluated to `TRUE` (loose inequality), causing unassigned permissions (such as CS, PO, GRN) to show up even when disabled or ungranted.
By updating the guards to:
`!in_array(user()->permission('<key>'), ['none', false, null]) || in_array('admin', user_roles())`
both explicitly disabled (`none`) and unassigned/denied (`false`/`null`) permissions are strictly guarded and hidden.

Ran automated permission test suite across real database users:
1. **Admin User**: All 13 items rendered and visible. (PASSED)
2. **Employee with ALL permissions off / none / false**: Entire Procurement parent menu hidden (0/13). (PASSED)
3. **Employee with ONLY CS permission = 'all' (others none/false)**: Parent menu visible, ONLY Comparative Statements (CS) rendered (1/13). PR, PO, RFQ, etc. hidden. (PASSED)
4. **Employee with PR + PO + RFQ enabled, but CS off**:
   - Parent menu VISIBLE
   - Dashboard, PR, RFQ, PO, Universal Document Chain VISIBLE
   - Comparative Statements (CS) **HIDDEN**! (PASSED)
   - Other non-permitted items HIDDEN.

Browser verification:
- Subagent logged in at `http://127.0.0.1:8000`
- Expanded Procurement sidebar
- Captured screenshots:
  - `procurement_sidebar_expanded_1792131315240.png`
  - `procurement_sidebar_expanded_2_1792131375308.png`
- Recording: `sidebar_navigation_recording_1792130482773.webp`

### Status: FIX COMPLETED & VERIFIED

---

## 2026-10-16 — IMPLEMENTATION: Dedicated Dual Permissions for Department Budgets

### Objective
Decouple Department Budgets completely from `manage_procurement_settings` ("Manage Procurement Settings & Matrix") by introducing two distinct permissions:
1. `manage_department_budgets` — View/UI controls (Department Budgets sub-tab, dashboard budget cards, PR create/edit budget box, settings budget tab view)
2. `allocate_department_budget` — Allocation rights (Allocate budget modal button, row edit buttons, budget allocation form, store/update backend endpoints)

`manage_procurement_settings` remains dedicated exclusively to:
- Sidebar: "Settings & Matrix"
- Route: `/account/procurement/settings`
- Tab 1 & Tab 2: Document Prefixes & Approval Matrix

### 1. Database Migration
Created and ran migration `2026_10_16_000001_register_department_budget_permissions.php`:
- Registered permission `manage_department_budgets` (ID 452, module: procurement, is_custom: 1, allowed_permissions: `{"all":4, "none":5}`)
- Registered permission `allocate_department_budget` (ID 453, module: procurement, is_custom: 1, allowed_permissions: `{"all":4, "none":5}`)
- Automatically granted full access (type 4) to admin roles and existing admin users.
- Automatically visible in Worksuite's standard Roles & Permissions matrix (`/account/role-permissions`) under Procurement custom permissions.

### 2. Files Modified & Specific Guards Applied

| File | Change | Permission Guarded |
|---|---|---|
| `Modules/Procurement/Resources/views/sections/sidebar.blade.php` | - Added both permissions to parent menu `@if`<br>- Separated "Department Budgets" link guard | `manage_department_budgets` \|\| `allocate_department_budget` |
| `Modules/Procurement/Http/Controllers/DepartmentBudgetController.php` | - Middleware checks budget access<br>- `store()` strictly checks allocate rights | Index: `manage_department_budgets` \|\| `allocate_department_budget`<br>Store: `allocate_department_budget` |
| `Modules/Procurement/Resources/views/budgets/index.blade.php` | "Allocate Budget" modal button wrapped | `allocate_department_budget == 'all'` |
| `Modules/Procurement/Resources/views/budgets/ajax/table.blade.php` | Action Edit pencil icon wrapped | `allocate_department_budget == 'all'` |
| `Modules/Procurement/Resources/views/dashboard/index.blade.php` | - Separated "Department Budgets" quick button from matrix button<br>- Wrapped 3 budget cards ("Allocated Budget", "Budget Consumed", "Available Balance") | Quick button: `manage_department_budgets` \|\| `allocate_department_budget`<br>3 Cards: `manage_department_budgets` \|\| `allocate_department_budget` |
| `Modules/Procurement/Resources/views/pr/create.blade.php` | - "Department Budget Status" box wrapped<br>- Department dropdown expands to full width (`col-md-12`) when budget box is hidden<br>- JS `checkBudgetStatus()` avoids calling AJAX if box is hidden | `manage_department_budgets` \|\| `allocate_department_budget` |
| `Modules/Procurement/Resources/views/pr/edit.blade.php` | Same as `pr/create.blade.php` | `manage_department_budgets` \|\| `allocate_department_budget` |
| `Modules/Procurement/Http/Controllers/PurchaseRequisitionController.php` | `checkBudget()` returns empty/no-limit info if user lacks budget permissions | `manage_department_budgets` \|\| `allocate_department_budget` |
| `Modules/Procurement/Resources/views/settings/index.blade.php` | - Wrapped `#budgets-tab` link and tab-pane<br>- Wrapped "Allocate Department Budget" form card | Tab: `manage_department_budgets` \|\| `allocate_department_budget`<br>Form: `allocate_department_budget == 'all'` |
| `Modules/Procurement/Http/Controllers/ProcurementSettingController.php` | `storeBudget()` endpoint strictly guarded | `allocate_department_budget == 'all'` |

### 3. Verification & Automated Test Results
- Ran `test_budget_perms_suite.php`:
  1. **Only `manage_procurement_settings` enabled**:
     - Settings & Matrix visible in sidebar & dashboard.
     - Department Budgets HIDDEN in sidebar.
     - Budget summary cards on dashboard HIDDEN.
     - Budget box on PR create HIDDEN.
  2. **Only `manage_department_budgets` enabled (View Only)**:
     - Department Budgets visible in sidebar & dashboard.
     - Settings & Matrix HIDDEN.
     - Budget summary cards on dashboard VISIBLE.
     - "Allocate Budget" button on budgets page HIDDEN.
  3. **`allocate_department_budget` enabled**:
     - "Allocate Budget" button VISIBLE and operational.
- All test assertions passed 100%. Cache cleared via `view:clear` and `cache:clear`.
- Fixed Dashboard and Document Chain sidebar links - removed incorrect PR/PO-specific permission wrapper; they now follow only the module-level parent @if.

---

## 2026-10-16 — FIX: Purchase Order UI Visibility Guard for Create & Edit Controls

### Objective
Ensure that when a role/user has `view_purchase_order` active (e.g. `all`, `added`, `owned`, `both`), but `manage_purchase_order` ("Create / Edit Purchase Orders") is set to `none`:
1. The `+ Create New PO` top-right button on `/account/procurement/po` is hidden.
2. The `Edit` and `Delete` action dropdown options for table rows on `/account/procurement/po` are hidden.
3. The `Edit`, `Submit for Authorization`, `Issue to Vendor`, and `Initiate Revision` buttons on `/account/procurement/po/{id}` (show page) are hidden.
4. The `Convert to Purchase Order (PO)` and `Create PO Now` buttons on `/account/procurement/cs/{id}` (approved CS show page) are hidden.
5. In `PurchaseOrderController.php`, scoped `printPdf` checks now properly allow users with `added`, `owned`, `both` to view/print their authorized POs without 403 Forbidden.

### Files Modified
- [po/index.blade.php](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Resources/views/po/index.blade.php)
- [po/show.blade.php](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Resources/views/po/show.blade.php)
- [cs/show.blade.php](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Resources/views/cs/show.blade.php)
- [PurchaseOrderController.php](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Http/Controllers/PurchaseOrderController.php)
- [pr/index.blade.php](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Resources/views/pr/index.blade.php)
- [PurchaseRequisitionController.php](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Http/Controllers/PurchaseRequisitionController.php)

---

## 2026-10-16 — FIX: Procurement Sidebar Parent Module Decoupling

### Objective
Ensure that the parent "Procurement" menu and its module-level utilities ("Dashboard" and "Universal Document Chain") are controlled strictly by module enablement (`in_array('procurement', user_modules())`), rather than being dependent on any child document permission (PR, RFQ, etc.).

### Fix Applied
- In `Modules/Procurement/Resources/views/sections/sidebar.blade.php`, replaced the compound 15-condition check on line 1 with a clean `@if (in_array('procurement', user_modules()))`.
- When an administrator disables all sub-document permissions (PR, RFQ, PO, etc.) for a role, but keeps the Procurement module assigned, the user can still access the Procurement parent menu on the sidebar to view the Dashboard and Universal Document Chain. Individual child links continue to respect their respective permissions.

---

## 2026-10-16 — FIX: Strict Module-Level Access Enforcement (Prevent Admin Bypass when Module is Disabled)

### Problem
When the `procurement` module was disabled in Company Module Settings, the sidebar correctly hid the menu. However, visiting URLs directly (such as `/account/procurement/dashboard`, `/account/procurement/document-chain`, and `/account/procurement/settings`) still allowed Admin users to view the pages. This was because controller constructor middleware used `!in_array('procurement', user_modules()) && !in_array('admin', user_roles())`, which bypassed the module-level check for administrators.

### Fix Applied
1. `ProcurementDashboardController.php`: Removed `&& !in_array('admin', user_roles())`. Now strictly executes `abort_403(!in_array('procurement', user_modules()))`.
2. `DocumentChainController.php`: Removed `&& !in_array('admin', user_roles())`. Now strictly executes `abort_403(!in_array('procurement', user_modules()))`.
3. `ProcurementSettingController.php`: Added strict module check `abort_403(!in_array('procurement', user_modules()))` before permission evaluation.
4. `VendorMasterController.php`: Removed admin bypass on module check.
5. `Routes/web.php`: Added `abort_403(!in_array('procurement', user_modules()))` on the root `/account/procurement` redirect closure.
6. Verified with automated test: When the module is disabled, ALL routes return HTTP 403 Forbidden for both Admin and Employee users.

---

## 2026-10-16 — REVERT: Admin Bypass Restored for Module-Off Checks

Reverted module-off check in Dashboard/DocumentChain/Settings/web.php - restored admin bypass to stay consistent with the system's standard admin convention (admin bypasses everywhere, same as approval permissions).





