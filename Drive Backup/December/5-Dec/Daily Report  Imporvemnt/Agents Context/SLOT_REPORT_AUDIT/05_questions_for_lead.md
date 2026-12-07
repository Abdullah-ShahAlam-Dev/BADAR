# 05 — Open Questions for Lead

> **SUPERSEDED by PHASE2 decisions** (all developer decisions D1–D13 are documented in `PHASE2/`).  
> **Mode:** Audit Only — Please confirm these with the lead before Phase 2 (Technical Design & Implementation).

1. **Uneven Interval Remainder (9:00 AM – 6:00 PM = 9 hours):**  
   If admin sets a 2-hour or 4-hour interval, 9 hours doesn't divide evenly (e.g., 2h -> 9–11, 11–1, 1–3, 3–5, **5–6 = 1h**). Is a shorter final slot acceptable?
2. **Lunch / Break Handling:**  
   Should 1:00 PM – 2:00 PM have no slot, or should it be a normal slot that users can leave empty/optional? (Not mentioned in the Dec 2 email.)
3. **Load Mode (Night Shift) Permissions:**  
   Who can toggle Load Mode — the employee themselves, or only an admin/manager? Can it be toggled on-demand when needed?
4. **Final Submit & Empty Slots:**  
   Does "Final Submit" submit the entire day (all slots together) at once, or per slot? Can a user final-submit if some slots are empty (e.g., they had no work or were in a meeting)?
5. **Overnight Date Attribution (Load Mode 6:00 PM – 9:00 AM):**  
   A slot at 2:00 AM belongs to which `report_date` — the **previous day's** report (when the shift started at 6:00 PM) or the **new calendar day**?
6. **Mid-Day / Mid-Month Interval Changes:**  
   If admin changes the interval from 2h to 1h, should already-created/saved slot entries remain untouched, with the new interval applying only to newly generated days/slots? (Recommended: yes.)
7. **Scope of Interval Configuration:**  
   Is the slot interval **company-wide** (one setting per company), or per department/user?
8. **Legacy Text-Based Reports:**  
   Existing `daily_reports` have `summary`, `blockers`, `next_plan`. Should historical reports remain viewable in their original format? (Recommended: yes.)
9. **Weekends, Holidays & Leave:**  
   Should slots generate on weekends, company holidays, or approved leave days if a user opens the page?
10. **12:00 AM Auto-Lock with Load Mode:**  
    Currently `daily-reports:auto-lock` runs at 12:00 AM and locks all prior-day drafts. If Load Mode runs 6:00 PM – 9:00 AM next day, locking at 12:00 AM would lock the user out mid-night-shift! Should Load Mode reports auto-lock at a later time (e.g. after 9:00 AM) or be excluded until shift end?
11. **Feature Toggle (Default OFF):**  
    Per `CLAUDE.md`, should slot-based reporting be behind a DB toggle (`slot_reporting_enabled`, default `false`) so production behavior is unchanged until enabled in Settings? (Recommended: yes.)
12. **Ticket Activity Tracking:**  
    Worksuite currently has **no** `ticket_activities` table (only `ticket_replies`). Should we add a `ticket_activities` table + observer to capture ticket status changes/updates going forward?
