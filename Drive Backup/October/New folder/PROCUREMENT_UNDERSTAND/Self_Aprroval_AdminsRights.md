# Comprehensive Audit & Verification Report: Self-Approval, Admin Privileges & Roles/Permissions

**Target Module:** Procurement (`Modules/Procurement`)  
**Project Base:** Worksuite ERP (Laravel)  
**Document Purpose:** Complete audit and verification report for architectural compliance, confirming Worksuite built-in RBAC conventions, identifying custom deviations in Procurement, and detailing the precise fix blueprint for review.  
**Auditor / Verification Date:** October 2026  

---

## 1. Executive Summary & Verification Objective

The project lead raised a critical architectural concern:
> *"In Worksuite, an Admin (`in_array('admin', user_roles())`) has ALL rights everywhere in the system. Nothing in Procurement may block or restrict an Admin from approving documents (including their own PRs/POs or matrix steps). Non-admin employees must be governed strictly by the permissions assigned to them via the system's built-in Roles & Permissions screen."*

This audit rigorously inspects:
1. How Worksuite defines and enforces **Admin rights** and **Permissions** across all non-procurement core and custom modules.
2. How the Procurement module currently handles permissions, and **why an Admin is currently blocked**.
3. Whether Procurement's permissions are registered in the system's standard Roles & Permissions interface.
4. The exact **surgical blueprint** to align Procurement with Worksuite standards while preserving segregation-of-duties (D1/D2) and approval matrices for non-admin employees.

---

## 2. Standard Worksuite Roles & Permissions Conventions (System Audit)

