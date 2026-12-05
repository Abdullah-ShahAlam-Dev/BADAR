# 01 — Existing `Modules/DailyReports/` Audit

> **Mode:** Audit Only (No code or DB changes made)  
> **Scope:** Full file inventory, database schema, controller/service flows, RBAC checks, single-report-per-day assumptions, and timezone handling.

---

## 1. File Inventory

### Module Root, Config & Providers
- `Modules/DailyReports/module.json`
- `Modules/DailyReports/Config/config.php`
- `Modules/DailyReports/Providers/DailyReportsServiceProvider.php` (registers views, translations, config, migrations, and ViewComposers for `dashboard.ajax.overview` -> `DashboardComposer` L35, and `['layouts.app', 'sections.modals', 'dashboard.employee.index']` -> `DailyReportPromptComposer` L36)
- `Modules/DailyReports/Providers/RouteServiceProvider.php` (loads `Routes/web.php` under `web` middleware and `Modules\DailyReports\Http\Controllers` namespace, L46–51)

### Controllers & ViewComposers
- `Modules/DailyReports/Http/Controllers/DailyReportController.php`
- `Modules/DailyReports/Http/Controllers/DailyReportReportController.php`
- `Modules/DailyReports/Http/Controllers/DailyReportSettingController.php`
- `Modules/DailyReports/Http/ViewComposers/DailyReportPromptComposer.php`
- `Modules/DailyReports/Http/ViewComposers/DashboardComposer.php`

### Entities
- `Modules/DailyReports/Entities/DailyReport.php`
- `Modules/DailyReports/Entities/DailyReportFile.php`
- `Modules/DailyReports/Entities/DailyReportSetting.php`

### Services & DataTables
- `Modules/DailyReports/Services/DailyReportLockService.php`
- `Modules/DailyReports/Services/DailyReportEnforcementService.php`
- `Modules/DailyReports/DataTables/DailyReportDataTable.php`

### Routes & Lang
- `Modules/DailyReports/Routes/web.php` (no `api.php` exists)
- `Modules/DailyReports/Resources/lang/en/modules.php`

### Views
- `Modules/DailyReports/Resources/views/index.blade.php` (custom Blade table, NOT Yajra DataTable)
- `Modules/DailyReports/Resources/views/create.blade.php` & `ajax/create.blade.php`
- `Modules/DailyReports/Resources/views/edit.blade.php` & `ajax/edit.blade.php`
- `Modules/DailyReports/Resources/views/show.blade.php` & `ajax/show.blade.php`
- `Modules/DailyReports/Resources/views/missing.blade.php`
- `Modules/DailyReports/Resources/views/report.blade.php`
- `Modules/DailyReports/Resources/views/employee_reports.blade.php`
- `Modules/DailyReports/Resources/views/settings/index.blade.php`
- `Modules/DailyReports/Resources/views/components/daily-report-prompt.blade.php`
- `Modules/DailyReports/Resources/views/components/dashboard-banner.blade.php`
*(Note: `DailyReportController::missingReports()` L288 references `dailyreports::ajax.missing`, which does not exist in `Resources/views/ajax/`.)*

### Migrations
- `Modules/DailyReports/Database/Migrations/2024_05_06_000000_create_daily_reports_table.php`
- `Modules/DailyReports/Database/Migrations/2024_05_06_000001_register_daily_reports_module.php`
- `Modules/DailyReports/Database/Migrations/2024_05_06_000002_activate_module_for_companies.php`
- `Modules/DailyReports/Database/Migrations/2024_05_06_000003_sync_user_permissions.php`
- `Modules/DailyReports/Database/Migrations/2024_05_06_000004_fix_permissions_and_sync.php`
- `Modules/DailyReports/Database/Migrations/2024_05_06_000005_create_daily_report_files_table.php`
- `Modules/DailyReports/Database/Migrations/2026_05_08_235742_create_daily_report_settings_table.php`
- `Modules/DailyReports/Database/Migrations/2026_11_30_000000_add_auto_lock_timestamps_to_daily_reports_table.php`

