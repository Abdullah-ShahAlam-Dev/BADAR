# PMS Badar (`pms_badar`) — Project Rules & AI Memory

> **Purpose:** This file is the persistent source of truth for AI assistants working on `pms_badar` (Worksuite Laravel production codebase). Read this before making any architectural, RBAC, UI, or database changes.

---

## 1. Golden Rules (Never Violate)

1. **DO NOT touch or rewrite RBAC / Admin Privileges unless explicitly asked.**
   - Worksuite has its own established permission & role matrix (`user()->permission(...)`, `in_array('admin', user_roles())`, etc.).
   - Never remove, reorder, or replace existing permission checks.
   - If a new feature needs an exception (e.g., owner editing their own same-day draft), add it as an **additive `||` condition** *after* the existing RBAC check, never by modifying the RBAC check itself.
2. **NO feature flags in `.env` or `config/*.php`.**
   - Worksuite stores feature toggles in **database settings tables** (e.g., `daily_report_settings.auto_lock_enabled`), managed via Settings UI (`Settings → <Module> Settings`), so they work per-company without server restarts.
3. **ZERO hardcoded timezones.**
   - Always use `company()->timezone` in web/request context, or `Company::value('timezone')` / per-company `$company->timezone` in console/cron commands.
   - Never hardcode `'Asia/Karachi'`, `'UTC'`, etc.
4. **Worksuite-native UI components & JS only.**
   - Use `<x-forms.*>` Blade components (`<x-forms.checkbox>`, `<x-forms.button-primary>`, etc.), not raw HTML inputs.
   - Use `Swal.fire` (SweetAlert2) for confirmations and `$.easyAjax` for AJAX calls.
   - Keep existing Worksuite CSS classes and layout structure intact.
5. **Production-safe, additive migrations only.**
   - Never drop/rename existing columns or break backward compatibility.
   - New columns should be `nullable()` or have safe defaults (`default(false)`).
   - Feature toggles must default to `false` (OFF) so existing production behavior is unchanged until explicitly enabled in Settings.
6. **Do not commit or push to remote without explicit user approval.**

---

## 2. Tech Stack & Environment

- **Framework:** Laravel (Worksuite CRM/PMS architecture with `nwidart/laravel-modules` under `Modules/`)
- **OS / Local Server:** Windows (`c:\wamp64\www\pms_badar`), PowerShell
  - Note: In PowerShell, use `;` instead of `&&` to chain commands.
- **Testing Note:** PHPUnit in `vendor/` has a pre-existing project-wide incompatibility (`DataProviderMethodCalledSubscriber` error). Validate features via targeted Artisan/PHP scripts or HTTP/DataTable checks when PHPUnit fails.

---

## 3. Module Pattern Example: `Modules/DailyReports/`

The **Daily Reports Draft → Final Submit → 12:00 AM Auto-Lock** feature (now in production) is the reference pattern for how features should be built in this repo:

- **Feature Toggle:** `Modules/DailyReports/Entities/DailyReportSetting.php` (`auto_lock_enabled` boolean column, `isAutoLockEnabled(?int $companyId)` static helper).
- **Settings UI:** `Modules/DailyReports/Resources/views/settings/index.blade.php` using `<x-forms.checkbox>` + `DailyReportSettingController::store()`.
- **Service Layer:** `Modules/DailyReports/Services/DailyReportLockService.php`
  - `canOwnerEditDraft($report, $userId)` — same-day + owner + `status === 'draft'` + `!is_locked`.
  - `finalSubmit($reportId, $userId)` — atomic `DB::transaction` with `lockForUpdate()`, idempotent.
- **RBAC Preservation:** `DailyReportController@edit` & `@update` keep original RBAC intact and append `|| DailyReportLockService::canOwnerEditDraft(...)`.
- **Cron / Scheduler:** `app/Console/Commands/AutoLockDailyReportsCommand.php` (`daily-reports:auto-lock`)
  - Loops per company, checks `auto_lock_enabled`, uses `now($company->timezone)->toDateString()`, processes in chunks of 100.
  - Registered in `app/Console/Kernel.php` with `->daily()->timezone($companyTimezone)->withoutOverlapping()`.
- **UI Views:**
  - `index.blade.php` is a custom Blade table (NOT a Yajra DataTable).
  - `DailyReportDataTable.php` is the Yajra DataTable used in Reports/Admin views.
  - Owner same-day draft edit icon in DataTable is shown *only* for owner's same-day draft when RBAC edit rights aren't already granting it.
- **Enforcement & Missing Reports:**
  - `DailyReportEnforcementService` counts `'draft'` as submitted when `auto_lock_enabled` is ON.
  - Missing Reports Tracker (`missingReports()`) intentionally has no status filter (any row = done).
