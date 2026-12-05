# Demand Request & Procurement Permission Defaults — Audit Report

**Scope:** Audit only (no code, DB, or seeder changes applied).  
**Project:** `pms_badar` (Worksuite Laravel).  
**Date:** 2026-12-05

---

## 1. Worksuite Baseline Pattern (Core Modules)

In Worksuite, permissions and their role defaults are managed through a centralized, two-layer pattern:

### 1.1 Schema & Permission Types
- **`modules`** & **`permissions`** tables: populated by `database/seeders/ModulePermissionSeeder.php` from `app/Models/Module.php` (`Module::MODULE_LIST`).
- **`permission_types`** table:
  - `1` = `added`
  - `2` = `owned`
  - `3` = `both` (added + owned)
  - `4` = `all`
  - `5` = `none`
- **`permission_role`** table: stores `(role_id, permission_id, permission_type_id)` per role.
- **`user_permissions`** table: stores per-user effective permissions synced from `permission_role` via `App\Models\User::assignUserRolePermission()` and `insertUserRolePermission()` (`app/Models/User.php:968-1022`).

### 1.2 Role Defaults Definition
- **Admin:** Always receives `all` (`4`) for every permission in `Permission::all()`.
- **Employee:** Defaults to `none` (`5`) for all permissions, then selectively overridden by `App\Models\PermissionRole::employeeRolePermissions()` (`app/Models/PermissionRole.php:49`).
- **Client:** Defaults to `none` (`5`) for all permissions, then selectively overridden by `App\Models\PermissionRole::clientRolePermissions()` (`app/Models/PermissionRole.php`).

### 1.3 Core Module Examples (`PermissionRole::employeeRolePermissions()`)
| Module | Permission | Admin | Employee Default | Client Default | Source |
| :--- | :--- | :--- | :--- | :--- | :--- |
| **Tasks** | `add_tasks` | `all` (4) | `added` (1) | `none` (5) | `app/Models/PermissionRole.php:67` |
| **Tasks** | `view_tasks` | `all` (4) | `both` (3) | `owned` (2) | `app/Models/PermissionRole.php:68, 152` |
| **Tasks** | `edit_tasks` | `all` (4) | `added` (1) | `none` (5) | `app/Models/PermissionRole.php:69` |
| **Tasks** | `delete_tasks` | `all` (4) | `added` (1) | `none` (5) | `app/Models/PermissionRole.php:70` |
| **Leaves** | `add_leave` | `all` (4) | `added` (1) | `none` (5) | `app/Models/PermissionRole.php:103` |
| **Leaves** | `view_leave` | `all` (4) | `both` (3) | `none` (5) | `app/Models/PermissionRole.php:104` |
| **Leaves** | `view_leaves_taken` | `all` (4) | `all` (4) | `none` (5) | `app/Models/PermissionRole.php:105` |
| **Expenses** | `add_expenses` | `all` (4) | `added` (1) | `none` (5) | `app/Models/PermissionRole.php:120` |
| **Expenses** | `view_expenses` | `all` (4) | `both` (3) | `none` (5) | `app/Models/PermissionRole.php:121` |
| **Expenses** | `edit_expenses` | `all` (4) | `added` (1) | `none` (5) | `app/Models/PermissionRole.php:122` |
| **Expenses** | `delete_expenses` | `all` (4) | `added` (1) | `none` (5) | `app/Models/PermissionRole.php:123` |

### 1.4 Where Defaults Are Applied
- **New Company Creation:** `App\Observers\CompanyObserver::roles($company)` (`app/Observers/CompanyObserver.php:495-526`) creates `admin`, `employee`, and `client` roles, then calls `RolePermissionController::rolePermissionInsert($allPermissions, $adminRole->id, 'all')` and `RolePermissionController::permissionRole($allPermissions, 'employee'|'client', $company->id)` (`app/Http/Controllers/RolePermissionController.php:344-405`).
- **Seeding:** `Database\Seeders\EmployeePermissionSeeder::insertUserRolePermission($companyId)` (`database/seeders/EmployeePermissionSeeder.php:34-137`) runs the exact same logic.

