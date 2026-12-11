# Open Questions for Lead

1. **Decimal Precision**: Is `decimal(12,4)` sufficient for all UoM conversions (e.g., kg, m, L), or do any items require 6 decimal places?
2. **Existing 3,115 Products Missing `unit_id` & 3,239 Missing `category_id`**: Should we run a one-time data cleanup script/import to backfill `unit_id` (e.g., default `Pcs`) and `category_id` before enabling UoM/attribute rules?
3. **SKU Auto-Generation Format**: What prefix/pattern should be used when `product_code` is left blank (e.g., `PRD-{CAT}-{0001}` and `{TEMPLATE_SKU}-{ATTR1}-{ATTR2}` for variants)?
4. **Template Visibility in Transactions**: Confirm that template products (`is_template = 1`) should be hidden from Stock In/Out, Procurement PR/PO, and Gate Pass dropdowns, showing only concrete variants (`is_template = 0`).
5. **Service / Non-Stockable Items**: When `item_type` is `service` or `expense` (`track_inventory = 0`), should Procurement GRN skip `StockManagerService::addStock()` automatically?
