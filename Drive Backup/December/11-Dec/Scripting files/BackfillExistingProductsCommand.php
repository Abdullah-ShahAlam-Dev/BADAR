<?php

namespace App\Console\Commands;

use App\Models\ProductAttribute;
use App\Models\ProductAttributeValue;
use App\Models\ProductCategory;
use App\Models\ProductCategoryAttribute;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class BackfillExistingProductsCommand extends Command
{
    protected $signature = 'products:backfill-revamp {--dry-run} {--clean-safe-junk}';

    protected $description = 'Safely backfill product catalog fields and extract product attributes.';

    private $referenceTables = [];

    private $categoryCache = [];

    private $attributeCache = [];

    private $attributeValueCache = [];

    private $categoryMappingCache = [];

    private $productAttributeLinkCache = [];

    private $unitCache = [];

    private $dryRun = false;

    public function handle(): int
    {
        $this->dryRun = (bool) $this->option('dry-run');
        $this->referenceTables = $this->productReferenceTables();
        $products = DB::table('products')
            ->select(
                'id',
                'company_id',
                'name',
                'status',
                'warehouse_id',
                'unit_id',
                'item_type',
                'track_inventory',
                'category_id',
                'sub_category_id',
                'product_code'
            )
            ->orderBy('id')
            ->get();

        $referenceData = $this->loadReferenceData($products);
        $testWarehouseProducts = $this->testWarehouseProductIds($products);
        $safeCleanupIds = $this->safeCleanupCandidates($products, $referenceData, $testWarehouseProducts);
        $deletedIds = [];
        $blockedDeleteCount = 0;

        if ($this->option('clean-safe-junk') && !$this->dryRun) {
            [$deletedIds, $blockedDeleteCount] = $this->deleteSafeCleanupCandidates($safeCleanupIds);
        } elseif ($this->option('clean-safe-junk')) {
            $deletedIds = $safeCleanupIds;
        }

        $productsForBackfill = [];
        foreach ($products as $product) {
            $productId = (int) $product->id;
            if (isset($deletedIds[$productId]) || isset($testWarehouseProducts[$productId])) {
                continue;
            }

            $productsForBackfill[] = $product;
        }

        $summary = [
            'products_scanned' => $products->count(),
            'active_products_selected' => 0,
            'test_warehouse_products_skipped' => count($testWarehouseProducts),
            'safe_cleanup_candidates' => count($safeCleanupIds),
            'junk_deleted' => count($deletedIds),
            'delete_rechecks_blocked' => $blockedDeleteCount,
            'unit_backfilled' => 0,
            'unit_unresolved' => 0,
            'category_records_created' => 0,
            'categories_assigned' => [],
            'item_types_classified' => [],
            'track_inventory_values' => [0 => 0, 1 => 0],
            'attribute_records_created' => 0,
            'attribute_values_created' => 0,
            'category_attribute_mappings_created' => 0,
            'product_attribute_links_created' => 0,
            'product_attribute_links_updated' => 0,
            'attribute_mappings_skipped_no_category' => 0,
        ];

        foreach (array_chunk($productsForBackfill, 100) as $productChunk) {
            $productIds = array_map(function ($product) {
                return (int) $product->id;
            }, $productChunk);

            if ($this->dryRun) {
                $activityData = $referenceData;
                foreach ($productChunk as $product) {
                    $this->processProduct(
                        $product,
                        $activityData['transaction_counts'][(int) $product->id] ?? 0,
                        $activityData['nonzero_stock'][(int) $product->id] ?? false,
                        $summary
                    );
                }
                continue;
            }

            DB::transaction(function () use ($productIds, $referenceData, &$summary) {
                $lockedProducts = DB::table('products')
                    ->whereIn('id', $productIds)
                    ->lockForUpdate()
                    ->get();
                $activityData = $this->batchActivityData($productIds, $referenceData);
                $testWarehouseProducts = $this->testWarehouseProductIds($lockedProducts);

                foreach ($lockedProducts as $product) {
                    $productId = (int) $product->id;
                    if (isset($testWarehouseProducts[$productId])) {
                        continue;
                    }

                    $this->processProduct(
                        $product,
                        $activityData['transaction_counts'][$productId] ?? 0,
                        $activityData['nonzero_stock'][$productId] ?? false,
                        $summary
                    );
                }
            });
        }

        $this->printSummary($summary);

        return Command::SUCCESS;
    }

    private function productReferenceTables(): array
    {
        $rows = DB::select(
            'SELECT c.TABLE_NAME
             FROM information_schema.COLUMNS AS c
             INNER JOIN information_schema.TABLES AS t
                 ON t.TABLE_SCHEMA = c.TABLE_SCHEMA
                 AND t.TABLE_NAME = c.TABLE_NAME
                 AND t.TABLE_TYPE = ?
             WHERE c.TABLE_SCHEMA = DATABASE()
                 AND c.COLUMN_NAME = ?
                 AND c.TABLE_NAME <> ?
             ORDER BY c.TABLE_NAME',
            ['BASE TABLE', 'product_id', 'products']
        );

        return array_map(function ($row) {
            return $row->TABLE_NAME;
        }, $rows);
    }

    private function loadReferenceData($products): array
    {
        $references = [];
        $referencesByTable = [];
        $transactionCounts = [];

        foreach ($this->referenceTables as $tableName) {
            $counts = DB::table($tableName)
                ->whereNotNull('product_id')
                ->select('product_id', DB::raw('COUNT(*) AS reference_count'))
                ->groupBy('product_id')
                ->get();

            foreach ($counts as $row) {
                $productId = (int) $row->product_id;
                $count = (int) $row->reference_count;
                $references[$productId] = ($references[$productId] ?? 0) + $count;
                $referencesByTable[$productId][$tableName] = $count;
                if ($tableName === 'inventory_transactions') {
                    $transactionCounts[$productId] = $count;
                }
            }
        }

        $stockTotals = [];
        $positiveStock = [];
        $nonzeroStock = [];
        if (in_array('inventory_product_warehouse', $this->referenceTables, true)
            && $this->tableHasColumn('inventory_product_warehouse', 'current_stock')) {
            $stockRows = DB::table('inventory_product_warehouse')
                ->whereNotNull('product_id')
                ->select(
                    'product_id',
                    DB::raw('COALESCE(SUM(current_stock), 0) AS current_stock'),
                    DB::raw('SUM(CASE WHEN current_stock > 0 THEN 1 ELSE 0 END) AS positive_stock_rows'),
                    DB::raw('SUM(CASE WHEN current_stock <> 0 THEN 1 ELSE 0 END) AS nonzero_stock_rows')
                )
                ->groupBy('product_id')
                ->get();

            foreach ($stockRows as $row) {
                $productId = (int) $row->product_id;
                $stockTotals[$productId] = (float) $row->current_stock;
                $positiveStock[$productId] = (int) $row->positive_stock_rows > 0;
                $nonzeroStock[$productId] = (int) $row->nonzero_stock_rows > 0;
            }
        }

        return [
            'references' => $references,
            'references_by_table' => $referencesByTable,
            'transaction_counts' => $transactionCounts,
            'stock_totals' => $stockTotals,
            'positive_stock' => $positiveStock,
            'nonzero_stock' => $nonzeroStock,
        ];
    }

    private function safeCleanupCandidates($products, array $referenceData, array $testWarehouseProducts): array
    {
        $groups = [];
        foreach ($products as $product) {
            $key = $this->normalizeName((string) ($product->name ?? ''));
            if ($key !== '') {
                $groups[$key][] = (int) $product->id;
            }
        }

        $keepers = [];
        foreach ($groups as $key => $productIds) {
            if (count($productIds) < 2) {
                continue;
            }

            usort($productIds, function ($leftId, $rightId) use ($referenceData) {
                $leftStock = $referenceData['stock_totals'][$leftId] ?? 0;
                $rightStock = $referenceData['stock_totals'][$rightId] ?? 0;
                $stockOrder = $rightStock <=> $leftStock;
                if ($stockOrder !== 0) {
                    return $stockOrder;
                }

                $leftReferences = $referenceData['references'][$leftId] ?? 0;
                $rightReferences = $referenceData['references'][$rightId] ?? 0;
                $referenceOrder = $rightReferences <=> $leftReferences;
                return $referenceOrder !== 0 ? $referenceOrder : ($leftId <=> $rightId);
            });
            $keepers[$key] = $productIds[0];
        }

        $safeIds = [];
        foreach ($products as $product) {
            $productId = (int) $product->id;
            if (isset($testWarehouseProducts[$productId])) {
                continue;
            }

            $references = $referenceData['references'][$productId] ?? 0;
            $hasPositiveStock = $referenceData['positive_stock'][$productId] ?? false;
            if ($references > 0 || $hasPositiveStock) {
                continue;
            }

            $isSafeJunk = (bool) $this->junkReasons((string) ($product->name ?? ''));
            $normalizedName = $this->normalizeName((string) ($product->name ?? ''));
            $isSafeDuplicate = isset($keepers[$normalizedName]) && $keepers[$normalizedName] !== $productId;
            if ($isSafeJunk || $isSafeDuplicate) {
                $safeIds[$productId] = true;
            }
        }

        return $safeIds;
    }

    private function deleteSafeCleanupCandidates(array $candidateIds): array
    {
        $deleted = [];
        $blockedCount = 0;
        foreach (array_chunk(array_keys($candidateIds), 100) as $chunk) {
            $result = DB::transaction(function () use ($chunk) {
                $lockedProducts = DB::table('products')
                    ->whereIn('id', $chunk)
                    ->lockForUpdate()
                    ->get(['id', 'warehouse_id']);
                $productIds = $lockedProducts->pluck('id')
                    ->map(function ($id) {
                        return (int) $id;
                    })
                    ->all();

                if (!$productIds) {
                    return [[], 0];
                }

                $referencedIds = $this->referencedProductIds($productIds);
                $positiveStockIds = $this->positiveStockProductIds($productIds);
                $testWarehouseIds = $this->testWarehouseProductIds($lockedProducts);
                $blocked = [];
                $deleteable = [];

                foreach ($productIds as $productId) {
                    if (isset($referencedIds[$productId])
                        || isset($positiveStockIds[$productId])
                        || isset($testWarehouseIds[$productId])) {
                        $blocked[] = $productId;
                    } else {
                        $deleteable[] = $productId;
                    }
                }

                if ($deleteable) {
                    DB::table('products')->whereIn('id', $deleteable)->delete();
                }

                return [$deleteable, count($blocked)];
            });

            foreach ($result[0] as $productId) {
                $deleted[$productId] = true;
            }
            $blockedCount += $result[1];
        }

        return [$deleted, $blockedCount];
    }

    private function referencedProductIds(array $productIds): array
    {
        $referenced = [];
        foreach ($this->referenceTables as $tableName) {
            $ids = DB::table($tableName)
                ->whereIn('product_id', $productIds)
                ->distinct()
                ->pluck('product_id');
            foreach ($ids as $productId) {
                $referenced[(int) $productId] = true;
            }
        }

        return $referenced;
    }

    private function positiveStockProductIds(array $productIds): array
    {
        if (!in_array('inventory_product_warehouse', $this->referenceTables, true)
            || !$this->tableHasColumn('inventory_product_warehouse', 'current_stock')) {
            return [];
        }

        return DB::table('inventory_product_warehouse')
            ->whereIn('product_id', $productIds)
            ->where('current_stock', '>', 0)
            ->distinct()
            ->pluck('product_id')
            ->mapWithKeys(function ($productId) {
                return [(int) $productId => true];
            })
            ->all();
    }

    private function testWarehouseProductIds($products): array
    {
        $excluded = [];
        $productIds = [];
        foreach ($products as $product) {
            $productIds[] = (int) $product->id;
            if (in_array((int) ($product->warehouse_id ?? 0), [4, 5], true)) {
                $excluded[(int) $product->id] = true;
            }
        }

        if (in_array('inventory_product_warehouse', $this->referenceTables, true)
            && $this->tableHasColumn('inventory_product_warehouse', 'warehouse_id')
            && $productIds) {
            $ids = DB::table('inventory_product_warehouse')
                ->whereIn('product_id', $productIds)
                ->whereIn('warehouse_id', [4, 5])
                ->whereNotNull('product_id')
                ->distinct()
                ->pluck('product_id');
            foreach ($ids as $productId) {
                $excluded[(int) $productId] = true;
            }
        }

        return $excluded;
    }

    private function batchActivityData(array $productIds, array $referenceData): array
    {
        $transactionCounts = [];
        if (in_array('inventory_transactions', $this->referenceTables, true)) {
            $rows = DB::table('inventory_transactions')
                ->whereIn('product_id', $productIds)
                ->select('product_id', DB::raw('COUNT(*) AS transaction_count'))
                ->groupBy('product_id')
                ->get();
            foreach ($rows as $row) {
                $transactionCounts[(int) $row->product_id] = (int) $row->transaction_count;
            }
        }

        $nonzeroStock = [];
        if (in_array('inventory_product_warehouse', $this->referenceTables, true)
            && $this->tableHasColumn('inventory_product_warehouse', 'current_stock')) {
            $rows = DB::table('inventory_product_warehouse')
                ->whereIn('product_id', $productIds)
                ->where('current_stock', '<>', 0)
                ->distinct()
                ->pluck('product_id');
            foreach ($rows as $productId) {
                $nonzeroStock[(int) $productId] = true;
            }
        }

        return [
            'transaction_counts' => $transactionCounts,
            'nonzero_stock' => $nonzeroStock,
        ];
    }

    private function processProduct($product, int $transactionCount, bool $hasNonzeroStock, array &$summary): void
    {
        $productId = (int) $product->id;
        $isActive = $product->status === 'active';
        $updates = [];
        $categoryReference = $product->category_id === null
            ? null
            : ['id' => (int) $product->category_id, 'cache_key' => 'id:' . $product->category_id];

        if ($isActive) {
            $summary['active_products_selected']++;

            if ($product->unit_id === null) {
                $unitId = $this->pcsUnitId($product->company_id);
                if ($unitId === null) {
                    $summary['unit_unresolved']++;
                } else {
                    $updates['unit_id'] = $unitId;
                    $summary['unit_backfilled']++;
                }
            }

            if ($transactionCount === 0 && !$hasNonzeroStock) {
                [$itemType, $trackInventory] = $this->classifyItem((string) ($product->name ?? ''));
                if ($product->item_type !== $itemType || (int) $product->track_inventory !== $trackInventory) {
                    $updates['item_type'] = $itemType;
                    $updates['track_inventory'] = $trackInventory;
                    $summary['item_types_classified'][$itemType] = ($summary['item_types_classified'][$itemType] ?? 0) + 1;
                    $summary['track_inventory_values'][$trackInventory]++;
                }
            }

            if ($product->category_id === null) {
                $categoryName = $this->categoryForName((string) ($product->name ?? ''));
                $category = $this->ensureCategory($product->company_id, $categoryName, $summary);
                if ($category['id'] !== null || $this->dryRun) {
                    if ($category['id'] !== null) {
                        $updates['category_id'] = $category['id'];
                        $product->category_id = $category['id'];
                    }
                    $categoryReference = $category;
                    $summary['categories_assigned'][$categoryName] = ($summary['categories_assigned'][$categoryName] ?? 0) + 1;
                }
            }

            if ($updates && !$this->dryRun) {
                $updates['updated_at'] = now();
                DB::table('products')->where('id', $productId)->update($updates);
            }
        }

        $attributes = [];
        foreach (['Color', 'Size', 'Length'] as $attributeName) {
            $attributes[$attributeName] = $this->ensureAttribute($product->company_id, $attributeName, $summary);
        }

        $matches = $this->extractAttributes((string) ($product->name ?? ''));
        if (!$matches) {
            return;
        }

        foreach ($matches as $attributeName => $value) {
            $attribute = $attributes[$attributeName];
            $attributeValue = $this->ensureAttributeValue($attribute, $value, $summary);

            if ($product->category_id === null) {
                if ($categoryReference === null) {
                    $summary['attribute_mappings_skipped_no_category']++;
                } else {
                    $this->ensureCategoryAttributeMapping(
                        $product->company_id,
                        $categoryReference,
                        $attribute,
                        $summary
                    );
                }
            } else {
                $this->ensureCategoryAttributeMapping(
                    $product->company_id,
                    $categoryReference ?: ['id' => (int) $product->category_id, 'cache_key' => 'id:' . $product->category_id],
                    $attribute,
                    $summary
                );
            }

            $this->upsertProductAttributeLink($productId, $attribute, $attributeValue, $summary);
        }
    }

    private function pcsUnitId($companyId): ?int
    {
        $cacheKey = $companyId === null ? 'null' : (string) $companyId;
        if (array_key_exists($cacheKey, $this->unitCache)) {
            return $this->unitCache[$cacheKey];
        }

        $unit = DB::table('unit_types')
            ->whereRaw('LOWER(unit_type) = ?', ['pcs'])
            ->where('company_id', $companyId)
            ->orderByDesc('default')
            ->orderBy('id')
            ->first();

        if (!$unit && $companyId !== null) {
            $unit = DB::table('unit_types')
                ->whereRaw('LOWER(unit_type) = ?', ['pcs'])
                ->whereNull('company_id')
                ->orderByDesc('default')
                ->orderBy('id')
                ->first();
        }

        $this->unitCache[$cacheKey] = $unit ? (int) $unit->id : null;
        return $this->unitCache[$cacheKey];
    }

    private function classifyItem(string $name): array
    {
        if ($this->containsAnyKeyword($name, ['EXPENSE', 'CHARGES', 'REFILLING', 'FEE'])) {
            return ['expense', 0];
        }
        if ($this->containsAnyKeyword($name, ['RENTAL', 'SERVICE', 'INSTALLATION', 'MAINTENANCE', 'REPAIR'])) {
            return ['service', 0];
        }
        if ($this->containsAnyKeyword($name, ['TAPE', 'PAPER', 'PEN', 'TEA', 'TISSUE', 'BRUSH', 'CLEANER', 'SOAP', 'MARKER', 'FILE'])) {
            return ['consumable', 1];
        }

        return ['stockable', 1];
    }

    private function categoryForName(string $name): string
    {
        $categoryRules = [
            'COMPUTERS AND PRINTERS' => ['TONER', 'PRINTER', 'LAPTOP', 'MOUSE', 'KEYBOARD', 'MONITOR', 'SSD', 'RAM', 'ROUTER', 'SWITCH'],
            'ELECTRICAL ITEMS' => ['CABLE', 'WIRE', 'LUGS', 'BREAKER', 'SOCKET', 'BULB', 'LED', 'SWITCH BOARD', 'ELECTRIC'],
            'PLUMBING & PIPES' => ['PIPE', 'ELBOW', 'TEE', 'VALVE', 'UPVC', 'PVC', 'TANK'],
            'HARDWARE & CONSTRUCTION' => ['NAIL', 'BOLT', 'NUT', 'SCREW', 'WASHER', 'DISC', 'PLY', 'SHEET', 'WOOD', 'PAINT', 'BRUSH', 'HINGE', 'LOCK'],
            'EXHIBITION & BRANDING' => ['FRAMING', 'BRANDING', 'BANNER', 'FLEX', 'VINYL', 'STAND', 'BOOTH', 'GRILL', 'TUNNEL', 'CARPET'],
            'OFFICE STATIONERY' => ['PEN', 'PAPER', 'MARKER', 'REGISTER', 'ENVELOPE', 'STAPLER', 'FOLDER', 'TAPE', 'MUG', 'TEA'],
            'OFFICE FURNITURE & APPLIANCES' => ['CHAIR', 'TABLE', 'DESK', 'SOFA', 'CABINET', 'FURNITURE', 'DISPENSER', 'DESPENSER'],
        ];

        $bestCategory = null;
        $bestKeywordLength = -1;
        foreach ($categoryRules as $categoryName => $keywords) {
            foreach ($keywords as $keyword) {
                if ($this->containsKeyword($name, $keyword) && strlen($keyword) > $bestKeywordLength) {
                    $bestCategory = $categoryName;
                    $bestKeywordLength = strlen($keyword);
                }
            }
        }

        return $bestCategory ?: 'GENERAL INVENTORY';
    }

    private function containsAnyKeyword(string $name, array $keywords): bool
    {
        foreach ($keywords as $keyword) {
            if ($this->containsKeyword($name, $keyword)) {
                return true;
            }
        }

        return false;
    }

    private function containsKeyword(string $name, string $keyword): bool
    {
        $pattern = preg_quote($keyword, '/');
        $pattern = preg_replace('/\s+/', '\\s+', $pattern) ?? $pattern;
        return (bool) preg_match('/\b' . $pattern . '\b/i', $name);
    }

    private function ensureCategory($companyId, string $categoryName, array &$summary): array
    {
        $cacheKey = ($companyId === null ? 'null' : $companyId) . ':' . strtolower($categoryName);
        if (isset($this->categoryCache[$cacheKey])) {
            return $this->categoryCache[$cacheKey];
        }

        $existing = DB::table('product_category')
            ->where('company_id', $companyId)
            ->whereRaw('LOWER(category_name) = ?', [strtolower($categoryName)])
            ->first();

        if ($existing) {
            return $this->categoryCache[$cacheKey] = [
                'id' => (int) $existing->id,
                'name' => $existing->category_name,
                'cache_key' => 'id:' . $existing->id,
            ];
        }

        if ($this->dryRun) {
            $summary['category_records_created']++;
            return $this->categoryCache[$cacheKey] = [
                'id' => null,
                'name' => $categoryName,
                'cache_key' => 'planned:' . $cacheKey,
            ];
        }

        $category = Model::unguarded(function () use ($companyId, $categoryName) {
            return ProductCategory::withoutGlobalScopes()->firstOrCreate([
                'company_id' => $companyId,
                'category_name' => $categoryName,
            ]);
        });

        if ($category->wasRecentlyCreated) {
            $summary['category_records_created']++;
        }

        return $this->categoryCache[$cacheKey] = [
            'id' => (int) $category->id,
            'name' => $category->category_name,
            'cache_key' => 'id:' . $category->id,
        ];
    }

    private function ensureAttribute($companyId, string $attributeName, array &$summary): array
    {
        $cacheKey = ($companyId === null ? 'null' : $companyId) . ':' . strtolower($attributeName);
        if (isset($this->attributeCache[$cacheKey])) {
            return $this->attributeCache[$cacheKey];
        }

        $existing = DB::table('product_attributes')
            ->where('company_id', $companyId)
            ->whereRaw('LOWER(name) = ?', [strtolower($attributeName)])
            ->first();

        if ($existing) {
            return $this->attributeCache[$cacheKey] = [
                'id' => (int) $existing->id,
                'cache_key' => 'id:' . $existing->id,
            ];
        }

        if ($this->dryRun) {
            $summary['attribute_records_created']++;
            return $this->attributeCache[$cacheKey] = [
                'id' => null,
                'cache_key' => 'new:' . $cacheKey,
            ];
        }

        $attribute = ProductAttribute::withoutGlobalScopes()->firstOrCreate(
            [
                'company_id' => $companyId,
                'slug' => Str::slug($attributeName),
            ],
            [
                'name' => $attributeName,
                'is_active' => true,
            ]
        );

        if ($attribute->wasRecentlyCreated) {
            $summary['attribute_records_created']++;
        }

        return $this->attributeCache[$cacheKey] = [
            'id' => (int) $attribute->id,
            'cache_key' => 'id:' . $attribute->id,
        ];
    }

    private function ensureAttributeValue(array $attribute, string $value, array &$summary): array
    {
        $valueKey = strtolower(trim($value));
        $cacheKey = $attribute['cache_key'] . ':' . $valueKey;
        if (isset($this->attributeValueCache[$cacheKey])) {
            return $this->attributeValueCache[$cacheKey];
        }

        if ($attribute['id'] !== null) {
            $existing = DB::table('product_attribute_values')
                ->where('attribute_id', $attribute['id'])
                ->whereRaw('LOWER(TRIM(value)) = ?', [$valueKey])
                ->first();
            if ($existing) {
                return $this->attributeValueCache[$cacheKey] = [
                    'id' => (int) $existing->id,
                    'cache_key' => 'id:' . $existing->id,
                ];
            }
        }

        if ($this->dryRun) {
            $summary['attribute_values_created']++;
            return $this->attributeValueCache[$cacheKey] = [
                'id' => null,
                'cache_key' => 'new:' . $cacheKey,
            ];
        }

        $valueRecord = ProductAttributeValue::firstOrCreate(
            [
                'attribute_id' => $attribute['id'],
                'value' => $value,
            ],
            [
                'code' => $this->attributeCode($value),
                'sort_order' => 0,
                'is_active' => true,
            ]
        );

        if ($valueRecord->wasRecentlyCreated) {
            $summary['attribute_values_created']++;
        }

        return $this->attributeValueCache[$cacheKey] = [
            'id' => (int) $valueRecord->id,
            'cache_key' => 'id:' . $valueRecord->id,
        ];
    }

    private function ensureCategoryAttributeMapping($companyId, array $category, array $attribute, array &$summary): void
    {
        $attributeKey = $attribute['id'] !== null ? 'id:' . $attribute['id'] : $attribute['cache_key'];
        $categoryKey = $category['id'] !== null ? 'id:' . $category['id'] : $category['cache_key'];
        $cacheKey = ($companyId === null ? 'null' : $companyId) . ':' . $categoryKey . ':' . $attributeKey;
        if (isset($this->categoryMappingCache[$cacheKey])) {
            return;
        }

        if ($attribute['id'] !== null && $category['id'] !== null) {
            $exists = DB::table('product_category_attributes')
                ->where('company_id', $companyId)
                ->where('category_id', $category['id'])
                ->whereNull('sub_category_id')
                ->where('attribute_id', $attribute['id'])
                ->exists();
            if ($exists) {
                $this->categoryMappingCache[$cacheKey] = true;
                return;
            }
        }

        if ($this->dryRun) {
            $summary['category_attribute_mappings_created']++;
            $this->categoryMappingCache[$cacheKey] = true;
            return;
        }

        $mapping = ProductCategoryAttribute::withoutGlobalScopes()->firstOrCreate(
            [
                'company_id' => $companyId,
                'category_id' => $category['id'],
                'sub_category_id' => null,
                'attribute_id' => $attribute['id'],
            ],
            [
                'is_required' => false,
                'sort_order' => 0,
            ]
        );

        if ($mapping->wasRecentlyCreated) {
            $summary['category_attribute_mappings_created']++;
        }
        $this->categoryMappingCache[$cacheKey] = true;
    }

    private function upsertProductAttributeLink(int $productId, array $attribute, array $value, array &$summary): void
    {
        $attributeKey = $attribute['id'] !== null ? 'id:' . $attribute['id'] : $attribute['cache_key'];
        $valueKey = $value['id'] !== null ? 'id:' . $value['id'] : $value['cache_key'];
        $cacheKey = $productId . ':' . $attributeKey;
        if (isset($this->productAttributeLinkCache[$cacheKey])) {
            return;
        }
        $this->productAttributeLinkCache[$cacheKey] = true;

        $existing = null;
        if ($attribute['id'] !== null) {
            $existing = DB::table('product_variant_attributes')
                ->where('product_id', $productId)
                ->where('attribute_id', $attribute['id'])
                ->first();
        }

        if ($existing && $value['id'] !== null && (int) $existing->attribute_value_id === $value['id']) {
            return;
        }

        if ($this->dryRun) {
            if ($existing) {
                $summary['product_attribute_links_updated']++;
            } else {
                $summary['product_attribute_links_created']++;
            }
            return;
        }

        $key = [
            'product_id' => $productId,
            'attribute_id' => $attribute['id'],
        ];
        $values = [
            'attribute_value_id' => $value['id'],
            'updated_at' => now(),
        ];

        if (!$existing) {
            $values['created_at'] = now();
            DB::table('product_variant_attributes')->updateOrInsert($key, $values);
            $summary['product_attribute_links_created']++;
        } else {
            DB::table('product_variant_attributes')->updateOrInsert($key, $values);
            $summary['product_attribute_links_updated']++;
        }
    }

    private function extractAttributes(string $name): array
    {
        $attributes = [];
        $colorPattern = '/\b(Black|White|Red|Blue|Green|Yellow|Grey|Silver|Brown|Orange|Pink)\b/i';
        if (preg_match($colorPattern, $name, $match)) {
            $attributes['Color'] = ucfirst(strtolower($match[1]));
        }

        $sizePatterns = [
            '/\b\d+(?:\.\d+)?\s*mm\s*[x×]\s*\d+(?:\.\d+)?\s*mm\b/i',
            '/\b\d+\s*\/\s*\d+\s*inch(?:es)?\b/i',
            '/\b\d+(?:\.\d+)?\s*inch(?:es)?\b/i',
            '/\b\d+(?:\.\d+)?\s*mm\b/i',
            '/\b\d+\s*w\b/i',
            '/\bA4\b/i',
            '/\bLEGAL\b/i',
        ];
        foreach ($sizePatterns as $pattern) {
            if (preg_match($pattern, $name, $match)) {
                $attributes['Size'] = strtoupper(trim(preg_replace('/\s+/', ' ', $match[0]) ?? $match[0]));
                break;
            }
        }

        if (preg_match('/\b\d+(?:\.\d+)?\s*(?:ft|m)\b/i', $name, $match)) {
            $attributes['Length'] = strtoupper(trim(preg_replace('/\s+/', ' ', $match[0]) ?? $match[0]));
        }

        return $attributes;
    }

    private function attributeCode(string $value): string
    {
        $code = strtoupper(preg_replace('/[^A-Z0-9]+/i', '', $value) ?? '');
        return substr($code, 0, 12);
    }

    private function junkReasons(string $name): array
    {
        $trimmed = trim($name);
        $reasons = [];
        if (preg_match('/(?:test|testing|dummy|sample|asdf|qwer|afda|gfda|zz\s*test|aaa|xxx)/i', $trimmed)) {
            $reasons[] = 'junk_pattern';
        }
        if (preg_match('/^\d+$/', $trimmed)) {
            $reasons[] = 'numeric_only';
        }
        if (mb_strlen($trimmed) <= 2) {
            $reasons[] = 'name_length';
        }
        if (preg_match('/(?:asdf|qwer|zxcv|hjkl)/i', $trimmed)) {
            $reasons[] = 'keyboard_mash';
        }
        if (preg_match('/([a-z])\1{3,}/i', $trimmed)) {
            $reasons[] = 'repeated_character';
        }

        return $reasons;
    }

    private function normalizeName(string $name): string
    {
        return strtolower(trim(preg_replace('/[^a-z0-9]+/i', ' ', trim($name)) ?? ''));
    }

    private function tableHasColumn(string $tableName, string $columnName): bool
    {
        $row = DB::selectOne(
            'SELECT 1
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
                 AND TABLE_NAME = ?
                 AND COLUMN_NAME = ?
             LIMIT 1',
            [$tableName, $columnName]
        );

        return $row !== null;
    }

    private function printSummary(array $summary): void
    {
        $this->newLine();
        $this->info($this->dryRun ? 'PRODUCT REVAMP BACKFILL — DRY RUN' : 'PRODUCT REVAMP BACKFILL SUMMARY');

        $metrics = [
            ['Products scanned', $summary['products_scanned']],
            ['Active products selected', $summary['active_products_selected']],
            ['Test Warehouse A/B products skipped', $summary['test_warehouse_products_skipped']],
            ['Safe junk / duplicate candidates', $summary['safe_cleanup_candidates']],
            [
                $this->dryRun ? 'Junk deleted (dry run; would delete)' : 'Junk deleted',
                $this->dryRun ? '0 / ' . $summary['junk_deleted'] : $summary['junk_deleted'],
            ],
            ['Delete rechecks blocked by references, stock, or test warehouse', $summary['delete_rechecks_blocked']],
            ['Unit IDs backfilled', $summary['unit_backfilled']],
            ['Unit IDs unresolved (no Pcs unit)', $summary['unit_unresolved']],
            ['Category records created', $summary['category_records_created']],
            ['Attribute definitions created', $summary['attribute_records_created']],
            ['Attribute values created', $summary['attribute_values_created']],
            ['Category-attribute mappings created', $summary['category_attribute_mappings_created']],
            ['Product-attribute links created', $summary['product_attribute_links_created']],
            ['Product-attribute links updated', $summary['product_attribute_links_updated']],
            ['Attribute mappings skipped (no category)', $summary['attribute_mappings_skipped_no_category']],
        ];
        $this->table(['Measure', 'Count'], $metrics);

        $categoryRows = [];
        foreach ($summary['categories_assigned'] as $category => $count) {
            $categoryRows[] = [$category, $count];
        }
        if (!$categoryRows) {
            $categoryRows[] = ['(none)', 0];
        }
        $this->line('Products assigned per category:');
        $this->table(['Category', 'Products'], $categoryRows);

        $typeRows = [];
        foreach (['expense', 'service', 'consumable', 'stockable'] as $type) {
            $typeRows[] = [$type, $summary['item_types_classified'][$type] ?? 0];
        }
        $this->line('Item types classified (eligible products with zero transactions and zero stock):');
        $this->table(['Item Type', 'Products'], $typeRows);
        $this->table(
            ['track_inventory', 'Products'],
            [
                [0, $summary['track_inventory_values'][0]],
                [1, $summary['track_inventory_values'][1]],
            ]
        );
    }
}
