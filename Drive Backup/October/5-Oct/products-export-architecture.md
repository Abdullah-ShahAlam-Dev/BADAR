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

## SECTION C: Compatibility with Re-Importing
To ensure safety and idempotency, the system is designed to handle users re-uploading an exported file:

1. **Header Ignorance**: The backend `ProductsImport` logic parses the uploaded headers. If it detects any header containing the string "product code", it ignores that column entirely. This allows the export file to be uploaded into the import modal without throwing "Unknown Column" errors.
2. **Duplicate Prevention**: The system enforces `unique:products,name` logic (or skips existing names/codes). When a user re-imports an exported file, the system recognizes the existing `Product Name` and safely **skips** the row rather than duplicating the product or creating messy database conflicts.
3. **No Double Stocking**: Because existing products are skipped, their stock levels are never touched or accidentally doubled by an import process. Stock modifications strictly remain the domain of the Stock Manager service.
