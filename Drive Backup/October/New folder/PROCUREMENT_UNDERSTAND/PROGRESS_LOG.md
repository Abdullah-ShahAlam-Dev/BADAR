# Progress Log: PMS Badar Procurement & Inventory

---

## 2026-10-07 15:10
- **What was done**:
  - Executed read-only audit of the Products page (`http://127.0.0.1:8000/account/products`) and its impact on inventory/stock.
  - Investigated all routes, controllers, views, data tables, observers, traits, and database schemas relating to products, orders, cart, and warehouse inventory.
  - Checked whether buying/ordering a product from `/account/products` adjusts warehouse inventory stock.
  - Initialized context tracking architecture (`/PROCUREMENT_UNDERSTAND/CONTEXT.md` and `/PROCUREMENT_UNDERSTAND/PROGRESS_LOG.md`).
- **Files read/changed**:
  - Read:
    - `routes/web.php`
    - `app/Http/Controllers/ProductController.php`
    - `app/DataTables/ProductsDataTable.php`
    - `resources/views/products/index.blade.php`
    - `resources/views/products/ajax/cart.blade.php`
    - `resources/views/products/ajax/show.blade.php`
    - `app/Http/Controllers/OrderController.php`
    - `app/Observers/OrderObserver.php`
    - `app/Models/Order.php`
    - `app/Models/Product.php`
    - `app/Traits/MakeOrderInvoiceTrait.php`
    - `Modules/Inventory/Traits/InventoryProductTrait.php`
    - `Modules/Inventory/Services/StockManagerService.php`
    - `Modules/Inventory/Database/Migrations/2026_07_02_134502_create_inventory_product_warehouse_table.php`
    - `Modules/Inventory/Database/Migrations/2026_07_02_134503_create_inventory_transactions_table.php`
    - `database/migrations/2026_09_28_000014_add_warehouse_id_to_products_table.php`
    - `FIX_PROGRESS.md`
  - Created:
    - `PROCUREMENT_UNDERSTAND/CONTEXT.md`
    - `PROCUREMENT_UNDERSTAND/PROGRESS_LOG.md`
- **Result / findings**:
  - Found that internal roles (`Admin`, `Employee`, `User`) have **NO** buy, purchase, order, cart, issue, or PR action on the `/account/products` page.
  - Found that only the `client` role sees "Add to Cart" and "Cart" buttons.
  - Traced the cart -> order placement flow (`ProductController@addCartItem` -> `OrderController@store` / `OrderObserver@created`) to the database:
    - **Product stock is completely UNTOUCHED (0 adjustment).**
    - `inventory_product_warehouse.current_stock` is never decreased.
    - No `inventory_transactions` ledger entry is created.
    - `StockManagerService::removeStock()` is never called.
  - Identified where stock actually enters and leaves the system:
    - Inward: GRN Inspection (`GoodsReceivedNoteController`), Stock In (`InventoryStockInController`), Opening Stock (`InventoryOpeningStockController`).
    - Outward: Stock Out / Issue (`InventoryStockOutController`).
    - Adjustment: Stock Adjustment (`InventoryAdjustmentController`).
- **Next step**:
  - Share audit report with user.
  - Wait for user instructions on procurement chain audit or inventory-order reconciliation.

## 2026-10-07 15:20
- **What was done**:
  - Investigated why Client Orders do not reduce inventory stock (architectural root causes).
  - Investigated the "Active Assets" counter on Inventory Dashboard (`http://127.0.0.1:8000/account/inventory`) and its underlying database models/routes.
  - Updated `CONTEXT.md` with sections 3.4 and 3.5.
- **Files read/changed**:
  - Read:
    - `Modules/Inventory/Http/Controllers/InventoryController.php`
    - `Modules/Inventory/Http/Controllers/InventoryAssetController.php`
    - `Modules/Inventory/Entities/InventoryAsset.php`
    - `Modules/Inventory/Database/Migrations/2026_07_02_134510_create_inventory_assets_table.php`
    - `Modules/Inventory/Resources/views/index.blade.php`
    - `Modules/Inventory/Resources/views/assets/index.blade.php`
  - Updated:
    - `PROCUREMENT_UNDERSTAND/CONTEXT.md`
    - `PROCUREMENT_UNDERSTAND/PROGRESS_LOG.md`
