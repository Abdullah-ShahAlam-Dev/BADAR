# Slot-Based Daily Report — Requirement Brief for Antigravity

> **Read `CLAUDE.md` first.** All Golden Rules apply (no RBAC changes, no `.env`/config feature flags, no hardcoded timezones, Worksuite-native `<x-forms.*>` + `Swal.fire` + `$.easyAjax`, additive migrations only, no commit/push without approval).

---

## 0. MODE: AUDIT ONLY — DO NOT WRITE OR CHANGE ANY CODE

This is a **production** codebase and the developer must understand every line that eventually ships.
In this phase you must:

- Read code only. **No file edits, no migrations, no commits.**
- Produce reports in a folder: `Agents Context/SLOT_REPORT_AUDIT/` (Markdown files).
- Stop after the audit and wait for approval before any design/implementation.

---

## 1. Background

The `Modules/DailyReports/` module already has (in production):

- Daily Report create/edit with 3 fields (single text-based report per day)
- Draft → Final Submit flow (`DailyReportLockService`)
- 12:00 AM auto-lock cron (`daily-reports:auto-lock`) controlled by `daily_report_settings.auto_lock_enabled`
- `DailyReportEnforcementService`, Missing Reports Tracker, `DailyReportDataTable`, custom `index.blade.php`

The lead does **not** want this module rebuilt. He wants it **upgraded** to slot-based reporting **without breaking** the existing Draft / Final Submit / Auto-Lock behavior.

---

## 2. Lead's Requirement (source of truth — email, Dec 2, 2026)

**Objective:** Slot-based daily reporting in the PMS so users record work in predefined time slots instead of one plain-text daily report.

1. **Slot Configuration Module**
   - Separate **Slot Management** module in the PMS.
   - System administrator configures slot interval: every 1 / 2 / 3 / 4 hours, or any other configurable interval.
   - System automatically generates slots according to the selected configuration.
2. **Integration with Daily Reports**
   - Integrate slots into the existing Daily Report module.
   - Replace the plain-text daily report with a structured slot-based system.
3. **Automatic Day Shift Slots**
   - For every user, auto-create slots for standard hours: **9:00 AM – 6:00 PM**, based on configured interval.
4. **User Activity Entry**
   - User enters work activity per slot.
   - Each slot entry is **auto-saved as draft**, updatable through the day before final submission.
5. **Automatic PMS Activity Synchronization**
   - System fetches and shows the user's PMS activities performed **within each slot**: task updates, ticket updates, task completion, ticket completion, status changes, other relevant actions.
   - Each activity shown with title and relevant details so the user can reference it in the report.
6. **Night Shift / Extended Hours (Load Mode)**
   - Since org runs 24/7, provide **Load Mode** for users working after hours.
   - When ON: auto-generate extra slots from **6:00 PM to 9:00 AM next day**.
   - Same slot-based draft-saving mechanism.

**Expected outcome:** structured, near real-time reporting; PMS captures task/ticket activity automatically; less manual effort; better visibility of productivity and work history.

---

## 3. Developer's Understanding (to be validated by the audit, NOT confirmed requirements)

| Item | Status |
|---|---|
| Create page (`/account/daily-reports/create`) form replaced by slot-based workspace | Likely direction — verify |
| Index page (`/account/daily-reports`) stays as list/overview, showing slot completion per date | Proposal — verify |
| Admin (not normal users) configures interval | Per email |
| Lunch break 1–2 PM (no slot) | **Developer's idea only. NOT in the email.** Needs lead confirmation |
| Last slot shorter than interval (e.g. 2h interval → 9-11, 11-1, 1-3, 3-5, **5-6 = 1h**) | Assumption — confirm with lead |
| Final Submit submits all slots together vs per-slot submit | **Open question** |

---

## 4. Audit Tasks (Phase 1)

Create these files in `Agents Context/SLOT_REPORT_AUDIT/`:

### A. `01_existing_dailyreports_audit.md`
- Full file map of `Modules/DailyReports/` (controllers, entities, services, routes, views, datatable, lang, migrations, settings).
- DB schema of existing daily report table(s) and `daily_report_settings` (columns, types, nullability, indexes).
- How create / store / edit / update / index / show currently work, line-level for the key methods.
- Current RBAC checks per action (list them, do not change).
- How Draft / Final Submit / Auto-Lock / Enforcement / Missing Reports depend on the **single-report-per-day** assumption. **List everything that would break or need adaptation if one day = many slot entries.**
- Where `company()->timezone` is used today and where timezone handling might be risky for slots crossing midnight.

