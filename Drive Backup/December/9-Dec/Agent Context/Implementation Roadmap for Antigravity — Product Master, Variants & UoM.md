# Implementation Roadmap for Antigravity — Product Master, Variants & UoM

Execution plan to be followed phase by phase · 9 December 2026 · Companion to the System Design document

## 1. How to Use This Document

This roadmap is the execution contract for Antigravity. The System Design document defines **what** is built; this document defines **in what order, under what rules, and how each phase is verified**. Work one phase at a time. Do not start a phase until the previous phase has been verified and approved by the developer and lead.

## 2. Standing Rules (apply to every phase)

1. **Audit first.** Before changing anything in a phase, re-read the relevant current code and report any difference from the earlier audit.
2. **Extend, never replace.** Work inside the existing Product and Inventory modules. No parallel modules.
3. **Existing behavior, CSS and layout stay as they are.** Use the existing Blade, `<x-forms.*>`, `select-picker`, `$.easyAjax`, `Swal.fire` and modal patterns. Copy the Unit Type add-popup pattern for inline add.
4. **Additive migrations only.** Nullable columns or safe defaults. Never drop or rename. Every migration includes a tested `down()` and a written rollback note.
5. **No feature flags in `.env` or `config`.** Toggles live in `inventory_settings`, per company, default OFF, managed from the Settings UI.
6. **Do not touch RBAC.** New permissions are additive; existing checks are not rewritten.
7. **Do not modify completed work** (Gate Pass and Inventory Return linkage, `StockReturnService`, `GatePassBridgeService`) except where a phase explicitly lists a guard. Verify it, do not re-implement it.
8. **No hardcoded timezone.** Use `company()->timezone`.
9. **Single source of truth.** No second stock figure, no duplicated attribute data, no JSON copy of relational data.
10. **Environment.** Windows, PowerShell (use `;` not `&&`). PHPUnit is broken project-wide, so verify with artisan commands, tinker or PHP scripts, SQL checks and browser steps.
11. **No commit or push without explicit approval.**
12. **Stop and report** instead of guessing if you find: a table or column that differs from the audit, an item lookup that does not use `product_id`, a unique constraint that blocks the design, or any change that would alter existing behavior.

## 3. Working Protocol for Each Phase

| Step | Action | Output |
| --- | --- | --- |
| 1 | Audit the files the phase will touch | Short findings note, differences from earlier audit |
| 2 | Write the phase plan | File list, migration list, risks |
| 3 | Wait for plan approval | Go / no-go |
| 4 | Implement in small, reviewable steps | Code and migrations |
| 5 | Verify | Evidence for every exit criterion |
| 6 | Report | Changed files, migrations, verification results, known gaps |
| 7 | Wait for approval before commit and before the next phase | Approval |

## 4. Roadmap Overview

| Phase | Goal | Depends on | Estimate |
| --- | --- | --- | --- |
| P0 | Baseline, safety net, feasibility confirmation | None | 1 day |
| P1 | Settings toggles and permission | P0 | 1 day |
| P2 | Attributes module (master data) | P1 | 3 days |
| P3 | Category-driven attributes on the product form, SKU rules, item types | P2 | 2–3 days |
| P4 | Variants (template and variant products) and template guards | P3 | 4–5 days |
| P5 | Decimal quantities | P0 (can run after P1) | 2–3 days |
| P6 | UoM conversions | P5 | 3 days |
| P7 | Regression, import/export, hardening, handover | P4, P6 | 3 days |

Total is about 19–22 working days. Estimates are indicative and are confirmed after P0. The lead's priority is Variations then UoM, so P2–P4 come first. P5 is the riskiest migration and is deliberately placed after the variant work.

## 5. Phase Details

### P0 — Baseline and Safety Net

**Objective:** Prove the current state and confirm Option A is safe before any change.

**Tasks**

- Re-verify the audit against the current branch: schema, controllers, views, observers, services.
- List every place an item is picked or looked up by product: Stock In/Out, Opening Stock, Adjustments, Returns, Demand Request, PR, RFQ, CS, PO, GRN, Invoice, Gate Pass, reports, DataTables, import/export. Record whether each uses `product_id` only and how the product list is queried.
- Create the baseline reconcile script (see Section 6) and store its output.
- Confirm the unique constraints and soft-delete behavior on `products`.
- Take and document a DB backup procedure for the decimal migration later.

**Exit criteria:** Written baseline report; reconcile output saved; list of all item pickers; written confirmation that Option A has no blocker (or a list of blockers).

