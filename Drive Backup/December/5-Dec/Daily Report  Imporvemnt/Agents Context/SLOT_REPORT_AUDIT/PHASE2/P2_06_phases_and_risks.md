# P2_06 — Implementation Phases, Test Plan & Risks

> **Mode:** Design Only (No code, no migrations, no commits)

---

## 1. Phased Implementation Plan & Revert Plan (No Toggle Fallback)
Because there is no `slot_reporting_enabled` master toggle, every phase must be cleanly revertable:
1. **Phase 2A — Additive Migrations & Models:**
   - Add `load_mode_feature_enabled` (default `false`) + slot columns to `daily_report_settings`, `shift_type` + `is_slot_based` to `daily_reports`, create `daily_report_slots` and `daily_report_slot_activities`, and add `(user_id, created_at)` / `(user_id, start_time)` indexes.
   - **Revert:** `php artisan migrate:rollback --step=4` + `git revert <commit>`.
2. **Phase 2B — Settings UI & `SlotGeneratorService`:**
   - Add Slot Management fields to `DailyReportSettingController` + `settings/index.blade.php`; build `SlotGeneratorService`.
   - **Revert:** `git revert <commit>` (no schema impact).
3. **Phase 2C — `PmsActivitySyncService` (+ `ticket_activities`):**
   - Build live query + snapshot logic; add `ticket_activities` table + `TicketObserver`.
   - **Revert:** `git revert <commit>` + `php artisan migrate:rollback --step=1`.
4. **Phase 2D — Slot Workspace UI, Auto-Save & Load Mode:**
   - Replace `create`/`store`/`edit`/`update` with slot workspace, add `slotSave` + `toggleLoadMode` endpoints.
   - **Revert:** `git revert <commit>` (immediately restores 3-field form).
5. **Phase 2E — Dual Auto-Lock Crons & Enforcement Updates:**
   - Scope `AutoLockDailyReportsCommand`, `DailyReportEnforcementService` (at least 1 non-empty slot), `MissingReports`, and `DashboardComposer` to `shift_type = 'day'`; add `daily-reports:auto-lock-load`.
   - **Revert:** `git revert <commit>`.

---

## 2. Staging / Local Test Checklist (Before Production Deploy)
- [ ] Run all Phase 2A migrations and verify `migrate:rollback` works cleanly.
- [ ] Verify `SlotGeneratorService` for 1h/2h/3h/4h, break window (1–2 PM), and Load Mode (6 PM–9 AM).
- [ ] Verify legacy reports (`is_slot_based = false`) render properly on `show` and `index` (and same-day legacy drafts remain editable via one-time fallback).
- [ ] Verify Final Submit rejects all-empty slots with a clear validation error.
- [ ] Verify debounced auto-save updates the same `daily_report_slots` row (no duplicates).
- [ ] Verify Enforcement / Missing Reports does **not** mark a user "done" if all slots are empty.
- [ ] Dry-run `daily-reports:auto-lock` (day) and `daily-reports:auto-lock-load` (load) to confirm strict separation.

---

## 3. Top Risks & Items Needing Lead Awareness
1. **Historical Ticket Activity Gap:** No `ticket_activities` table exists today; past ticket status changes cannot be recovered.
2. **Core Controller Approval:** Fixing `TaskController::changeBulkStatus` / `TicketController::changeBulkStatus` requires touching core Worksuite controllers outside `Modules/DailyReports/`.
3. **Load Mode Date Attribution (D7):** A 2:00 AM slot belongs to the previous day's `report_date` — UI must clearly label *"Load Mode (Started Dec 5, 6:00 PM)"* so users aren't confused.
4. **Break Window (D2):** Default 1:00–2:00 PM break is configurable; lead should be aware break-time PMS activity is shown read-only.