### B. `02_pms_activity_sources_audit.md` (most important)
Find out what **real, timestamped activity data** already exists in this Worksuite install. Do not assume — verify in code and DB:
- Task history/activity tables (task created, updated, status changed, completed, assignee changes, comments, time logs, subtasks).
- Ticket history/activity/reply tables (updated, status changed, resolved/closed, replies).
- Project activity, if relevant.
- For each source: table name, columns, **who** (user id) column, **when** (timestamp column + timezone/UTC storage), **what** (action/type/details), model, existing relations.
- Which required activity types (task update, ticket update, task/ticket completion, status change) are **fully covered by existing logs**, which are **partially covered**, and which have **no log at all** (gaps).
- Rule: sync must use actual activity logs with timestamps. **Never infer activity from a task's current status.**
- Estimate query cost: can activities for a user between `slot_start` and `slot_end` be fetched efficiently? Check indexes.
- Recommend: query live from existing logs vs snapshot into a new table. Give trade-offs (accuracy, performance, edits/deletes of source records, history retention).

### C. `03_slot_generation_audit.md`
- Does Worksuite/this repo already have shift, attendance, office-hours or working-hours settings (`attendance_settings`, shifts, leave, holidays)? Could slot config reuse any of it? Where would 9 AM–6 PM be stored (must be DB settings, not config/env)?
- How do existing per-company settings pages in the repo work (pattern for a new "Slot Management" settings UI).
- Existing cron/scheduler patterns in `app/Console/Kernel.php` relevant to slot generation.

### D. `04_requirement_mapping.md`
Map each of the 6 requirements to: what exists now, what is missing, risk level, files likely affected. No code.

### E. `05_questions_for_lead.md`
Consolidated list of ambiguities, ordered by impact. Must include at least:
1. Interval doesn't divide the shift evenly (e.g. 2h over 9–6): is a shorter last slot acceptable?
2. Lunch/break: no slot, or slot present but optional?
3. Who can toggle Load Mode — the user themselves, or admin/manager only? Before or after the fact? Any approval?
4. Final Submit: all slots at once, or per slot? Can a day be submitted with empty slots? Are empty slots allowed/required?
5. Which date does a night-shift slot belong to (slot at 2 AM — belongs to the previous day's report or the new day's)?
6. If admin changes interval mid-day or mid-month, what happens to already-existing slots/entries? (Expected: existing entries untouched, new interval applies going forward — confirm.)
7. Is interval **company-wide** or per department/user? (Email says "system administrator" configures.)
8. What happens to existing old-format reports (history)? (Expected: remain readable as-is.)
9. Weekends/holidays/leave: should slots generate?
10. Does the 12 AM auto-lock behavior still apply, and how for night-shift slots that cross midnight?
11. Does slot reporting stay behind a DB toggle (default OFF) so production behavior is unchanged until enabled? (Recommended per CLAUDE.md.)

---

## 5. Design Constraints (for the later phase — keep in mind during audit)

- Additive migrations only; new nullable columns / new tables; toggle default OFF.
- Do not modify existing RBAC; extend only with additive `||` conditions.
- Slots can be **generated on demand** (when the user opens the report / via service) or **pre-generated by cron**. Compare both in the audit with pros/cons; do not decide yet.
- Auto-save: debounce-based via `$.easyAjax`, one row per (user, date, slot) — **update, never duplicate**. Consider offline/failed-save behavior.
- Keep timestamps of *activity time* vs *report edit time* separate.
- Suggested (not mandated) tables: slot settings, slot entries, optional activity snapshots. Propose your own after audit.
- Old text-based reports must remain viewable.

---

## 6. Deliverable & Stop Condition

1. The 5 audit files above.
2. A short chat summary: top 5 findings, top 5 risks, and what you recommend for Phase 2 (technical design / ERD).
3. **STOP. Do not implement. Wait for explicit approval.**

Write explanations so a junior developer can follow them — the developer must be able to explain every decision to the lead.
