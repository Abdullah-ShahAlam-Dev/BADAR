<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class AuditProductsCommand extends Command
{
    protected $signature = 'products:audit {--export=storage/app/product_audit_report.csv}';

    protected $description = 'Read-only audit of product records, references, duplicates, and integrity fields.';

    public function handle(): int
    {
        $referenceTables = $this->productReferenceTables();
        $referenceCounts = [];
        $referencesByTable = [];
        $inventoryTransactionCounts = [];

        foreach ($referenceTables as $tableName) {
            $counts = DB::table($tableName)
                ->whereNotNull('product_id')
                ->select('product_id', DB::raw('COUNT(*) AS reference_count'))
                ->groupBy('product_id')
                ->get();

            foreach ($counts as $row) {
                $productId = (int) $row->product_id;
                $count = (int) $row->reference_count;
                $referenceCounts[$productId] = ($referenceCounts[$productId] ?? 0) + $count;
                $referencesByTable[$productId][$tableName] = $count;

                if ($tableName === 'inventory_transactions') {
                    $inventoryTransactionCounts[$productId] = $count;
                }
            }
        }

        $stockTotals = [];
        $positiveStockRows = [];
        if (in_array('inventory_product_warehouse', $referenceTables, true)
            && $this->tableHasColumn('inventory_product_warehouse', 'current_stock')) {
            $stockRows = DB::table('inventory_product_warehouse')
                ->whereNotNull('product_id')
                ->select(
                    'product_id',
                    DB::raw('COALESCE(SUM(current_stock), 0) AS current_stock'),
                    DB::raw('SUM(CASE WHEN current_stock > 0 THEN 1 ELSE 0 END) AS positive_stock_rows')
                )
                ->groupBy('product_id')
                ->get();

            foreach ($stockRows as $row) {
                $productId = (int) $row->product_id;
                $stockTotals[$productId] = (float) $row->current_stock;
                $positiveStockRows[$productId] = (int) $row->positive_stock_rows;
            }
        }

        $products = DB::table('products as p')
            ->leftJoin('inventory_warehouses as w', 'w.id', '=', 'p.warehouse_id')
            ->leftJoin('product_category as c', 'c.id', '=', 'p.category_id')
            ->leftJoin('product_sub_category as sc', 'sc.id', '=', 'p.sub_category_id')
            ->leftJoin('unit_types as u', 'u.id', '=', 'p.unit_id')
            ->select(
                'p.id',
                'p.company_id',
                'p.name',
                'p.product_code',
                'p.warehouse_id',
                'w.name as warehouse_name',
                'p.category_id',
                'c.category_name',
                'p.sub_category_id',
                'sc.category_name as sub_category_name',
                'p.brand',
                'p.unit_id',
                'u.unit_type as unit_name',
                'p.item_type',
                'p.track_inventory',
                'p.is_template'
            )
            ->orderBy('p.id')
            ->get();

        $productsById = [];
        foreach ($products as $product) {
            $productId = (int) $product->id;
            $productsById[$productId] = [
                'product' => $product,
                'current_stock' => $stockTotals[$productId] ?? 0.0,
                'has_positive_stock' => ($positiveStockRows[$productId] ?? 0) > 0,
                'total_refs' => $referenceCounts[$productId] ?? 0,
                'ref_tables' => $referencesByTable[$productId] ?? [],
            ];
        }

        $duplicateGroups = [];
        $exactDuplicateGroups = [];
        $duplicateCodeGroups = [];
        foreach ($productsById as $productId => $data) {
            $name = (string) ($data['product']->name ?? '');
            $normalizedName = $this->normalizeName($name);
            if ($normalizedName !== '') {
                $duplicateGroups[$normalizedName][] = $productId;
            }

            $exactKey = $this->normalizeWhitespaceCase($name);
            if ($exactKey !== '') {
                $exactDuplicateGroups[$exactKey][] = $productId;
            }

            $productCode = trim((string) ($data['product']->product_code ?? ''));
            if ($productCode !== '') {
                $duplicateCodeGroups[strtolower($productCode)][] = $productId;
            }
        }

        $duplicateKeeperIds = [];
        foreach ($duplicateGroups as $groupKey => $productIds) {
            if (count($productIds) < 2) {
                continue;
            }

            usort($productIds, function ($leftId, $rightId) use ($productsById) {
                $left = $productsById[$leftId];
                $right = $productsById[$rightId];
                $stockOrder = $right['current_stock'] <=> $left['current_stock'];
                if ($stockOrder !== 0) {
                    return $stockOrder;
                }

                $referenceOrder = $right['total_refs'] <=> $left['total_refs'];
                return $referenceOrder !== 0 ? $referenceOrder : ($leftId <=> $rightId);
            });

            $duplicateKeeperIds[$groupKey] = $productIds[0];
        }

        $duplicateCodeProductIds = [];
        $duplicateCodeGroupCount = 0;
        foreach ($duplicateCodeGroups as $productIds) {
            if (count($productIds) > 1) {
                $duplicateCodeGroupCount++;
                foreach ($productIds as $productId) {
                    $duplicateCodeProductIds[$productId] = true;
                }
            }
        }

        $missingFieldCounts = [
            'item_type' => 0,
            'track_inventory' => 0,
            'is_template' => 0,
            'product_code' => 0,
            'warehouse_id' => 0,
            'category_id' => 0,
            'sub_category_id' => 0,
            'unit_id' => 0,
            'brand' => 0,
        ];
        $bucketCounts = [];
        $csvRows = [];
        $cleanProducts = [];
        $exactDuplicateGroupCount = 0;

        foreach ($exactDuplicateGroups as $productIds) {
            if (count($productIds) > 1) {
                $exactDuplicateGroupCount++;
            }
        }

        foreach ($productsById as $productId => $data) {
            $product = $data['product'];
            $missingFields = $this->missingFields($product);
            foreach ($missingFields as $field) {
                $missingFieldCounts[$field]++;
            }

            $junkReasons = $this->junkReasons((string) ($product->name ?? ''));
            $normalizedName = $this->normalizeName((string) ($product->name ?? ''));
            if (!$junkReasons) {
                $cleanProducts[] = $product;
            }
            $isDuplicate = isset($duplicateKeeperIds[$normalizedName]);
            $isDuplicateKeeper = $isDuplicate && $duplicateKeeperIds[$normalizedName] === $productId;
            $hasReferences = $data['total_refs'] > 0;
            $hasStock = $data['has_positive_stock'];
            $buckets = [];
            $actions = [];

            if ($junkReasons) {
                if (!$hasReferences && !$hasStock) {
                    $buckets[] = 'SAFE_DELETE_JUNK';
                    $actions[] = 'candidate_for_delete_after_confirmation';
                } else {
                    $buckets[] = 'LOCKED_JUNK_HAS_REFS';
                    $actions[] = 'review_references_or_stock_before_removal';
                }
            }

            if ($isDuplicate) {
                if ($isDuplicateKeeper) {
                    $buckets[] = 'DUPLICATE_KEEPER';
                    $actions[] = 'keep_as_duplicate_group_keeper';
                } elseif (!$hasReferences && !$hasStock) {
                    $buckets[] = 'DUPLICATE_SAFE_REMOVE';
                    $actions[] = 'candidate_for_duplicate_removal_after_confirmation';
                } else {
                    $buckets[] = 'DUPLICATE_HAS_REFS';
                    $actions[] = 'merge_or_review_references_before_removal';
                }
            }

            if ($missingFields) {
                $buckets[] = 'MISSING_FIELDS';
                $actions[] = 'review_and_backfill_missing_fields';
            }

            if (isset($duplicateCodeProductIds[$productId])) {
                $buckets[] = 'DUPLICATE_PRODUCT_CODE';
                $actions[] = 'review_duplicate_product_code';
            }

            if (!$buckets) {
                $buckets[] = 'CLEAN';
                $actions[] = 'no_action';
            }

            foreach ($buckets as $bucket) {
                $bucketCounts[$bucket] = ($bucketCounts[$bucket] ?? 0) + 1;
            }

            $refTableSummary = [];
            foreach ($data['ref_tables'] as $tableName => $count) {
                $refTableSummary[] = $tableName . ':' . $count;
            }

            $csvRows[] = [
                $product->id,
                $product->company_id,
                $product->name,
                $product->product_code,
                $product->warehouse_name,
                $product->category_name,
                $product->sub_category_name,
                $product->brand,
                $product->unit_name,
                $data['current_stock'],
                $data['total_refs'],
                implode('; ', $refTableSummary),
                implode(';', array_values(array_unique($buckets))),
                $isDuplicate ? $normalizedName : '',
                implode('; ', array_values(array_unique($actions))),
            ];
        }

        $categorySummary = DB::table('product_category as c')
            ->leftJoin('products as p', 'p.category_id', '=', 'c.id')
            ->select('c.category_name', DB::raw('COUNT(p.id) AS product_count'))
            ->groupBy('c.id', 'c.category_name')
            ->orderByDesc('product_count')
            ->orderBy('c.category_name')
            ->limit(20)
            ->get();

        $warehouseSummary = $this->warehouseSummary($referenceTables);
        $attributePatterns = $this->attributePatterns($cleanProducts);

        $exportPath = $this->writeCsv($csvRows);

        $this->newLine();
        $this->info('PRODUCT AUDIT SUMMARY');
        $this->table(
            ['Metric', 'Count'],
            [
                ['Total products', count($productsById)],
                ['Tables with product_id', count($referenceTables)],
                ['inventory_transactions references', array_sum($inventoryTransactionCounts)],
                ['Duplicate product_code groups', $duplicateCodeGroupCount],
                ['Case/whitespace duplicate groups', $exactDuplicateGroupCount],
            ]
        );

        $bucketRows = [];
        foreach ([
            'SAFE_DELETE_JUNK',
            'LOCKED_JUNK_HAS_REFS',
            'DUPLICATE_SAFE_REMOVE',
            'DUPLICATE_HAS_REFS',
            'DUPLICATE_KEEPER',
            'MISSING_FIELDS',
            'DUPLICATE_PRODUCT_CODE',
            'CLEAN',
        ] as $bucket) {
            $bucketRows[] = [$bucket, $bucketCounts[$bucket] ?? 0];
        }
        $this->line('Issue buckets (a product may appear in multiple buckets):');
        $this->table(['Bucket', 'Products'], $bucketRows);

        $missingRows = [];
        foreach ($missingFieldCounts as $field => $count) {
            $missingRows[] = [$field, $count];
        }
        $this->line('Missing integrity fields:');
        $this->table(['Field', 'Missing'], $missingRows);

        $categoryRows = $categorySummary->map(function ($category) {
            return [$category->category_name, $category->product_count];
        })->all();
        $this->line('Top product categories:');
        $this->table(['Category', 'Products'], $categoryRows);

        $this->line('Warehouses:');
        $warehouseRows = array_map(function ($warehouse) {
            return [$warehouse['id'], $warehouse['name'], $warehouse['status'], $warehouse['product_count']];
        }, $warehouseSummary);
        $this->table(['ID', 'Name', 'Status', 'Products'], $warehouseRows);

        $patternRows = array_map(function ($pattern) {
            return [
                $pattern['type'],
                $pattern['pattern'],
                $pattern['count'],
                implode(' | ', $pattern['samples']),
            ];
        }, $attributePatterns);
        $this->line('Top attribute extraction patterns:');
        $this->table(['Type', 'Pattern', 'Products', 'Sample product names'], $patternRows);

        $this->newLine();
        $this->info('CSV export: ' . $exportPath);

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

    private function missingFields($product): array
    {
        $fields = [
            'item_type',
            'track_inventory',
            'is_template',
            'product_code',
            'warehouse_id',
            'category_id',
            'sub_category_id',
            'unit_id',
            'brand',
        ];

        $missing = [];
        foreach ($fields as $field) {
            $value = $product->{$field};
            if ($value === null || $value === '') {
                $missing[] = $field;
            }
        }

        return $missing;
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

    private function normalizeWhitespaceCase(string $name): string
    {
        return strtolower(trim(preg_replace('/\s+/', ' ', trim($name)) ?? ''));
    }

    private function warehouseSummary(array $referenceTables): array
    {
        $warehouses = DB::table('inventory_warehouses')
            ->select('id', 'name', 'status')
            ->orderBy('id')
            ->get();

        $productIdsByWarehouse = [];
        $defaultWarehouseProducts = DB::table('products')
            ->whereNotNull('warehouse_id')
            ->select('warehouse_id', 'id')
            ->get();
        foreach ($defaultWarehouseProducts as $product) {
            $productIdsByWarehouse[$product->warehouse_id][$product->id] = true;
        }

        if (in_array('inventory_product_warehouse', $referenceTables, true)
            && $this->tableHasColumn('inventory_product_warehouse', 'warehouse_id')) {
            $inventoryWarehouseProducts = DB::table('inventory_product_warehouse')
                ->whereNotNull('warehouse_id')
                ->whereNotNull('product_id')
                ->select('warehouse_id', 'product_id')
                ->distinct()
                ->get();
            foreach ($inventoryWarehouseProducts as $product) {
                $productIdsByWarehouse[$product->warehouse_id][$product->product_id] = true;
            }
        }

        $summary = [];
        foreach ($warehouses as $warehouse) {
            $summary[] = [
                'id' => $warehouse->id,
                'name' => $warehouse->name,
                'status' => $warehouse->status,
                'product_count' => count($productIdsByWarehouse[$warehouse->id] ?? []),
            ];
        }

        return $summary;
    }

    private function attributePatterns($products): array
    {
        $patterns = [];
        $colors = ['black', 'white', 'red', 'blue', 'green', 'grey', 'yellow', 'silver'];
        $units = 'mm|cm|inches?|inch|ft|ml|ltr|litre|liter|kg|watt|w|amp|v|m';

        foreach ($products as $product) {
            $name = trim((string) ($product->name ?? ''));
            if ($name === '') {
                continue;
            }

            $attributeMatches = [];
            $productPatterns = [];
            if (preg_match_all('/\b\d+(?:\.\d+)?\s*[x×]\s*\d+(?:\.\d+)?(?:\s*[x×]\s*\d+(?:\.\d+)?)?\b/i', $name, $matches)) {
                foreach ($matches[0] as $match) {
                    $dimension = strtolower(preg_replace('/\s+/', '', str_replace('×', 'x', $match)) ?? $match);
                    $this->addProductPattern($productPatterns, 'Dimension', $dimension);
                    $attributeMatches[] = ['text' => $match, 'offset' => stripos($name, $match)];
                }
            }

            if (preg_match_all('/\b\d+(?:\.\d+)?\s*(' . $units . ')\b/i', $name, $matches, PREG_OFFSET_CAPTURE)) {
                foreach ($matches[0] as $match) {
                    $unitPattern = strtolower(trim(preg_replace('/\s+/', ' ', $match[0]) ?? $match[0]));
                    $this->addProductPattern($productPatterns, 'Size/Unit', $unitPattern);
                    $attributeMatches[] = ['text' => $match[0], 'offset' => $match[1]];
                }
            }

            foreach ($colors as $color) {
                if (preg_match('/\b' . preg_quote($color, '/') . '\b/i', $name, $match, PREG_OFFSET_CAPTURE)) {
                    $this->addProductPattern($productPatterns, 'Color', ucfirst($color));
                    $attributeMatches[] = ['text' => $match[0][0], 'offset' => $match[0][1]];
                }
            }

            if ($attributeMatches) {
                usort($attributeMatches, function ($left, $right) {
                    return $left['offset'] <=> $right['offset'];
                });

                $prefix = trim(substr($name, 0, max(0, $attributeMatches[0]['offset'])));
                if ($prefix === '') {
                    $prefix = $name;
                }
                $prefix = trim(preg_replace('/[\s\-_,:\/]+$/', '', $prefix) ?? $prefix);
                $prefix = trim(preg_replace('/\s+/', ' ', $prefix) ?? $prefix);
                if ($prefix !== '' && strtolower($prefix) !== strtolower($name)) {
                    $this->addProductPattern($productPatterns, 'Template Prefix', $prefix);
                }
            }

            foreach ($productPatterns as $type => $values) {
                foreach ($values as $pattern) {
                    $this->recordPattern($patterns, $type, $pattern, $name);
                }
            }
        }

        $result = [];
        foreach ($patterns as $type => $values) {
            foreach ($values as $pattern => $data) {
                if ($data['count'] < 2) {
                    continue;
                }
                $result[] = [
                    'type' => $type,
                    'pattern' => $pattern,
                    'count' => $data['count'],
                    'samples' => array_slice($data['samples'], 0, 3),
                ];
            }
        }

        usort($result, function ($left, $right) {
            $countOrder = $right['count'] <=> $left['count'];
            if ($countOrder !== 0) {
                return $countOrder;
            }

            return [$left['type'], $left['pattern']] <=> [$right['type'], $right['pattern']];
        });

        return array_slice($result, 0, 15);
    }

    private function recordPattern(array &$patterns, string $type, string $pattern, string $sample): void
    {
        $key = strtolower(trim($pattern));
        if ($key === '') {
            return;
        }

        if (!isset($patterns[$type][$key])) {
            $patterns[$type][$key] = [
                'count' => 0,
                'samples' => [],
            ];
        }

        $patterns[$type][$key]['count']++;
        if (count($patterns[$type][$key]['samples']) < 3) {
            $patterns[$type][$key]['samples'][] = $sample;
        }
    }

    private function addProductPattern(array &$patterns, string $type, string $pattern): void
    {
        $key = strtolower(trim($pattern));
        if ($key !== '') {
            $patterns[$type][$key] = $pattern;
        }
    }

    private function writeCsv(array $rows): string
    {
        $requestedPath = (string) $this->option('export');
        $path = $this->isAbsolutePath($requestedPath) ? $requestedPath : base_path($requestedPath);
        $directory = dirname($path);

        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new RuntimeException('Unable to create export directory: ' . $directory);
        }

        $handle = fopen($path, 'w');
        if ($handle === false) {
            throw new RuntimeException('Unable to open CSV export path: ' . $path);
        }

        try {
            $header = [
                'id',
                'company_id',
                'name',
                'product_code',
                'warehouse_name',
                'category_name',
                'sub_category_name',
                'brand',
                'unit_name',
                'current_stock',
                'total_refs',
                'ref_tables',
                'issue_bucket',
                'duplicate_group_key',
                'suggested_action',
            ];

            if (fputcsv($handle, $header, ',', '"', '\\') === false) {
                throw new RuntimeException('Unable to write CSV header: ' . $path);
            }

            foreach ($rows as $row) {
                if (fputcsv($handle, $row, ',', '"', '\\') === false) {
                    throw new RuntimeException('Unable to write CSV row: ' . $path);
                }
            }
        } finally {
            fclose($handle);
        }

        return $path;
    }

    private function isAbsolutePath(string $path): bool
    {
        return (bool) preg_match('/^(?:[A-Za-z]:[\\\\\/]|\/|\\\\\\\\)/', $path);
    }
}