- **Result / findings**:
  - **Client Order Stock Deduction**: Stock does not decrease because (1) `OrderController`/`OrderObserver` was never connected to `StockManagerService::removeStock()`, (2) neither Cart nor Order collects `warehouse_id` (so the system cannot identify which of the 5 warehouses to deduct from), and (3) there is no post-order fulfillment/dispatch step.
  - **Active Assets**: The user's deduction was 100% correct. These are company/office running assets (laptops, mobile phones, SIM cards, access cards) assigned to employees for internal office use (`employee_id` in `inventory_assets`). The counter shows `0` because no assets have been registered yet in `/account/inventory-assets` with status `assigned`.
- **Next step**:
  - Present findings to the user with clear architectural recommendations.

## 2026-10-07 15:40
- **What was done**:
  - Traced navigation paths and access controls for employee-assigned assets.
  - Checked sidebar menu items, dashboard links, and permission-based visibility.
- **Files read/changed**:
  - Read:
    - `Modules/Inventory/Routes/web.php`
    - `Modules/Inventory/Resources/views/sections/sidebar.blade.php`
    - `Modules/Inventory/Resources/lang/en/app.php`
    - `Modules/Inventory/Resources/views/assets/index.blade.php`
  - Updated:
    - `PROCUREMENT_UNDERSTAND/PROGRESS_LOG.md`
- **Result / findings**:
  - Confirmed 2 direct ways to view active assets:
    1. Clicking directly on the "Active Assets" card on `/account/inventory` (links to `/account/inventory-assets`).
    2. Via Left Sidebar: `Inventory` -> `Asset Assignment`.
  - Confirmed permission filter: regular employees with `owned`/`both` permissions see strictly their assigned assets, while admins with `all` see all company assets with an employee column.
- **Next step**:
  - Guide the user on how to view their active assets.

## 2026-10-09 09:15
- **What was done**:
  - Conducted a full read-only audit of the Inventory Assets module (`/account/inventory-assets`, `/account/inventory-assets/create`) and its relationship to the Products catalog, GRN, and Warehouse stock.
  - Investigated route registrations, controllers, models, migrations, schemas, and forms.
  - Checked whether asset assignments/returns interact with `inventory_product_warehouse`, `inventory_transactions`, or `StockManagerService`.
  - Investigated client product cart rules and sellable flags on `products`.
  - Appended findings as Section 8 in `/PROCUREMENT_UNDERSTAND/CONTEXT.md` and updated `/PROCUREMENT_UNDERSTAND/PROGRESS_LOG.md`.
- **Files read/changed**:
  - Read:
    - `Modules/Inventory/Routes/web.php`
    - `Modules/Inventory/Http/Controllers/InventoryAssetController.php`
    - `Modules/Inventory/Entities/InventoryAsset.php`
    - `Modules/Inventory/Database/Migrations/2026_07_02_134510_create_inventory_assets_table.php`
    - `Modules/Inventory/Resources/views/assets/create.blade.php`
    - `Modules/Inventory/Resources/views/assets/edit.blade.php`
    - `Modules/Inventory/Resources/views/assets/index.blade.php`
    - `app/Http/Controllers/ProductController.php`
    - `app/DataTables/ProductsDataTable.php`
    - `app/Models/Product.php`
    - `Modules/Inventory/Traits/InventoryProductTrait.php`
  - Updated:
    - `PROCUREMENT_UNDERSTAND/CONTEXT.md`
    - `PROCUREMENT_UNDERSTAND/PROGRESS_LOG.md`
- **Result / findings**:
  - Assets and Products are **completely disconnected**. `inventory_assets` has no `product_id` or `warehouse_id` foreign keys; asset names are free-text strings.
  - Assigning, editing, returning, or deleting an asset has **0 effect on warehouse stock** and does not call `StockManagerService`.
  - Client product cart checks `products.allow_purchase == 1`.
- **Next step**:
  - Deliver the audit report to the user.