### P1 — Settings Toggles and Permission

**Migrations:** Add `enable_product_variants`, `enable_category_attributes`, `enable_uom_conversions`, `enable_decimal_quantities` (tinyint, default 0) to `inventory_settings`. Add the permission `manage_product_attributes` additively, following the existing permission seeding pattern.

**Tasks:** Extend `InventorySetting` accessors; add the four toggles to the existing Inventory Settings UI using the existing form components.

**Verify:** Toggles save per company and default OFF; with all OFF nothing in the app changes; permission appears for assignment without altering any existing role.

### P2 — Attributes Module

**Migrations:** `product_attributes`, `product_attribute_values`, `product_category_attributes` (see System Design, section 5.2), with foreign keys, indexes and unique constraints.

**Tasks**

- Models, controller, routes, views under the Products menu, following the existing module conventions.
- Attribute CRUD with activate/deactivate; value add, edit, reorder, deactivate; optional short `code` per value.
- Category and sub-category mapping screen (category-level and sub-category-level).
- Delete protection: an attribute or value in use cannot be deleted.
- Duplicate detection service: case-insensitive match plus similar-name check (for example Color vs Colour), used by the form and by the inline-add endpoint.
- Gate the menu and pages by the permission and by `enable_category_attributes`.

**Verify:** Create, edit, deactivate, map to category and sub category; duplicate names blocked; used values cannot be deleted; menu hidden when toggle is OFF; existing product pages unchanged.

### P3 — Category-Driven Attributes on the Product Form, SKU Rules, Item Types

**Migrations:** Add `item_type` (default `stockable`), `track_inventory` (default 1), `purchase_price` (nullable) to `products`.

**Tasks**

- On the existing `products/ajax/create` and edit views, extend the existing category and sub-category change handler to load applicable attributes (category plus sub category, de-duplicated).
- Inline add button for attribute and value using the Unit Type modal pattern; saves, refreshes the select, enforces permission and duplicate rules.
- Item type and track-inventory fields on the product form.
- SKU rules: auto-generate `product_code` when blank, using a documented format; keep the existing uniqueness rules. Barcode field stays optional.
- Update `StoreProductRequest` and `UpdateProductRequest` for the new fields.
- Stock engine guard: items with `track_inventory = 0` are not stocked; GRN skips stock for them.

**Verify:** Simple products still create and edit exactly as before; attributes appear per category; inline add works and blocks duplicates; auto-SKU is unique; a service item never creates stock.

### P4 — Variants (Option A) and Template Guards

**Migrations:** Add `parent_id` (nullable FK), `is_template` (default 0), `variant_signature` (nullable) with a unique index on (`parent_id`, `variant_signature`) to `products`; create `product_variant_attributes`.

**Tasks**

- Product Mode (Simple / Variable) on the form, gated by `enable_product_variants`.
- Variant generator service: cartesian combinations of selected values, duplicate prevention by signature, SKU generation `{template code}-{value codes}`, prefill price and purchase price from the template.
- Variants table UI: Variation, SKU, Purchase Price, Selling Price, Active. Stock is **not** editable here.
- Save template, variants and attribute links in one DB transaction.
- Edit flow: load existing variants; adding values creates only new combinations; never reset existing SKU, price or stock; removal of a variant with transactions is blocked.
- Product observer: derive variant names; sync shared fields (category, sub category, brand, unit, item type, description) from template to variants.
- Template guards, **both UI and server-side**: exclude `is_template = 1` from every picker listed in P0, and reject templates in `StockManagerService` and in the Procurement, Demand Request and Gate Pass save paths.
- Product list and DataTable: show variants with their template, filter by template, no change for simple products.

**Verify:** Generate 2×2 values and get exactly 4 variants; second generate adds nothing; unique SKUs; independent prices; a template cannot be selected or posted in any module; opening stock for a variant produces ledger entries and balance; Gate Pass and Return still work for variants and simple products.

### P5 — Decimal Quantities

**Prerequisites:** Verified DB backup; staging rehearsal; reconcile baseline passes.

**Migrations:** `unit_types.allow_decimal` (default 0). Convert quantity columns from `int` to `decimal(12,4)` in `inventory_product_warehouse`, `inventory_transactions`, `inventory_stock_in_items`, `inventory_stock_out_items`, `inventory_return_items`, `inventory_adjustments`, and `products.minimum_stock`. Run in a low-traffic window.

**Tasks:** Replace `integer` validation with unit-aware decimal validation when `enable_decimal_quantities` is ON (the files listed in the audit); change Blade `step` attributes; format quantities by unit; add the Unit Type form field for `allow_decimal`.

