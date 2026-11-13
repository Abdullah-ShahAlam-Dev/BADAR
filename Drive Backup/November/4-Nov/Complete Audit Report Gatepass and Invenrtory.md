Ran list top-level directories
Ran list modules
Ran list GatePass files
Ran list Inventory files
Ran list Procurement files
Ran list GatePass migrations
Analyzed 2026_05_16_000002_create_gate_pass_tables.php:L1-113
Analyzed 2026_05_20_000001_add_gate_pass_return_and_product_fields.php:L1-116
Ran list GatePass entities
Analyzed GatePassRequest.php:L1-146
Analyzed GatePassReturn.php:L1-67
Analyzed GatePassItemReturn.php:L1-44
Analyzed GatePassItem.php:L1-40
Ran search gate_pass_returns migrations
Analyzed 2026_09_30_000012_create_gate_pass_returns_and_parent_links.php:L1-105
Analyzed web.php:L1-20
Analyzed GatePassController.php:L1-330
Analyzed GatePassApprovalController.php:L1-353
Ran list Inventory migrations
Analyzed 2026_07_02_134500_add_inventory_fields_to_products_table.php:L1-42
Analyzed 2026_07_06_120000_add_missing_inventory_fields_and_tables.php:L1-119
Analyzed 2026_07_02_134506_create_inventory_stock_outs_table.php:L1-44
Analyzed 2026_10_30_000001_add_dr_source_to_inventory_stock_outs_table.php:L1-60
Analyzed 2026_07_02_134507_create_inventory_stock_out_items_table.php:L1-41
Analyzed 2026_07_02_134510_create_inventory_assets_table.php:L1-38
Analyzed 2026_07_02_134503_create_inventory_transactions_table.php:L1-42
Analyzed 2026_07_02_134508_create_inventory_returns_table.php:L1-37
Analyzed 2026_07_02_134509_create_inventory_return_items_table.php:L1-38
Ran list Inventory entities
Analyzed InventoryStockOut.php:L1-58
Analyzed InventoryStockOutItem.php:L1-42
Analyzed InventoryAsset.php:L1-22
Ran check product types in Product.php
Ran get fillables of Product
Analyzed InventoryProductTrait.php:L1-73
Analyzed StockManagerService.php:L1-236
Analyzing StockOutController.php
Ran list controllers in Inventory
Analyzed InventoryStockOutController.php:L1-150
Analyzed InventoryStockOutController.php:L151-300
Analyzed InventoryStockOutController.php:L301-382
Ran check DemandRequestFulfillmentService contents
Analyzed DemandRequestFulfillmentService.php:L1-213
Ran search DemandRequestFulfillmentService usages
Ran search issueStock in Procurement
Ran inspect issueStock in DemandRequestController
Ran find IssueDemandRequestStockRequest
Analyzed IssueDemandRequestStockRequest.php:L1-50
Analyzed 2026_10_21_000002_create_demand_requests_tables.php:L1-119
Analyzing 2026_10_26_000002_add_demand_request_closing_columns.php
Ran list October migrations in Procurement
Analyzed DemandRequest.php:L1-100
Analyzed ProcurementSegment.php:L1-34
Ran search Project and Event entities
Ran search Event files
Analyzed Event.php:L1-50
Analyzed 2026_07_13_222705_change_work_orders_event_to_project.php:L1-36
Ran check Employee models
Analyzed EmployeeDetails.php:L1-60
Ran check Location/Branch models
Analyzed 2026_07_02_134501_create_inventory_warehouses_table.php:L1-32
Analyzed InventoryAssetController.php:L1-100
Analyzed InventoryReturnController.php:L1-120
Analyzed InventoryReturnController.php:L121-200
Analyzed InventoryReturnController.php:L201-255
Analyzed DocumentNumberService.php:L1-60
Analyzed DemandRequestItem.php:L1-80
Ran find Issue Stock button in DR views
Analyzed show.blade.php:L40-75
Analyzed show.blade.php:L550-610
Analyzed issue_stock_modal.blade.php:L1-95
Analyzed show.blade.php:L730-770
Ran search DR fields in InventoryStockOutController
Ran search DR in stock-out index.blade.php
Ran check create.blade.php fields
Analyzed web.php:L1-66
Analyzed web.php:L1-159
Ran check Laravel version
Ran check migration status
Ran check gate_pass_requests columns in DB
Checked task Check gate_pass_requests columns in DB
Ran check inventory_stock_outs columns in DB
Ran check inventory_stock_out_items columns in DB
Ran check gate_pass_items columns in DB
Ran check gate pass return columns in DB
Ran check inventory return columns in DB
Ran check inventory_assets columns in DB
Ran check inventory_product_serials columns in DB
Ran check table row counts
Ran sample latest gate pass record
Ran sample latest stock out record
Ran sample DR stock out record
Analyzed print.blade.php:L1-80
Analyzed print.blade.php:L81-129
Ran check product categories
Ran check all columns of products table
Analyzed GatePassReportController.php:L1-79
Ran check permissions in DB

# Technical Audit & Feasibility Study: Linking Gate Pass with Inventory & Stock Out

---

## 1. Executive Summary

Our technical audit reveals that while the **Gate Pass** and **Inventory / Stock Out** modules are individually functional, they currently operate in complete data isolation. When assets leave the premises for external events, employees must manually enter duplicate records in both modules. In addition, the two existing Stock Out creation paths—**Direct Stock Out** (in Inventory) and **"Issue Stock"** (in Procurement via Demand Requests)—**diverge in business logic**: the Procurement path completely bypasses serial number tracking and hardcodes items as non-returnable. Furthermore, Gate Pass returns do not restore stock to warehouses, and Gate Pass numbering has a concurrency race condition. 