## 2026-10-09 11:45
- **What was done**:
  - Performed a comprehensive, section-by-section cross-check audit comparing the codebase against `/PROCUREMENT_UNDERSTAND/EMAIL_REQUIREMENTS.md` (Sections 1 to 21 + Document Relations).
  - Traced Vendor Quotation UI entry points, Quality Inspection location, Payment Management end-to-end flow, Parent-Child linkages, PO status auto-updates, and Closing controls.
  - Saved the full matrix as Section 9 in `/PROCUREMENT_UNDERSTAND/CONTEXT.md` and categorized all Lead Extra Changes.
- **Files read/changed**:
  - Read:
    - `PROCUREMENT_UNDERSTAND/EMAIL_REQUIREMENTS.md`
    - `Modules/Procurement/Routes/web.php`
    - `Modules/Procurement/Resources/views/sections/sidebar.blade.php`
    - `Modules/Procurement/Resources/views/rfq/show.blade.php`
    - `Modules/Procurement/Resources/views/grn/show.blade.php`
    - `Modules/Procurement/Http/Controllers/PaymentVoucherController.php`
    - `Modules/Procurement/Http/Controllers/PurchaseOrderController.php`
    - `Modules/Procurement/Http/Controllers/GoodsReceivedNoteController.php`
    - `Modules/Procurement/Http/Controllers/ProcurementReportController.php`
    - `Modules/Procurement/Entities/ProcurementPurchaseOrder.php`
    - `Modules/Procurement/Resources/views/sections/related_documents.blade.php`
    - `Modules/GatePass/Entities/GatePassRequest.php`
    - `Modules/GatePass/Entities/GatePassReturn.php`
  - Updated:
    - `PROCUREMENT_UNDERSTAND/CONTEXT.md`
    - `PROCUREMENT_UNDERSTAND/PROGRESS_LOG.md`
- **Result / findings**:
  - Verified 38 requirements as **DONE**, 1 as **PARTIAL** (barcode scanning on GRN form), and 1 as **MISSING** (external vendor login portal for RFQ). Identified 5 major **Lead Extra Changes** implemented in codebase.
- **Next step**:
  - Present summary report to the user.

