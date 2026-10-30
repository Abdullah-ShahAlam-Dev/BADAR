# 🏗️ PMS Badar Quality Improvement Backlog: Views me Controller-Wala Kaam

> **Date:** October 20, 2026  
> **Status:** Open / Quality Backlog (Abhi fix nahi hua — Read-Only Audit & Roadmap)  
> **Repository:** `PMS_Badar` (Laravel ERP / Procurement & Inventory System)

---

## 📌 1. Purpose & Overview

Is backlog ka maqsad codebase ke un tamam Blade views ko document aur categorize karna hai jahan **Controller / Service wala kaam (Database queries, financial math, collection transformations, permission matrices, aur business algorithms)** directly View layer ke andar ho raha hai.

MVC architecture ke best practices ke mutabiq:
- **Views should be "Dumb" & Presentational:** Blade templates ko sirf formatted variables display karne chahiye.
- **Controllers / Services should do the Math & Data Fetching:** Calculation (e.g. sums, budget utilization, 3-way variance, L1 price matching) aur DB querying controller/service me honi chahiye.
- **No Duplicate Logic:** Jo calculations controller me already ho chuki hon, unhein dobara Blade me evaluate nahi hona chahiye.

---

## 📑 2. Documentation Index

Ye folder darj-zail 4 tafseeli reports par mushtamil hai:

1. [**01_PROCUREMENT_VIEWS_LOGIC.md**](./01_PROCUREMENT_VIEWS_LOGIC.md)
   - Procurement module ki tamam **77 findings** ka line-by-line itemized audit.
   - PR Show page ka special dedicated audit.
   - PO Show page ka status: PHPDoc `@property-read` Model me lagne se IDE warning silence hui hai, lekin Blade me redundant `->sum()` aur `->count()` abhi bhi pending hain.
   - 5 Priority Fix Batches.

2. [**02_OTHER_MODULES_VIEWS_LOGIC.md**](./02_OTHER_MODULES_VIEWS_LOGIC.md)
   - Baaki Modules ki findings: **Inventory (29)**, **WorkOrder (18)**, **GatePass (19)**, **DailyReports (15)**, **Recruit (103)**, **Biometric (9)**, **Zoom (7)**, **CRMEmail (3)**.
   - Har module ki line-by-line findings, context, aur suggested fix.

3. [**03_CORE_APP_VIEWS_LOGIC.md**](./03_CORE_APP_VIEWS_LOGIC.md)
   - Core Application (`resources/views`) ki **848 findings**.
   - Pattern-wise classification (Notification DB queries, modal queries, financial arithmetic, permission checks).
   - Top 20 hotspot files ka deep-dive table.

4. [**04_MONEY_FLOW_GAPS.md**](./04_MONEY_FLOW_GAPS.md)
   - Previous financial money-flow audit ke pending gaps: **P-1** (Payment button gating), **P-2** (Invoice concurrency lock & transaction), **P-3** (Budget variance reconciliation), **P-4** (Cash payment journal ledger), **Freight/Shipping landed cost gap**, aur **"Verify nahi ho saka"** test checklist.

---

## 📊 3. Findings Summary Table

| Module / Scope | Scanned Files | High (DB Query / Controller Call) | Medium (Financial Math / Transforms / Logic) | Low (Simple Relation Counts) | Total Findings |
| :--- | :---: | :---: | :---: | :---: | :---: |
| **Procurement** | 69 | 2 | 41 | 34 | **77** |
| **Inventory** | 18 | 0 | 26 | 3 | **29** |
| **WorkOrder** | 16 | 0 | 15 | 3 | **18** |
| **GatePass** | 12 | 0 | 18 | 1 | **19** |
| **DailyReports** | 8 | 0 | 14 | 1 | **15** |
| **Recruit** | 68 | 11 | 92 | 0 | **103** |
| **Biometric, Zoom, CRMEmail** | 35 | 0 | 19 | 0 | **19** |
| **Core App (`resources/views`)** | 1,054 | 93 | 722 | 33 | **848** |
| **TOTAL** | **1,280** | **106** | **947** | **75** | **1,128** |

---

## 🚀 4. "Kaise Use Karein" (Implementation & Fixing Workflow)

In findings ko fix karte waqt darj-zail discipline lazmi follow karein:

```
[Pick a Batch] ➔ [Refactor Controller to Pass Data] ➔ [Update Blade to Use Variable] ➔ [Manual + Automated Test] ➔ [Atomic Git Commit]
```

1. **Batch-Wise Refactoring:**
   - Ek sath poore system ko mat chhein. Hamesha [01_PROCUREMENT_VIEWS_LOGIC.md](./01_PROCUREMENT_VIEWS_LOGIC.md) ke Batch-1 se shuru karein.
2. **Controller Pre-computation Rule:**
   - Agar Blade me koi calculation ho rahi hai (e.g. `utilizedPercent` ya `totalOrdered`), usko controller me compute karein aur `$this->totalOrdered = ...` ya `compact()` ke zariye pass karein.
   - Blade me sirf `{{ number_format($totalOrdered, 2) }}` hona chahiye.
3. **No Direct Model/DB Calls in Views:**
   - Views ke andar `DB::`, `Model::where()`, ya `app(Controller::class)` kabhi nahi hona chahiye. Ye data hamesha Controller ke zariye eager-load hokar aana chahiye.
4. **Har Batch ke Baad Test & Commit:**
   - Code change ke baad page reload karke visual alignment aur functionality check karein.
   - Ek atomic commit karein: `git commit -m "refactor(procurement): move PR budget formula to PurchaseRequisitionController"`.
