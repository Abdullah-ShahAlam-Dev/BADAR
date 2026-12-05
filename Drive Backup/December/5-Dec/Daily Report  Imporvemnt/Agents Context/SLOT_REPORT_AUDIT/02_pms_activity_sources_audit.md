# 02 — PMS Activity & History Data Sources Audit

> **Mode:** Audit Only (No code or DB changes made)  
> **Rule:** Sync must use actual activity logs with timestamps — **never infer activity from a task's or ticket's current status.**

---

## 1. Global Timestamp Behavior
- `config/app.php:115`: `'timezone' => env('DB_TIMEZONE', 'UTC')` (neither `.env` nor `.env.example` overrides this).
- All Eloquent `created_at` / `updated_at` `TIMESTAMP` columns, `ProjectTimeLog.start_time`/`end_time`, and `tasks.verified_at` are stored in **UTC** and converted to `company()->timezone` on display.
- **Exceptions:** `tasks.completed_on` (`DATETIME`) stores UTC date with `00:00:00`; `tickets.close_date` (`DATE`) stores `now(company()->timezone)->format('Y-m-d')`.

---

## 2. Existing Activity & History Tables

### A. Task Sources
1. **`task_history` (`App\Models\TaskHistory`)**
   - **Columns:** `id`, `task_id` (FK -> `tasks.id`), `sub_task_id` (FK -> `sub_tasks.id`, nullable), `user_id` (actor, NOT NULL, FK -> `users.id`), `details` (`text` — translation key suffix: `'createActivity'`, `'statusActivity'`, `'fileActivity'`, `'subTaskCreateActivity'`, `'subTaskUpdateActivity'`, `'timerStartedBy'`, `'timerStoppedBy'`), `board_column_id` (FK -> `taskboard_columns.id`, nullable), `created_at`, `updated_at` (UTC).
   - **Indexes:** Single-column FK indexes on `task_id`, `sub_task_id`, `user_id`, `board_column_id`. **No `(user_id, created_at)` or `created_at` index.**
2. **`task_comments` (`App\Models\TaskComment`)**
   - **Columns:** `id`, `task_id`, `user_id`, `added_by`, `last_updated_by`, `comment`, `created_at`, `updated_at` (UTC).
   - **Indexes:** Single-column FK indexes only. **No `(user_id, created_at)` or `created_at` index.**
3. **`task_notes` (`App\Models\TaskNote`)**
   - **Columns:** `id`, `task_id`, `user_id` (nullable, no FK), `added_by`, `last_updated_by`, `note`, `created_at`, `updated_at` (UTC).
   - **Indexes:** `task_id`, `added_by`, `last_updated_by`.
4. **`task_files` (`App\Models\TaskFile`)**
   - **Columns:** `id`, `user_id`, `task_id`, `filename`, `is_qc_proof`, `added_by`, `last_updated_by`, `created_at`, `updated_at` (UTC).
   - **Indexes:** Single-column FK indexes only.
5. **`sub_tasks` (`App\Models\SubTask`) & `sub_task_comments` (`App\Models\SubTaskComment`) & `sub_task_files` (`App\Models\SubTaskFile`)**
   - `sub_tasks`: `id`, `task_id`, `parent_id`, `title`, `status`, `priority`, `assigned_to`, `added_by`, `last_updated_by`, `created_at`, `updated_at`.
   - `sub_task_comments`: `id`, `sub_task_id`, `user_id`, `comment`, `created_at`, `updated_at`.
6. **`project_time_logs` (`App\Models\ProjectTimeLog`)**
   - **Columns:** `id`, `company_id`, `project_id`, `task_id`, `user_id`, `start_time` (UTC), `end_time` (UTC), `memo`, `total_hours`, `total_minutes`, `created_at`, `updated_at`.
   - **Indexes:** Single-column indexes on `user_id`, `start_time`, `end_time`, etc. **No composite `(user_id, start_time)` or `(user_id, created_at)` index.**

### B. Ticket Sources
1. **`ticket_activities` / `TicketActivity`: DOES NOT EXIST** in `app/Models/`, `database/migrations/`, or `database/schema/mysql-schema.dump`.
2. **`tickets` (`App\Models\Ticket`)**
   - Current state only (overwritten on edit): `user_id`, `agent_id`, `agent_assigned_by`, `added_by`, `last_updated_by`, `status` (`open`, `pending`, `resolved`, `closed`), `priority`, `close_date`, `created_at`, `updated_at`.
   - Indexes: `tickets_updated_at_index (updated_at)` + single-column FK indexes.
