# P2_05 — UI Plan (Worksuite-Native Components)

> **Mode:** Design Only (No code, no migrations, no commits)  
> **UI RULE (Mandatory):** Before building any UI element (date/time picker, select, checkbox, modal, table), find an existing core Worksuite view that already uses it, copy that exact pattern, and state the source file path. **Never** use raw HTML5 widgets (`<input type="time/date">`). If unsure, ask instead of improvising. Do not copy from `Procurement`, `Inventory`, or `Gatepass`.

---

## 1. Settings UI (`Settings → Daily Report Settings`)
Extends `Modules/DailyReports/Resources/views/settings/index.blade.php` with a **Slot Management** section (admin-only, D9):
- `<x-forms.checkbox>` — **Enable Auto-Lock** (`auto_lock_enabled`, existing)
- `<x-forms.checkbox>` — **Enable Load Mode (Night Shift 6 PM – 9 AM)** (`load_mode_feature_enabled`, default OFF)
- `<x-forms.select multiple>` — **Select Employees/Admins Allowed for Load Mode** (`load_mode_user_ids`, shown when `load_mode_feature_enabled` is checked; uses the exact same Worksuite `selectpicker` + `Select All / Deselect All` pattern as `reporter_ids`, **independent** of `reporter_ids` — ticked users get Load Mode access even if unticked in regular `reporter_ids`)
- `<x-forms.select>` — **Slot Interval** (`60` = 1h, `120` = 2h, `180` = 3h, `240` = 4h, or custom `15–720` mins) + helper note: *"Changes apply from tomorrow (D8)."*
- `<x-forms.text>` / time pickers — **Day Shift** (`09:00 AM` – `06:00 PM`, validated `start < end`), **Lunch Break** (`01:00 PM` – `02:00 PM`, optional/clearable, validated inside day window), **Load Mode** (`06:00 PM` – `09:00 AM`), **Load Auto-Lock Time** (`09:30 AM`).

---

## 2. `create` / `edit` Slot Workspace (`/account/daily-reports/create`)
```text
+-----------------------------------------------------------------------+
| Daily Report — Dec 5, 2026 (Day Shift)        [Status: Draft]         |
| [ Toggle: Load Mode (6 PM - 9 AM) ]           [ Final Submit All ]    |
+-----------------------------------------------------------------------+
| [ 09:00 AM – 11:00 AM ]                               Saved 10:15 AM  |
|   PMS Activity:                                                       |
|   • Task #412 "Fix Login" — Status changed to In Progress (09:42 AM)  |
|   • Ticket #88 "API Error" — Replied (10:10 AM)                       |
|   Work Notes: [ <textarea> Auto-saves as you type... </textarea> ]    |
+-----------------------------------------------------------------------+
| [ Break: 01:00 PM – 02:00 PM ] (Read-Only)                            |
|   Break-time Activity: • Task #415 commented (01:20 PM)               |
+-----------------------------------------------------------------------+
| [ 02:00 PM – 04:00 PM ]                                    Draft      |
|   ...                                                                 |
+-----------------------------------------------------------------------+
```
- **Load Mode ON State (`GET /account/daily-reports/load-mode`):**
  - Uses the **D7 date rule** (`localTime < load_end_time` → `yesterday`, else `today`), NOT `"today"`.
  - If a `'load'` `daily_reports` header already exists for that shift's `report_date`, always show the Load section on `create`/`edit`. Otherwise, the Load Mode toggle is **screen-only** and calls `GET /account/daily-reports/load-mode` via `$.easyAjax` to return the computed overnight slots (`18:00` → `09:00` next day) in memory until the first non-empty `slotSave` creates the header + slots.
- **Attachments (`daily_report_files` + Right Modal + Dropzone):**
  - Preserve the right-modal (`open-right-modal`) layout (`f57068728`), Dropzone CSS/JS asset loading (`4fd6f5a66`), and `$file->company_id = company()->id;` in `DailyReportController@storeFile`.
  - **Orphan File Handling:** If a user uploads a file *before* typing in any slot, `storeFile` saves it with `daily_report_id = null` and returns `file_id`; the JS holds `file_id[]` and passes them on the first non-empty `slotSave` to link `daily_report_id`. Unlinked files older than 24h are ignored / cleaned up.
- **`total_logged_minutes` / `timelog_ids_snapshot`:** Still computed from `ProjectTimeLog` on lazy header creation and refreshed on Final Submit so existing logged-hours metrics remain accurate.
- **Final Submit:** `<x-forms.button-primary>` triggers `Swal.fire` confirmation, then `POST /account/daily-reports/{id}/final-submit` (validates `>= 1` non-empty slot).

---

## 3. `show`, `index` & `DailyReportDataTable` / Employee-Wise Reports
- **`show` Page (`ajax/show.blade.php` & `show.blade.php`):**
  - If `is_slot_based = true`: renders each slot card (`slot_label`, `work_notes`, snapshotted/live PMS activities), the read-only **Break-time Activity** section (if any), `total_logged_minutes`, and `daily_report_files` attachments.
  - If `is_slot_based = false` (legacy): renders the original `summary`, `blockers`, `next_plan`, timelogs, and attachments unchanged (D11).
- **`index` Page (`/account/daily-reports`):**
  - Top summary cards show **Today's Day Report** status AND **Today's Load Mode** status (when `load_mode_feature_enabled = true`).
  - History table adds a **Shift** badge (`Day` / `Load`) and slot completion count (e.g. `4/4 slots`) for `is_slot_based = true` rows, while legacy rows show `Legacy` / `Summary`.
- **`DailyReportDataTable` & Employee-Wise Reports:**
  - Adds a `Shift` column (`Day` / `Load`) and displays filled-slot summary/count for `is_slot_based = true` rows (while keeping `total_logged_minutes` and existing filters intact).