### 2.1 The Standard Admin Check
Across the entire application (`app/` and non-procurement `Modules/`), the canonical method to verify an Administrator is:
```php
in_array('admin', user_roles())
```
* **Helper Definition:** Defined in [`app/Helper/start.php:64-80`](file:///c:/wamp64/www/pms_badar/app/Helper/start.php#L64-L80). It reads active user roles from the session/database and caches them as an array of role names (`['admin']`, `['employee']`, `['client']`).
* **Superuser Rule:** An Admin user is the superuser of the company. In Worksuite's architecture, an Admin is **never restricted** by operational guards.

### 2.2 The Standard Permission Check
Worksuite permissions are evaluated via:
```php
user()->permission('permission_name')
```
* **Model Implementation:** Defined in [`app/Models/User.php:914-927`](file:///c:/wamp64/www/pms_badar/app/Models/User.php#L914-L927).
* **Return Values:** Returns a string corresponding to `permission_types.name`:
  * `'all'` (Type ID 4) – Unrestricted access across the company.
  * `'added'` (Type ID 1) – Restricted to records created/added by the user.
  * `'owned'` (Type ID 2) – Restricted to records assigned to or owned by the user.
  * `'both'` (Type ID 3) – Allowed if user either added or owns the record.
  * `'none'` (Type ID 5) – Completely forbidden.

### 2.3 Five Concrete Real-World Examples from NON-Procurement Code

1. **Leave Approval & Self-Approval Guard:**
   * **File:** [`app/Http/Controllers/LeaveController.php:832, 837`](file:///c:/wamp64/www/pms_badar/app/Http/Controllers/LeaveController.php#L832)
   * **Code:**
     ```php
     $hasGlobalPermission = (user()->permission('approve_or_reject_leaves') == 'all');
     $canApproveReject = $hasGlobalPermission || ($isReportingManager && $leave->user_id != user()->id && $reportingPermission != 'cannot-approve');
     abort_403(!$canApproveReject);
     ```
   * **Verification:** The self-approval block (`$leave->user_id != user()->id`) **strictly applies only to regular reporting managers**. If a user has global permission (`'all'`, which Admin holds by default), the check evaluates to `true` immediately via short-circuit `||`. Admin is never blocked from approving.

2. **Expense Approval:**
   * **File:** [`app/Http/Controllers/ExpenseController.php:52, 167-168`](file:///c:/wamp64/www/pms_badar/app/Http/Controllers/ExpenseController.php#L52)
   * **Code:**
     ```php
     abort_403(user()->permission('approve_expenses') != 'all');
     $expense->status = 'approved';
     $expense->approver_id = user()->id;
     ```
   * **Verification:** Straightforward permission gate. There is no artificial block preventing an Admin/holder from approving an expense they submitted.

3. **Roles & Permissions Management Screen:**
   * **File:** [`app/Http/Controllers/RolePermissionController.php:40`](file:///c:/wamp64/www/pms_badar/app/Http/Controllers/RolePermissionController.php#L40)
   * **Code:**
     ```php
     $this->roles = Role::withCount('users')
         ->where('name', '<>', 'admin')
         ->orderBy('id', 'asc')
         ->get();
     ```
   * **Verification:** The Admin role is **deliberately excluded from being edited** on the Roles & Permissions screen because Admin has full rights hardwired across the platform.

4. **Inventory Stock-Out (HOD & Store Approvals):**
   * **File:** [`Modules/Inventory/Http/Controllers/InventoryStockOutController.php:221, 233`](file:///c:/wamp64/www/pms_badar/Modules/Inventory/Http/Controllers/InventoryStockOutController.php#L221)
   * **Code:**
     ```php
     $this->canApproveHod = user()->permission('approve_inventory_stock_out') === 'all' || in_array('admin', user_roles());
     abort_403(user()->permission('approve_inventory_stock_out') !== 'all' && !in_array('admin', user_roles()));
     ```
   * **Verification:** Even when a step is labeled "HOD Approval", Admin is explicitly permitted via `|| in_array('admin', user_roles())`.

5. **GatePass Approvals:**
   * **File:** [`Modules/GatePass/Http/Controllers/GatePassApprovalController.php:25`](file:///c:/wamp64/www/pms_badar/Modules/GatePass/Http/Controllers/GatePassApprovalController.php#L25)
   * **Code:**
     ```php
     abort_403(!in_array('admin', user_roles()) && (user()->permission('approve_gate_pass') == 'none' || !user()->permission('approve_gate_pass')));
     ```
   * **Verification:** Standard `!in_array('admin', user_roles())` bypass is present on all state transitions.

---

## 3. Procurement Module Audit: Where and Why Admin is Blocked

### 3.1 The Architectural Disconnect
In the Procurement module controllers (`PurchaseRequisitionController`, `PurchaseOrderController`, etc.), the route-level permission checks **do follow** the standard pattern:
```php
// Example: PurchaseRequisitionController.php:388
abort_403(!in_array('admin', user_roles()) && user()->permission('approve_purchase_requisition') == 'none');
```
However, immediately after passing this route gate, the controllers delegate approval execution to [`Modules/Procurement/Services/ProcurementApprovalService.php`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Services/ProcurementApprovalService.php).

Inside this service, **the Admin check was completely omitted**. Raw user IDs and role IDs were checked directly, causing the service to return a fatal error message.

### 3.2 Exact Block Locations in Code

| Block Type | File & Line | Current Problematic Code | Impact on Admin |
|---|---|---|---|
| **D1: Creator Self-Approval** | [`ProcurementApprovalService.php:49-51`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Services/ProcurementApprovalService.php#L49-L51) | `if ($creatorId && (int)$creatorId === (int)$user->id)` | If Admin created/requested the PR/PO/CS/Invoice/Payment, Admin receives `"Self-approval is forbidden..."` error popup. |
| **D2: Multi-Step Repeat Approval** | [`ProcurementApprovalService.php:54-63`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Services/ProcurementApprovalService.php#L54-L63) | `if ($hasApprovedPriorStep)` | If Admin approved Step 1, Admin is blocked from approving Step 2 with `"Single-step restriction (D2)..."`. |
| **Matrix Designated Approver** | [`ProcurementApprovalService.php:87-101`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Services/ProcurementApprovalService.php#L87-L101) | `if ((int)$user->id !== (int)$step->approver_user_id)` and `if (!in_array($step->approver_role_id, $userRoleIds))` | If a matrix step specifies a designated user or role (e.g. HOD), Admin is blocked with `"Unauthorized: Step requires approval from designated..."`. |
| **Visual Warning Note in Views** | 5 Show Blade views (PR, PO, CS, Invoice, Payment) | `@if($doc->creator == user()->id)` | Shows muted notice: *"You created this document, so another approver must approve it."* even to Admin. |

---

## 4. Roles & Permissions Verification (UI & Database)

### 4.1 Are Procurement Permissions Registered in the System?
**YES, 100%.**
* Migration [`2026_09_27_000001_register_procurement_module_and_permissions.php`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Database/Migrations/2026_09_27_000001_register_procurement_module_and_permissions.php) registered:
  * `view_purchase_requisition`, `add_purchase_requisition`, `edit_purchase_requisition`, `delete_purchase_requisition`, `approve_purchase_requisition`
  * `manage_procurement_rfq`, `manage_vendor_quotations`
  * `manage_comparative_statement`, `approve_comparative_statement`
  * `view_purchase_order`, `manage_purchase_order`, `approve_purchase_order`
  * `manage_goods_receiving`, `manage_quality_inspection`
  * `manage_purchase_invoice`, `manage_procurement_payments`
  * `manage_procurement_contracts`, `view_procurement_reports`, `manage_procurement_settings`
* Migration [`2026_09_30_000007_add_approve_procurement_payment_permission.php`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Database/Migrations/2026_09_30_000007_add_approve_procurement_payment_permission.php) registered:
  * `approve_procurement_payment`
* All entries are registered with `is_custom = 1` linked to `module_name = 'procurement'`.

### 4.2 Do they appear on the Roles & Permissions screen?
**YES.**
In [`RolePermissionController.php:137`](file:///c:/wamp64/www/pms_badar/app/Http/Controllers/RolePermissionController.php#L137), Worksuite queries:
```php
Module::with('permissions')->where('module_name', '<>', 'messages')->get();
```
When an administrator manages the `employee` role (or any custom role) via the Worksuite UI, the `procurement` section appears with all toggle permissions. An administrator can grant approval rights to any employee (e.g., an HOD) directly from the UI without any code changes.

---

## 5. Custom Procurement Settings & Approval Matrix (Clarification)

### 5.1 What are the custom elements?
1. **`ProcurementSetting` Table:** Stores company document prefixes (`PR-`, `PO-`), numbering digits, and feature toggles (`strict_3way_matching`, `budget_check_enabled`). This is standard configuration and does not conflict with RBAC.
2. **`ProcurementApprovalMatrix` Table:** Multi-step approval routing based on monetary thresholds (`min_amount`, `max_amount`, `step_order`, `approver_role_id`, `approver_user_id`).
3. **`PROCUREMENT_ALLOW_SELF_APPROVAL` env flag:** A global override flag in `.env`.

### 5.2 Do we need to eliminate the Approval Matrix?
**NO.** The Approval Matrix is a standard, valuable enterprise ERP feature that controls financial threshold escalations.  
The only change required is that **Admin must be allowed to bypass specific designated approver gates**, while **non-admin employees remain bound by the matrix steps and their designated assignments**.

---

## 6. Implementation Blueprint (The Surgical Fix)

The fix is minimal, safe, and touches only `Modules/Procurement` and documentation.

### 6.1 Backend Fix: `Modules/Procurement/Services/ProcurementApprovalService.php`

#### A. In `checkSelfApproval()`:
Add Admin bypass at the start of the method, and refine the D1 error message for non-admins:
```php
// At line 28 of ProcurementApprovalService.php
// 1. Admin superuser bypass (Worksuite universal convention)
if (in_array('admin', user_roles())) {
    return null;
}

// 2. Configurable env override
$allowSelf = env('PROCUREMENT_ALLOW_SELF_APPROVAL', false);
if ($allowSelf) {
    return null;
}

// ... creatorId detection ...

// 3. D1: Self-approval prevention for non-admin users
if ($creatorId && (int)$creatorId === (int)$user->id) {
    return "You created or requested this document, so you cannot approve it. Please ask your department HOD or another authorised approver to approve it.";
}

// 4. D2: Single-step restriction for non-admin users
if ($hasApprovedPriorStep) {
    return "Single-step restriction (D2): You have already approved a step on this {$docType} document.";
}
```

#### B. In `checkMatrixApprover()`:
Add Admin bypass at the start of the method:
```php
// At line 85 of ProcurementApprovalService.php
// Admin superuser bypass
if (in_array('admin', user_roles())) {
    return null;
}

// Designated approver checks remain 100% active for non-admins
if (!empty($step->approver_user_id)) {
    if ((int)$user->id !== (int)$step->approver_user_id) {
        $designatedName = $step->approverUser ? $step->approverUser->name : "User #{$step->approver_user_id}";
        return "Unauthorized: Step {$step->step_order} requires approval from designated user '{$designatedName}'.";
    }
}
if (!empty($step->approver_role_id)) {
    $userRoleIds = $user->roles->pluck('id')->toArray();
    if (!in_array($step->approver_role_id, $userRoleIds)) {
        $designatedRole = $step->approverRole ? $step->approverRole->display_name : "Role #{$step->approver_role_id}";
        return "Unauthorized: Step {$step->step_order} requires approval from role '{$designatedRole}'.";
    }
}
```

---

### 6.2 Frontend Fix: Show Blade Views (Button Visibility & Notice)
Across 5 views:
* `Modules/Procurement/Resources/views/pr/show.blade.php:40`
* `Modules/Procurement/Resources/views/po/show.blade.php:39`
* `Modules/Procurement/Resources/views/cs/show.blade.php:34`
* `Modules/Procurement/Resources/views/invoices/show.blade.php:35`
* `Modules/Procurement/Resources/views/payments/show.blade.php:32`

**Change:**
Hide the warning note for Admin:
```blade
{{-- Hide creator notice if user is admin --}}
@if(!in_array('admin', user_roles()) && ($pr->requester_id == user()->id || $pr->added_by == user()->id))
    <small class="text-muted mr-2 align-self-center f-12 font-italic">
        <i class="bi bi-info-circle mr-1"></i>You created this document, so another approver must approve it.
    </small>
@endif
```
**User Experience Result:**
* **Admin:** Button is always visible when pending approval; warning line is hidden; approval completes successfully.
* **Non-admin Creator with approval permission:** Warning line is shown; if clicked, polite refusal message shows; or button can be hidden if user is non-admin creator.
* **Non-admin Approver (not creator):** Button is visible; warning line is hidden; approval proceeds normally through matrix.

---

### 6.3 Test Suite & Environment Verification

* **Audit of `phpunit.xml`:**
  Lines 24–25 have the SQLite in-memory database **commented out**:
  ```xml
  <!-- <server name="DB_CONNECTION" value="sqlite"/> -->
  <!-- <server name="DB_DATABASE" value=":memory:"/> -->
  ```
* **Audit of `.env.testing`:**
  Does **not exist**.
* **Safety Mandate:** Running `php artisan test` connects to the **live active MySQL database**. Therefore, tests **MUST NOT BE RUN** via CLI.
* **Test File Update:** [`tests/Feature/Phase4RbacAndApprovalsTest.php`](file:///c:/wamp64/www/pms_badar/tests/Feature/Phase4RbacAndApprovalsTest.php) will be updated strictly in code to assert that Admin passes D1/D2/Matrix, while non-admin creators remain blocked.

---

## 7. Final 5-Line Verification Summary

1. **Standard Admin Check:** Always use `in_array('admin', user_roles())`, which is Worksuite's universal convention across all modules.
2. **What to bypass for Admin:** Bypass D1 (creator self-approval), D2 (multi-step repeat approval), and Matrix designated-approver checks completely for users with `'admin'` role.
3. **What must stay for Non-Admins:** D1, D2, and Matrix designated approver checks remain 100% enforced for non-admin employees holding the approval permission.
4. **Risk Assessment:** Zero risk. In Worksuite, Admins already possess superuser privilege; unblocking them prevents operational deadlocks when designated approvers are on leave.
5. **Preservation of System Integrity:** No database migrations, no schema changes, no new roles, and no changes to core Worksuite files are needed.

---

## 8. Granular Action Permissions & Creator Message Standardization (12 Oct 2026)

### 8.1 Distinct Permissions per Action
Approve, Reject, and Send Back have been separated into distinct permissions across all 5 document types (31 total permissions):
* **PR:** `approve_purchase_requisition`, `reject_purchase_requisition`, `sendback_purchase_requisition`
* **CS:** `approve_comparative_statement`, `reject_comparative_statement`, `sendback_comparative_statement`
* **PO:** `approve_purchase_order`, `reject_purchase_order`, `sendback_purchase_order`
* **Invoice:** `approve_purchase_invoice`, `reject_purchase_invoice`, `sendback_purchase_invoice`
* **Payment:** `approve_procurement_payment`, `reject_procurement_payment`, `sendback_procurement_payment`

### 8.2 Standardized Creator Message
The creator self-approval message in `ProcurementApprovalService.php` and on all `show.blade.php` views is standardized to:
`"You created this document. Ask your HOD or another approver to act on it."`

### 8.3 Independent Button Evaluation Rules
* Buttons render independently: A user can see `Approve` without `Reject`, or `Reject` without `Approve`.
* If a non-admin user holds the action's permission but created the document:
  - The action button is hidden.
  - A single message is displayed: `"You created this document. Ask your HOD or another approver to act on it."`
* If a user lacks the action's permission:
  - The action button is hidden.
  - No message is displayed.
* Admin bypasses all creator restrictions and sees all permitted buttons unconditionally.

