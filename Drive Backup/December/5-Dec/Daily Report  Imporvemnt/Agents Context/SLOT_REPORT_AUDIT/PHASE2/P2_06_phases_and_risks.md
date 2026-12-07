# P2_06 — Implementation Phases, Test Plan & Risks

> **Mode:** Design Only (No code, no migrations, no commits)

---

## 1. Phased Implementation Plan & Revert Plan (No Toggle Fallback)
Because there is no `slot_reporting_enabled` master toggle, every phase must be cleanly revertable:
1. **Phase 2A — Additive Migrations, Models & `shift_type = 'day'` Scoping:**
   - Add `load_mode_feature_enabled` (default `false`) + slot columns to `daily_report_settings`, `shift_type` + `is_slot_based` to `daily_reports`, create `daily_report_slots` and `daily_report_slot_activities` (with `daily_report_id` + nullable `daily_report_slot_id`), and add `(user_id, created_at)` / `(user_id, start_time)` indexes.
   - **Scope all 8 existing query sites with `where('shift_type', 'day')` in Phase 2A:** `AutoLockDailyReportsCommand`, `DailyReportEnforcementService`, `DailyReportController::missingReports()`, `DailyReportReportController::index()`, `DashboardComposer`, and `DailyReportController` `index`/`create`/`store` existing-checks. All existing rows default to `'day'`, so production behavior is unchanged, and the 12:00 AM day cron will never lock load drafts mid-shift.
   - **Revert:** `git revert <commit>` + `php artisan migrate:rollback --step=4`. *(Note: Rolling back the `UNIQUE (user_id, report_date, shift_type)` change is valid **only before any `shift_type = 'load'` rows exist**; once load rows exist, rollback requires removing/archiving load rows first.)*
2. **Phase 2B — Settings UI, `load_mode_user_ids` & `SlotGeneratorService`:**
   - Add **1 new additive migration** (`load_mode_user_ids` `text` nullable on `daily_report_settings`, never modifying Phase 2A migrations).
   - Add Slot Management fields (with validation: interval `15–720`, `start < end`, break inside day window) + independent `load_mode_user_ids` multi-select dropdown (same Worksuite `selectpicker` UI as `reporter_ids`, toggled visible when `load_mode_feature_enabled` is checked) to `DailyReportSettingController` + `settings/index.blade.php`; build `SlotGeneratorService` (in-memory computation + read-only `effective_from` interval resolution).
   - **Revert:** `git revert <commit>` + `php artisan migrate:rollback --step=1`.
3. **Phase 2C — `PmsActivitySyncService` (+ `ticket_activities`):**
   - Build live query + batch snapshot logic (labeling `"Status changed"` only when `board_column_id` changed, else `"Task updated"`); add `ticket_activities` table + `TicketObserver`.
   - **Revert:** `git revert <commit>` + `php artisan migrate:rollback --step=1`.
4. **Phase 2D — Slot Workspace UI (`day` shift), Lazy Save & `show`/`index`:**
   - Replace `create`/`store`/`edit`/`update` with slot workspace (lazy header creation on first non-empty `slotSave`, attachments, `show` slot view, `$canSubmit` RBAC check on `slotSave`).
   - **Revert:** `git revert <commit>` (immediately restores 3-field form).
5. **Phase 2E — Load Mode UI & Load Auto-Lock Cron (Last Phase):**
   - Add Load Mode toggle (`toggleLoadMode` with `$canSubmit` RBAC check + D7 date rule), `DailyReportLockService` additive `||` rule for `'load'`, and `AutoLockLoadReportsCommand` (`daily-reports:auto-lock-load`).
   - **Revert:** `git revert <commit>` (or turn `load_mode_feature_enabled` OFF in Settings).

---

## 2. Staging / Local Test Checklist (Before Production Deploy)
- [ ] Test the `UNIQUE (user_id, report_date)` → `UNIQUE (user_id, report_date, shift_type)` migration swap and rollback on a **copy of the production DB** before deploying.
- [ ] Run all Phase 2A migrations and verify `migrate:rollback` works cleanly (before any load rows exist).
- [ ] Verify opening `create` with empty slots creates **zero** DB rows in `daily_reports` and `daily_report_slots`.
- [ ] Verify first non-empty `slotSave` creates header + slots in one transaction, and subsequent saves update without duplicating.
- [ ] Verify `SlotGeneratorService` for 1h/2h/3h/4h, break window (1–2 PM), and midnight-crossing Load Mode (6 PM–9 AM).
- [ ] Verify all 4 Load Mode D7 date-attribution examples: `1:00 AM` (yesterday), `7:00 AM` (yesterday), `3:00 PM` (today), `7:00 PM` (today).
- [ ] Verify legacy reports (`is_slot_based = false`) render properly on `show` and `index` (and same-day legacy drafts remain editable via one-time fallback).
- [ ] Verify Final Submit rejects all-empty slots on `is_slot_based = true` with a clear validation error, while legacy rows remain exempt.
- [ ] Dry-run `daily-reports:auto-lock` (day) and `daily-reports:auto-lock-load` (load) to confirm Day cron **never** locks Load drafts and Load cron **never** locks Day drafts.
- [ ] Verify `slotSave` and `toggleLoadMode` enforce `$canSubmit` (`add_daily_report` + `reporter_ids`) RBAC.

---

## 3. Top Risks & Items Needing Lead Awareness
1. **Historical Ticket Activity Gap:** No `ticket_activities` table exists today; past ticket status changes cannot be recovered.
2. **Core Controller Approval:** Fixing `TaskController::changeBulkStatus` / `TicketController::changeBulkStatus` requires touching core Worksuite controllers outside `Modules/DailyReports/`.
3. **Load Mode Date Attribution (D7):** A 2:00 AM slot belongs to the previous day's `report_date` — UI must clearly label *"Load Mode (Started Dec 5, 6:00 PM)"* so users aren't confused.
4. **Break Window (D2):** Default 1:00–2:00 PM break is configurable; lead should be aware break-time PMS activity is shown read-only.
