# Product & Inventory Revamp — Architecture Proposal

## 1. Scope & Standing Rules Compliance
- **Zero RBAC rewrite**: Only additive permissions (e.g. `manage_product_attributes`).
- **DB-driven feature toggles**: Stored per-company in `inventory_settings` (all default `false`/OFF), managed via Settings UI.
- **Additive, production-safe migrations**: Nullable columns and safe defaults only; no drops or renames.
- **Timezone**: Always `company()->timezone`.

## 2. Data Model (Additive)
1. **Category Tree**: Add `parent_id` (nullable FK -> `product_category.id`) to `product_category` for unlimited depth, while keeping `product_sub_category` intact for backward compatibility.
2. **Product Master (`products`)**:
   - `parent_id` (`int unsigned`, nullable, FK -> `products.id`)
   - `is_template` (`tinyint(1)`, default `0`)
   - `item_type` (`varchar(30)`, default `'stockable'`) — `stockable`, `consumable`, `service`, `expense`, `fixed_asset`
   - `track_inventory` (`tinyint(1)`, default `1`)
   - `purchase_price` (`decimal(12,2)`, nullable)
   - `purchase_unit_id`, `issue_unit_id` (`bigint unsigned`, nullable, FK -> `unit_types.id`)
3. **Attributes**:
   - `product_attributes` (`id`, `company_id`, `name`, `slug`)
   - `product_attribute_values` (`id`, `attribute_id`, `value`, `color_hex`)
   - `product_category_attributes` (`category_id`, `attribute_id`)
   - `product_variant_attributes` (`product_id`, `attribute_id`, `attribute_value_id`)
4. **UoM & Decimals**:
   - Add `allow_decimal` (`tinyint(1)`, default `0`) to `unit_types`.
   - Add `product_uom_conversions` (`id`, `product_id`, `from_unit_id`, `to_unit_id`, `conversion_factor decimal(12,4)`).
   - Widen quantity columns in `inventory_*` from `int` to `decimal(12,4)` (additive `MODIFY COLUMN` keeping existing integer values intact).

## 3. UI Flow (Reusing Existing Patterns)
- On `resources/views/products/ajax/create.blade.php`:
  - Selecting `#product_category_id` triggers `$.easyAjax` to fetch both `#sub_category_id` and the category's assigned attributes.
  - Each attribute renders a `select-picker` with an inline `+` button (matching `#add-unit-type` at `line 132`) that opens a modal (`$.ajaxModal`), checks case-insensitive/similar duplicates (e.g. `Color` vs `Colour`), saves to DB, and refreshes the `select-picker`.
  - Enabling "Has Variants" generates variant rows (SKU auto-generated if blank, price inheriting template price if blank).

## 4. Feature Toggles (`inventory_settings`)
- `enable_product_variants` (default `0`)
- `enable_category_attributes` (default `0`)
- `enable_uom_conversions` (default `0`)
- `enable_decimal_quantities` (default `0`)
