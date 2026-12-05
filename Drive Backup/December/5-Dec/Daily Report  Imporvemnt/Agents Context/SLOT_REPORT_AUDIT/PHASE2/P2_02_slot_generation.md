# P2_02 — Slot Generation Algorithm & Strategy

> **Mode:** Design Only (No code, no migrations, no commits)  
> **Decisions Applied:** D1, D2, D5, D7, D8, D10, D12

---

## 1. Generation Strategy: On-Demand vs. Pre-Generate by Cron vs. Hybrid

| Strategy | Pros | Cons |
|---|---|---|
| **On-Demand (first open)** | Zero wasted DB rows for absent/leave users; instant Load Mode toggle; respects D8 (`effective_from`) naturally. | If a user never opens the page, no empty slot rows exist in DB (which is fine because Missing Reports checks `daily_reports`, not `daily_report_slots`). |
| **Pre-Generate by Cron** | Rows exist before user opens page. | Wastes rows on weekends/holidays/leave; complicates multi-company timezones and mid-day Load Mode toggles. |
| **Hybrid** | Over-engineered for 5–9 rows per user. | Unnecessary complexity. |

**Recommendation:** **On-Demand** via `SlotGeneratorService::ensureSlotsForReport(DailyReport $report, DailyReportSetting $setting)`. When a user opens `create` or `edit` (or toggles Load Mode), the service generates the slots idempotently (`firstOrCreate` on `(daily_report_id, slot_start_utc)`).

---

## 2. D1 Evaluation: "Shorter Last Slot" vs. "Merge into Previous Slot"

| Approach | Example (2h over 9–6 with 1–2 PM break) | Pros | Cons |
|---|---|---|---|
| **Shorter Last Slot** | 9–11, 11–1, [Break], 2–4, **4–6** (even) or **5–6 (1h)** if no break | Predictable fixed boundaries; every slot starts at a clean interval mark; matches Load Mode 8–9 AM. | Final slot can be shorter (e.g. 1h). |
| **Merge into Previous** | 9–11, 11–1, 1–3, **3–6 (3h)** | No short slot. | Breaks uniform interval expectations; 3h slot is inconsistent with 2h slots. |

**Recommendation:** **Shorter Last Slot** (confirmed by D1). Clean, predictable boundaries for both Day and Load Mode.

---

## 3. Shared Slot Generation Algorithm (Day & Load Mode)

One shared method `generateWindows(Carbon $startLocal, Carbon $endLocal, int $intervalMinutes, ?Carbon $breakStartLocal, ?Carbon $breakEndLocal): array`:

1. All arithmetic runs in `company()->timezone` (`$tz = $company->timezone ?: 'UTC'`).
2. For **Day Shift** (`shift_type = 'day'`):
   - `$startLocal = Carbon::parse("$reportDate $dayStartTime", $tz)`
   - `$endLocal = Carbon::parse("$reportDate $dayEndTime", $tz)`
   - `$breakStartLocal` / `$breakEndLocal` parsed on `$reportDate` (if both non-null).
3. For **Load Mode** (`shift_type = 'load'`, D5, D7):
   - **Exact Date-Attribution Rule (12:00 AM – 9:00 AM Cutoff):**
     - The cutoff is `day_start_time` from `daily_report_settings` (default `09:00:00`) in `company()->timezone`.
     - If a user toggles Load Mode ON when `localTime < day_start_time` (i.e. between `12:00 AM` and `8:59 AM`), the shift **started yesterday** at `load_start_time` (`6:00 PM`), so `report_date = today - 1 day`.
     - If a user toggles Load Mode ON when `localTime >= day_start_time` (i.e. `9:00 AM` to `11:59 PM`), `report_date = today`.
     - **Examples (with `day_start_time = 09:00 AM` on Dec 6):**
       - Toggle ON at **1:00 AM** (Dec 6) → `01:00 < 09:00` → `report_date = 2026-12-05` (Dec 5 6:00 PM – Dec 6 9:00 AM).
       - Toggle ON at **7:00 AM** (Dec 6) → `07:00 < 09:00` → `report_date = 2026-12-05` (Dec 5 6:00 PM – Dec 6 9:00 AM).
       - Toggle ON at **3:00 PM** (Dec 6) → `15:00 >= 09:00` → `report_date = 2026-12-06` (Dec 6 6:00 PM – Dec 7 9:00 AM).
       - Toggle ON at **7:00 PM** (Dec 6) → `19:00 >= 09:00` → `report_date = 2026-12-06` (Dec 6 6:00 PM – Dec 7 9:00 AM).
   - `$startLocal = Carbon::parse("$reportDate $loadStartTime", $tz)` (e.g. `18:00` on `report_date`)
   - `$endLocal = Carbon::parse("$reportDate $loadEndTime", $tz)->addDay()` (e.g. `09:00` **next calendar day**)
   - Break window is `null` (D5: lunch break applies to day window only).
4. **Loop:**
   - `$cursor = $startLocal->copy()`
   - While `$cursor < $endLocal`:
     - If break is set and `$cursor >= $breakStartLocal && $cursor < $breakEndLocal`:
       - Jump `$cursor = $breakEndLocal->copy()`; `continue`.
     - `$next = $cursor->copy()->addMinutes($intervalMinutes)`
     - If break is set and `$cursor < $breakStartLocal && $next > $breakStartLocal`:
       - Clamp `$next = $breakStartLocal->copy()` (slot ends at break start).
     - If `$next > $endLocal`:
       - Clamp `$next = $endLocal->copy()` (shorter last slot, D1).
     - Emit slot: `slot_start_utc = $cursor->copy()->utc()`, `slot_end_utc = $next->copy()->utc()`, `slot_label = $cursor->format('g:i A') . ' – ' . $next->format('g:i A')`.
     - `$cursor = $next`.

### Examples (with 1:00–2:00 PM Break on Day, No Break on Load)
- **1h Day:** 9–10, 10–11, 11–12, 12–1, *[Break 1–2]*, 2–3, 3–4, 4–5, 5–6 (8 slots)
- **2h Day:** 9–11, 11–1, *[Break 1–2]*, 2–4, 4–6 (4 slots)
- **3h Day:** 9–12, 12–1 (1h before break), *[Break 1–2]*, 2–5, 5–6 (1h) (4 slots)
- **4h Day:** 9–1, *[Break 1–2]*, 2–6 (2 slots)
- **2h Load (D5):** 6–8 PM, 8–10 PM, 10 PM–12 AM, 12–2 AM, 2–4 AM, 4–6 AM, 6–8 AM, 8–9 AM (8 slots)

---

## 4. Enforcing D8 (Interval Change Effective Next Day)
- When admin saves a new interval in Settings:
  - Store `pending_interval_minutes = $newInterval` and `effective_from = now($tz)->addDay()->toDateString()`.
  - Leave `slot_interval_minutes` unchanged for today.
- When `SlotGeneratorService` runs for `$reportDate`:
  - If `effective_from !== null && $reportDate >= $effective_from` and `pending_interval_minutes !== null`:
    - Promote `slot_interval_minutes = pending_interval_minutes`, clear `pending_interval_minutes = null`, `effective_from = null`.
  - Otherwise use `slot_interval_minutes`.
  - Existing `daily_report_slots` rows are never regenerated or deleted.