---

## 2. Comparison: Demand Request & Procurement vs. Worksuite Pattern

### 2.1 Demand Request (`2026_10_21_000004_register_demand_request_permissions.php`)
| Permission Name | Admin (Seeded) | Employee (Seeded Today) | Client (Seeded) | Worksuite Pattern (Employee) | Mismatch? |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `view_demand_request` | `all` (4) | `all` (4) | Not seeded (`none`) | `both` (3) or `added` (1) | **Yes** |
| `add_demand_request` | `all` (4) | `all` (4) | Not seeded (`none`) | `added` (1) (or `all` if binary) | **Yes** (binary `all`/`none` instead of `added`) |
| `edit_demand_request` | `all` (4) | `all` (4) | Not seeded (`none`) | `added` (1) | **Yes** |
| `delete_demand_request` | `all` (4) | `all` (4) | Not seeded (`none`) | `added` (1) | **Yes** |
| `approve_demand_request` | `all` (4) | `none` (5) (HOD: `all`) | Not seeded (`none`) | `none` (5) | No |
| `reject_demand_request` | `all` (4) | `none` (5) (HOD: `all`) | Not seeded (`none`) | `none` (5) | No |
| `send_back_demand_request` | `all` (4) | `none` (5) (HOD: `all`) | Not seeded (`none`) | `none` (5) | No |
| `issue_demand_request` | `all` (4) | `none` (5) | Not seeded (`none`) | `none` (5) | No |

### 2.2 Purchase Requisition (PR) (`2026_09_27_000001`, `2026_10_12_000001`)
| Permission Name | Admin (Seeded) | Employee (Seeded Today) | Client (Seeded) | Worksuite Pattern (Employee) | Mismatch? |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `view_purchase_requisition` | `all` (4) | Not seeded (`none`) | Not seeded (`none`) | `both` (3) or `none` (5) | No (if restricted to procurement/HOD) |
| `add_purchase_requisition` | `all` (4) | Not seeded (`none`) | Not seeded (`none`) | `none` (5) | No |
| `edit_purchase_requisition` | `all` (4) | Not seeded (`none`) | Not seeded (`none`) | `none` (5) | No |
| `delete_purchase_requisition` | `all` (4) | Not seeded (`none`) | Not seeded (`none`) | `none` (5) | No |
| `approve_purchase_requisition` | `all` (4) | Not seeded (`none`) | Not seeded (`none`) | `none` (5) | No |
| `reject_purchase_requisition` | `all` (4) | Not seeded (`none`) | Not seeded (`none`) | `none` (5) | No |
| `sendback_purchase_requisition` | `all` (4) | Not seeded (`none`) | Not seeded (`none`) | `none` (5) | No |

### 2.3 RFQ & Vendor Quotations (`2026_09_27_000001`)
| Permission Name | Admin (Seeded) | Employee (Seeded Today) | Client (Seeded) | Worksuite Pattern (Employee) | Mismatch? |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `manage_procurement_rfq` | `all` (4) | Not seeded (`none`) | Not seeded (`none`) | `none` (5) | No |
| `manage_vendor_quotations` | `all` (4) | Not seeded (`none`) | Not seeded (`none`) | `none` (5) | No |

### 2.4 Comparative Statement (CS) (`2026_09_27_000001`, `2026_10_12_000001`)
| Permission Name | Admin (Seeded) | Employee (Seeded Today) | Client (Seeded) | Worksuite Pattern (Employee) | Mismatch? |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `manage_comparative_statement` | `all` (4) | Not seeded (`none`) | Not seeded (`none`) | `none` (5) | No |
| `approve_comparative_statement` | `all` (4) | Not seeded (`none`) | Not seeded (`none`) | `none` (5) | No |
| `reject_comparative_statement` | `all` (4) | Not seeded (`none`) | Not seeded (`none`) | `none` (5) | No |
| `sendback_comparative_statement` | `all` (4) | Not seeded (`none`) | Not seeded (`none`) | `none` (5) | No |