### Related Files Outside `Modules/DailyReports/`
- `app/Console/Commands/AutoLockDailyReportsCommand.php` (`daily-reports:auto-lock`)
- `app/Console/Kernel.php` (L6, L67, L122–131)
- `database/migrations/2026_07_07_094125_add_permission_for_missing_reports_tracker.php` (`view_missing_reports_tracker`)
- `app/Models/User.php` (L1114–1117: `dailyReports()` `HasMany`)
- `resources/views/sections/menu.blade.php` (L102, L142–144, L319–320, L380–387)
- `resources/views/components/setting-sidebar.blade.php` (L125–128)
- `resources/views/sections/modals.blade.php` (L60), `resources/views/dashboard/employee/index.blade.php` (L101), `resources/views/dashboard/ajax/overview.blade.php` (L84–160)

---

## 2. Database Schema

### `daily_reports`
| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | `bigint unsigned` | NO | AI | PK |
| `company_id` | `int unsigned` | YES | NULL | FK -> `companies.id` CASCADE |
| `user_id` | `int unsigned` | NO | — | FK -> `users.id` CASCADE |
| `report_date` | `date` | NO | — | |
| `summary` | `longText` | YES | NULL | |
| `blockers` | `longText` | YES | NULL | |
| `next_plan` | `longText` | YES | NULL | |
| `total_logged_minutes` | `integer` | NO | `0` | |
| `timelog_ids_snapshot` | `json` | YES | NULL | |
| `status` | `enum('draft','submitted')` | NO | `'submitted'` | |
| `is_locked` | `boolean` | NO | `false` | |
| `locked_at` | `timestamp` | YES | NULL | |
| `submitted_at` | `timestamp` | YES | NULL | Added in `2026_11_30_000000` |
| `auto_submitted_at` | `timestamp` | YES | NULL | Added in `2026_11_30_000000` |
| `created_at`, `updated_at` | `timestamp` | YES | NULL | |

- **Indexes:** `UNIQUE (user_id, report_date)`, `INDEX (user_id)`, `INDEX (company_id)`, `INDEX (report_date)`.

### `daily_report_files`
- `id` (`bigint unsigned` PK), `company_id` (`int unsigned` NULL, FK), `user_id` (`int unsigned` NULL, FK), `daily_report_id` (`bigint unsigned` NULL, FK -> `daily_reports.id` CASCADE), `filename` (`varchar(255)` NOT NULL), `hashname` (`varchar` NULL), `size` (`varchar` NULL), `last_modified` (`varchar` NULL), `created_at`, `updated_at`.

### `daily_report_settings`
- `id` (`bigint unsigned` PK), `company_id` (`int unsigned` NULL, FK -> `companies.id` CASCADE), `reporter_ids` (`text` NULL, cast to `array`), `auto_lock_enabled` (`boolean` NOT NULL, default `false`), `created_at`, `updated_at`.

---

## 3. Routes & Key Controller Flows

All routes in `Modules/DailyReports/Routes/web.php` are under `middleware => ['auth', 'web']`, `prefix => 'account'`:
- `Route::resource('daily-reports', DailyReportController::class)` (`index`, `create`, `store`, `show`, `edit`, `update`, `destroy`)
- `POST account/daily-reports/{id}/final-submit` -> `DailyReportController@finalSubmit`
- `GET account/reports/daily-reports` -> `DailyReportReportController@index`
- `GET account/reports/daily-reports/employee-wise` -> `DailyReportReportController@employeeWise`
- `GET account/reports/daily-reports/missing` -> `DailyReportController@missingReports`
- `POST account/daily-reports/file-store` -> `DailyReportController@storeFile`
- `GET account/daily-reports/file-download/{id}` -> `DailyReportController@downloadFile`
- `GET|POST|PUT account/daily-report-settings` -> `DailyReportSettingController@index` / `@store`