## 2026-10-09 11:55
- **What was done**:
  - Authored the comprehensive, full-length review report [`/PROCUREMENT_UNDERSTAND/REPORT.md`](file:///c:/wamp64/www/pms_badar/PROCUREMENT_UNDERSTAND/REPORT.md) tailored for the project lead.
  - Formatted across 14 rigorous sections covering Executive Summary, Inventory Process Flow, Procurement Lifecycle, Inventory-Procurement Touchpoints, Exact Stock Update Points, Document Linking & Traceability, Stock Availability Determination, Partial Receiving, Remaining Quantity Handling, Approvals & Responsibilities Matrix, Real Reports & Carry-Forward data, End-to-End Diagram + Worked Example, Known Bugs & Limitations, and Complete Appendix Module Maps.
  - Zero code modifications or schema alterations performed.
- **Files read/changed**:
  - Created:
    - `PROCUREMENT_UNDERSTAND/REPORT.md`
  - Updated:
    - `PROCUREMENT_UNDERSTAND/PROGRESS_LOG.md`
- **Result / findings**:
  - Complete master report created and ready for lead presentation.

## 2026-10-09 12:40
- **What was done**:
  - Authored a comprehensive, click-by-click test and demo walkthrough guide in Hinglish ([`/PROCUREMENT_UNDERSTAND/FLOW_WALKTHROUGH.md`](file:///c:/wamp64/www/pms_badar/PROCUREMENT_UNDERSTAND/FLOW_WALKTHROUGH.md)).
  - Detailed the complete 14-step worked example of 100 units of bearings (PR -> Approve -> RFQ -> 3 Quotes -> CS -> PO -> Issue -> GRN 1 (60) -> QC 1 (Stock +60) -> GRN 2 (40) -> QC 2 (Stock +40) -> 3-Way Match Invoice -> Payment Voucher -> Auto-Close).
  - Listed required login roles, permissions, exact menu paths, input values, expected status transitions, real stock effects, common mistakes/blockers, and a comprehensive "Where documents can get stuck" troubleshooting table.
  - Zero code modifications or schema alterations performed.
- **Files read/changed**:
  - Created:
    - `PROCUREMENT_UNDERSTAND/FLOW_WALKTHROUGH.md`
  - Updated:
    - `PROCUREMENT_UNDERSTAND/PROGRESS_LOG.md`
- **Result / findings**:
  - Demo and walkthrough script completed with 100% verified controller routes and zero ambiguity.

## 2026-10-09 13:05
- **What was done**:
  - Performed a full factual audit of [`SUPERVISOR_REPORT.md`](file:///c:/wamp64/www/pms_badar/PROCUREMENT_UNDERSTAND/SUPERVISOR_REPORT.md) against the active codebase across all sections (Sec 1 to 14).
  - Verified critical areas against real code:
    - Section 3.3 Stock-In allowed reasons (`adjustment`, `returned_item`) and serial entry validation.
    - Section 3.4 Stock-Out statuses (`pending_hod`, `pending_store`, `issued`, `rejected`) and stock deduction timing at Store approval.
    - Section 3.5 Stock adjustment approval matrix and permission checks (`manage_inventory_adjustments === 'all'`).
    - Section 8 Low-stock alert command (`SendInventoryAlertsCommand.php`), daily scheduled job, and current stock display points.
    - Section 11 Approvals matrix: creator permissions, approver permissions, multi-step matrices, and Send Back / Reject action flows.
    - Section 4 Procurement controls: budget hold creation at PR and consumption at PO, RFQ deadline rejection for vendor quotes, and blacklisted vendor blocks across RFQ, CS, and PO.
    - Section 6/10 Double-post guard via row locks and over-receipt checks during GRN entry and QC inspection.
  - Corrected `REPORT.md` Section 1.2B to accurately reflect the real Stock-In reasons (`adjustment`, `returned_item`) and updated permission framework references from "Spatie" to "Worksuite Roles & Permissions".
  - Verified `FLOW_WALKTHROUGH.md` and updated `CONTEXT.md` to ensure zero Spatie naming discrepancies.
  - Zero application code changes made.
- **Files read/changed**:
  - Read:
    - `SUPERVISOR_REPORT.md`
    - `Modules/Inventory/Http/Controllers/InventoryStockInController.php`
    - `Modules/Inventory/Http/Controllers/InventoryStockOutController.php`
    - `Modules/Inventory/Http/Controllers/InventoryAdjustmentController.php`
    - `Modules/Inventory/Console/Commands/SendInventoryAlertsCommand.php`
    - `Modules/Procurement/Http/Controllers/PurchaseRequisitionController.php`
    - `Modules/Procurement/Http/Controllers/RfqController.php`
    - `Modules/Procurement/Http/Controllers/VendorQuotationController.php`
    - `Modules/Procurement/Http/Controllers/ComparativeStatementController.php`
    - `Modules/Procurement/Http/Controllers/PurchaseOrderController.php`
    - `Modules/Procurement/Http/Controllers/GoodsReceivedNoteController.php`
    - `Modules/Procurement/Http/Controllers/PurchaseInvoiceController.php`
    - `Modules/Procurement/Http/Controllers/PaymentVoucherController.php`
  - Updated:
    - `PROCUREMENT_UNDERSTAND/REPORT.md`
    - `PROCUREMENT_UNDERSTAND/CONTEXT.md`
    - `PROCUREMENT_UNDERSTAND/PROGRESS_LOG.md`
- **Result / findings**:
  - `SUPERVISOR_REPORT.md` claims are 100% verified and confirmed accurate against the codebase.

## 2026-10-09 15:15
- **What was done**:
  - Verified git status and confirmed zero controller, service, route, migration, or .env modifications.
  - Verified that all 15 changed Blade view files in `Modules/Procurement/Resources/views/**` adhere strictly to the AJAX response pattern: `response.status === 'success'` triggers success Swal and reload; all other responses (`status !== 'success'` or HTTP 4xx/5xx errors) trigger a red error Swal with `response.message`, keep the page loaded, and re-enable action buttons.
  - Successfully ran `php artisan view:clear` and `php artisan view:cache` with 0 Blade compilation errors.
  - Validated JS syntax across all 15 modified files via Node.js AST validator with 0 syntax errors.
  - Checked database records: verified that the browser subagent did not create or leave any dangling test records.
  - Verified `.env` flag: `PROCUREMENT_ALLOW_SELF_APPROVAL` is commented out, evaluating to `false` (self-approval forbidden).
- **Files read/changed**:
  - Updated:
    - `PROCUREMENT_UNDERSTAND/PROGRESS_LOG.md`

## 2026-10-10 17:30
- **What was done**:
  - Performed comprehensive, read-only audit of Worksuite Roles & Permissions vs Procurement module:
    1. Verified standard Admin check pattern `in_array('admin', user_roles())` across 5+ non-procurement controllers (`LeaveController.php`, `ExpenseController.php`, `RolePermissionController.php`, `InventoryStockOutController.php`, `GatePassApprovalController.php`, `WorkOrderController.php`).
    2. Verified that all Procurement permissions (`approve_purchase_requisition`, `approve_purchase_order`, `approve_procurement_payment`, etc.) are properly registered in database via migrations and fully loaded on standard Worksuite Roles & Permissions UI for employee roles.
    3. Identified exact locations where Admin was previously blocked: `ProcurementApprovalService.php:49-51` (D1 creator check), `ProcurementApprovalService.php:54-63` (D2 multi-step check), and `ProcurementApprovalService.php:87-101` (Matrix designated user/role check).
    4. Audited `phpunit.xml` and confirmed SQLite in-memory DB is commented out and no `.env.testing` exists (tests must NOT be executed on live DB).
    5. Authored comprehensive verification report: `PROCUREMENT_UNDERSTAND/Self_Aprroval_AdminsRights.md`.
    6. Synchronized statements across `CONTEXT.md`, `REPORT.md`, and `FLOW_WALKTHROUGH.md` confirming Admin privilege bypass while preserving D1/D2 and Matrix checks for non-admin employees.
- **Files read/changed**:
  - Created:
    - `PROCUREMENT_UNDERSTAND/Self_Aprroval_AdminsRights.md`
  - Updated:
    - `PROCUREMENT_UNDERSTAND/CONTEXT.md`
    - `PROCUREMENT_UNDERSTAND/FLOW_WALKTHROUGH.md`
    - `PROCUREMENT_UNDERSTAND/REPORT.md`
    - `PROCUREMENT_UNDERSTAND/PROGRESS_LOG.md`

## 2026-10-12 16:15
- **What was done**:
  - Fixed prefilledItems overloaded-property crash in PO/RFQ create (PurchaseOrderController.php, RfqController.php).
- **Files read/changed**:
  - Updated:
    - `Modules/Procurement/Http/Controllers/PurchaseOrderController.php`
    - `Modules/Procurement/Http/Controllers/RfqController.php`
    - `PROCUREMENT_UNDERSTAND/PROGRESS_LOG.md`

## 2026-10-12 18:30
- **What was done**:
  - Conducted complete audit and fix for independent Approve, Reject, and Send Back permissions across PR, CS, PO, Invoice, and Payment document types.
  - Registered 11 missing granular action permissions via migration `2026_10_12_000001_register_separate_procurement_approval_permissions.php`, expanding total module permissions to 31.
  - Standardized creator block notice in `ProcurementApprovalService.php` to exact wording: `"You created this document. Ask your HOD or another approver to act on it."`.
  - Updated all 5 controllers (`PurchaseRequisitionController`, `ComparativeStatementController`, `PurchaseOrderController`, `PurchaseInvoiceController`, `PaymentVoucherController`) to check separate permissions per action and apply self-approval checks on approve, reject, and sendBack.
  - Updated all 5 show views (`pr/show.blade.php`, `cs/show.blade.php`, `po/show.blade.php`, `invoices/show.blade.php`, `payments/show.blade.php`) to evaluate each action button independently and display the standardized creator notice only when creator is non-admin and holds the action permission.
  - Verified live behavior in browser via subagent across Admin, Creator, Approve-only, Reject-only, and No-permission user sessions with screenshots.
  - Updated test file `tests/Feature/Phase4RbacAndApprovalsTest.php` to assert independent permission evaluation.
- **Files read/changed**:
  - Created:
    - `Modules/Procurement/Database/Migrations/2026_10_12_000001_register_separate_procurement_approval_permissions.php`
  - Updated:
    - `Modules/Procurement/Services/ProcurementApprovalService.php`
    - `Modules/Procurement/Http/Controllers/PurchaseRequisitionController.php`
    - `Modules/Procurement/Resources/views/pr/show.blade.php`
    - `Modules/Procurement/Http/Controllers/ComparativeStatementController.php`
    - `Modules/Procurement/Resources/views/cs/show.blade.php`
    - `Modules/Procurement/Http/Controllers/PurchaseOrderController.php`
    - `Modules/Procurement/Resources/views/po/show.blade.php`
    - `Modules/Procurement/Http/Controllers/PurchaseInvoiceController.php`
    - `Modules/Procurement/Resources/views/invoices/show.blade.php`
    - `Modules/Procurement/Http/Controllers/PaymentVoucherController.php`
    - `Modules/Procurement/Resources/views/payments/show.blade.php`
    - `tests/Feature/Phase4RbacAndApprovalsTest.php`
    - `PROCUREMENT_UNDERSTAND/CONTEXT.md`
    - `PROCUREMENT_UNDERSTAND/PROGRESS_LOG.md`
    - `PROCUREMENT_UNDERSTAND/Self_Aprroval_AdminsRights.md`

## 2026-10-13 14:00
- **What was done**:
  - System architecture sync: Standardized all form submit URLs across `Modules/Procurement/Resources/views/**/*.blade.php` to use explicit Laravel route helpers (matching the core convention in `Products`, `Leaves`, and other built-in modules).
  - Eliminated all usage of `form.action`, `$(form).attr('action')`, and potential collisions with `<input type="hidden" name="action">` that caused `[object HTMLInputElement]` in form action URLs.
  - Verified that all modified views compile with no PHP/Blade syntax errors and routes resolve to their exact corresponding controller actions.
- **Files read/changed**:
  - Updated:
    - `Modules/Procurement/Resources/views/rfq/create.blade.php` (route: `procurement.rfq.store`)
    - `Modules/Procurement/Resources/views/rfq/edit.blade.php` (route: `procurement.rfq.update`)
    - `Modules/Procurement/Resources/views/po/create.blade.php` (route: `procurement.po.store`)
    - `Modules/Procurement/Resources/views/po/edit.blade.php` (route: `procurement.po.update`)
    - `Modules/Procurement/Resources/views/pr/edit.blade.php` (route: `procurement.pr.update`)
    - `Modules/Procurement/Resources/views/cs/create.blade.php` (route: `procurement.cs.store`)
    - `Modules/Procurement/Resources/views/quotations/create.blade.php` (route: `procurement.quotations.store`)
    - `Modules/Procurement/Resources/views/grn/create.blade.php` (route: `procurement.grn.store`)
## 2026-10-14 13:00
- **What was done**:
  - Resolved RFQ vendor quotation lock: Updated `VendorQuotationController` to allow quotations submission when RFQ is in `quotations_received` status in addition to `published`.
  - Added invited vendor validation and duplicate quotation prevention per vendor.
  - Added RFQ status auto-revert to `published` if all recorded quotations are deleted.
  - Fixed direct RFQ creation validation in `RfqController`: Made `pr_id` nullable (matching database schema) and added approved PR selector dropdown to `rfq/create.blade.php`.
  - Upgraded AJAX validation error handling in `rfq/create.blade.php` and `quotations/create.blade.php` to display field-specific error lists.
  - Fixed PO unit preservation in `PurchaseOrderController`: Eager loaded `rfqItem` and preserved original line-item units (`Kg`, `Meter`, `Set`) instead of hardcoding `'Pcs'`.
  - Completed RFQ status transition: RFQ status now updates to `'converted_to_po'` upon Purchase Order creation.
  - Included active bidding RFQs (`quotations_received`) in `ProcurementDashboardController` active RFQ count.
  - Implemented and executed automated end-to-end verification script `test_rfq_end_to_end.php` asserting all 8 lifecycle steps (PR -> RFQ -> 3 Quotations -> CS -> CS Approve -> PO) with 100% pass rate.
- **Files read/changed**:
  - Created:
    - `test_rfq_end_to_end.php`
  - Updated:
    - `Modules/Procurement/Http/Controllers/VendorQuotationController.php`
    - `Modules/Procurement/Http/Controllers/RfqController.php`
    - `Modules/Procurement/Http/Controllers/PurchaseOrderController.php`
    - `Modules/Procurement/Http/Controllers/ProcurementDashboardController.php`
    - `Modules/Procurement/Resources/views/rfq/create.blade.php`
    - `Modules/Procurement/Resources/views/quotations/create.blade.php`
    - `PROCUREMENT_UNDERSTAND/PROGRESS_LOG.md`

## 2026-10-14 16:10
- **What was done**:
  - Investigated how permission display order is controlled in the Roles & Permissions screen (`/account/role-permissions`).
  - Audited `permissions` table schema, `RolePermissionController`, `Module` Eloquent model relations, and existing modules (`employees`, `inventory`).
- **Files read/checked**:
  - `app/Http/Controllers/RolePermissionController.php` (line 213)
  - `app/Models/Module.php` (line 1687: `customPermissions()`)
  - `resources/views/role-permissions/ajax/custom_permissions.blade.php` (lines 4-5)
  - `database/migrations` (permissions schema)
  - `Modules/Procurement/Database/Migrations/2026_09_27_000001_register_procurement_module_and_permissions.php`
  - `Modules/Procurement/Database/Migrations/2026_10_12_000001_register_separate_procurement_approval_permissions.php`
- **Result / findings (Step 1)**:
  - **No Sort/Order Column**: Verified `SHOW COLUMNS FROM permissions`. The table only has `id`, `name`, `display_name`, `description`, `module_id`, `is_custom`, `allowed_permissions`, `created_at`, `updated_at`. There is no `order`, `sort`, `sequence`, or `position` column.
  - **Query Mechanism**: `RolePermissionController::customPermissions` calls `$this->modulesData = Module::with('customPermissions')->findOrFail($moduleId)`. `Module::customPermissions()` defines `return $this->hasMany(Permission::class, 'module_id')->where('is_custom', 1);` without any `orderBy` clause.
  - **How Display Order is Determined**: Display order in MySQL defaults strictly to primary key insertion order (`id ASC`).
  - **Why Procurement is Scattered**: Initial PR/RFQ/CS/PO permissions were inserted in migration `2026_09_27_000001` (IDs 421-440). Subsequent separate `reject_*` and `sendback_*` permissions were added in migration `2026_10_12_000001` (IDs 441-451). Because they were inserted later, their auto-increment IDs are at the bottom of the table.
  - **Reference Modules (Employees & Inventory)**: `employees` (IDs 19-50) and `inventory` (IDs 402-417) appear grouped only because all their sub-permissions were inserted in a single batch seeder/migration sequentially from day one.
  - **Action**: Per user directive ("If there is no such column and order is purely insertion/id order, DO NOT attempt any reordering trick... report this clearly and stop"), stopped after Step 1. No reordering or unsafe ID tampering performed.

## 2026-10-14 16:25
- **What was done**:
  - Deep-dive audit comparing Recruitment module (`recruit`) vs Procurement module permission ordering mechanism.
- **Files read/checked**:
  - `Modules/Recruit/Database/Migrations/2021_11_30_070320_create_recruit_skills.php` (lines 562-604)
  - `Modules/Recruit/Database/Migrations/2022_09_15_061628_create_recruit_job_category.php` (lines 353-362)
  - `Modules/Recruit/Database/Migrations/2023_02_03_121345_create_recruit_salary_structure_table.php` (lines 18-26)
  - `app/Http/Controllers/RolePermissionController.php` (line 213)
  - `resources/views/role-permissions/ajax/custom_permissions.blade.php` (line 5)
  - `resources/views/employees/ajax/custom_permissions.blade.php` (line 5)
- **Result / findings**:
  - Confirmed Recruitment permissions (IDs 302-340) render strictly in `id ASC` order with no sorting column or grouping mapping.
  - Initial 36 permissions were written grouped in a single migration, giving them consecutive IDs (302-337). Later migrations added IDs 338-340 which also appear at the bottom.
  - Procurement behaves identically; its scattered appearance is solely due to split migrations (IDs 421-440 vs 441-451).

## 2026-10-14 16:30
- **What was done**:
  - Documented Roles & Permissions display ordering mechanism, limitations, and future safe-fix guidelines in `PROCUREMENT_UNDERSTAND/CONTEXT.md` under section 9.4 ("Known Limitations / Cosmetic").
- **Files updated**:
  - `PROCUREMENT_UNDERSTAND/CONTEXT.md`
  - `PROCUREMENT_UNDERSTAND/PROGRESS_LOG.md`

