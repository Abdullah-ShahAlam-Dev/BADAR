# P2_05 — UI Plan (Worksuite-Native Components)

> **Mode:** Design Only (No code, no migrations, no commits)  
> **Constraint:** Use `<x-forms.*>`, `Swal.fire`, `$.easyAjax`, and existing Worksuite classes only.

---

## 1. Settings UI (`Settings → Daily Report Settings`)
Extends `Modules/DailyReports/Resources/views/settings/index.blade.php` with a **Slot Management** section (admin-only, D9):
- `<x-forms.checkbox>` — **Enable Auto-Lock** (`auto_lock_enabled`, existing)
- `<x-forms.checkbox>` — **Enable Load Mode (Night Shift 6 PM – 9 AM)** (`load_mode_feature_enabled`, default OFF)
- `<x-forms.select>` — **Slot Interval** (`60` = 1h, `120` = 2h, `180` = 3h, `240` = 4h, or custom) + helper note: *"Changes apply from tomorrow (D8)."*
- `<x-forms.text>` / time pickers — **Day Shift** (`09:00 AM` – `06:00 PM`), **Lunch Break** (`01:00 PM` – `02:00 PM`, optional/clearable), **Load Mode** (`06:00 PM` – `09:00 AM`), **Load Auto-Lock Time** (`09:30 AM`).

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
- **Load Mode Toggle:** Clicking **Load Mode** calls `POST /account/daily-reports/load-mode` via `$.easyAjax`, creating/opening today's `shift_type = 'load'` report in a tab or dedicated section.
- **Final Submit:** `<x-forms.button-primary>` triggers `Swal.fire` confirmation, then `POST /account/daily-reports/{id}/final-submit`.

---

## 3. `index` Page (`/account/daily-reports`)
- Top summary cards show **Today's Day Report** status AND **Today's Load Mode** status (if enabled).
- History table adds a **Shift** badge (`Day` / `Load`) and slot completion count (e.g. `4/4 slots`) for `is_slot_based = true` rows, while legacy rows show `Legacy` / `Summary`.