3. **`ticket_replies` (`App\Models\TicketReply`)**
   - **Columns:** `id`, `ticket_id`, `user_id` (replier), `message`, `created_at`, `updated_at` (UTC).
   - **Indexes:** Single-column FK indexes on `ticket_id`, `user_id`. **No `(user_id, created_at)` or `created_at` index.**
4. **`ticket_files` (`App\Models\TicketFile`)**
   - `id`, `user_id`, `ticket_reply_id`, `filename`, `created_at`, `updated_at`.

### C. Project & User Activity Sources
1. **`project_activity` (`App\Models\ProjectActivity`)**: Has `project_id`, `activity`, `created_at`, `updated_at` — **NO `user_id` column**, so per-user attribution is impossible.
2. **`user_activities` (`App\Models\UserActivity`)**: Has `company_id`, `user_id`, `activity`, `created_at`, `updated_at`, but is barely used (only profile updates, timer start/stop, Firebase settings).

---

## 3. Coverage Assessment vs. Lead's Requirements

| Required Activity | Coverage | Details & Gaps |
|---|---|---|
| **Task updates** | **Partially covered** | `TaskObserver::updated` writes `task_history` (`details = 'statusActivity'`) on every `Task::updated` event, even for non-status edits. Gaps: cannot tell which field changed; assignee/CC/label syncs don't trigger `TaskObserver`; `TaskNote` and `SubTaskComment` are not logged in `task_history`. |
| **Task status changes** | **Partially covered** | Individual status changes write `task_history` (`statusActivity` + `board_column_id`). Gaps: `TaskController::changeBulkStatus` (L114) uses mass `update()` and bypasses `TaskObserver` completely; no `old_board_column_id` stored; `SubTaskController::changeStatus` logs generic `'subTaskUpdateActivity'` without the subtask's new status. |
| **Task completion** | **Partially covered** | Writes `task_history` (`statusActivity`, `board_column_id = completed column`) + sets `tasks.completed_on` (date-only). Gaps: bulk status change skips observer; `completed_on` is overwritten if reopened. |
| **Ticket updates** | **Missing** | No `ticket_activities` table exists. Only `ticket_replies` logs replies; edits to `subject`, `priority`, `agent_id`, `group_id`, etc. have no history. |
| **Ticket status changes** | **Missing** | No history table. `TicketController::changeBulkStatus` (L106) also uses mass `update()`, bypassing `TicketObserver`. |
| **Ticket completion (resolved/closed)** | **Missing** | Only current state on `tickets` (`status`, `close_date`, `last_updated_by`, `updated_at`). No immutable log of who resolved/closed a ticket and when. |

---

## 4. Query Cost & Recommendation: Live Query vs. Snapshot Table

### Query Cost
- None of `task_history`, `task_comments`, `ticket_replies`, or `project_time_logs` have a composite `(user_id, created_at)` index.
- Fetching activities for a user between `slot_start` and `slot_end` (converted from `company()->timezone` to UTC) will require scanning by `user_id` and filtering `created_at` in memory/range. Adding composite `(user_id, created_at)` indexes (additive migration) will make these queries fast.

### Live Query vs. Snapshot Table Trade-offs
| Aspect | Live Query from Existing Logs | Snapshot into New Table (e.g. `daily_report_slot_activities`) |
|---|---|---|
| **Accuracy** | Always reflects current source records, but if a task/ticket is deleted or a title edited later, history changes. | Preserves exact title/details at the time the report was drafted/submitted. |
| **Performance** | Queries 4–6 tables per slot/day on every page load. | Single fast query on `slot_id` once synced/snapshotted. |
| **Ticket Gaps** | Cannot show ticket status changes unless a new `ticket_activities` table/observer is added. | Still needs `ticket_activities` (or observer) to capture ticket status changes going forward. |

**Recommendation:** Use **Live Query** while the day's report is in `draft` (so the user sees real-time PMS activities as they work), and **Snapshot** the fetched activities into JSON or a child table on **Final Submit / Auto-Lock** so submitted/locked reports remain immutable. Additionally, add a lightweight `ticket_activities` table (via `TicketObserver`) if ticket status/update tracking is required.
