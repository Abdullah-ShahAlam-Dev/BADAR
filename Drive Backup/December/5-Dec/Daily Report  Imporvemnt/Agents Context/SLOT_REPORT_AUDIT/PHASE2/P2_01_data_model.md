# P2_01 — Data Model, ERD & Option A vs. Option B

> **Mode:** Design Only (No code, no migrations, no commits)  
> **Decisions Applied:** D1–D13

---

## 1. Critical Architectural Choice: `daily_reports` Unique Key (`user_id, report_date`)

Currently `daily_reports` has `UNIQUE (user_id, report_date)`. With **Load Mode (D5)** being a separate report for 6:00 PM → 9:00 AM next day, we must compare two options:

### Option A: One Header Row per `(user_id, report_date)` + `shift_type` on Slots
- Keep `UNIQUE (user_id, report_date)` untouched.
- Add `load_mode_enabled`, `load_status` (`draft`/`submitted`), `load_is_locked`, `load_locked_at`, `load_submitted_at`, `load_auto_submitted_at` on `daily_reports`.
- **Pros:** Zero change to `UNIQUE (user_id, report_date)`; `DailyReportLockService`, `DailyReportEnforcementService`, and `MissingReports` keep 1-row-per-user-per-day.
- **Cons:** `daily_reports` becomes a "double header" with duplicated status/lock columns (`status` vs `load_status`). `AutoLockDailyReportsCommand` and `DailyReportDataTable` must check two sets of columns on the same row. Also, if a user *only* submits Load Mode, a `daily_reports` row exists—so `MissingReports` (which checks "any row = done") would falsely mark their Day Report as submitted unless extra `day_started` / `status` filters are added everywhere.

### Option B: Second Header Row per `shift_type` (`UNIQUE (user_id, report_date, shift_type)`)
- Add `shift_type` (`enum('day', 'load')`, NOT NULL, default `'day'`) to `daily_reports`.
- Replace `UNIQUE (user_id, report_date)` with `UNIQUE (user_id, report_date, shift_type)` (additive migration: add `shift_type` with default `'day'`, add new unique index, drop old unique index).
- **Impact Analysis:**
  1. **`DailyReportLockService`:** Currently requires `report_date === companyToday`. With an additive `||` condition for `shift_type = 'load'` (allowing edit/final-submit until `load_auto_lock_time` next day), `DailyReportLockService` handles both `'day'` and `'load'` rows cleanly.
  2. **`AutoLockDailyReportsCommand` (Day Cron):** Adds `->where('shift_type', 'day')` (moved to Phase 2A so day cron never locks load drafts mid-shift). **Load Cron:** Queries `->where('shift_type', 'load')`. Completely clean separation (D4, D5).
  3. **`DailyReportEnforcementService`:** Adds `->where('shift_type', 'day')` so a Load Mode report never satisfies the Day Report prompt.
  4. **`MissingReports` & `DailyReportReportController::index()` & `DashboardComposer`:** Add `->where('shift_type', 'day')` so a load-only row **never** hides a missing day report.
  5. **`DailyReportDataTable` & `index.blade.php`:** Can display a clean `Shift` badge (`Day` / `Load`) per row, and `index.blade.php` shows both Today's Day Report card and Today's Load Mode card.

### Recommendation: **Option B (`UNIQUE (user_id, report_date, shift_type)`)**
**Why:** Option B keeps the state machine (`status`, `is_locked`, `locked_at`, `submitted_at`, `auto_submitted_at`) single-purpose per row, avoids duplicating 5+ lock columns on `daily_reports`, and lets `DailyReportLockService` work identically for both Day and Load reports.

---

## 2. Entity-Relationship Diagram (ERD)

