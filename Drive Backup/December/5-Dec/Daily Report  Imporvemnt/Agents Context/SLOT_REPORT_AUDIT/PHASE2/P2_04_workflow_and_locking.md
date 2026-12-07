# P2_04 — Workflow, Locking, Auto-Save & Toggle Behavior

> **Mode:** Design Only (No code, no migrations, no commits)  
> **Decisions Applied:** D3, D4, D5, D6, D7, D9, D13

---

## 1. State Machine (Per `DailyReport` Header: `day` or `load`)
- **Lazy Header Creation (Before Any DB Row Exists):**
  - Opening `create` (or toggling Load Mode ON) **must NOT write to DB**. Slots are computed in memory and displayed on screen.
  - On the **first `slotSave` with non-empty `work_notes`**, a single `DB::transaction` creates the `daily_reports` header (`status = 'draft'`, `is_slot_based = true`, `shift_type = 'day'|'load'`) AND all `daily_report_slots` rows for that shift, saving `work_notes` on the target slot.
  - **Edge Case (User saves notes then clears all notes):** Keep the existing `daily_reports` header and `daily_report_slots` rows (`work_notes = ''`). Do **not** delete the header (matches legacy behavior if a user empties `summary` on edit). Final Submit will still block submitting all-empty slots; if auto-lock runs, it locks the draft as-is.
- **`draft` (`is_locked = false`):**
  - Each slot in `daily_report_slots` has `status = 'draft'` and auto-saves `work_notes`.
  - User can edit any slot and trigger **Final Submit** (D3).
  - **Additive `||` Rule in `DailyReportLockService` (`canOwnerEditDraft` & `canOwnerFinalSubmit`):**
    - Currently `DailyReportLockService` requires `$report->report_date->toDateString() === $this->companyToday($report)`.
    - Keep that exact check for `'day'`, and add an additive `||` branch for `'load'`:
      `($report->shift_type === 'day' && $reportDate === $companyToday) || ($report->shift_type === 'load' && now($tz)->lt(Carbon::parse($reportDate . ' ' . $loadAutoLockTime, $tz)->addDay()))`
    - This allows a user to edit and Final Submit yesterday's Load Mode draft until `load_auto_lock_time` (e.g. `09:30 AM`) the next morning.
- **`submitted` (`is_locked = true`):**
  - Triggered by **Final Submit** (user clicks Final Submit -> `Swal.fire` confirmation -> `POST /account/daily-reports/{id}/final-submit`) OR by **Auto-Lock Cron**.
  - **Final Submit Validation:** Applies **only** to `is_slot_based = true` (legacy rows `is_slot_based = false` are exempt). Requires at least one slot with non-empty `work_notes` (`trim($slot->work_notes) !== ''`). If all slots are empty, return `422` / `Reply::error('Please enter work notes in at least one time slot before submitting.')`.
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
   - Must check `$lockService->isAutoLockEnabled($company->id)` (skips company if `auto_lock_enabled = false`, same as Day cron).
   - Runs hourly (or every 30 mins) and checks if `now($companyTimezone)->format('H:i') >= $setting->load_auto_lock_time` (default `09:30`).
   - Query: `DailyReport::where('company_id', $company->id)->where('shift_type', 'load')->where('status', 'draft')->where('is_locked', false)->where('report_date', '<', $today)`.
   - Because `report_date` is the date the shift **started** (D7), a Load report started on Dec 5 at 6:00 PM has `report_date = 2026-12-05`. At `2026-12-06 09:30 AM`, `report_date < 2026-12-06` is true, so it locks cleanly after the 9:00 AM shift ends!
   - **Catch-up & Idempotency:** Because the query uses `report_date < $today` (not `= yesterday`) and `status = 'draft'`, if the server misses `09:30 AM`, the next run automatically catches up and locks all missed load drafts idempotently.
   - **Snapshot Cost in Cron Chunks:** Snapshotting 100 reports × 5–9 slots × 4 tables per chunk would run thousands of queries if done per-slot. Optimize `PmsActivitySyncService::snapshotForReport($report)` to query each source table **once per report** over `[min_slot_start_utc, max_slot_end_utc)` and bucket activities into slots in memory before bulk-inserting `daily_report_slot_activities`.
   - **Never touches `shift_type = 'day'`.**
   - **Do NOT change** how crons handle already-`submitted` rows or legacy (`is_slot_based = false`) rows.