### 2.5 Purchase Order (PO) (`2026_09_27_000001`, `2026_10_12_000001`)
| Permission Name | Admin (Seeded) | Employee (Seeded Today) | Client (Seeded) | Worksuite Pattern (Employee) | Mismatch? |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `view_purchase_order` | `all` (4) | Not seeded (`none`) | Not seeded (`none`) | `none` (5) | No |
| `manage_purchase_order` | `all` (4) | Not seeded (`none`) | Not seeded (`none`) | `none` (5) | No |
| `approve_purchase_order` | `all` (4) | Not seeded (`none`) | Not seeded (`none`) | `none` (5) | No |
| `reject_purchase_order` | `all` (4) | Not seeded (`none`) | Not seeded (`none`) | `none` (5) | No |
| `sendback_purchase_order` | `all` (4) | Not seeded (`none`) | Not seeded (`none`) | `none` (5) | No |

### 2.6 GRN & Quality Inspection (QC) (`2026_09_27_000001`)
| Permission Name | Admin (Seeded) | Employee (Seeded Today) | Client (Seeded) | Worksuite Pattern (Employee) | Mismatch? |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `manage_goods_receiving` | `all` (4) | Not seeded (`none`) | Not seeded (`none`) | `none` (5) | No |
| `manage_quality_inspection` | `all` (4) | Not seeded (`none`) | Not seeded (`none`) | `none` (5) | No |

### 2.7 Invoices & Payments (`2026_09_27_000001`, `2026_09_30_000007`, `2026_10_12_000001`)
| Permission Name | Admin (Seeded) | Employee (Seeded Today) | Client (Seeded) | Worksuite Pattern (Employee) | Mismatch? |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `manage_purchase_invoice` | `all` (4) | Not seeded (`none`) | Not seeded (`none`) | `none` (5) | No |
| `approve_purchase_invoice` | `all` (4) | Not seeded (`none`) | Not seeded (`none`) | `none` (5) | No |
| `reject_purchase_invoice` | `all` (4) | Not seeded (`none`) | Not seeded (`none`) | `none` (5) | No |
| `sendback_purchase_invoice` | `all` (4) | Not seeded (`none`) | Not seeded (`none`) | `none` (5) | No |
| `manage_procurement_payments` | `all` (4) | Not seeded (`none`) | Not seeded (`none`) | `none` (5) | No |
| `approve_procurement_payment` | `all` (4) | Not seeded (`none`) | Not seeded (`none`) | `none` (5) | No |
| `reject_procurement_payment` | `all` (4) | Not seeded (`none`) | Not seeded (`none`) | `none` (5) | No |
| `sendback_procurement_payment` | `all` (4) | Not seeded (`none`) | Not seeded (`none`) | `none` (5) | No |

### 2.8 Vendor Contracts, Budgets, Reports, Settings (`2026_09_27_000001`, `2026_10_16_000001`)
| Permission Name | Admin (Seeded) | Employee (Seeded Today) | Client (Seeded) | Worksuite Pattern (Employee) | Mismatch? |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `manage_procurement_contracts` | `all` (4) | Not seeded (`none`) | Not seeded (`none`) | `none` (5) | No |
| `manage_department_budgets` | `all` (4) | Not seeded (`none`) | Not seeded (`none`) | `none` (5) | No |
| `allocate_department_budget` | `all` (4) | Not seeded (`none`) | Not seeded (`none`) | `none` (5) | No |
| `view_procurement_reports` | `all` (4) | Not seeded (`none`) | Not seeded (`none`) | `none` (5) | No |
| `manage_procurement_settings` | `all` (4) | Not seeded (`none`) | Not seeded (`none`) | `none` (5) | No |

---

## 3. Root Cause Analysis

1. **Hardcoded `default_employee => 4` (`all`) in Migration:**  
   In `Modules/Procurement/Database/Migrations/2026_10_21_000004_register_demand_request_permissions.php` (lines 25-48), `view_demand_request`, `add_demand_request`, `edit_demand_request`, and `delete_demand_request` explicitly set `'default_employee' => 4` (`all`). The migration then loops over all existing `employee` roles and `employee` users and writes `permission_type_id = 4` into `permission_role` and `user_permissions` (lines 129-157).
