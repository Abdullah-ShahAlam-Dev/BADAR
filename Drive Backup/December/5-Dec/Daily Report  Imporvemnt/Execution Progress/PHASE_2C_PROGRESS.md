# Execution Progress — Phase 2C (`PmsActivitySyncService`, `ticket_activities` & `TicketObserver`)

> **Date:** 2026-12-07  
> **Branch:** `procurement-module`  
> **Commit:** `e0aef6c65` (`feat(daily-reports): Phase 2C ticket_activities, TicketObserver logging, PmsActivitySyncService`) — Local commit only (not pushed)  
> **Next Phase:** Phase 2D-1 (Backend slot endpoints + lock rules + snapshot wiring)

---

## 1. Files Created / Modified (4 Total)
1. **New Migration:** `Modules/DailyReports/Database/Migrations/2026_12_07_000007_create_ticket_activities_table.php`
   - Creates `ticket_activities` (`id`, `company_id` nullable FK, `ticket_id` FK CASCADE, `user_id` nullable FK SET NULL, `type`, `old_value`, `new_value`, `details`, timestamps) with indexes `(user_id, created_at)` and `(ticket_id)`.
2. **New Model:** `app/Models/TicketActivity.php` (`HasCompany`, `ticket()`, `user()`).
3. **Extended Observer:** `app/Observers/TicketObserver.php`
   - Additive only (existing `!isRunningInConsoleOrSeeding()` blocks untouched).
   - Logs `'created'` on `created()`, and `'status_changed'` / `'assigned'` / `'updated'` on `updated()` when `!$ticket->wasRecentlyCreated && user() && !isSeedingData()` (skips console/cron when `user()` is null).
4. **New Service:** `Modules/DailyReports/Services/PmsActivitySyncService.php`
   - `getActivitiesForWindow(userId, companyId, startUtc, endUtc)` — live UTC `[start, end)` queries on `task_history`, `task_comments`, `project_time_logs`, `ticket_replies`, `ticket_activities`.
   - Task history label rule: `"Status changed"` **only** when `board_column_id` differs from the immediately-previous `task_history` row (any user, lower `id`, non-null `board_column_id`) computed in **ONE batch query** (`buildPreviousColumnMap()`); else `"Task updated"`. Never infers from current status.
   - `bucketIntoSlots()` — buckets into slot windows & break window.
   - `snapshotForReport(DailyReport)` — single batch query pass per report, idempotent `insertOrIgnore` into `daily_report_slot_activities` (not yet wired into `DailyReportLockService`, per Phase 2D scope).

---

## 2. Verification Results (`Test Files/verify_phase_2c.php`)
- **Migration + Rollback + Re-migrate:** `2026_12_07_000007_create_ticket_activities_table` passed `up`, `down`, `up`.
- **`ALL_PHASE_2C_CHECKS_PASSED`:**
  - Verified `[start, end)` UTC boundary on real `task_history` row (included at `start`, excluded at `end`).
  - Verified empty window returns `[]`.
  - Verified `TicketObserver` logs `created`, `status_changed` (`open` -> `resolved`), and `updated` (`subject`).
  - Verified multi-user `task_history` label rule (User A col 1 -> User B col 2 -> User A col 2: User A sees `"Task updated"` on second edit, User B row excluded).
  - Verified `getActivitiesForWindow()` with `Auth::login($user)` (`CompanyScope` active) across all 5 queries with zero SQL errors.
  - Verified `snapshotForReport()` called twice is idempotent (`first >= 1, second = 0`).
  - Verified zero test files in project root.
