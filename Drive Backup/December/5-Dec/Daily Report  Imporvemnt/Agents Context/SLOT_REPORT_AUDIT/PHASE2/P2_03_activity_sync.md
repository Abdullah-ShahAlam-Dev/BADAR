# P2_03 — PMS Activity Synchronization Design

> **Mode:** Design Only (No code, no migrations, no commits)  
> **Rule:** Sync must use actual activity logs with timestamps — **never infer activity from current status.**

---

## 1. Source Tables, Queries & Index Plan

All `created_at` / `start_time` columns are stored in **UTC**. For any slot `[slot_start_utc, slot_end_utc)`, `PmsActivitySyncService` queries:

| Activity Type | Source Table | User Column | Timestamp Column | Current Index Status | Additive Fix Needed |
|---|---|---|---|---|---|
| **Task Updates / Status / Completion** | `task_history` | `user_id` | `created_at` | No `(user_id, created_at)` index | Add `INDEX (user_id, created_at)` |
| **Task Comments** | `task_comments` | `user_id` | `created_at` | No `(user_id, created_at)` index | Add `INDEX (user_id, created_at)` |
| **Task Time Logs** | `project_time_logs` | `user_id` | `start_time` | No `(user_id, start_time)` index | Add `INDEX (user_id, start_time)` |
| **Ticket Replies** | `ticket_replies` | `user_id` | `created_at` | No `(user_id, created_at)` index | Add `INDEX (user_id, created_at)` |
| **Ticket Updates / Status / Completion** | **MISSING** (`ticket_activities` does not exist) | — | — | No table | Add `ticket_activities` table + `TicketObserver` (going-forward only) |

### Verified Real DB Timestamp Samples (Read-Only Check)
Verified against database (`APP_TZ=UTC`, converted using `company()->timezone`, never hardcoded):
- `task_history (id=5444)`: `raw_created_at = 2026-09-26 13:49:48` (UTC) → `2026-09-26 18:49:48` (company timezone)
- `ticket_replies (id=1995)`: `raw_created_at = 2026-09-26 14:39:37` (UTC) → `2026-09-26 19:39:37` (company timezone)
- `project_time_logs (id=99)`: `raw_start_time = 2026-09-16 09:49:42` (UTC) → `2026-09-16 14:49:42` (company timezone)
*(Note: No live task mutation was performed because Phase 2 is strictly NO CODE / NO DB MUTATION; UTC storage is verified via `config/app.php:115` and the read-only DB rows above.)*

### Task History Labeling Rule (`task_history.details === 'statusActivity'`)
- Because `TaskObserver::updated` writes `details = 'statusActivity'` on **every** task save, `PmsActivitySyncService` must label an entry **"Status changed"** **only** if `board_column_id` actually changed compared to the previous `task_history` entry for that task; otherwise label it **"Task updated"**.

### Known Gaps & Unrecoverable History (Flagged for Lead)
1. **Historical Ticket Status/Updates:** Because `ticket_activities` does not exist today, historical ticket status changes or field edits **can never be recovered** for past dates. Only `ticket_replies` exist historically.
2. **Bulk Status Updates (`TaskController::changeBulkStatus`, `TicketController::changeBulkStatus`):** Both use mass `Model::whereIn(...)->update(...)`, which bypasses Eloquent Observers.
   - **Flag:** Modifying `TaskController` or `TicketController` is outside `Modules/DailyReports/` and touches core Worksuite controllers. We recommend **asking for explicit approval** before adding explicit history-logging calls to those two bulk methods.

---

## 2. Live Query (Draft) vs. Snapshot (Final Submit / Auto-Lock)
- **While `daily_reports.status === 'draft'`:** `PmsActivitySyncService` runs **live queries** against `task_history`, `task_comments`, `project_time_logs`, `ticket_replies` (and `ticket_activities` once added) for `[slot_start_utc, slot_end_utc)` so the user sees real-time PMS activity as they work.
- **At Final Submit or Auto-Lock:** `DailyReportLockService::finalSubmit()` calls `PmsActivitySyncService::snapshotForReport($report)` inside the transaction, writing the fetched activities into `daily_report_slot_activities`. Submitted/locked reports read from `daily_report_slot_activities` so history is immutable even if tasks/tickets are later edited or deleted.

---

## 3. Break-Time Activity Display (D2)
- If `break_start_time` and `break_end_time` are configured on `daily_report_settings` for Day Shift, `PmsActivitySyncService` also queries `[break_start_utc, break_end_utc)` for `user_id`.
- If any activities are found during the break window, they are returned as a **read-only "Break-time Activity" section** between the morning and afternoon slots. On Final Submit / Auto-Lock, they are snapshotted into `daily_report_slot_activities` with `daily_report_id = $report->id`, `daily_report_slot_id = null`, and `is_break_time = true`. No `work_notes` textarea is rendered for the break window.
