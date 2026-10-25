# Conceptual Architecture Document: Products Bulk Export

## SECTION A: Export Design & Purpose
The Bulk Export feature allows users to download a snapshot of their entire product catalog. The generated file is designed to be **highly compatible with the Import Template**. Users can export their catalog, modify values (like prices or descriptions), and re-import the file safely without breaking the system.

## SECTION B: Column Structure & Mapping
The exported file contains exactly the same columns as the Import Template, with **one exception**: a read-only "Product Code" column is prepended as the very first column. This serves as a system identifier and reference for the user. 

| Order | Export Header Name | Database Source / Mapping | Notes |
| :--- | :--- | :--- | :--- |
| 1 | **Product Code (System Generated - Do Not Change)** | `Product.product_code` | Ignored during import. |
| 2 | **Product Name (*)** | `Product.name` | Used to catch duplicates during import. |
| 3 | **Price (*)** | `Product.price` | |
| 4 | **Category Name** | `ProductCategory.category_name` | Resolved to `category_id` on import. |
| 5 | **Sub Category Name** | `ProductSubCategory.category_name` | Resolved to `sub_category_id` on import. |
| 6 | **HSN/SAC Code** | `Product.hsn_sac_code` | |
| 7 | **Unit Type** | `UnitType.unit_type` | Resolved to `unit_id` on import. |
| 8 | **Warehouse (*)** | `InventoryWarehouse.name` | Resolved to `warehouse_id` on import. |
| 9 | **Brand** | `Product.brand` | |
| 10 | **Minimum Stock** | `Product.minimum_stock` | |
| 11 | **Description** | `Product.description` | |

*Note: `Quantity` is explicitly excluded from this export because product quantities are transactional and managed via Stock In/Stock Out ledgers, not the master catalog definition.*

## SECTION C: Security & UX Enhancements

1. **Formula Injection Protection (CSV/Excel Vulnerability)**: 
   - All string fields (like Product Name, Description) are checked for dangerous starting characters (`=`, `+`, `-`, `@`). 
   - If found, they are prefixed with a single quote (`'`) to prevent spreadsheet software from executing them as formulas.
2. **Export Button UX (AJAX Blob)**:
   - **Tech Used**: `fetch` with `response.blob()` and `credentials: 'same-origin'`.
   - **Why we used it**: Standard `window.location.href` causes page navigation/flickering. A hidden `iframe` with a fixed timeout is unreliable for large files. AJAX Blob allows us to show a loading spinner on the button (`<i class="fa fa-spinner fa-spin"></i>`) that spins *exactly* until the file is fully generated and delivered to the browser, offering a seamless UX with zero page reloads.
3. **Export Sheet Styling**:
   - The export sheet includes a multi-line, formatted View-Only banner at the top to clearly indicate to users that this file is for reference, not for direct re-importing.

## SECTION D: Compatibility with Re-Importing
To ensure safety and idempotency, the system is designed to handle users attempting to re-upload an exported file:

1. **Export Detection**: The backend `ProductsImport` logic parses the uploaded headers. If it detects the "Product Code" header, it immediately rejects the file with a clear message: `"This file is an export (view only). Please download the Product List Template, fill it and import that file."`
2. **Duplicate Prevention**: The system enforces `unique:products,name` logic (or skips existing names/codes) when normal templates are uploaded.
