# Conceptual Architecture Document: Products Bulk Import

## SECTION A: Approach & Tooling

**Tooling Decision**: We will use the already installed **`maatwebsite/excel` (Laravel Excel)** package. 
**Why it's best**:
- It's already defined in `composer.json`, so no new dependencies are required.
- It supports `WithEvents` which allows us to hook into the underlying `PhpOffice\PhpSpreadsheet` library to create native Excel data validation (dropdowns).
- It handles chunking and batch inserts automatically.

## SECTION B: Folder Architecture & Controller Location

### Why a Separate Controller?
The UI for Products (`resources/views/products/index.blade.php`) is shared between users of the core system and users of the "Inventory" module. 
- If we put the import logic in the core `ProductController`, users who only have the Inventory module will face 403 errors.
- If we put it in the `InventoryProductController`, the core users will face "Route Not Found" crashes when the Inventory module is disabled.
- **Decision**: We create a new, dedicated controller named `ProductBulkDataController` in the core folder (`app/Http/Controllers/`). We set its middleware to accept either the `products` or `inventory` module. This ensures the shared page never crashes and permissions are handled gracefully for both types of users.

### Files Involved
1. **Blade View**: `resources/views/products/index.blade.php` (Core)
2. **Routes**: `routes/web.php` (Core)
3. **Controller**: `app/Http/Controllers/ProductBulkDataController.php` (New)
4. **Export Template Class**: `app/Exports/ProductFormatExport.php` (New)
5. **Import Class**: `app/Imports/ProductsImport.php` (New)

---

## SECTION C: Design Decisions & Rules

1. **Strict Data Matching**: Values like Category, Unit, and Warehouse are strictly matched against the database (case-insensitive, trimmed). We **never** create new master-data entities during import. If a match is not found, the row is skipped and reported.
2. **STYLE_STOP Validation**: The Excel template uses `DataValidation::STYLE_STOP` to strictly block invalid dropdown selections, forcing users to pick from the list.
3. **Template Integrity & Strict Header Validation**: 
   - The header row (Row 1) and the hidden "Lists" sheet are locked using Excel Sheet Protection. 
   - The backend `ProductsImport` class enforces a **strict 10-heading validation** check (`productname`, `price`, `categoryname`, `subcategoryname`, `hsnsaccode`, `unittype`, `warehouse`, `brand`, `minimumstock`, `description`). If any header is missing or renamed, the entire file is rejected instantly. This prevents silent data loss where misnamed columns are ignored by Laravel Excel.
   - If the file is an Export file (detected via the "Product Code" header), it is rejected with a clear message.
4. **No Quantity / Opening Stock**: A product represents master catalog data. Importing a product defines its identity. Physical quantities are added later via the "Stock In" process. 
   - During import, the product is linked to the assigned Warehouse with exactly `0` stock. 
   - A valid Warehouse is required for every row; if the warehouse is missing or not found in the DB, the row is skipped and reported.
5. **Auto-Generated Fields**: `product_code` is left out of the template so `Product::booted()` generates it automatically. `allow_purchase` is hardcoded to `0` during import.
6. **Out of Scope**: Upserts (updating existing products), Taxes, Vendors, and Images are omitted from this bulk import to keep the master data workflow clean and stable.

---

## SECTION D: Implementation Guide - Step by Step

### Step 1: Create the Controller
- **What to do**: Create a new file for the bulk operations.
- **Path**: `app/Http/Controllers/ProductBulkDataController.php`
- **Action**: Add the `__construct()` to allow `inventory` OR `products` modules. Wrap the import in `DB::beginTransaction()` and `DB::rollBack()` to ensure atomic operations.

### Step 2: Add Routes
- **What to do**: Register the routes for the controller.
- **Path**: `routes/web.php`
- **Action**: Place the routes **ABOVE** `Route::resource('products', ProductController::class);`. If placed below, `format-export` gets treated as an ID.

### Step 3: Template Export Class
- **What to do**: Create the Excel generator for the blank template.
- **Path**: `app/Exports/ProductFormatExport.php`
- **Action**: Create `ProductTemplateSheet` and `ProductListsSheet`. 
  - Use `AfterSheet` events to apply `STYLE_STOP` data validation to dropdown columns.
  - Apply sheet protection to lock the Lists sheet entirely and Row 1 of the Template sheet.

### Step 4: Import Class
- **What to do**: Create the processor for the uploaded file.
- **Path**: `app/Imports/ProductsImport.php`
- **Action**: 
  - Pluck existing Product names, Categories, and Warehouses in the constructor for fast O(1) lookups.
  - Check for required headers in the first row. If missing, throw an Exception.
  - Link `InventoryProductWarehouse` with `current_stock => 0`.

### Step 5: Update UI (Blade & JS)
- **Path**: `resources/views/products/index.blade.php`
- **Action**: Add 3 buttons to the top action bar. Add exactly ONE modal containing the File Input and Template Download link. Use plain `$.ajax`.

### Step 6: Final Test Checklist
1. **Module Toggle Test**: Turn OFF the Inventory module. The Products page should load normally.
2. **Template Download**: Click "Product Format List". The Excel file should have dropdowns and block invalid typing.
3. **Header Modification**: Rename "Product Name (*)" to "Name". The system should reject the whole file.
4. **Duplicate Catching**: Upload a file with an existing product name. The modal should list that specific row as skipped.
5. **Stock Verification**: Check the database `inventory_product_warehouse` table. The new product should be linked to the warehouse with exactly `0` current_stock.