```mermaid
erDiagram
    companies ||--o{ daily_report_settings : has
    companies ||--o{ daily_reports : has
    users ||--o{ daily_reports : submits
    daily_reports ||--o{ daily_report_slots : contains
    daily_report_slots ||--o{ daily_report_slot_activities : snapshots

    daily_report_settings {
        bigint id PK
        int company_id FK
        text reporter_ids
        boolean auto_lock_enabled
        boolean load_mode_feature_enabled
        text load_mode_user_ids "nullable array, independent of reporter_ids"
        int slot_interval_minutes
        time day_start_time
        time day_end_time
        time break_start_time
        time break_end_time
        time load_start_time
        time load_end_time
        time load_auto_lock_time
        date effective_from
        int pending_interval_minutes
    }

    daily_reports {
        bigint id PK
        int company_id FK
        int user_id FK
        date report_date
        enum shift_type "day | load"
        boolean is_slot_based
        enum status "draft | submitted"
        boolean is_locked
        timestamp locked_at
        timestamp submitted_at
        timestamp auto_submitted_at
    }

    daily_report_slots {
        bigint id PK
        bigint daily_report_id FK
        int company_id FK
        int user_id FK
        date report_date
        enum shift_type "day | load"
        datetime slot_start_utc
        datetime slot_end_utc
        string slot_label
        int sort_order
        longtext work_notes
        enum status "draft | submitted"
        timestamp last_saved_at
    }

    daily_report_slot_activities {
        bigint id PK
        bigint daily_report_id FK
        bigint daily_report_slot_id FK "nullable for break/outside-hours"
        string source_type "task_history | task_comment | timelog | ticket_reply | ticket_activity"
        bigint source_id
        string title
        text details
        datetime activity_at_utc
        boolean is_break_time
    }
```

---

## 3. Additive Migration Plan

1. **`add_slot_settings_to_daily_report_settings_table`**
   - `load_mode_feature_enabled` (`boolean`, default `false` — D13 revised; **no** `slot_reporting_enabled` master toggle)
   - `slot_interval_minutes` (`unsignedSmallInteger`, default `120` = 2h)
   - `pending_interval_minutes` (`unsignedSmallInteger`, nullable — for D8 next-day change)
   - `effective_from` (`date`, nullable — D8)
   - `day_start_time` (`time`, default `'09:00:00'`)
   - `day_end_time` (`time`, default `'18:00:00'`)
   - `break_start_time` (`time`, nullable, default `'13:00:00'` — D2)
   - `break_end_time` (`time`, nullable, default `'14:00:00'` — D2)
   - `load_start_time` (`time`, default `'18:00:00'`)
   - `load_end_time` (`time`, default `'09:00:00'`)
   - `load_auto_lock_time` (`time`, default `'09:30:00'` — D5)
2. **`add_shift_type_to_daily_reports_table`**
   - `shift_type` (`enum('day', 'load')`, default `'day'`, after `report_date`)
   - `is_slot_based` (`boolean`, default `false`, after `shift_type`) — preserves legacy text reports (D11)
   - Add `UNIQUE (user_id, report_date, shift_type)`, then drop old `UNIQUE (user_id, report_date)`.
   - *(Note: Header + slot rows are created lazily in one transaction on first non-empty `slotSave`, not on page open.)*
3. **`create_daily_report_slots_table`**
   - `id`, `daily_report_id` (FK CASCADE), `company_id` (FK CASCADE), `user_id` (FK CASCADE), `report_date` (`date`), `shift_type` (`enum('day','load')`), `slot_start_utc` (`dateTime`), `slot_end_utc` (`dateTime`), `slot_label` (`varchar(64)`), `sort_order` (`unsignedSmallInteger`), `work_notes` (`longText`, nullable), `status` (`enum('draft','submitted')`, default `'draft'`), `last_saved_at` (`timestamp`, nullable), `created_at`, `updated_at`.
   - **Unique:** `UNIQUE (daily_report_id, slot_start_utc)` (prevents duplicate slots).
   - **Index:** `INDEX (user_id, report_date, shift_type)`.
4. **`create_daily_report_slot_activities_table`** (for Final Submit / Auto-Lock snapshots, including break-time / outside-hours activities)
   - `id`, `daily_report_id` (FK -> `daily_reports.id` CASCADE, NOT NULL), `daily_report_slot_id` (FK -> `daily_report_slots.id` CASCADE, **nullable** for break-time or outside-hours activities), `source_type` (`varchar(50)`), `source_id` (`unsignedBigInteger`), `title` (`varchar(255)`), `details` (`text`, nullable), `activity_at_utc` (`dateTime`), `is_break_time` (`boolean`, default `false`), `created_at`, `updated_at`.
   - **Unique:** `UNIQUE (daily_report_id, source_type, source_id)` (for idempotent snapshots).
   - **Index:** `INDEX (daily_report_id)`, `INDEX (daily_report_slot_id)`.
