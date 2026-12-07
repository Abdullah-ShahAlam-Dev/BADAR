# Execution Progress — Phase 2A (Schema, Models & `shift_type = 'day'` Scoping)

> **Date:** 2026-12-07  
> **Branch:** `procurement-module`  
> **Commit:** `04554b5c1` (`feat(daily-reports): Phase 2A schema, models, and shift_type='day' scoping`)  
> **Push Status:** Local commit only (not pushed to remote)  
> **Next Phase:** Phase 2B (Settings UI + `SlotGeneratorService`) — waiting for Claude review & approval.

---

## 1. Scope Implemented (Phase 2A Only)
- 5 additive migrations (settings columns, `daily_reports` `shift_type` + unique-key swap, `daily_report_slots`, `daily_report_slot_activities`, composite indexes on PMS activity tables).
- Updated `DailyReport` & `DailyReportSetting` models; created `DailyReportSlot` & `DailyReportSlotActivity`.
- Scoped the 8 existing `daily_reports` query sites with `->where('shift_type', 'day')`.
- **Untouched:** Zero UI/view/route/RBAC changes, no slot form, no Load cron, no `ticket_activities`, no core `TaskController`/`TicketController` edits.

---

## 2. Files Changed / Created (14 Total)

### New Migrations (5)
1. `Modules/DailyReports/Database/Migrations/2026_12_07_000001_add_slot_settings_to_daily_report_settings_table.php`
   - Adds `load_mode_feature_enabled` (`false`), `slot_interval_minutes` (`120`), `pending_interval_minutes` (nullable), `effective_from` (nullable), `day_start_time` (`09:00:00`), `day_end_time` (`18:00:00`), `break_start_time` (`13:00:00` nullable), `break_end_time` (`14:00:00` nullable), `load_start_time` (`18:00:00`), `load_end_time` (`09:00:00`), `load_auto_lock_time` (`09:30:00`).
   - **No** `slot_reporting_enabled` column (per D13 revised).
2. `Modules/DailyReports/Database/Migrations/2026_12_07_000002_add_shift_type_to_daily_reports_table.php`
   - Adds `shift_type` (`enum('day','load')` default `'day'`) and `is_slot_based` (`boolean` default `false`).
   - Adds `UNIQUE (user_id, report_date, shift_type)` (`daily_reports_user_date_shift_unique`) **first**, then drops `daily_reports_user_id_report_date_unique`.
3. `Modules/DailyReports/Database/Migrations/2026_12_07_000003_create_daily_report_slots_table.php`
   - Creates `daily_report_slots` with `UNIQUE (daily_report_id, slot_start_utc)` (`dr_slots_report_start_unique`) and `INDEX (user_id, report_date, shift_type)`.
4. `Modules/DailyReports/Database/Migrations/2026_12_07_000004_create_daily_report_slot_activities_table.php`
   - Creates `daily_report_slot_activities` with `daily_report_id` (NOT NULL), `daily_report_slot_id` (**nullable** for break/outside-hours), and `UNIQUE (daily_report_id, source_type, source_id)` (`dr_slot_act_report_source_unique`).
5. `Modules/DailyReports/Database/Migrations/2026_12_07_000005_add_activity_sync_composite_indexes.php`
   - Adds composite indexes: `task_history (user_id, created_at)`, `task_comments (user_id, created_at)`, `project_time_logs (user_id, start_time)`, `ticket_replies (user_id, created_at)`.

### Models (2 New, 2 Updated)
- **New:** `Modules/DailyReports/Entities/DailyReportSlot.php`
- **New:** `Modules/DailyReports/Entities/DailyReportSlotActivity.php`
- **Updated:** `Modules/DailyReports/Entities/DailyReport.php` (added `is_slot_based` cast, `slots()`, `slotActivities()`)
- **Updated:** `Modules/DailyReports/Entities/DailyReportSetting.php` (added `$fillable` & `$casts` for new slot settings)