**Verify:** Reconcile passes before and after; existing integer data is unchanged; decimals accepted only for decimal-enabled units when toggle ON; toggle OFF behaves as today.

### P6 — UoM Conversions

**Migrations:** `purchase_unit_id`, `issue_unit_id` on `products`; `product_uom_conversions`; nullable `entered_unit_id` and `entered_quantity` on Stock In and Stock Out item tables.

**Tasks:** Conversion section on the product form (gated by `enable_uom_conversions`); a single conversion helper used by `StockManagerService` and the Stock In/Out, GRN and Procurement screens; entered unit selector on lines; ledger and balances always in base units; display of both entered and base quantity.

**Verify:** 2 Box with factor 12 increases stock by 24 base units; entered unit and quantity are recorded; missing conversion blocks the save with a clear message; reports show base quantities correctly.

### P7 — Regression, Import/Export, Hardening and Handover

**Tasks**

- Full regression checklist (Section 7).
- Import/export: keep the current format working; add optional `parent_sku` and attribute columns; duplicate and unknown-attribute handling.
- Reports and print views show variant name, SKU and unit correctly.
- Documentation: data dictionary, settings guide, user guide for attributes and variants, migration and rollback notes.
- Final reconcile, staging sign-off, production rollout plan with toggles OFF, then enabled company by company.

**Exit criteria:** All acceptance criteria in the System Design pass; no open regression defects.

## 6. Verification Toolkit

**Reconcile check** (adapt column names to the real schema). Run before and after every stock-related migration and at the end of each phase. Any returned row is a failure.

```
SELECT w.product_id, w.warehouse_id, w.current_stock,
       COALESCE(SUM(t.in_qty - t.out_qty), 0) AS ledger_qty
FROM inventory_product_warehouse w
LEFT JOIN inventory_transactions t
  ON t.product_id = w.product_id AND t.warehouse_id = w.warehouse_id
GROUP BY w.product_id, w.warehouse_id, w.current_stock
HAVING w.current_stock <> COALESCE(SUM(t.in_qty - t.out_qty), 0);
```

If the baseline already shows mismatches, record them as pre-existing and compare against that baseline instead.

**Other checks:** run `php artisan migrate --pretend` before migrating; test `down()` on staging; confirm table and column definitions after each migration; capture browser steps with expected results for each phase.

## 7. Regression Checklist (end of P4, P5, P6 and P7)

- Create, edit and delete a simple product exactly as before.
- Stock In, Stock Out, Opening Stock and Adjustment for a simple product and for a variant.
- Return flow: full return, partial return, damaged and missing quantities, serial products, mixed returnable issues; no duplicate serial records; over-return blocked.
- Gate Pass created from Stock Out and linked to the return; completed linkage unchanged.
- Procurement: PR to RFQ to CS to PO to GRN to stock, and Invoice; templates not selectable; service items skip stock.
- Demand Request fulfillment through `StockManagerService`.
- Inventory ledger page and filters, warehouse balances, low-stock listing.
- Product list, DataTable filters and search, import and export.
- Permissions: users without `manage_product_attributes` cannot add attributes; existing roles are unaffected.
- All toggles OFF: application behaves identically to the baseline.

## 8. Report Format After Each Phase

1. Phase and date
2. Differences found during audit
3. Files changed (path and purpose)
4. Migrations added (name, tables, rollback)
5. Verification results against each exit criterion, with evidence
6. Regression results
7. Known gaps and questions
8. Request for approval to commit and proceed

## 9. Deferred Backlog (not part of this roadmap)

- Adding `lockForUpdate()` concurrency protection to `StockManagerService::addStock()` and `removeStock()` as a separate, approved fix
- Cleanup of products with missing unit (3,115) and missing category (3,239), and barcode backfill
- Inter-warehouse transfers; damaged, quarantine and scrap stock; repair and write-off workflow
- Chart of Accounts mapping, costing method, price lists
- Category tree deeper than two levels
- Converting existing simple products into templates

## 10. Prompt Template for Each Phase

```
PHASE: <P-number and name>
Follow the standing rules and working protocol in the Implementation Roadmap, and the target in the System Design.
STEP 1 (now): audit only. Read the files this phase touches, report differences from the earlier audit, and propose the file list, migrations and risks. Do not change any code or database.
Wait for my approval, then implement in small steps, verify against the phase exit criteria, and send the phase report. Do not commit or push.
```