2. **Bypassing `PermissionRole::employeeRolePermissions()`:**  
   None of the Procurement or Demand Request permissions are registered in `App\Models\PermissionRole::employeeRolePermissions()` (`app/Models/PermissionRole.php`) or `App\Models\Module::MODULE_LIST` (`app/Models/Module.php`).
3. **Existing vs. New Companies/Roles:**  
   - **Existing companies/users (at migration time):** Received `4` (`all`) for DR `view/add/edit/delete` directly from the migration.
   - **New companies/roles (created later via `CompanyObserver::roles()` or `EmployeePermissionSeeder`):** `admin` gets `all` (4), while `employee` and `client` get `none` (5) for **all** Procurement & DR permissions because they are absent from `PermissionRole::employeeRolePermissions()`.

---

## 4. Edit vs. Delete Separation & Backend Enforcement

- **Demand Request (DR):** `edit_demand_request` and `delete_demand_request` are **two separate permissions**.
  - **Backend Enforcement:** `Modules/Procurement/Http/Controllers/DemandRequestController.php` enforces them separately:
    - `edit()` (lines 181-189) and `update()` (lines 202-210) check `user()->permission('edit_demand_request')`, `isCreator(user())`, and `status in ['draft', 'sent_back']`.
    - `destroy()` (lines 279-288) checks `user()->permission('delete_demand_request')`, `isCreator(user())`, and `status in ['draft', 'sent_back']`.
- **Purchase Requisition (PR):** `edit_purchase_requisition` and `delete_purchase_requisition` are **two separate permissions**, enforced separately in `Modules/Procurement/Http/Controllers/PurchaseRequisitionController.php` (lines 199-242 for edit/update; line 427 for destroy).
- **RFQ:** Uses a **single combined permission** `manage_procurement_rfq`, enforced in `Modules/Procurement/Http/Controllers/RfqController.php` (line 26).

---

## 5. Draft Flow When `edit_demand_request = none` and `delete_demand_request = none`

Assuming `add_demand_request` is not `none`:
- **Create & Save Draft:** **Allowed.** `store()` (`DemandRequestController.php:156`) only checks `add_demand_request`.
- **Submit Existing Draft:** **Allowed.** `submit()` (`DemandRequestController.php:295-303`) only checks `isCreator(user())` and `status in ['draft', 'sent_back']`; it does **not** check `edit_demand_request`.
- **Re-edit Own Draft / Sent-Back DR:** **Blocked (403).** `edit()` and `update()` (`DemandRequestController.php:183, 204`) abort with 403 when `edit_demand_request` is `none`.
- **Delete Own Draft / Sent-Back DR:** **Blocked (403).** `destroy()` (`DemandRequestController.php:281`) aborts with 403 when `delete_demand_request` is `none`.

---

## 6. Proposed Minimal Fix Plan (Not Applied)

1. **Register Employee Defaults in `PermissionRole::employeeRolePermissions()`** (`app/Models/PermissionRole.php`):
   - Add `view_demand_request => PermissionType::BOTH` (or `ADDED`), `add_demand_request => PermissionType::ADDED`, `edit_demand_request => PermissionType::ADDED`, `delete_demand_request => PermissionType::ADDED` (matching `tasks` and `expenses`).
   - This ensures **new companies/roles** created via `CompanyObserver::roles()` or `EmployeePermissionSeeder` get `added`/`both` instead of `none`.
2. **Add a Corrective Migration** for existing companies/users:
   - Update `permission_role` (for `employee` roles) and `user_permissions` (for `employee` users who are not admins) where `edit_demand_request` / `delete_demand_request` / `view_demand_request` are currently `4` (`all`) to `1` (`added`) / `3` (`both`).
   - Keep `approve_demand_request`, `reject_demand_request`, `send_back_demand_request`, `issue_demand_request` at `5` (`none`) for general employees.
