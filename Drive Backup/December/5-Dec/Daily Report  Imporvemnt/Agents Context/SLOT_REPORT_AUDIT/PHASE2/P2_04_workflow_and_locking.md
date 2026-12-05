# P2_04 — Workflow, Locking, Auto-Save & Toggle Behavior

> **Mode:** Design Only (No code, no migrations, no commits)  
> **Decisions Applied:** D3, D4, D5, D6, D7, D9, D13

---

## 1. State Machine (Per `DailyReport` Header: `day` or `load`)
- **`draft` (`is_locked = false`):**
  - Created when user opens `create` (or toggles Load Mode ON).
  - Each slot in `daily_report_slots` has `status = 'draft'` and auto-saves `work_notes`.
  - User can edit any slot and trigger **Final Submit** (D3).
- **`submitted` (`is_locked = true`):**
  - Triggered by **Final Submit** (user clicks Final Submit -> `Swal.fire` confirmation -> `POST /account/daily-reports/{id}/final-submit`) OR by **Auto-Lock Cron**.
  - **Final Submit Validation:** Requires at least one slot with non-empty `work_notes` (`trim($slot->work_notes) !== ''`). If all slots are empty, return `422` / `Reply::error('Please enter work notes in at least one time slot before submitting.')`.
  - Inside `DB::transaction` with `lockForUpdate()`:
    - Snapshots PMS activities into `daily_report_slot_activities`.
    - Updates all `daily_report_slots` for that `daily_report_id` to `status = 'submitted'`.
    - Sets `daily_reports.status = 'submitted'`, `is_locked = true`, `locked_at = $now`, `submitted_at = $now` (and `auto_submitted_at = $now` if cron).

---

## 2. Dual Auto-Lock Crons (Day vs. Load)
Both commands iterate `Company::select('id', 'timezone')->cursor()` and process in chunks of 100 (`withoutOverlapping()`):
1. **Day Cron (`daily-reports:auto-lock` — D4):**
   - Runs at `12:00 AM` (`->daily()->timezone($companyTimezone)`).
   - Query: `DailyReport::where('company_id', $company->id)->where('shift_type', 'day')->where('status', 'draft')->where('is_locked', false)->where('report_date', '<', $today)`.
   - **Never touches `shift_type = 'load'`.**
2. **Load Cron (`daily-reports:auto-lock-load` — D5):**
   - Runs hourly (or every 30 mins) and checks if `now($companyTimezone)->format('H:i') >= $setting->load_auto_lock_time` (default `09:30`).
   - Query: `DailyReport::where('company_id', $company->id)->where('shift_type', 'load')->where('status', 'draft')->where('is_locked', false)->where('report_date', '<', $today)`.
   - Because `report_date` is the date the shift **started** (D7), a Load report started on Dec 5 at 6:00 PM has `report_date = 2026-12-05`. At `2026-12-06 09:30 AM`, `report_date < 2026-12-06` is true, so it locks cleanly after the 9:00 AM shift ends!
   - **Catch-up & Idempotency:** Because the query uses `report_date < $today` (not `= yesterday`) and `status = 'draft'`, if the server misses `09:30 AM`, the next run automatically catches up and locks all missed load drafts idempotently.
   - **Never touches `shift_type = 'day'`.**

---

## 3. Auto-Save Design (Debounce + Conflict Handling)
- **Endpoint:** `POST /account/daily-reports/slot-save`
- **Frontend:** 1000ms debounce on `textarea` `input` event using `$.easyAjax`, showing per-slot status (`Saving...` → `Saved at HH:MM` / `Save failed — Retry`).
- **Backend:** Validates `slot_id`, verifies ownership + `DailyReportLockService::canOwnerEditDraft($report, user())`, updates `daily_report_slots.work_notes` and `last_saved_at = now()` on the existing row (**update, never duplicate**).
- **Two-Tab Conflict:** Returns `updated_at` timestamp; if the report is already `submitted`/`is_locked`, returns `409` / error so the second tab reloads in read-only mode.

---

## 4. Edit Rules After Submit/Lock & D13 Revised (No Master Toggle)
- **Edit Rules:** Existing RBAC (`$canEdit || $canEditDraft`) is preserved per `CLAUDE.md` Golden Rule 1 (no RBAC changes).
- **D13 Revised (Intentional Exception to `CLAUDE.md` Rule 5):**
  - There is **NO** `slot_reporting_enabled` master toggle. The old 3-field form (`summary`, `blockers`, `next_plan`) is **fully replaced** by the slot-based form on `create`/`store`/`edit`/`update`.
  - `summary`, `blockers`, and `next_plan` are all `longText` **nullable** in `daily_reports` (verified in `01_existing_dailyreports_audit.md`), so new slot-based reports (`is_slot_based = true`) save `null` for those 3 columns. Old columns are never dropped, and legacy reports (`is_slot_based = false`) remain readable on `show`/`index`.
  - Only **two** settings toggles exist:
    1. `auto_lock_enabled` (existing, unchanged semantics — now applies to slot reports and both Day & Load crons).
    2. `load_mode_feature_enabled` (new, default `false` — controls whether users see/use Load Mode).
  - **Enforcement / Missing Reports "Done" Rule:**
    - For `shift_type = 'day'`, a report counts as "done" when `status = 'submitted'` **OR** (`auto_lock_enabled = true` AND `status = 'draft'` AND **at least one slot has non-empty `work_notes`**). Opening `create` with all empty slots does **not** satisfy Enforcement/Missing Reports.

---

## 5. Deploy-Day Handling for Existing Legacy Rows (`is_slot_based = false`)
If production is deployed mid-day, some users may already have a `today` report with `is_slot_based = false` (draft or submitted):
1. **Option 1 — Off-Hours Deploy Window:** Deploy after 12:00 AM auto-lock (when all prior-day drafts are locked and no `today` rows exist yet).
2. **Option 2 — Read-Only Legacy:** Any `is_slot_based = false` row is read-only on `show`; `edit` is disabled. (Risk: blocks a user who saved a legacy draft earlier that morning.)
3. **Option 3 — One-Time Legacy `edit` Fallback:** In `DailyReportController::edit()` / `update()`, if `$report->is_slot_based === false`, render the legacy `edit` form; all new `create` calls use the slot workspace.

**Recommendation:** Combine **Option 1 (off-hours deploy)** + **Option 3 (one-time legacy `edit` fallback)** so even if deployed mid-day, existing same-day legacy drafts can still be edited and Final Submitted without breaking.