---

## 3. Auto-Save Design (Debounce + Race-Safe Lazy Save + Future Slot Rule)
- **Endpoint:** `POST /account/daily-reports/slot-save`
- **Payload (No `slot_id` — since no rows exist before first save):** `report_date`, `shift_type` (`day` | `load`), `slot_start_utc`, `work_notes`, plus optional `file_id[]`s.
- **Server Validation & Race Handling:**
  - Server recomputes valid slot windows via `SlotGeneratorService` for `(report_date, shift_type)` and rejects any `slot_start_utc` not in the computed windows (`422`).
  - **Future Slots Rule:** Slots that have not started yet (`now()->utc()->lt($slotStartUtc)`) are **not editable** (disabled in UI and rejected with `422` on server).
  - First non-empty `slotSave` creates the `daily_reports` header + all `daily_report_slots` rows in one `DB::transaction`. If two tabs race and hit the `UNIQUE (user_id, report_date, shift_type)` constraint (`SQLSTATE 23000`), catch the exception, re-fetch the existing header/slot, and retry as an update (**update, never duplicate**).
- **Frontend:** 1000ms debounce on `textarea` `input` event using `$.easyAjax`, showing per-slot status (`Saving...` → `Saved at HH:MM` / `Save failed — Retry`).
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
  - **Behavior when `auto_lock_enabled = false`:**
    - Existing `canOwnerFinalSubmit()` requires `isAutoLockEnabled() === true` (because in the legacy 3-field form, `store()` saved `status = 'submitted'` directly when `auto_lock_enabled = false`).
    - In the slot-based workspace, auto-save always saves slots as `status = 'draft'` while the user types. Therefore, **Recommendation:** allow Final Submit even when `auto_lock_enabled = false` (`canOwnerFinalSubmit()` allows `is_slot_based = true` drafts regardless of `auto_lock_enabled`), while the 12:00 AM and 9:30 AM auto-lock crons remain **skipped** when `auto_lock_enabled = false`. Otherwise, a user with `auto_lock_enabled = false` could never transition their auto-saved slot draft to `'submitted'`.
  - **Enforcement / Missing Reports "Done" Logic:**
    - Because **Lazy Header Creation** ensures no `daily_reports` row is created until the user saves non-empty `work_notes` in at least one slot, existing Enforcement and Missing Reports ("any row = done") logic stays **unchanged** — only scoped with `where('shift_type', 'day')`.

---

## 5. Deploy-Day Handling for Existing Legacy Rows (`is_slot_based = false`)
If production is deployed mid-day, some users may already have a `today` report with `is_slot_based = false` (draft or submitted):
1. **Option 1 — Off-Hours Deploy Window:** Deploy after 12:00 AM auto-lock (when all prior-day drafts are locked and no `today` rows exist yet).
2. **Option 2 — Read-Only Legacy:** Any `is_slot_based = false` row is read-only on `show`; `edit` is disabled. (Risk: blocks a user who saved a legacy draft earlier that morning.)
3. **Option 3 — One-Time Legacy `edit` Fallback:** In `DailyReportController::edit()` / `update()`, if `$report->is_slot_based === false`, render the legacy `edit` form; all new `create` calls use the slot workspace.

**Recommendation:** Combine **Option 1 (off-hours deploy)** + **Option 3 (one-time legacy `edit` fallback)** so even if deployed mid-day, existing same-day legacy drafts can still be edited and Final Submitted without breaking.