### Flow Summary
- **`index()` (L26–53):** Computes `$today = now($this->company->timezone)->toDateString()`, fetches `$todayReport` via `where('user_id', user()->id)->where('report_date', $today)->first()`, and paginates `DailyReport::with('user')` (15/page) scoped by `view_daily_report`.
- **`create()` (L58–96):** Checks for existing `(user_id, $today)`. If found, renders `ajax.show` (AJAX) or redirects to `daily-reports.index`. Otherwise loads today's `ProjectTimeLog` rows and renders `create`.
- **`store()` (L104–163):** Validates `summary` + `report_date`, rejects future dates, rejects if `(user_id, report_date)` already exists, snapshots `ProjectTimeLog` IDs/minutes, sets `status = $isDraftMode ? 'draft' : 'submitted'`, `is_locked = false`, and links `file_id`s.
- **`show($id)` (L215–243):** Loads `DailyReport::with('user', 'files')`, checks RBAC, queries `ProjectTimeLog` live via `$report->getTimelogs()`.
- **`edit($id)` & `update($id)` (L295–348):** Checks `$canEdit || $canEditDraft`, updates `summary`, `blockers`, `next_plan` only (does not recompute timelogs or change `status`/`is_locked`).
- **`finalSubmit($id)` (L350–363):** Checks `DailyReportLockService::canOwnerFinalSubmit($report, user())`, then runs `finalSubmit($report, false)` inside `DB::transaction` with `lockForUpdate()` to set `status = 'submitted'`, `is_locked = true`, `locked_at = $now`, `submitted_at = $now`.

---

## 4. Current RBAC Checks (Do Not Modify)
- `index`: `abort_403($viewPermission == 'none')` (`view_daily_report`); `$canSubmit = $isAdmin || (add_daily_report != 'none' && in_array(user()->id, $reporterIds))`.
- `create` / `store`: `abort_403(!$canSubmit)`.
- `show` / `downloadFile`: `isAdmin || view_daily_report == 'all'`, `'both'` (self + `reporting_to` subordinates), `['added', 'owned']` (owner only).
- `edit` / `update`: `$canEdit` (admin / `edit_daily_report == 'all'` / `['added','owned','both']` & owner) `|| $canEditDraft` (`DailyReportLockService::canOwnerEditDraft`).
- `finalSubmit`: `DailyReportLockService::canOwnerFinalSubmit` (owner + auto-lock enabled + `status === 'draft'` + `!is_locked` + `report_date === companyToday`).
- `destroy`: `isAdmin || delete_daily_report == 'all' || (['added','owned','both'] && owner)`.
- `missingReports`: `abort_403(!$isAdmin && view_missing_reports_tracker != 'all')`.
- `DailyReportSettingController`: `abort_403(!in_array('admin', user_roles()))`.
- `DailyReportReportController`: `abort_403(!$isAdmin && view_all_daily_reports != 'all' && view_daily_report != 'both')`.

---

## 5. What Depends on Single-Report-Per-Day (Will Break or Need Adaptation)
1. **DB Unique Constraint:** `UNIQUE (user_id, report_date)` on `daily_reports` prevents multiple rows per user per day. (If `daily_reports` remains the parent header per user/date and slots live in a child table `daily_report_slots`, this constraint can stay intact!)
2. **`create()` & `store()`:** Both check `->first()` for `(user_id, report_date)` and block creating a second report.
3. **`DailyReportLockService`:** `canOwnerEditDraft`, `canOwnerFinalSubmit`, and `finalSubmit` assume a single `DailyReport` row represents the whole day's report.
4. **`AutoLockDailyReportsCommand`:** Queries `daily_reports` where `status = 'draft'`, `is_locked = false`, `report_date < $today` per company and locks them.
5. **`DailyReportEnforcementService`:** Checks `DailyReport::where(...)->whereIn('status', $doneStatuses)->exists()` for today.
6. **Missing Reports & Dashboard Stats:** `DailyReportController::missingReports()`, `DailyReportReportController::index()`, and `DashboardComposer::compose()` count `DailyReport` rows for `$today` and equate row count = unique employees submitted.

---

## 6. Timezone Handling
- Web/controllers/services/views consistently use `company()->timezone` (or `$report->company?->timezone ?? company()?->timezone ?? 'UTC'`).
- `AutoLockDailyReportsCommand` iterates `Company::select('id', 'timezone')->cursor()` and computes `$today = now($company->timezone ?: 'UTC')->toDateString()`.
- `app/Console/Kernel.php` (L123–130) schedules `daily-reports:auto-lock` using `Company::value('timezone') ?: $timezone` at 00:00.
- **Risk for slots crossing midnight:** `daily_reports.report_date` is a `DATE` column. For night-shift slots (6:00 PM – 9:00 AM next day), a slot at 2:00 AM has a different calendar date than 7:00 PM of the same shift. Clear date-attribution rules are needed.