We recommend a **Phase 1 Unified Bridge** using an explicit `"Is Out of Office / Offsite Event"` toggle at the point of Stock Out issuance. When issued, this automatically spawns a pre-authorized Gate Pass OUT directly to the Security Guard stage. Later, when Security or Store logs a Gate Pass IN, it synchronizes with the Inventory Return service to restore warehouse stock and asset serial statuses without duplicate data entry.

---

## 2. Current-State Findings with Evidence

### 2.1 Gate Pass Module Architecture

* **Database Tables & Models:**
  * `gate_pass_requests`: Managed by [`GatePassRequest`](file:///c:/wamp64/www/pms_badar/Modules/GatePass/Entities/GatePassRequest.php#L12-L146).
    * **Schema Columns:** `id`, `parent_gatepass_id` (nullable FK to parent for return passes), `parent_gatepass_number`, `company_id` (FK `companies`), `user_id` (requester FK `users`), `department_id` (FK `teams`), `request_number` (unique), `request_date`, `type` (`in`, `out`), `return_type` (`returnable`, `non-returnable`), `purpose`, `from_location`, `to_location`, `vehicle_number`, `driver_name`, `expected_return_date`, `status`, `qr_code` (hash), `hod_id`, `store_id`, `security_id`, `remarks`, `hod_remarks`, `store_remarks`, `security_remarks`, `deleted_at`, `created_at`, `updated_at` (Ref: Migration [`2026_05_16_000002_create_gate_pass_tables.php`](file:///c:/wamp64/www/pms_badar/Modules/GatePass/Database/Migrations/2026_05_16_000002_create_gate_pass_tables.php#L16-L55) and [`2026_09_30_000012_create_gate_pass_returns_and_parent_links.php`](file:///c:/wamp64/www/pms_badar/database/migrations/2026_09_30_000012_create_gate_pass_returns_and_parent_links.php#L43-L49)).
  * `gate_pass_items`: Managed by [`GatePassItem`](file:///c:/wamp64/www/pms_badar/Modules/GatePass/Entities/GatePassItem.php#L8-L40).
    * **Schema Columns:** `id`, `gate_pass_request_id` (FK `gate_pass_requests`), `product_id` (nullable FK `products`), `item_name`, `quantity` (`decimal(16,2)`), `returned_quantity` (`decimal(16,2)` default 0), `settled_quantity` (`decimal(16,2)` default 0), `unit`, `serial_number`, `asset_tag`, `condition`, `remarks`, timestamps (Ref: Migration [`2026_05_20_000001_add_gate_pass_return_and_product_fields.php`](file:///c:/wamp64/www/pms_badar/Modules/GatePass/Database/Migrations/2026_05_20_000001_add_gate_pass_return_and_product_fields.php#L20-L25)).
  * `gate_pass_approval_logs`: Managed by [`GatePassApprovalLog`](file:///c:/wamp64/www/pms_badar/Modules/GatePass/Entities/GatePassApprovalLog.php). Tracks `gate_pass_request_id`, `user_id`, `action`, `remarks`, `ip_address`, timestamps.
  * `gate_pass_returns`: Managed by [`GatePassReturn`](file:///c:/wamp64/www/pms_badar/Modules/GatePass/Entities/GatePassReturn.php). Tracks `company_id`, `return_number`, `parent_gatepass_id`, `parent_gatepass_number`, `returned_at`, `received_by`, `remarks`, timestamps, softDeletes.
  * `gate_pass_item_returns`: Managed by [`GatePassItemReturn`](file:///c:/wamp64/www/pms_badar/Modules/GatePass/Entities/GatePassItemReturn.php). Tracks `return_id`, `gate_pass_request_id`, `gate_pass_item_id`, `user_id`, `quantity`, `type` (`return`, `settlement`), `status` (`returned`, `damaged`, `lost`, `consumed`, `unreturnable`), `remarks`, `settlement_note`.

* **Status Values in Gate Pass Workflow:**
  * `pending_hod`: Submitted by employee.
  * `sent_back`: Sent back to requester by HOD for correction.
  * `rejected_hod`: Rejected by HOD.
  * `pending_store`: Approved by HOD, waiting for store authorization.
  * `rejected_store`: Rejected by store keeper.
  * `hold_store`: Put on hold by store keeper.
  * `pending_security`: Authorized by store keeper; QR code generated.
  * `rejected_security`: Rejected at exit gate by security guard.
  * `open`: Exit allowed by Security and `return_type == 'returnable'` (derived badge shows "Out" or "Partially Returned" if `returned_quantity + settled_quantity > 0`).
  * `completed`: Exit allowed for non-returnable passes OR all returnable items are fully returned/settled.

* **Controllers, Routes & Approvals:**
  * Defined in [`Modules/GatePass/Routes/web.php`](file:///c:/wamp64/www/pms_badar/Modules/GatePass/Routes/web.php#L1-L20).
  * Main CRUD: [`GatePassController`](file:///c:/wamp64/www/pms_badar/Modules/GatePass/Http/Controllers/GatePassController.php) (`index`, `create`, `store`, `show`, `edit`, `update`, `destroy`, `printPass`, `verifyPass`).
  * Approval Controller: [`GatePassApprovalController`](file:///c:/wamp64/www/pms_badar/Modules/GatePass/Http/Controllers/GatePassApprovalController.php):
    * `hodAction()` (`line 23`): Approves/rejects/revises; permission `approve_gate_pass`.
    * `storeAction()` (`line 63`): Authorizes/rejects/holds; permission `verify_gate_pass`. Generates MD5 hash for QR code: `md5($gatePass->request_number . time())`.
    * `securityAction()` (`line 112`): Allows/rejects exit; permission `authorize_gate_pass`.
    * `recordReturn()` (`line 157`): Records partial or full return/settlement for open passes; permission `verify_gate_pass`.
    * `manuallyClose()` (`line 299`): Force-closes remaining items as `unreturnable`; permission `verify_gate_pass`.

* **Numbering Logic:**
  * Request Number: Generated in [`GatePassRequest::generateRequestNumber()`](file:///c:/wamp64/www/pms_badar/Modules/GatePass/Entities/GatePassRequest.php#L127-L145) using format `GP-OUT-{YYYY}-{0001}` or `GP-IN-{YYYY}-{0001}` based on SQL regex matching. **No row locking is used.**
  * Return Number: Generated in [`GatePassReturn::generateReturnNumber()`](file:///c:/wamp64/www/pms_badar/Modules/GatePass/Entities/GatePassReturn.php#L49-L66) using format `GP-RET-{YYYY}-{0001}`.

* **Print & QR Output:**
  * View: [`Modules/GatePass/Resources/views/print.blade.php`](file:///c:/wamp64/www/pms_badar/Modules/GatePass/Resources/views/print.blade.php).
  * Renders requester info, destination, items, vehicle, driver, signature boxes (Requester, HOD, Store, Security), and a QR code pointing to route `gate-pass.verify`.
  * **Critical Dependency:** QR code is generated via external HTTP service: `https://api.qrserver.com/v1/create-qr-code/?size=120x120&data=...` ([`line 94`](file:///c:/wamp64/www/pms_badar/Modules/GatePass/Resources/views/print.blade.php#L94)).

---

### 2.2 Inventory Module Architecture

* **Database Tables & Models:**
  * `products`: Core product master (`App\Models\Product`). Columns include `product_code`, `name`, `brand`, `category_id`, `warehouse_id`, `minimum_stock`, `status`, `has_serial_tracking` (boolean), `inventory_image`.
  * `inventory_warehouses`: Physical store locations (`Modules\Inventory\Entities\InventoryWarehouse`). Columns: `id`, `company_id`, `name`, `status`.
  * `inventory_product_warehouse`: Stock balances per warehouse (`Modules\Inventory\Entities\InventoryProductWarehouse`). Columns: `product_id`, `warehouse_id`, `current_stock`.
  * `inventory_product_serials`: Serial master (`Modules\Inventory\Entities\InventoryProductSerial`). Columns: `product_id`, `warehouse_id`, `serial_number`, `status` (`available`, `reserved`, `issued`, `damaged`, `missing`), `stock_out_item_id`.
  * `inventory_stock_outs`: Stock issue voucher header (`Modules\Inventory\Entities\InventoryStockOut`). Columns: `id`, `company_id`, `issue_number`, `employee_id`, `department_id`, `status` (`pending_hod_approval`, `pending_store_approval`, `issued`, `rejected`), `source_type` (`manual`, `demand_request`), `dr_id`, `dr_number`, `hod_approved_by`, `hod_approved_at`, `store_approved_by`, `store_approved_at`, `remarks`, `attachment`, `rejection_reason`.
  * `inventory_stock_out_items`: Stock issue line items (`Modules\Inventory\Entities\InventoryStockOutItem`). Columns: `id`, `stock_out_id`, `product_id`, `warehouse_id`, `quantity`, `returnable` (boolean), `expected_return_date`, `returned_quantity`, `missing_qty`, `damage_qty`, `status` (`pending`, `issued`, `returned`, `partial_returned`, `missing`, `damaged`).
  * `inventory_returns`: Inward return voucher header (`Modules\Inventory\Entities\InventoryReturn`). Columns: `id`, `company_id`, `return_number`, `stock_out_id`, `date`, `remarks`, `attachment`, `added_by`.
  * `inventory_return_items`: Inward return line items (`Modules\Inventory\Entities\InventoryReturnItem`). Columns: `return_id`, `product_id`, `warehouse_id`, `quantity`, `missing_qty`, `damage_qty`, `condition` (`good`, `missing`, `damaged`).
  * `inventory_transactions`: Perpetual inventory ledger (`Modules\Inventory\Entities\InventoryTransaction`). Columns: `transaction_type` (`opening`, `stock_in`, `stock_out`, `return`, `adjustment`, `grn`, `dr_issue`), `reference_number`, `product_id`, `warehouse_id`, `in_qty`, `out_qty`, `unit_cost`, `source_type`, `source_id`, `added_by`.
  * `inventory_assets`: Separate employee asset register (`Modules\Inventory\Entities\InventoryAsset`). Columns: `id`, `company_id`, `employee_id`, `name`, `serial_number`, `assigned_date`, `return_date`, `status` (`assigned`, `returned`, `missing`, `damaged`), `remarks`.

* **Distinction: Asset vs Consumable:**
  * **Not in `products` table:** There is NO `is_asset` or `is_consumable` column in `products`.
  * **In `products` table:** Serialized items have `has_serial_tracking = true`.
  * **In `inventory_stock_out_items`:** Items are marked as consumable vs asset using the `returnable` boolean flag (`0` = Consumable / Non-Returnable, `1` = Returnable Asset with `expected_return_date`).
  * **In `inventory_assets`:** Completely disconnected manual CRUD table used for long-term assigned items (e.g. employee laptops, SIM cards) without stock ledger integration.

---

### 2.3 Detailed Code Path Trace: The Two Stock Out Paths

#### Path A: Direct Stock Out (Inventory Module)
1. **Initiation:** User opens `/account/inventory-stock-out/create` -> [`InventoryStockOutController@create`](file:///c:/wamp64/www/pms_badar/Modules/Inventory/Http/Controllers/InventoryStockOutController.php#L110).
2. **Form Input:** User selects products, warehouses, quantities, `returnable` (0/1), `expected_return_date`, and individual serial numbers if serial-tracked.
3. **Draft Creation:** User submits form to `POST /account/inventory-stock-out` -> [`InventoryStockOutController@store`](file:///c:/wamp64/www/pms_badar/Modules/Inventory/Http/Controllers/InventoryStockOutController.php#L130-L228):
   * Generates issue number via `DocumentNumberService::generateNext(company()->id, 'stock_out')` ([`line 151`](file:///c:/wamp64/www/pms_badar/Modules/Inventory/Http/Controllers/InventoryStockOutController.php#L151)).
   * Creates `InventoryStockOut` with `status = 'pending_hod_approval'`, `source_type = 'manual'`.
   * Creates `InventoryStockOutItem` with `status = 'pending'`, saving `returnable` and `expected_return_date`.
   * Immediately reserves serial numbers: `InventoryProductSerial::whereIn('id', $serials)->update(['status' => 'reserved', 'stock_out_item_id' => $stockOutItem->id])` ([`line 210`](file:///c:/wamp64/www/pms_badar/Modules/Inventory/Http/Controllers/InventoryStockOutController.php#L210)).
4. **HOD Approval:** HOD reviews `/account/inventory-stock-out/hod-approve/{id}` -> [`InventoryStockOutController@hodApprove`](file:///c:/wamp64/www/pms_badar/Modules/Inventory/Http/Controllers/InventoryStockOutController.php#L251):
   * Changes status to `pending_store_approval`.
5. **Physical Issuance & Stock Deduction:** Store Keeper reviews `/account/inventory-stock-out/store-approve/{id}` -> [`InventoryStockOutController@storeApprove`](file:///c:/wamp64/www/pms_badar/Modules/Inventory/Http/Controllers/InventoryStockOutController.php#L278-L332):
   * Deducts warehouse inventory via [`StockManagerService::removeStock()`](file:///c:/wamp64/www/pms_badar/Modules/Inventory/Services/StockManagerService.php#L117):
     * Parameters: `productId`, `warehouseId`, `quantity`, `transactionType = 'stock_out'`, `referenceNumber = $stockOut->issue_number`, `serials`, `sourceType = 'inventory_stock_out'`, `sourceId = $stockOut->id`.
   * Updates serial numbers from `reserved` to `issued`.
   * Updates `stockOut->status = 'issued'`, `store_approved_by = user()->id`, `store_approved_at = now()`.

#### Path B: Procurement "Issue Stock" Button (Demand Request Module)
1. **Initiation:** Employee creates a Demand Request (DR). DR goes through HOD approval -> status becomes `pending_store_review`.
2. **Modal Action:** Store Keeper navigates to `/account/procurement/dr/{id}` ([`Modules/Procurement/Resources/views/dr/show.blade.php`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Resources/views/dr/show.blade.php#L45-L49)). Store keeper clicks `"Issue Stock"` button ([`line 47`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Resources/views/dr/show.blade.php#L47)), opening modal `#issueStockModal` ([`issue_stock_modal.blade.php`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Resources/views/dr/modals/issue_stock_modal.blade.php#L1-L95)).
3. **Modal Input:** Store keeper enters quantities to issue from live warehouse stock and optional remarks.
   * **Missing on UI:** There is NO input for `returnable`, NO input for `expected_return_date`, and NO UI to select serial numbers!
4. **Execution:** Submits to `POST /account/procurement/dr/{id}/issue-stock` -> [`DemandRequestController@issueStock`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Http/Controllers/DemandRequestController.php#L428) which delegates to [`DemandRequestFulfillmentService::issueStock()`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Services/DemandRequestFulfillmentService.php#L30-L211):
   * Acquires pessimistic row locks on DR, DR items, and warehouse stock (`lockForUpdate()`).
   * Generates issue number: `DocumentNumberService::generateNext($lockedDr->company_id, 'stock_out')` ([`line 60`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Services/DemandRequestFulfillmentService.php#L60)).
   * **Creates `InventoryStockOut` ALREADY in status `issued`** ([`lines 61-75`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Services/DemandRequestFulfillmentService.php#L61-L75)):
     * `status => 'issued'`, `source_type => 'demand_request'`, `dr_id => $lockedDr->id`, `dr_number => $lockedDr->dr_number`, `store_approved_by => $user->id`, `store_approved_at => now()`.
   * **Creates `InventoryStockOutItem` with HARDCODED non-returnable** ([`lines 114-121`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Services/DemandRequestFulfillmentService.php#L114-L121)):
     * `'returnable' => false`, `'status' => 'issued'`, `'expected_return_date' => null`.
   * **Deducts Stock with EMPTY serials:** Calls `StockManagerService::removeStock()` ([`line 124`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Services/DemandRequestFulfillmentService.php#L124)) passing `transactionType = 'dr_issue'`, `serials = []`.
   * Updates `demand_request_items.quantity_issued` and creates `demand_request_issue_logs`.
   * Re-evaluates DR status: transitions to `completed`, `partially_issued`, or `pending_purchase`.

#### Key Comparison: Convergence vs Duplication
* **Voucher Creation:** **DUPLICATED.** The creation of `InventoryStockOut` and `InventoryStockOutItem` rows is independently coded in `InventoryStockOutController@store` and `DemandRequestFulfillmentService@issueStock`.
* **Stock Ledger Deduction:** **CONVERGES** at `StockManagerService::removeStock()`.
* **Discrepancies:**
  * Path A preserves `returnable = 1`, `expected_return_date`, and selected `serials`.
  * Path B forces `returnable = false`, drops `expected_return_date`, and passes `serials = []`.

---

### 2.4 Demand Request (DR) Module

* **Structure & Fields:** Table `demand_requests` ([`2026_10_21_000002_create_demand_requests_tables.php`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Database/Migrations/2026_10_21_000002_create_demand_requests_tables.php#L13-L61)) contains `id`, `company_id`, `dr_number`, `employee_id`, `department_id`, `warehouse_id`, `segment_id`, `description`, `status`, `hod_approved_by`, `hod_approved_at`, `rejection_reason`, `added_by`, `last_updated_by`.
* **Purpose / Destination / Out of Office Fields:** **NOT FOUND.** There is only a single generic text field: `description`. There are no dedicated fields for purpose, destination, external event, vehicle, carrier, or "out of office".
* **Status Lifecycle:** `draft` -> `pending_hod_approval` -> `pending_store_review` -> `partially_issued` / `pending_purchase` -> `completed` (or `sent_back` / `rejected`).
* **Existing Links to Stock Out:**
  * `demand_requests.id` is referenced by `inventory_stock_outs.dr_id` ([`InventoryStockOut.php line 31`](file:///c:/wamp64/www/pms_badar/Modules/Inventory/Entities/InventoryStockOut.php#L31)).
  * `DemandRequest` has relation `public function stockOuts(): HasMany` ([`DemandRequest.php line 89`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Entities/DemandRequest.php#L89)).

---

### 2.5 Existing Couplings & Relationships Between Modules

* **Gate Pass <-> Inventory/Stock Out:** **COMPLETELY UNLINKED.**
  * `gate_pass_requests` does not reference `stock_out_id`, `dr_id`, or `warehouse_id`.
  * `gate_pass_items` has `product_id` (added in May 2026), but does NOT reference `stock_out_item_id` or `inventory_product_serials.id`.
  * `gate_pass_returns` does not reference `inventory_returns.id` or `inventory_transactions.id`.
* **Events / Expos:**
  * In core application: `App\Models\Event` is a calendar/meeting model ([`app/Models/Event.php`](file:///c:/wamp64/www/pms_badar/app/Models/Event.php#L12-L30)), NOT an enterprise event/expo entity.
  * In `Modules/WorkOrder`: An earlier `event_id` column was explicitly dropped and replaced by `project_id` ([`Modules/WorkOrder/Database/Migrations/2026_07_13_222705_change_work_orders_event_to_project.php`](file:///c:/wamp64/www/pms_badar/Modules/WorkOrder/Database/Migrations/2026_07_13_222705_change_work_orders_event_to_project.php#L15-L19)).
  * No Event/Expo master table exists.
* **Employee / Org Entities:**
  * Employee: `users` table (`user_type = 'employee'`) linked to `employee_details`.
  * Department: `teams` table (aliased as department throughout the codebase).
  * Company Branches/Locations: `company_addresses` table.

---

## 3. Stock Out Flows Diagram (Current Divergence)

```mermaid
flowchart TD
    subgraph Path_A["Path A: Direct Stock Out (Inventory Module)"]
        A1["Employee / Storekeeper creates Stock Out<br/>(/inventory-stock-out/create)"] --> A2["Collects: returnable, return_date, serials"]
        A2 --> A3["InventoryStockOut created<br/>(status: pending_hod_approval, source: manual)"]
        A3 --> A4["Serial numbers marked 'reserved'"]
        A4 --> A5["HOD Approves<br/>(status: pending_store_approval)"]
        A5 --> A6["Storekeeper clicks 'Store Approve'"]
    end

    subgraph Path_B["Path B: Issue Stock Button (Procurement DR)"]
        B1["Employee creates Demand Request<br/>(/procurement/dr/create)"] --> B2["HOD Approves DR<br/>(status: pending_store_review)"]
        B2 --> B3["Storekeeper opens DR Show page & clicks 'Issue Stock'"]
        B3 --> B4["Modal: Enters quantities only<br/>(No serials, returnable HARDCODED false)"]
        B4 --> B5["DemandRequestFulfillmentService::issueStock()"]
        B5 --> B6["InventoryStockOut created directly<br/>(status: issued, source: demand_request)"]
    end

    subgraph Execution["Physical Issuance & Stock Deduction"]
        A6 --> C1["StockManagerService::removeStock()<br/>(transaction_type: 'stock_out')"]
        B6 --> C2["StockManagerService::removeStock()<br/>(transaction_type: 'dr_issue')"]
        C1 --> D1["Warehouse Stock Deducted<br/>Serials marked 'issued'"]
        C2 --> D2["Warehouse Stock Deducted<br/>Serials SKIPPED (empty array)"]
    end

    subgraph Gate_Pass_Reality["Current Gate Pass Reality"]
        D1 -.->|DISCONNECTED| GP["Manual Duplicate Entry<br/>User re-types all data in Gate Pass module"]
        D2 -.->|DISCONNECTED| GP
    end

    classDef pathA fill:#e1f5fe,stroke:#0288d1,stroke-width:2px;
    classDef pathB fill:#fff3e0,stroke:#f57c00,stroke-width:2px;
    classDef exec fill:#e8f5e9,stroke:#388e3c,stroke-width:2px;
    classDef gap fill:#ffebee,stroke:#d32f2f,stroke-width:2px;

    class A1,A2,A3,A4,A5,A6 pathA;
    class B1,B2,B3,B4,B5,B6 pathB;
    class C1,C2,D1,D2 exec;
    class GP gap;
```

---

## 4. Integration Options Comparison

| Option | Description | Pros | Cons | Effort | Risk | Impact on Existing Data |
| :--- | :--- | :--- | :--- | :---: | :---: | :--- |
| **Option A: Auto-generate GP from Stock Out ("Out of Office" Flag)** | Stock Out UI has an `is_offsite` checkbox. When Stock Out is issued, a child `gate_pass_requests` record is auto-generated. | • Seamless for storekeeper.<br/>• Eliminates duplicate entry at issue time.<br/>• Zero gate delays for employees. | • Gate pass approval stages (HOD/Store) would be redundant if re-run.<br/>• Carrier/vehicle details may not be known at issue time. | **Medium** | Low | None. Existing 17 Stock Outs and 38 Gate Passes remain unaffected (nullable link). |
| **Option B: Gate Pass Pulls from Issued Stock Out Records** | Gate Pass create form provides a lookup: "Link to Issue Voucher #". Selecting an issue populates items & employee. | • Clean separation of concerns.<br/>• Employee/Driver enters transport info at exact departure time.<br/>• No phantom passes. | • Still requires employee to manually initiate a Gate Pass.<br/>• Risk of employee leaving without creating pass and getting stopped at gate. | **Medium** | Low | None. Backwards compatible. |
| **Option C: Asset Movement / Transfer Master Document** | Full ERP re-architecture creating a unified "Asset Movement Voucher" where Gate Pass is just an exit approval view. | • Pure enterprise ERP design.<br/>• Tracks location custody transitions cleanly. | • High complexity.<br/>• Extensive refactoring of Inventory and Procurement modules.<br/>• High disruption to current operations. | **Large** | High | High. Requires major data migrations and workflow changes across multiple modules. |
| **Option D: Unified Event Stock Issuance Bridge (Recommended)** | Hybrid Architecture: A dedicated `GatePassStockBridgeService` providing **Auto-generation on Stock Out** + **Pull lookup on Gate Pass** + **Return synchronization**. | • Covers both immediate auto-creation and manual on-demand linking.<br/>• Automatically pre-authorizes pass directly to Security (since HOD & Store already approved the Stock Out).<br/>• Solves Path B serial & returnable deficiency. | • Requires updating both Stock Out creation UIs (Inventory and DR modal) with destination/vehicle fields. | **Medium-Large** | Low-Medium | None. Schema changes are strictly additive and nullable. |

---

## 5. Recommended Approach & Exact Integration Hook

### Recommended Approach: Option D (Unified Bridge Service)
1. **Single Source of Truth Hook:** We must NOT rely on an Eloquent `created` Model Observer on `InventoryStockOut`. In Path B (`DemandRequestFulfillmentService`), `InventoryStockOut::create` runs **before** line items are inserted. An observer on `created` would fire when items are empty!
2. **Exact Integration Hook Point:** A dedicated service method:
   ```php
   Modules\GatePass\Services\GatePassStockBridgeService::syncFromStockOut(InventoryStockOut $stockOut, array $transitDetails = [])
   ```
   * **Hook Call 1 (Path A):** Inside [`InventoryStockOutController@storeApprove`](file:///c:/wamp64/www/pms_badar/Modules/Inventory/Http/Controllers/InventoryStockOutController.php#L319), right after `$stockOut->save()`, inside the existing database transaction.
   * **Hook Call 2 (Path B):** Inside [`DemandRequestFulfillmentService@issueStock`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Services/DemandRequestFulfillmentService.php#L208), right after line items are inserted and `StockManagerService::removeStock` completes, inside the existing transaction.
3. **Approval State of Auto-Generated Pass:**
   * Because both HOD and Store Keeper have **already approved** the issuance in the Stock Out voucher, the auto-generated Gate Pass OUT should be created in status:
     **`pending_security`** (bypassing redundant `pending_hod` and `pending_store`).
   * The approval log records: `action: 'auto_generated_from_stock_out'`, `remarks: 'Authorized via Stock Out #ISS-xxxxx'`.
   * The security guard scans the QR code at the gate and clicks "Allow Exit" (`securityAction`), transitioning the pass to `open` (returnable) or `completed` (non-returnable).

---

## 6. Data Model Gap Analysis

### 6.1 Gaps & Required Additions (Read-Only Specification)

#### Table: `inventory_stock_outs`
* `is_offsite` (`boolean`, default: `false`, indexed).
* `destination_type` (`enum('event', 'client_site', 'vendor_repair', 'other')`, nullable).
* `destination_name` (`string(255)`, nullable) — e.g. "Expo Center Hall 3".
* `project_id` (`unsignedInteger`, nullable, FK `projects.id` on delete set null) — links to internal project/expo.
* `vehicle_number` (`string(50)`, nullable).
* `driver_name` (`string(100)`, nullable).
* `gate_pass_id` (`unsignedBigInteger`, nullable, FK `gate_pass_requests.id` on delete set null).

#### Table: `gate_pass_requests`
* `stock_out_id` (`unsignedBigInteger`, nullable, FK `inventory_stock_outs.id` on delete set null, indexed).
* `dr_id` (`unsignedBigInteger`, nullable, FK `demand_requests.id` on delete set null, indexed).
* `project_id` (`unsignedInteger`, nullable, FK `projects.id` on delete set null).

#### Table: `gate_pass_items`
* `stock_out_item_id` (`unsignedBigInteger`, nullable, FK `inventory_stock_out_items.id` on delete set null, indexed).
* `product_serial_id` (`unsignedBigInteger`, nullable, FK `inventory_product_serials.id` on delete set null, indexed).

#### Table: `demand_requests`
* `is_offsite` (`boolean`, default: `false`).
* `destination_name` (`string(255)`, nullable).
* `project_id` (`unsignedInteger`, nullable, FK `projects.id` on delete set null).

#### Table: `products`
* `item_type` (`enum('consumable', 'fixed_asset', 'tool', 'merchandise')`, default: `'consumable'`).

### 6.2 Migration Impact on Existing Data
* **Existing `gate_pass_requests` (38 rows):**
  * All new foreign keys (`stock_out_id`, `dr_id`, `project_id`) are nullable. Existing manual gate passes continue to function as legacy manual passes with `stock_out_id = null`.
* **Existing `inventory_stock_outs` (17 rows):**
  * Existing rows will default to `is_offsite = 0` and `gate_pass_id = null`. Zero regression or schema locks on existing production data.
* **Existing `demand_requests` (35 rows):**
  * Existing rows will have `is_offsite = 0`. No impact.

---

## 7. Edge-Case Matrix

| # | Edge Case | Current Status | Risk Level | Recommended System Handling |
| :- | :--- | :---: | :---: | :--- |
| **1** | Stock Out for items that never leave the office | **Not Handled** | **High** | UI checkbox `[ ] Item Leaving Office / Offsite`. If unchecked, no gate pass is generated. |
| **2** | Mixed Stock Out (some stay, some leave) | **Not Handled** | **Medium** | Support line-item flag `is_offsite` on `inventory_stock_out_items`, or only extract items marked `is_offsite = true` into the Gate Pass. |
| **3** | Partial return (e.g. 10 out, 8 return) | **Partially Handled** | **High** | Gate Pass records 8 returned; 2 remain pending. When GP return is recorded, sync with `InventoryReturnController` to restore 8 units to warehouse stock. |
| **4** | Items never returned / lost / damaged | **Partially Handled** | **High** | In GP `recordReturn` or `manuallyClose`, record settlement status `damaged`/`lost`. Trigger an `InventoryAdjustment` (deduction) or mark `InventoryProductSerial` as `lost`/`damaged`. |
| **5** | Consumables vs serialized fixed assets | **Partially Handled** | **Critical** | In Path B modal, remove hardcoded `returnable = false`. If product is serial-tracked, enforce serial selection before issuance. |
| **6** | Stock Out edited, cancelled, or reversed after GP exists | **Not Handled** | **Medium** | If Stock Out is cancelled prior to gate exit, cascade cancel the Gate Pass. If exit already occurred (`status = open`), block Stock Out cancellation. |
| **7** | Gate Pass cancelled or rejected at gate while Stock Out remains | **Not Handled** | **High** | If Guard rejects exit (`security_rejected`), trigger an automatic Stock Return voucher to restore warehouse stock and release reserved serials. |
| **8** | Same asset issued to two employees while already out | **Handled (Path A)** / **Not Handled (Path B)** | **High** | Path A blocks this via serial check. Path B must be updated to validate serial availability and prevent duplicate booking. |
| **9** | Transfer of out-of-office asset between employees at event | **Not Handled** | **Low** | Provide an "On-site Custody Transfer" action that updates `gate_pass_requests.user_id` and logs the custodian shift in audit logs. |
| **10**| Event extended, return date changed | **Partially Handled** | **Medium** | Current code blocks edit if status is `open` ([`GatePassController.php line 183`](file:///c:/wamp64/www/pms_badar/Modules/GatePass/Http/Controllers/GatePassController.php#L183)). Add a dedicated `extendReturnDate()` action with HOD approval. |
| **11**| Guard marks OUT/IN (offline, permissions, security) | **Partially Handled** | **High** | Replace external `api.qrserver.com` with local SVG/PNG generator (`bacon/bacon-qr-code`). Restrict guard actions to dedicated mobile-friendly endpoint. |
| **12**| Bulk issue for an event (many items, many employees) | **Not Handled** | **Medium** | Introduce `project_id` / Event link so multiple issue passes group under one Event Manifest report. |
| **13**| Duplicate gate pass generation (double clicks, retries) | **Not Handled** | **High** | Enforce a database unique constraint: `unique(['company_id', 'stock_out_id'])` on `gate_pass_requests` and DB transaction locking. |
| **14**| Backdated or retroactive entries | **Partially Handled** | **Medium** | Disallow retroactive Gate Pass generation if date is in the past, or flag as `retroactive_entry = 1` requiring Admin override. |
| **15**| Permission gaps between modules | **Not Handled** | **High** | System-triggered auto-creation should execute via elevated service account / system context, not fail on the individual storekeeper's gate pass permissions. |
| **16**| Inventory quantity correctness when items are "out" | **Partially Handled** | **High** | Standardize stock ledger: currently, outward stock is treated as consumed. A sub-status or virtual "In-Transit / Event" warehouse is recommended for long events. |
| **17**| Employee exit/resignation while holding out-of-office assets | **Not Handled** | **High** | Add an HR exit clearance validator checking: `GatePassRequest::where('user_id', $empId)->where('status', 'open')->exists()`. |
| **18**| Overdue returns and notifications | **Partially Handled** | **Medium** | Build a daily scheduled Artisan command (`gatepass:check-overdue`) sending email/Slack reminders to employee and HOD. |
| **19**| Movement history and event reports | **Partially Handled** | **Medium** | Build unified reporting combining `issue_number`, `dr_number`, `request_number`, `return_number`, product serial, and event destination. |

---

## 8. Existing Issues and Risks in Current Codebase

| Issue / Bug | File & Line Reference | Severity | Impact |
| :--- | :--- | :---: | :--- |
| **Race condition in Gate Pass numbering** | [`GatePassRequest.php:127-145`](file:///c:/wamp64/www/pms_badar/Modules/GatePass/Entities/GatePassRequest.php#L127-L145), [`GatePassReturn.php:49-66`](file:///c:/wamp64/www/pms_badar/Modules/GatePass/Entities/GatePassReturn.php#L49-L66) | **High** | Does not use row locking or `document_sequences` table. Simultaneous submissions will generate duplicate numbers and fail with SQL 500 errors. |
| **External dependency & security leak in QR generation** | [`Modules/GatePass/Resources/views/print.blade.php:94`](file:///c:/wamp64/www/pms_badar/Modules/GatePass/Resources/views/print.blade.php#L94) | **High** | Calls `https://api.qrserver.com` passing internal domain URLs. Fails offline at gatehouse; exposes internal URLs to third-party. |
| **Procurement "Issue Stock" bypasses Serial Numbers** | [`DemandRequestFulfillmentService.php:124-137`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Services/DemandRequestFulfillmentService.php#L124-L137) | **Critical** | Passes empty `serials = []` to `StockManagerService`. Serial-tracked items are deducted from stock but serials remain `available` in database. |
| **Procurement "Issue Stock" hardcodes non-returnable** | [`DemandRequestFulfillmentService.php:119`](file:///c:/wamp64/www/pms_badar/Modules/Procurement/Services/DemandRequestFulfillmentService.php#L119) | **Critical** | Hardcodes `'returnable' => false`. Issued assets can never be returned via the Inventory module return flow. |
| **Gate Pass returns do not restore Inventory Stock** | [`GatePassApprovalController.php:157-297`](file:///c:/wamp64/www/pms_badar/Modules/GatePass/Http/Controllers/GatePassApprovalController.php#L157-L297) | **Critical** | Recording a return in Gate Pass updates `gate_pass_items.returned_quantity` but never calls `StockManagerService::addStock()`. Warehouse stock remains permanently missing. |
| **Multi-Company Data Leak in Gate Pass Reports** | [`GatePassReportController.php:30-70`](file:///c:/wamp64/www/pms_badar/Modules/GatePass/Http/Controllers/GatePassReportController.php#L30-L70) | **High** | Queries omit `where('company_id', company()->id)`. In multi-tenant environments, gate passes leak across different company accounts. |
| **Gate Pass edit completely locked once Open** | [`GatePassController.php:183`](file:///c:/wamp64/www/pms_badar/Modules/GatePass/Http/Controllers/GatePassController.php#L183) | **Medium** | Explicitly blocks updates if status is `open`. Extending an event or updating expected return date is impossible. |
| **Asset Register completely disconnected from Products** | [`InventoryAssetController.php:51-80`](file:///c:/wamp64/www/pms_badar/Modules/Inventory/Http/Controllers/InventoryAssetController.php#L51-L80) | **Medium** | `inventory_assets` has no `product_id`, `warehouse_id`, or ledger transactions. Operates as an unlinked silo. |

---

## 9. Phased Roadmap (Recommendation Only)

```mermaid
flowchart LR
    Phase1["Phase 1: Core Bridge & Fixes (MVP)"] --> Phase2["Phase 2: Bidirectional Return & Serial Sync"]
    Phase2 --> Phase3["Phase 3: Events & Mobile Guard Kiosk"]
```

### Phase 1: Core Bridge & Critical Fixes (MVP)
* **Scope:**
  1. Add nullable `is_offsite`, `destination_name`, `expected_return_date`, `vehicle_number`, `driver_name` to `inventory_stock_outs` and DR Issue modal.
  2. Implement `GatePassStockBridgeService::generateOutPassFromStockOut()`.
  3. Hook into `InventoryStockOutController@storeApprove` and `DemandRequestFulfillmentService@issueStock`.
  4. Auto-generate pass directly in `pending_security` status.
  5. Fix critical Gate Pass numbering race condition by migrating to `DocumentNumberService`.
  6. Replace external `api.qrserver.com` with internal QR renderer (`SimpleSoftwareIO/simple-qrcode`).
  7. Fix `company_id` leak in `GatePassReportController`.
* **Dependencies:** None.
* **Estimated Effort:** 5–7 Working Days (Small to Medium).
* **Rollout / Backward Compatibility:** Completely non-breaking; all columns nullable; existing passes and stock outs remain intact.

### Phase 2: Bidirectional Return & Serial Tracking Alignment
* **Scope:**
  1. Update DR Issue modal to allow selecting serial numbers for serial-tracked items and setting `returnable = 1`.
  2. Implement bidirectional return bridge: when a Gate Pass Return is recorded, auto-create an `InventoryReturn` voucher to restock the warehouse and mark serials as available.
  3. Allow extending `expected_return_date` on open passes with HOD authorization.
  4. Scheduled Artisan cron (`gatepass:alert-overdue`) with email/Slack notifications.
* **Dependencies:** Phase 1.
* **Estimated Effort:** 7–9 Working Days (Medium).

### Phase 3: Project / Event Manifests & Mobile Guard Kiosk
* **Scope:**
  1. Connect Gate Pass and Stock Out to `projects` (Expo/Event projects).
  2. Develop a simplified, fast-loading mobile guard verification screen for gate security.
  3. Implement HR Exit clearance validation preventing resignation approval if open gate passes exist.
  4. Build comprehensive Event Asset Traceability report (Out vs In vs Lost per Event).
* **Dependencies:** Phases 1 & 2.
* **Estimated Effort:** 8–10 Working Days (Medium).

---

## 10. Open Questions for Business & Technical Leadership

1. **Gate Pass Approval Bypass:** When Stock Out is issued, HOD and Store have already authorized the goods. Should the auto-generated Gate Pass land directly at **Security Guard (`pending_security`)**, or does the company policy mandate an independent HOD review inside the Gate Pass module?
2. **Transportation Details Timing:** When the store keeper issues stock for an expo, do they already know the driver name and vehicle plate number, or should the pass be generated in a draft state allowing the employee/driver to fill vehicle details before presenting it to Security?
3. **Consumable Event Items:** For external events, marketing collateral (flyers, banners, giveaways) is often issued alongside demo assets (laptops, display screens). How should giveaways be treated? (Recommended: Flagged as `returnable = false` on line items so Security allows them out, but does not expect them back).
4. **Virtual Event Warehouse vs Direct Return:** When assets are out at a 2-week expo, should they be accounted for in a virtual location (e.g. "Transit / Expo Floor") so stock valuation remains on the books, or is temporary deduction from the main warehouse acceptable until Gate Pass return?
5. **Security Hardware:** Does the gate security post have network-connected barcode/QR scanners or smartphones to scan passes, or do guards primarily sign physical printed gate pass printouts?