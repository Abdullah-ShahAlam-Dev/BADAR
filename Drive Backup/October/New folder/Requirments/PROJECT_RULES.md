# Project Rules — Demand Request (DR) Module & Procurement Integration

> **Document Location:** `C:\Users\New User\Desktop\Abdullah\New folder\Requirments\PROJECT_RULES.md`  
> **Source of Truth:** Lead's Requirements (`demand_request_requirements.md`) & Current Codebase (`c:\wamp64\www\pms_badar`).  
> **Creation Date:** October 20, 2026

---

## 1. File Location & Cleanliness
- All context, audit, roadmap, notes, and test-case files live **ONLY** in the context directory:
  `C:\Users\New User\Desktop\Abdullah\New folder\Requirments\`
- **Zero Dirty Files:** Absolutely no temporary, scratch, backup, debug, or ad-hoc test scripts inside the project directories (`c:\wamp64\www\pms_badar` or any of its subfolders). The repository must remain pristine and production-ready.

---

## 2. Test Cases & Cleanup
- Any test script, temporary verification code, or runner created during testing or validation must be deleted manually once testing is concluded.
- Cleanup is **mandatory** at the end of each phase before proceeding to the next.

---

## 3. Worksuite Architecture Adherence
- Follow Worksuite's native design system and code architecture exactly, matching how other core modules and the Procurement module are structured:
  - Layouts, components, forms, datatables, modals, action dropdowns, buttons, permissions checks, toast notifications, and AJAX/JS patterns.
- **Rule of Mirroring:** Before building any page, identify the closest existing Worksuite page and mirror its DOM structure, script hooks, and styling patterns.

---

## 4. CSS & Styling Standards
- Follow Worksuite's existing CSS architecture strictly.
- **NO Customization:**
  - No custom CSS stylesheets or `<style>` blocks.
  - No inline styles (`style="..."`).
  - No new external CSS libraries, CDNs, or icon sets.
- Reuse only the utility classes, components, and design tokens already provided by Worksuite (Bootstrap 4/5, Tailwind utility subsets if compiled, or Worksuite custom classes).
- **Dynamic Selects Rule:** Selects filled by AJAX or added dynamically use the Worksuite select-picker markup rendered from Blade (raw select, init once, refresh after options change), no CSS, no inline styles, never built as JS strings. Follow it in all later phases (issue stock modal, PR prefill, reject/send back modals).

---

## 5. Professional MVC & Architecture Standards
- **Thin Controllers:** Controllers must only handle HTTP requests, check authorization/permissions, delegate execution to Service/Action classes, and return Blade views or JSON responses.
- **Service/Action Classes:** All business logic (e.g., stock verification, status state machine transitions, inventory deduction/issuance, PR generation from DR) must reside in dedicated Service/Action classes.
- **Form Request Classes:** All validation logic and custom rules must reside in dedicated Laravel FormRequest classes, not inline within controllers.
- **Models & Migrations:** Data layer logic, relationships, scopes, and casts must reside in Eloquent Models. Database schema changes must be versioned via clean Laravel migrations adhering to database conventions.
- **Clean Blade Views:** Views must contain UI presentation only. Absolutely no direct database queries, complex calculations, or business logic inside Blade templates.
- **Naming Conventions:** Follow the exact naming conventions of the existing codebase (PascalCase for Models/Services/Controllers/Requests, snake_case for table columns and routes, kebab-case or snake_case for view filenames as per Worksuite convention).

---

## 6. RBAC (Role-Based Access Control)
- Use the existing Worksuite RBAC and permission table structure.
- Do not create a separate or parallel role engine.
- An HOD is a standard `User`/`Employee`. HOD capabilities (reviewing and approving DRs for their department) are governed via granular permissions assigned through the existing Worksuite Roles & Permissions UI.
- Any employee can raise or interact with Demand Requests strictly according to their assigned permissions and department alignment.

---

## 7. Scope Boundary
- Do **NOT** fix existing Procurement module bugs or defects as part of this Demand Request module implementation.
- All observed issues in the Procurement module must be recorded in `PROCUREMENT_AUDIT.md`.
- Keep the scope strictly bounded to the DR module and its seamless integration into the existing PR workflow.

---

## 8. Source of Truth: Current Code vs. Old Documentation
- The **current active codebase** and **active database schema** represent the sole ground truth.
- Existing historical documents, audits, notes, and progress logs are treated strictly as contextual hints and must always be verified against the code before being trusted.
- Discrepancies between existing documentation and actual code must be recorded in the audit documentation.

---

## 9. Date, Time & Timezone Standardization (Worksuite Core Synchronization)
- **Database Storage Rule:** All timestamp columns (`created_at`, `updated_at`, `hod_approved_at`, `action_taken_at`, etc.) are stored in **UTC (GMT+0)** inside the database. Never store localized times in timestamps.
- **Blade Display Rule (Mandatory Timezone & Format Chaining):**
  Whenever rendering any date or time to the user in Blade templates, **NEVER** use raw `->format()` directly on database timestamps.
  Always chain the company's configured timezone and localized format matching Worksuite Core:
  1. **Date + Time Display:**
     `$model->timestamp_field->timezone(company()->timezone)->translatedFormat(company()->date_format . ' ' . company()->time_format)`
  2. **Date Only Display (from timestamp):**
     `$model->timestamp_field->timezone(company()->timezone)->translatedFormat(company()->date_format)`
  3. **Time Only Display:**
     `$model->timestamp_field->timezone(company()->timezone)->translatedFormat(company()->time_format)`
- **`translatedFormat()` over `format()`:** Always use `translatedFormat()` to respect company locale, multi-language calendar standards, and localized month/day names.
- **Zero Hardcoding & Admin UI Synchronization:** Never hardcode date or time format strings (e.g., `'d-m-Y'`, `'h:i a'`). All date, time, and timezone values MUST dynamically resolve from `company()->date_format`, `company()->time_format`, and `company()->timezone` so that whenever an Admin changes these settings from the Worksuite Settings UI, every view and module automatically reflects the update instantly.
- **Form Date Inputs ("Today" Default):**
  When pre-filling `<input type="date">` values with current date, always use `now(company()->timezone)->format('Y-m-d')` to prevent day-shifts across midnight in non-UTC timezones (e.g. Asia/Karachi UTC+5).

---

## 10. Git Commit & Push Policy
- Never run git commit or git push unless the user asks.

---

## 11. Dynamic Line Items & Bootstrap-Select Standard (Worksuite Core Synchronization)
- **Standard Row Append Pattern (Core Mirroring):**
  When adding dynamic product/item rows via JavaScript (e.g. DR, PR, Invoices, Orders):
  1. Always clone the rendered `<option>` HTML directly from the active first row:
     `var currentOptions = $('select.product-picker').first().html();`
     This execution is instant (<1ms) even when a warehouse contains 4,000+ products.
  2. Append the row as a clean JavaScript template string with updated index `[${rowIndex}]`.
  3. Initialize `selectpicker()` **ONLY** on the newly appended row:
     `$appendedRow.find('.select-picker').val('').selectpicker();`
- **FORBIDDEN: HTML5 `<template>` Tags & DocumentFragment Cloning:**
  - Never use `<template id="itemRowTemplate">` or DOM `cloneNode(true)` for line items with Bootstrap-Select.
  - Generating 4,000+ options inside a detached DOM fragment locks the browser thread and causes silent script/DOM insertion failures.
- **FORBIDDEN: Custom CSS / Style Overrides on `.bootstrap-select`:**
  - Never add custom `<style>` blocks or CSS hacks (e.g., `.bootstrap-select .dropdown-menu { max-width: 100% !important; }` or menu padding overrides).
  - Always rely on Worksuite Bootstrap-Select native data attributes:
    - `data-container="body"`: Prevents dropdown clipping inside cards, tables, or modals.
    - `data-width="100%"`: Handles 100% width cleanly across responsive breakpoints.
    - `data-size="8"`: Maintains smooth scrolling and standard dropdown height.
    - `data-live-search="true"`: Enables fast searchable product filtering.
- **Header Filter & State Scoping (e.g., Warehouse):**
  - When a header scoping field changes (like `warehouse_id`), remove extra rows (`$('.item-row').not(':first').remove()`) to prevent mixed inventory from multiple locations.
  - Always set `blockUI: false` in `$.easyAjax` requests for dropdown data to prevent interface freezes.

---

## 12. Worksuite Roles, Permissions & RBAC Architecture Standard
- **Worksuite Permission Resolution Standard (`['none', false, null]` Rule):**
  - In Worksuite, when a permission is unassigned or not explicitly set for a role/user, `user()->permission('xyz')` returns `false` or `null` (never `'none'`).
  - **FORBIDDEN:** Direct equality comparisons like `user()->permission(...) == 'none'` or `== 'all'`.
    - If you check `== 'none'`, an unassigned user (`false`) slips through the guard on GET/create.
    - If you check `== 'all'`, users with scoped (`added`/`both`) or unseeded permissions are locked out with 403 Forbidden.
  - **REQUIRED Controller Guard Pattern (Ref: Commit `90f284ca`):**
    Always check permission denial using `in_array(..., ['none', false, null])` combined with Admin role bypass:
    ```php
    // In Controllers:
    abort_403(!in_array('admin', user_roles()) && in_array(user()->permission('xyz'), ['none', false, null]));
    ```
  - **REQUIRED Blade & UI Action Guard Pattern:**
    ```blade
    @if(!in_array(user()->permission('view_xyz'), ['none', false, null]) || in_array('admin', user_roles()))
        {{-- Navigation or Action Button --}}
    @endif
    ```
    And for controller action flags:
    ```php
    $this->canAdd = in_array('admin', user_roles()) || !in_array(user()->permission('add_xyz'), ['none', false, null]);
    ```
  - **Employee Data Scoping (`added`, `owned`, `both`):**
    For non-admin employees with personal visibility rights:
    ```php
    if (!in_array('admin', user_roles()) && in_array($viewPermission, ['added', 'owned', 'both'])) {
        $query->where(function ($q) {
            $q->where('employee_id', user()->id)
              ->orWhere('added_by', user()->id);
        });
    }
    ```

- **FormRequest (`CoreRequest`) Standard (Zero False-403 Rule):**
  - **FORBIDDEN:** Writing granular permission checks inside FormRequest `authorize()` method (e.g. `user()->permission('xyz') == 'all'`). This bypasses controller-level abort handling, throws uncaught `AuthorizationException`, and displays the generic red toast `"This action is unauthorized."`.
  - **REQUIRED:** All Worksuite FormRequests (`Store...Request`, `Update...Request`) MUST set:
    ```php
    public function authorize(): bool
    {
        return true;
    }
    ```
    Granular authorization MUST strictly be enforced at the Controller action level (`store()`, `update()`, etc.) via `abort_403()`.

- **Single Migration Architecture Rule (Zero Fragmentation Policy):**
  - **FORBIDDEN:** Creating multiple "patch" or follow-up migrations for a single feature's permissions (e.g., seeding Admin in migration 1, then creating migration 2 for Employee, and migration 3 for Approvers).
  - **REQUIRED:** All permissions, role assignments, and initial user seedings for a module feature MUST be encapsulated in **ONE SINGLE** migration file.
  - When writing/updating a permission migration:
    1. Register the permission entries in `permissions` table with correct `allowed_permissions` JSON.
    2. Seed `admin` role with full access (`permission_type_id: 4`) and populate `user_permissions` for admin users.
    3. Seed `employee` role with appropriate default access (e.g., Create/View/Edit/Delete = 4, Approvals/Issuance = 5) and populate `user_permissions` for all employee users.
    4. Auto-elevate designated approvers: Map users who have existing approval rights (e.g. `approve_purchase_requisition`) to automatically grant approval permissions to HODs.
    5. Clean rollback in `down()`: Delete from `permission_role`, `user_permissions`, and `permissions` in reverse order.

- **Mandatory Cache Invalidation:**
  - Worksuite permanently caches permissions per user: `permission-{$permission}-{$userId}`.
  - Whenever permission seeds, migrations, or role mappings change, ALWAYS run:
    ```bash
    php artisan cache:clear
    ```



