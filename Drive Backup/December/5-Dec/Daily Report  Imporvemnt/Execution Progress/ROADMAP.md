# Slot-Based Daily Report — Execution Roadmap

> **Workspace:** `c:\wamp64\www\pms_badar` (Branch: `procurement-module`)  
> **UI RULE (Mandatory):** Before building any UI element (date/time picker, select, checkbox, modal, table), find an existing core Worksuite view that already uses it, copy that exact pattern, and state the source file path. **Never** use raw HTML5 widgets (`<input type="time">` / `<input type="date">`). If unsure, ask instead of improvising. **Do not** copy from `Procurement`, `Inventory`, or `Gatepass`.  
> **Timezone Rule:** Zero hardcoded timezones (`company()->timezone` / `Company::value('timezone')` only).  
> **Testing Rule:** Keep all test scripts in `C:\Users\New User\Desktop\BADAR\Drive Backup\December\5-Dec\Daily Report  Imporvemnt\Test Files\` — **never** leave test files in project root.

---

## Phase Status

| Phase | Scope | Status | Commit |
|---|---|---|---|
| **Phase 1** | Codebase & DB Audit (`01`–`05`) | Done | — |
| **Phase 2 Design** | Technical Design (`P2_01`–`P2_06`, Claude review fixes) | Done | — |
| **Phase 2A** | 5 additive migrations, Models, 8 `shift_type='day'` query sites | **Done & Verified** | `04554b5c1` |
| **Phase 2B** | Settings UI, `load_mode_user_ids` migration/dropdown, `SlotGeneratorService` | **Done & Verified** | `19e2308db` |
| **Phase 2C** | `PmsActivitySyncService`, `ticket_activities` table + `TicketObserver` | **Done & Verified** | `e0aef6c65` |
| **Phase 2D-1** | Backend slot endpoints (`slots`, `slotSave`), lock rules & snapshot wiring | **Done & Verified** | `99ef99343` |
| **Phase 2D-2** | Slot Workspace UI (`day` shift, Quill, auto-save, Dropzone) | **Done & Verified** | `99ef99343` |
| **Phase 2D-3** | `show`, `index`, `DailyReportDataTable`, Employee-wise reports | **Done & Verified** | `206594d3c` |
| **Phase 2E** | Load Mode UI (`load_mode_user_ids` gate) & Load Auto-Lock Cron | **Done & Verified** | `f5822a526` |

---

## Confirmed Phase 2B Addition: Independent Load Mode Users Dropdown
- **New Additive Migration (DO NOT edit Phase 2A migrations):**
  - `2026_12_07_000006_add_load_mode_user_ids_to_daily_report_settings_table.php`
  - Adds `load_mode_user_ids` (`text`, nullable) on `daily_report_settings` (cast to `array` in `DailyReportSetting`, helper `getLoadModeUserIds()`).
- **UI Behavior (`Modules/DailyReports/Resources/views/settings/index.blade.php`):**
  - Below `Enable Load Mode (Night Shift 6:00 PM – 9:00 AM)` (`load_mode_feature_enabled`), render an independent Worksuite `<x-forms.select multiple>` (`selectpicker` with `Select All` / `Deselect All`, exact same UI/CSS as `reporter_ids`).
  - Shown when `load_mode_feature_enabled` is checked; hidden when unchecked.
- **Business Rule (Option B — Independent Tick/Untick):**
  - Lists **all active employees/admins**, completely **independent** of `reporter_ids` (a user unticked in regular `reporter_ids` can still be ticked for Load Mode overtime).
  - Strictly ticked users get Load Mode access (`load_mode_feature_enabled && in_array(user()->id, $loadModeUserIds)`).