### Scoped Query Sites (8 Sites Across 5 Files)
1. `app/Console/Commands/AutoLockDailyReportsCommand.php` (L42: day auto-lock cron)
2. `Modules/DailyReports/Services/DailyReportEnforcementService.php` (L94: `$submitted` check)
3. `Modules/DailyReports/Http/Controllers/DailyReportController.php`:
   - `index()` (L37: `$this->todayReport`)
   - `create()` (L70: `$existing`)
   - `store()` (L127: `$existing`)
   - `missingReports()` (L262: `$submittedUserIds`)
4. `Modules/DailyReports/Http/Controllers/DailyReportReportController.php` (L46: `$this->submittedToday`)
5. `Modules/DailyReports/Http/ViewComposers/DashboardComposer.php` (L22: `$submittedCount`)

---

## 3. Critical Code for Claude Review

### A. Unique-Key Swap (`2026_12_07_000002_add_shift_type_to_daily_reports_table.php`)
```php
// Add new 3-column unique index FIRST, then drop old 2-column unique index
Schema::table('daily_reports', function (Blueprint $table) {
    if (!$this->indexExists('daily_reports', 'daily_reports_user_date_shift_unique')) {
        $table->unique(['user_id', 'report_date', 'shift_type'], 'daily_reports_user_date_shift_unique');
    }
    if ($this->indexExists('daily_reports', 'daily_reports_user_id_report_date_unique')) {
        $table->dropUnique('daily_reports_user_id_report_date_unique');
    }
});
```
In `down()`, if any `shift_type = 'load'` rows exist, it throws a `RuntimeException` before touching indexes so rollback never fails mid-way on duplicate `(user_id, report_date)` pairs.

### B. `DailyReportSetting` (`$fillable` & `$casts`)
```php
protected $fillable = [
    'company_id', 'reporter_ids', 'auto_lock_enabled',
    'load_mode_feature_enabled', 'slot_interval_minutes',
    'pending_interval_minutes', 'effective_from',
    'day_start_time', 'day_end_time',
    'break_start_time', 'break_end_time',
    'load_start_time', 'load_end_time', 'load_auto_lock_time',
];
```

---

## 4. Verification & Test Results
- **Row Counts Before Indexing:** `task_history`: 2,332 | `task_comments`: 232 | `project_time_logs`: 57 | `ticket_replies`: 1,991 | `daily_reports`: 410 steady state.
- **Migration + Rollback + Re-migrate:**
  - `php artisan migrate --path=Modules/DailyReports/Database/Migrations` → 5/5 `DONE`
  - `php artisan migrate:rollback --path=Modules/DailyReports/Database/Migrations --step=5` → 5/5 `DONE`
  - `php artisan migrate --path=Modules/DailyReports/Database/Migrations` → 5/5 `DONE`
- **`SHOW INDEX FROM daily_reports;` (Verified):**
  - `daily_reports_user_date_shift_unique` (`user_id`, `report_date`, `shift_type`) present.
  - `daily_reports_user_id_report_date_unique` dropped.
  - `daily_reports_user_id_index` intact.
- **Full Automated Verification Script (`ALL_PHASE_2A_CHECKS_PASSED`):**
  - All tables, columns, and 8 new indexes verified.
  - Verified `slot_reporting_enabled` does **not** exist.
  - Verified `total_reports=410, day_reports=410`.
  - Verified `DailyReportLockService`, `DailyReportEnforcementService`, routes, and `php artisan daily-reports:auto-lock` (`Auto-locked 0 daily report(s).`).

---

## 5. Production Deploy Notes for Lead
1. Take DB backup (`SHOW INDEX FROM daily_reports;` confirm `daily_reports_user_id_report_date_unique`).
2. `git pull`
3. Immediately run `php artisan migrate --force` (no gap between pull and migrate).
4. `php artisan optimize:clear`
5. Smoke-check Daily Reports, Dashboard, and Missing Reports.
