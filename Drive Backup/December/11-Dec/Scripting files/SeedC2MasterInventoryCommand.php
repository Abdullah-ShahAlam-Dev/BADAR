<?php

namespace App\Console\Commands;

use App\Models\Product;
use App\Models\ProductAttribute;
use App\Models\ProductAttributeValue;
use App\Models\ProductCategory;
use App\Models\ProductCategoryAttribute;
use App\Models\ProductSubCategory;
use App\Models\UnitType;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Inventory\Entities\InventoryWarehouse;
use Modules\Inventory\Services\StockManagerService;
use PhpOffice\PhpSpreadsheet\IOFactory;
use RuntimeException;

class SeedC2MasterInventoryCommand extends Command
{
    protected $signature = 'inventory:seed-c2 {--file=} {--dry-run}';

    protected $description = 'Seed the C2 master inventory catalog and opening PA speaker stock.';

    private $companyId;

    private $warehouseId;

    private $unitId;

    private $unitAliases = [];

    private $unitTypesToCreate = [];

    private $warehouseIdentifierColumn;

    private $targetWarehouseExists = false;

    private $categoryIds = [];

    private $subCategoryIds = [];

    private $attributeIds = [];

    private $attributeValueIds = [];

    private $dryRun = false;

    private $attributesCreated = 0;

    private $attributeValuesCreated = 0;

    private $categoryMappingsCreated = 0;

    private $unitTypesCreated = 0;

    public function handle(): int
    {
        $this->dryRun = (bool) $this->option('dry-run');
        $sourceRows = $this->loadSourceRows();
        if (count($sourceRows) !== 172) {
            throw new RuntimeException('MASTER INVENTORY must contain exactly 172 item rows; found ' . count($sourceRows) . '.');
        }

        $this->resolveTarget();
        $plan = $this->buildPlan($sourceRows);
        $summary = $this->initialSummary($sourceRows, $plan);

        if ($summary['product_name_conflicts'] > 0) {
            $this->error('Existing products with planned names outside the C2 warehouse were found. No records were changed.');
            $this->printSummary($summary);
            return self::FAILURE;
        }

        if (!$this->dryRun) {
            DB::transaction(function () use ($plan, &$summary) {
                $this->ensureDedicatedWarehouse($summary);
                $this->ensureRequiredUnitTypes($summary);
                $this->enableInventoryFeatures($summary);
                $this->seedCategoriesAndAttributes($plan);
                $this->seedTemplatesAndVariants($plan, $summary);
                $this->seedStandaloneProducts($plan, $summary);
            });
            $summary['attributes_to_create'] = $this->attributesCreated;
            $summary['attribute_values_to_create'] = $this->attributeValuesCreated;
            $summary['category_mappings_to_create'] = $this->categoryMappingsCreated;
            $summary['unit_types_created'] = $this->unitTypesCreated;
        }

        $this->printSummary($summary);
        return self::SUCCESS;
    }

    private function resolveTarget(): void
    {
        $sourceWarehouse = DB::table('inventory_warehouses')->where('id', 2)->first();
        if (!$sourceWarehouse) {
            $sourceWarehouse = DB::table('inventory_warehouses')
                ->where('name', 'like', '%C2%')
                ->orderBy('id')
                ->first();
        }

        if (!$sourceWarehouse) {
            throw new RuntimeException('No existing C2 warehouse was found to resolve the company; this command will not create one.');
        }

        $this->companyId = $sourceWarehouse->company_id;

        if ($this->companyId === null) {
            $existingCompany = DB::table('products')
                ->where('warehouse_id', $sourceWarehouse->id)
                ->whereNotNull('company_id')
                ->select('company_id', DB::raw('COUNT(*) AS product_count'))
                ->groupBy('company_id')
                ->orderByDesc('product_count')
                ->first();
            $this->companyId = $existingCompany ? $existingCompany->company_id : null;
        }

        if ($this->companyId === null) {
            throw new RuntimeException('Could not resolve a company_id from the C2 warehouse or its existing products.');
        }

        $warehouse = DB::table('inventory_warehouses')
            ->where('company_id', $this->companyId)
            ->whereRaw('LOWER(name) = ?', ['c2 master inventory'])
            ->first();
        $this->warehouseId = $warehouse ? (int) $warehouse->id : null;
        $this->targetWarehouseExists = $warehouse !== null;
        $this->warehouseIdentifierColumn = $this->findWarehouseIdentifierColumn();

        $this->loadUnitAliases();
        $this->unitId = $this->unitAliases['pcs']->id === null
            ? null
            : (int) $this->unitAliases['pcs']->id;
    }

    private function findWarehouseIdentifierColumn(): ?string
    {
        foreach (['code', 'warehouse_code', 'identifier'] as $column) {
            if (Schema::hasColumn('inventory_warehouses', $column)) {
                return $column;
            }
        }

        return null;
    }

    private function normalizeUnitName(string $name): string
    {
        return strtolower(preg_replace('/[^a-z0-9]+/i', '', $name) ?? '');
    }

    private function loadUnitAliases(): void
    {
        $companyUnits = DB::table('unit_types')
            ->where('company_id', $this->companyId)
            ->orderByDesc('default')
            ->orderBy('id')
            ->get();
        $globalUnits = DB::table('unit_types')
            ->whereNull('company_id')
            ->orderByDesc('default')
            ->orderBy('id')
            ->get();
        $companyUnitsByName = [];
        foreach ($companyUnits as $unit) {
            $companyUnitsByName[$this->normalizeUnitName($unit->unit_type)] = $unit;
        }

        $this->unitTypesToCreate = [];
        $canonicalUnits = [];
        foreach (['Pcs', 'Roll', 'Meter', 'Set'] as $requiredUnit) {
            $key = $this->normalizeUnitName($requiredUnit);
            if (isset($companyUnitsByName[$key])) {
                $canonicalUnits[$requiredUnit] = $companyUnitsByName[$key];
                continue;
            }

            $this->unitTypesToCreate[] = $requiredUnit;
            $canonicalUnits[$requiredUnit] = (object) [
                'id' => null,
                'unit_type' => $requiredUnit,
                'company_id' => $this->companyId,
                'default' => $requiredUnit === 'Pcs',
            ];
        }

        $this->unitAliases = [];
        $aliasMap = [
            'Pcs' => ['pcs', 'pc', 'piece', 'pieces'],
            'Roll' => ['roll', 'rolls'],
            'Meter' => ['meter', 'meters', 'metre', 'metres', 'mtr', 'mtrs'],
            'Set' => ['set', 'sets'],
            'Feet' => ['ft', 'foot', 'feet'],
            'Pair' => ['pair', 'pairs'],
            'Box' => ['box', 'boxes'],
        ];
        foreach (['Feet', 'Pair', 'Box'] as $optionalUnit) {
            foreach (array_merge($companyUnits->all(), $globalUnits->all()) as $unit) {
                if (in_array($this->normalizeUnitName($unit->unit_type), $aliasMap[$optionalUnit], true)) {
                    $canonicalUnits[$optionalUnit] = $unit;
                    break;
                }
            }
        }
        foreach ($canonicalUnits as $canonicalName => $unit) {
            $aliases = $aliasMap[$canonicalName] ?? [$this->normalizeUnitName($canonicalName)];
            foreach ($aliases as $alias) {
                $this->unitAliases[$this->normalizeUnitName($alias)] = $unit;
            }
            $this->unitAliases[$this->normalizeUnitName($canonicalName)] = $unit;
        }
    }

    private function ensureRequiredUnitTypes(array &$summary): void
    {
        foreach ($this->unitTypesToCreate as $unitName) {
            $unit = UnitType::withoutGlobalScopes()->firstOrCreate(
                [
                    'company_id' => $this->companyId,
                    'unit_type' => $unitName,
                ],
                ['default' => $unitName === 'Pcs']
            );
            if ($unit->wasRecentlyCreated) {
                $this->unitTypesCreated++;
            }
        }

        $this->loadUnitAliases();
        $this->unitId = (int) $this->unitAliases['pcs']->id;
        $summary['unit_id'] = $this->unitId;
        $summary['unit_types_created'] = $this->unitTypesCreated;
        $summary['unit_types_to_create'] = $this->unitTypesToCreate;
    }

    private function unitForProductName(string $name): object
    {
        if (preg_match('/\b(cable|wire)\b/i', $name)) {
            return $this->unitAliases['roll']
                ?? $this->unitAliases['meter']
                ?? $this->unitAliases['pcs'];
        }

        if (preg_match('/\bset\b|in[-\s]?ear monitor system/i', $name)) {
            return $this->unitAliases['set'] ?? $this->unitAliases['pcs'];
        }

        return $this->unitAliases['pcs'];
    }

    private function ensureDedicatedWarehouse(array &$summary): void
    {
        $warehouse = InventoryWarehouse::withoutGlobalScopes()->firstOrCreate(
            [
                'company_id' => $this->companyId,
                'name' => 'C2 Master Inventory',
            ],
            ['status' => 'active']
        );
        $this->warehouseId = (int) $warehouse->id;
        $this->targetWarehouseExists = true;

        $updates = [];
        if ($warehouse->status !== 'active') {
            $updates['status'] = 'active';
        }
        if ($this->warehouseIdentifierColumn) {
            $identifierColumn = $this->warehouseIdentifierColumn;
            if (($warehouse->{$identifierColumn} ?? null) !== 'C2-MASTER') {
                $updates[$identifierColumn] = 'C2-MASTER';
            }
        }
        if ($updates) {
            DB::table('inventory_warehouses')->where('id', $this->warehouseId)->update($updates);
        }

        $summary['target_warehouse_id'] = $this->warehouseId;
        $summary['target_warehouse_action'] = $warehouse->wasRecentlyCreated ? 'created' : 'reused';
    }

    private function loadSourceRows(): array
    {
        $file = trim((string) $this->option('file'));
        if ($file !== '') {
            $path = $this->resolveFilePath($file);
            $reader = IOFactory::createReaderForFile($path);
            $reader->setReadDataOnly(true);
            $reader->setLoadSheetsOnly(['MASTER INVENTORY']);
            $spreadsheet = $reader->load($path);
            $sheet = $spreadsheet->getSheetByName('MASTER INVENTORY');
            if (!$sheet) {
                $spreadsheet->disconnectWorksheets();
                throw new RuntimeException('The workbook does not contain a MASTER INVENTORY sheet.');
            }

            $rows = $this->parseSheetRows($sheet->toArray(null, true, true, false));
            $spreadsheet->disconnectWorksheets();
            return $this->normalizeSourceRows($rows);
        }

        return $this->normalizeSourceRows($this->hardcodedSourceRows());
    }

    private function resolveFilePath(string $file): string
    {
        $candidates = [
            $file,
            base_path($file),
            storage_path('app' . DIRECTORY_SEPARATOR . $file),
        ];
        foreach ($candidates as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        throw new RuntimeException('The --file path does not exist: ' . $file);
    }

    private function parseSheetRows(array $sheetRows): array
    {
        $currentSection = null;
        $header = null;
        $sourceRows = [];

        foreach ($sheetRows as $row) {
            $cells = array_map(function ($value) {
                return trim((string) $value);
            }, $row);
            $normalized = array_map([$this, 'normalizeHeader'], $cells);

            $itemColumn = $this->findHeaderColumn($normalized, function ($value) {
                return strpos($value, 'equipment') !== false
                    || (strpos($value, 'item') !== false && strpos($value, 'name') !== false);
            });
            if ($itemColumn !== null) {
                $header = [
                    'item' => $itemColumn,
                    'section' => $this->findHeaderColumn($normalized, function ($value) {
                        return $value === 'section';
                    }),
                    'category' => $this->findHeaderColumn($normalized, function ($value) {
                        return $value === 'category';
                    }),
                    'quantity' => $this->findHeaderColumn($normalized, function ($value) {
                        return $value === 'quantity' || $value === 'qty';
                    }),
                    'remarks' => $this->findHeaderColumn($normalized, function ($value) {
                        return strpos($value, 'remark') !== false || strpos($value, 'condition') !== false;
                    }),
                ];
                continue;
            }

            foreach ($cells as $cell) {
                $section = $this->normalizeSection($cell);
                if ($section !== null) {
                    $currentSection = $section;
                    break;
                }
            }

            if (!$header) {
                continue;
            }

            $sectionValue = $header['section'] === null
                ? $currentSection
                : ($this->normalizeSection($cells[$header['section']] ?? '') ?: $currentSection);
            $itemName = trim((string) ($cells[$header['item']] ?? ''));
            if ($itemName === '' || $sectionValue === null) {
                continue;
            }

            $sourceRows[] = [
                'section' => $sectionValue,
                'category' => $header['category'] === null ? '' : trim((string) ($cells[$header['category']] ?? '')),
                'name' => $itemName,
                'quantity' => $header['quantity'] === null ? '' : trim((string) ($cells[$header['quantity']] ?? '')),
                'source_remarks' => $header['remarks'] === null ? '' : trim((string) ($cells[$header['remarks']] ?? '')),
            ];
        }

        return $sourceRows;
    }

    private function normalizeHeader(string $header): string
    {
        return strtolower(preg_replace('/[^a-z0-9]+/i', '', $header) ?? '');
    }

    private function findHeaderColumn(array $headers, callable $matches): ?int
    {
        foreach ($headers as $index => $header) {
            if ($matches($header)) {
                return $index;
            }
        }

        return null;
    }

    private function normalizeSection(string $value): ?string
    {
        $normalized = strtoupper(trim($value));
        $sections = [
            'SOUND INVENTORY' => 'SOUND INVENTORY',
            'LIGHT INVENTORY' => 'LIGHT INVENTORY',
            'SMD INVENTORY' => 'SMD INVENTORY',
        ];

        return $sections[$normalized] ?? null;
    }

    private function normalizeSourceRows(array $rows): array
    {
        $normalized = [];
        $blankPaItems = [
            'front fill speaker',
            'stage monitor wedge',
            'drum fill speaker',
            'side fill speaker',
        ];

        foreach ($rows as $row) {
            $section = $this->normalizeSection((string) ($row['section'] ?? ''));
            $name = trim((string) ($row['name'] ?? ''));
            if ($section === null || $name === '') {
                continue;
            }

            $category = trim((string) ($row['category'] ?? ''));
            if ($category === '' && $section === 'SOUND INVENTORY'
                && in_array($this->normalizeName($name), $blankPaItems, true)) {
                $category = 'PA System';
            }

            $normalized[] = [
                'section' => $section,
                'category' => $category,
                'name' => $name,
                'quantity' => trim((string) ($row['quantity'] ?? '')),
                'source_remarks' => trim((string) ($row['source_remarks'] ?? '')),
            ];
        }

        return $normalized;
    }

    private function hardcodedSourceRows(): array
    {
        $rows = [];
        $stockGroups = [
            ['Line Array Speaker', 8, 'total 8 hai'],
            ['Subwoofer Speaker', 2, 'total 2 hai'],
            ['4 Acoustic Monitor Speaker', 8, 'total 8 hai'],
            ['JBL Monitor Speaker', 4, 'total 4 hai'],
            ['JBL Main Speaker', 4, 'total 4 hai'],
        ];

        foreach ($stockGroups as $group) {
            for ($unit = 1; $unit <= $group[1]; $unit++) {
                $rows[] = [
                    'section' => 'SOUND INVENTORY',
                    'category' => 'PA System',
                    'name' => $group[0] . ' ' . $unit . ' (Audio Inn by Qazzafi)',
                    'quantity' => '1',
                    'source_remarks' => $unit === 1 ? $group[2] : '',
                ];
            }
        }

        $catalogRows = [
            'SOUND INVENTORY' => <<<'ROWS'
PA System|Front Fill Speaker
PA System|Stage Monitor / Wedge
PA System|Drum Fill Speaker
PA System|Side Fill Speaker
Amplification|Power Amplifier
Processing|DSP / Speaker Processor
Processing|System Controller
Audio Mixer|Digital Mixing Console
Audio Mixer|Analog Mixing Console
Audio Mixer|Digital Stage Box
Audio Mixer|Analog Stage Box / Snake
Audio Mixer|Audio Splitter
Microphones|Wireless Handheld Microphone
Microphones|Wireless Headset Microphone
Microphones|Wireless Lavalier Microphone
Microphones|Wired Vocal Microphone
Microphones|Wired Instrument Microphone
Microphones|Podium / Gooseneck Microphone
Microphones|Boundary / Conference Microphone
Microphones|Drum Microphone Set
DI / Audio|DI Box - Active
DI / Audio|DI Box - Passive
Playback|Media / Playback Player
Playback|Laptop / Playback Computer
Monitoring|In-Ear Monitor System
Monitoring|Wireless IEM Transmitter
Monitoring|Wireless IEM Receiver
Communication|Stage Intercom / Talkback System
Stands|Microphone Stand - Boom
Stands|Microphone Stand - Straight
Stands|Speaker Stand / Tripod
Stands|Speaker Pole / Distance Rod
Rigging|Speaker Rigging Frame / Hardware
Cabling|XLR Microphone Cable
Cabling|Speaker Cable
Cabling|Multicore / Snake Cable
Cabling|AES / Digital Audio Cable
Cabling|Patch Cable
Cabling|Cable Reel
Power|Power Distribution Box
Power|Power Extension Cable
Accessories|Flight Case / Rack Case
Accessories|Microphone Clip
Accessories|DI Box Accessories
Accessories|Spare Connectors / Adapters
Accessories|Cable Ramp / Cable Protector
Accessories|Gaffer Tape / Marking Tape
ROWS,
            'LIGHT INVENTORY' => <<<'ROWS'
Moving Lights|Moving Head Beam
Moving Lights|Moving Head Spot
Moving Lights|Moving Head Wash
Moving Lights|Moving Head Hybrid
Moving Lights|LED Moving Head
LED Fixtures|LED PAR
LED Fixtures|LED Bar / Batten
LED Fixtures|Pixel Bar
LED Fixtures|LED Profile / Ellipsoidal
LED Fixtures|LED Fresnel
Conventional|Fresnel Light
Conventional|Follow Spot
Conventional|Profile / Ellipsoidal Spotlight
Effects|Blinder / Audience Blinder
Effects|Strobe Light
Effects|Hazer Machine
Effects|Fog Machine
Effects|Confetti / Effect Lighting Fixture
Control|Lighting Console
Control|Backup Lighting Console
Control|DMX Controller
Control|DMX Interface / Node
Control|DMX Splitter / Booster
Control|Wireless DMX System
Control|DMX Terminator
Rigging|Lighting Truss - Straight
Rigging|Lighting Truss - Corner
Rigging|Truss Base / Tower
Rigging|Motor / Hoist
Rigging|Coupler / Clamp
Rigging|Safety Cable
Rigging|Half Coupler
Stands|Lighting Stand
Stands|Heavy Duty Lighting Stand
Stands|Follow Spot Stand
Cabling|DMX Cable
Cabling|Power Cable
Cabling|Power Extension Cable
Cabling|Power Link Cable
Cabling|Cable Reel
Power|Power Distribution Box
Power|Dimmer Pack
Power|Power Sequencer
Accessories|Gel / Filter Frame
Accessories|Barn Door
Accessories|Gobo Holder
Accessories|Gobo Set
Accessories|Flight Case
Accessories|Clamp / Mounting Hardware
Accessories|Blackout / Lighting Accessories
ROWS,
            'SMD INVENTORY' => <<<'ROWS'
LED Screen|Indoor LED Panel
LED Screen|Outdoor LED Panel
LED Screen|Curved LED Panel
LED Screen|Transparent LED Panel
LED Screen|LED Floor Panel
LED Screen|LED Banner / Mesh Panel
LED Screen|LED Screen Module
Processing|LED Video Processor
Processing|LED Video Scaler
Processing|LED Video Controller
Processing|Video Switcher
Processing|Seamless Switcher
Processing|Image Splitter / Distribution Unit
Sending|LED Sending Card
Sending|Sending Box / Sender
Receiving|LED Receiving Card
Receiving|Receiving Box
Control|LED Control System
Control|Control Laptop / Computer
Control|Backup Control System
Signal|HDMI Cable
Signal|SDI Cable
Signal|DVI Cable
Signal|DisplayPort Cable
Signal|CAT6 / Data Cable
Signal|Fiber Optic Signal Cable
Signal|Signal Converter / Extender
Power|LED Power Supply
Power|Power Distribution Box
Power|Power Cable / Link Cable
Power|Power Extension Cable
Power|Power Connector / Link
Structure|Ground Support Structure
Structure|LED Hanging Frame
Structure|Stacking Base / Support
Structure|LED Screen Truss
Structure|Rigging Clamp / Hardware
Structure|Safety Cable
Accessories|LED Panel Flight Case
Accessories|LED Module Spare
Accessories|Spare Power Supply
Accessories|Spare Receiving Card
Accessories|Spare Data Cable
Accessories|Spare Signal Adapter
Accessories|LED Panel Repair Tools
Accessories|LED Module Mask / Spare Parts
Accessories|Pixel / Cabinet Service Accessories
Testing|LED Screen Test Card / Tester
Testing|Signal / Cable Tester
ROWS,
        ];

        foreach ($catalogRows as $section => $text) {
            foreach (preg_split('/\r?\n/', trim($text)) as $line) {
                [$category, $name] = explode('|', $line, 2);
                $rows[] = [
                    'section' => $section,
                    'category' => $category,
                    'name' => $name,
                    'quantity' => '',
                    'source_remarks' => '',
                ];
            }
        }

        return $rows;
    }

    private function buildPlan(array $sourceRows): array
    {
        $families = $this->variantFamilies();
        $variantSourceNames = $this->variantSourceNames();
        $standaloneByName = [];
        $duplicatesDeduplicated = 0;

        foreach ($sourceRows as $row) {
            $nameKey = $this->normalizeName($row['name']);
            if ($this->isStockSpeakerSourceRow($row['name']) || isset($variantSourceNames[$nameKey])) {
                continue;
            }

            if (!isset($standaloneByName[$nameKey])) {
                $standaloneByName[$nameKey] = [
                    'name' => $row['name'],
                    'section' => $row['section'],
                    'category' => $row['category'],
                    'locations' => [],
                    'source_remarks' => $row['source_remarks'],
                ];
            } else {
                $duplicatesDeduplicated++;
            }

            $location = $this->sectionName($row['section']) . ' (' . $row['category'] . ')';
            if (!in_array($location, $standaloneByName[$nameKey]['locations'], true)) {
                $standaloneByName[$nameKey]['locations'][] = $location;
            }
        }

        $variants = 0;
        $templateNames = [];
        foreach ($families as $family) {
            $templateNames[] = $family['name'];
            $variants += count($family['variants']);
        }

        $standalones = array_values($standaloneByName);
        foreach ($standalones as &$standalone) {
            if (count($standalone['locations']) > 1) {
                $standalone['remarks'] = 'Shared C2 item; applicable sections: ' . implode('; ', $standalone['locations']);
            } else {
                $standalone['remarks'] = $standalone['source_remarks'] !== ''
                    ? $standalone['source_remarks']
                    : null;
            }
        }
        unset($standalone);

        return [
            'families' => $families,
            'standalones' => $standalones,
            'template_names' => $templateNames,
            'variant_count' => $variants,
            'duplicates_deduplicated' => $duplicatesDeduplicated,
        ];
    }

    private function initialSummary(array $sourceRows, array $plan): array
    {
        $plannedNames = $this->plannedProductNames($plan);
        $attributeCounts = $this->missingAttributeCounts();
        $settings = DB::table('inventory_settings')->where('company_id', $this->companyId)->first();
        $featureNames = [
            'enable_category_attributes',
            'enable_product_variants',
            'enable_decimal_quantities',
            'enable_uom_conversions',
        ];
        $settingsTogglesToEnable = 0;
        foreach ($featureNames as $featureName) {
            if (!$settings || !(bool) $settings->{$featureName}) {
                $settingsTogglesToEnable++;
            }
        }

        $existing = Product::withoutGlobalScopes()
            ->where('company_id', $this->companyId)
            ->whereIn('name', $plannedNames)
            ->get(['id', 'name', 'warehouse_id', 'product_code']);
        $existingInWarehouse = 0;
        $nameConflicts = 0;
        foreach ($existing as $product) {
            if ($this->warehouseId !== null && (int) $product->warehouse_id === $this->warehouseId) {
                $existingInWarehouse++;
            } else {
                $nameConflicts++;
            }
        }

        $targetWarehouseName = $this->targetWarehouseExists
            ? DB::table('inventory_warehouses')->where('id', $this->warehouseId)->value('name')
            : 'C2 Master Inventory (to be created)';

        return [
            'source_rows_read' => count($sourceRows),
            'target_warehouse_id' => $this->warehouseId,
            'target_warehouse_name' => $targetWarehouseName,
            'target_warehouse_action' => $this->targetWarehouseExists ? 'reuse' : 'create',
            'warehouse_identifier' => $this->warehouseIdentifierColumn ? 'C2-MASTER' : 'not supported by schema',
            'company_id' => $this->companyId,
            'unit_id' => $this->unitId,
            'templates_total' => count($plan['families']),
            'variants_total' => $plan['variant_count'],
            'standalone_catalog_total' => count($plan['standalones']),
            'duplicates_deduplicated' => $plan['duplicates_deduplicated'],
            'opening_stock_units_expected' => 26,
            'opening_serials_expected' => 26,
            'existing_c2_products_reused' => $existingInWarehouse,
            'product_name_conflicts' => $nameConflicts,
            'new_products_planned' => count($plannedNames) - $existingInWarehouse - $nameConflicts,
            'attributes_to_create' => $attributeCounts['attributes'],
            'attribute_values_to_create' => $attributeCounts['values'],
            'category_mappings_to_create' => $this->missingCategoryMappingCount(),
            'unit_types_to_create' => $this->unitTypesToCreate,
            'unit_types_created' => 0,
            'unit_assignment_counts' => $this->unitAssignmentCounts($plan),
            'templates_created' => 0,
            'templates_reused' => 0,
            'variants_created' => 0,
            'variants_reused' => 0,
            'standalone_products_created' => 0,
            'standalone_products_reused' => 0,
            'opening_stock_units_added' => 0,
            'opening_stock_units_existing' => 0,
            'opening_serials_added' => 0,
            'opening_stock_conflicts' => 0,
            'settings_toggles_enabled' => $settingsTogglesToEnable,
        ];
    }

    private function missingAttributeCounts(): array
    {
        $existingAttributes = DB::table('product_attributes')
            ->where('company_id', $this->companyId)
            ->get(['id', 'name'])
            ->keyBy(function ($attribute) {
                return strtolower(trim($attribute->name));
            });
        $missingAttributes = 0;
        $missingValues = 0;

        foreach ($this->attributeDefinitions() as $name => $values) {
            $attribute = $existingAttributes->get(strtolower(trim($name)));
            if (!$attribute) {
                $missingAttributes++;
                $missingValues += count($values);
                continue;
            }

            $existingValues = DB::table('product_attribute_values')
                ->where('attribute_id', $attribute->id)
                ->pluck('value')
                ->mapWithKeys(function ($value) {
                    return [strtolower(trim($value)) => true];
                })
                ->all();
            foreach (array_keys($values) as $value) {
                if (!isset($existingValues[strtolower(trim($value))])) {
                    $missingValues++;
                }
            }
        }

        return ['attributes' => $missingAttributes, 'values' => $missingValues];
    }

    private function missingCategoryMappingCount(): int
    {
        $missing = 0;
        foreach ($this->attributeBindings() as $attributeName => $binding) {
            $bindings = isset($binding['category']) ? [$binding] : $binding;
            foreach ($bindings as $attributeBinding) {
                $categoryId = DB::table('product_category')
                    ->where('company_id', $this->companyId)
                    ->whereRaw('LOWER(category_name) = ?', [strtolower($attributeBinding['category'])])
                    ->value('id');
                $subCategoryId = $categoryId && isset($attributeBinding['sub_category'])
                    ? DB::table('product_sub_category')
                        ->where('company_id', $this->companyId)
                        ->where('category_id', $categoryId)
                        ->whereRaw('LOWER(category_name) = ?', [strtolower($attributeBinding['sub_category'])])
                        ->value('id')
                    : null;
                $attributeId = DB::table('product_attributes')
                    ->where('company_id', $this->companyId)
                    ->whereRaw('LOWER(name) = ?', [strtolower($attributeName)])
                    ->value('id');

                $query = DB::table('product_category_attributes')
                    ->where('category_id', $categoryId)
                    ->where('attribute_id', $attributeId);
                $requiresSubCategory = isset($attributeBinding['sub_category']);
                $exists = $categoryId && $attributeId && (!$requiresSubCategory || $subCategoryId)
                    ? ($subCategoryId === null
                        ? $query->whereNull('sub_category_id')->exists()
                        : $query->where('sub_category_id', $subCategoryId)->exists())
                    : false;
                if (!$exists) {
                    $missing++;
                }
            }
        }

        return $missing;
    }

    private function unitAssignmentCounts(array $plan): array
    {
        $counts = [];
        foreach ($this->plannedProductNames($plan) as $name) {
            $unit = $this->unitForProductName($name);
            $counts[$unit->unit_type] = ($counts[$unit->unit_type] ?? 0) + 1;
        }
        ksort($counts);

        return $counts;
    }

    private function plannedProductNames(array $plan): array
    {
        $names = $plan['template_names'];
        foreach ($plan['families'] as $family) {
            foreach ($family['variants'] as $variant) {
                $names[] = $family['name'] . ' - ' . $variant['label'];
            }
        }
        foreach ($plan['standalones'] as $standalone) {
            $names[] = $standalone['name'];
        }

        return array_values(array_unique($names));
    }

    private function seedCategoriesAndAttributes(array $plan): void
    {
        $mainCategories = ['Sound Inventory', 'Light Inventory', 'SMD Inventory'];
        foreach ($mainCategories as $categoryName) {
            $this->categoryIds[$categoryName] = $this->ensureCategory($categoryName);
        }

        foreach ($plan['standalones'] as $standalone) {
            $categoryName = $this->sectionName($standalone['section']);
            if (!isset($this->categoryIds[$categoryName])) {
                $this->categoryIds[$categoryName] = $this->ensureCategory($categoryName);
            }
        }

        $subCategoryPairs = [];
        foreach ($plan['standalones'] as $standalone) {
            if ($standalone['category'] !== '') {
                $subCategoryPairs[$this->sectionName($standalone['section'])][$standalone['category']] = true;
            }
        }
        foreach ($plan['families'] as $family) {
            $subCategoryPairs[$family['category']][$family['sub_category']] = true;
        }

        foreach ($subCategoryPairs as $categoryName => $subCategories) {
            foreach (array_keys($subCategories) as $subCategoryName) {
                $this->subCategoryIds[$categoryName][$subCategoryName] = $this->ensureSubCategory(
                    $this->categoryIds[$categoryName],
                    $subCategoryName
                );
            }
        }

        foreach ($this->attributeDefinitions() as $attributeName => $values) {
            $attribute = $this->ensureAttribute($attributeName);
            $this->attributeIds[$attributeName] = $attribute;
            foreach ($values as $value => $code) {
                $this->attributeValueIds[$attributeName][$value] = $this->ensureAttributeValue($attribute, $value, $code);
            }
        }

        foreach ($this->attributeBindings() as $attributeName => $binding) {
            $bindings = isset($binding['category']) ? [$binding] : $binding;
            foreach ($bindings as $attributeBinding) {
                $categoryId = $this->categoryIds[$attributeBinding['category']];
                $subCategoryId = isset($attributeBinding['sub_category'])
                    ? $this->subCategoryIds[$attributeBinding['category']][$attributeBinding['sub_category']]
                    : null;
                $this->ensureCategoryAttributeMapping($categoryId, $subCategoryId, $this->attributeIds[$attributeName]);
            }
        }
    }

    private function ensureCategory(string $name): int
    {
        $category = ProductCategory::withoutGlobalScopes()
            ->where('company_id', $this->companyId)
            ->whereRaw('LOWER(category_name) = ?', [strtolower($name)])
            ->first();

        if ($category) {
            return (int) $category->id;
        }

        $now = now();
        return (int) DB::table('product_category')->insertGetId([
            'company_id' => $this->companyId,
            'category_name' => $name,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private function ensureSubCategory(int $categoryId, string $name): int
    {
        $subCategory = ProductSubCategory::withoutGlobalScopes()
            ->where('category_id', $categoryId)
            ->where('company_id', $this->companyId)
            ->whereRaw('LOWER(category_name) = ?', [strtolower($name)])
            ->first();

        if ($subCategory) {
            return (int) $subCategory->id;
        }

        $now = now();
        return (int) DB::table('product_sub_category')->insertGetId([
            'company_id' => $this->companyId,
            'category_id' => $categoryId,
            'category_name' => $name,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private function ensureAttribute(string $name): int
    {
        $attribute = ProductAttribute::withoutGlobalScopes()
            ->where('company_id', $this->companyId)
            ->whereRaw('LOWER(name) = ?', [strtolower($name)])
            ->first();

        if ($attribute) {
            return (int) $attribute->id;
        }

        $attribute = ProductAttribute::withoutGlobalScopes()->firstOrCreate(
            [
                'company_id' => $this->companyId,
                'slug' => Str::slug($name),
            ],
            [
                'name' => $name,
                'is_active' => true,
            ]
        );
        if ($attribute->wasRecentlyCreated) {
            $this->attributesCreated++;
        }

        return (int) $attribute->id;
    }

    private function ensureAttributeValue(int $attributeId, string $value, string $code): int
    {
        $existing = ProductAttributeValue::where('attribute_id', $attributeId)
            ->whereRaw('LOWER(TRIM(value)) = ?', [strtolower(trim($value))])
            ->first();

        if ($existing) {
            return (int) $existing->id;
        }

        $attributeValue = ProductAttributeValue::firstOrCreate(
            [
                'attribute_id' => $attributeId,
                'value' => $value,
            ],
            [
                'code' => $code,
                'sort_order' => 0,
                'is_active' => true,
            ]
        );
        if ($attributeValue->wasRecentlyCreated) {
            $this->attributeValuesCreated++;
        }

        return (int) $attributeValue->id;
    }

    private function ensureCategoryAttributeMapping(int $categoryId, ?int $subCategoryId, int $attributeId): void
    {
        $mappingQuery = ProductCategoryAttribute::withoutGlobalScopes()
            ->where('category_id', $categoryId)
            ->where('attribute_id', $attributeId);
        $mapping = $subCategoryId === null
            ? $mappingQuery->whereNull('sub_category_id')->first()
            : $mappingQuery->where('sub_category_id', $subCategoryId)->first();
        if ($mapping) {
            if ((int) $mapping->company_id !== (int) $this->companyId) {
                DB::table('product_category_attributes')
                    ->where('id', $mapping->id)
                    ->update(['company_id' => $this->companyId, 'updated_at' => now()]);
            }
            return;
        }

        $now = now();
        DB::table('product_category_attributes')->insert([
            'company_id' => $this->companyId,
            'category_id' => $categoryId,
            'sub_category_id' => $subCategoryId,
            'attribute_id' => $attributeId,
            'is_required' => false,
            'sort_order' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $this->categoryMappingsCreated++;
    }

    private function seedTemplatesAndVariants(array $plan, array &$summary): void
    {
        foreach ($plan['families'] as $family) {
            $template = $this->ensureProduct([
                'name' => $family['name'],
                'product_code' => $family['sku'],
                'price' => '0',
                'company_id' => $this->companyId,
                'category_id' => $this->categoryIds[$family['category']],
                'sub_category_id' => $this->subCategoryIds[$family['category']][$family['sub_category']],
                'unit_id' => $this->unitForProductName($family['name'])->id,
                'brand' => null,
                'warehouse_id' => $this->warehouseId,
                'item_type' => 'stockable',
                'track_inventory' => true,
                'has_serial_tracking' => false,
                'is_template' => true,
                'parent_id' => null,
                'variant_signature' => null,
                'status' => 'active',
                'remarks' => null,
            ], $summary, 'template');

            $templateSection = $this->sectionNameForCategory($family['category']);
            $this->ensureVariantAttribute(
                (int) $template->id,
                $this->attributeIds['Inventory Section'],
                $this->attributeValueIds['Inventory Section'][$templateSection]
            );
            foreach ($family['template_attributes'] ?? [] as $attributeName => $value) {
                $this->ensureVariantAttribute(
                    (int) $template->id,
                    $this->attributeIds[$attributeName],
                    $this->attributeValueIds[$attributeName][$value]
                );
            }

            foreach ($family['variants'] as $variantSpec) {
                $attributeValues = [];
                $codeParts = [];
                foreach ($variantSpec['attributes'] as $attributeName => $value) {
                    $attributeValues[$this->attributeIds[$attributeName]] = $this->attributeValueIds[$attributeName][$value];
                    $codeParts[] = $this->attributeDefinitions()[$attributeName][$value];
                }

                $signatureValues = $attributeValues;
                ksort($signatureValues);
                $signature = collect($signatureValues)
                    ->map(function ($valueId, $attributeId) {
                        return $attributeId . ':' . $valueId;
                    })
                    ->implode('|');
                $name = $family['name'] . ' - ' . $variantSpec['label'];
                $baseCode = $template->product_code . '-' . implode('-', $codeParts);
                $variant = $this->ensureProduct([
                    'name' => $name,
                    'product_code' => $baseCode,
                    'price' => '0',
                    'company_id' => $this->companyId,
                    'category_id' => $this->categoryIds[$family['category']],
                    'sub_category_id' => $this->subCategoryIds[$family['category']][$family['sub_category']],
                    'unit_id' => $this->unitForProductName($name)->id,
                    'brand' => $variantSpec['brand'] ?? null,
                    'warehouse_id' => $this->warehouseId,
                    'item_type' => 'stockable',
                    'track_inventory' => true,
                    'has_serial_tracking' => !empty($variantSpec['serial_prefix']),
                    'is_template' => false,
                    'parent_id' => $template->id,
                    'variant_signature' => $signature,
                    'status' => 'active',
                    'remarks' => $variantSpec['remarks'] ?? null,
                ], $summary, 'variant');

                foreach ($variantSpec['attributes'] as $attributeName => $value) {
                    $this->ensureVariantAttribute(
                        (int) $variant->id,
                        $this->attributeIds[$attributeName],
                        $this->attributeValueIds[$attributeName][$value]
                    );
                }
                $this->ensureVariantAttribute(
                    (int) $variant->id,
                    $this->attributeIds['Inventory Section'],
                    $this->attributeValueIds['Inventory Section'][$templateSection]
                );
                foreach ($variantSpec['extra_attributes'] ?? [] as $attributeName => $value) {
                    $this->ensureVariantAttribute(
                        (int) $variant->id,
                        $this->attributeIds[$attributeName],
                        $this->attributeValueIds[$attributeName][$value]
                    );
                }

                $this->ensureWarehouseStockRow((int) $variant->id);
                if (!empty($variantSpec['quantity'])) {
                    $this->seedOpeningStock($variant, $variantSpec, $summary);
                }
            }
        }
    }

    private function seedStandaloneProducts(array $plan, array &$summary): void
    {
        foreach ($plan['standalones'] as $standalone) {
            $categoryName = $this->sectionName($standalone['section']);
            $subCategoryId = $standalone['category'] === ''
                ? null
                : $this->subCategoryIds[$categoryName][$standalone['category']];
            $product = $this->ensureProduct([
                'name' => $standalone['name'],
                'product_code' => 'C2-' . strtoupper(substr(Str::slug($standalone['name']), 0, 40)),
                'price' => '0',
                'company_id' => $this->companyId,
                'category_id' => $this->categoryIds[$categoryName],
                'sub_category_id' => $subCategoryId,
                'unit_id' => $this->unitForProductName($standalone['name'])->id,
                'brand' => null,
                'warehouse_id' => $this->warehouseId,
                'item_type' => 'stockable',
                'track_inventory' => true,
                'has_serial_tracking' => false,
                'is_template' => false,
                'parent_id' => null,
                'variant_signature' => null,
                'status' => 'active',
                'remarks' => $standalone['remarks'],
            ], $summary, 'standalone');

            $sectionName = $this->sectionName($standalone['section']);
            $this->ensureVariantAttribute(
                (int) $product->id,
                $this->attributeIds['Inventory Section'],
                $this->attributeValueIds['Inventory Section'][$sectionName]
            );
            $this->ensureWarehouseStockRow((int) $product->id);
        }
    }

    private function ensureProduct(array $attributes, array &$summary, string $kind): Product
    {
        $summaryKey = [
            'template' => 'templates',
            'variant' => 'variants',
            'standalone' => 'standalone_products',
        ][$kind];
        $existing = Product::withoutGlobalScopes()
            ->where('company_id', $this->companyId)
            ->whereRaw('LOWER(name) = ?', [strtolower($attributes['name'])])
            ->first();

        if ($existing && (int) $existing->warehouse_id !== $this->warehouseId) {
            throw new RuntimeException(
                'Product name is already assigned outside C2 and will not be modified: ' . $attributes['name']
            );
        }

        if ($existing) {
            $attributes['product_code'] = $existing->product_code ?: $this->uniqueProductCode($attributes['product_code'], (int) $existing->id);
            $attributes['updated_at'] = now();
            DB::table('products')->where('id', $existing->id)->update($attributes);
            $summary[$summaryKey . '_reused']++;
            return Product::withoutGlobalScopes()->findOrFail($existing->id);
        }

        $attributes['product_code'] = $this->uniqueProductCode($attributes['product_code']);
        $attributes['created_at'] = now();
        $attributes['updated_at'] = now();
        $product = Product::withoutGlobalScopes()->create($attributes);
        $summary[$summaryKey . '_created']++;
        return $product;
    }

    private function uniqueProductCode(string $baseCode, ?int $ignoreProductId = null): string
    {
        $candidate = $baseCode;
        $suffix = 2;
        while (true) {
            $query = DB::table('products')->where('product_code', $candidate);
            if ($ignoreProductId !== null) {
                $query->where('id', '<>', $ignoreProductId);
            }
            if (!$query->exists()) {
                return $candidate;
            }
            $candidate = $baseCode . '-' . $suffix++;
        }
    }

    private function ensureVariantAttribute(int $productId, int $attributeId, int $valueId): void
    {
        $existing = DB::table('product_variant_attributes')
            ->where('product_id', $productId)
            ->where('attribute_id', $attributeId)
            ->first();
        if ($existing && (int) $existing->attribute_value_id === $valueId) {
            return;
        }

        $now = now();
        DB::table('product_variant_attributes')->updateOrInsert(
            [
                'product_id' => $productId,
                'attribute_id' => $attributeId,
            ],
            [
                'attribute_value_id' => $valueId,
                'created_at' => $existing ? $existing->created_at : $now,
                'updated_at' => $now,
            ]
        );
    }

    private function ensureWarehouseStockRow(int $productId): void
    {
        $exists = DB::table('inventory_product_warehouse')
            ->where('product_id', $productId)
            ->where('warehouse_id', $this->warehouseId)
            ->exists();
        if ($exists) {
            return;
        }

        $now = now();
        DB::table('inventory_product_warehouse')->insert([
            'product_id' => $productId,
            'warehouse_id' => $this->warehouseId,
            'current_stock' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private function seedOpeningStock(Product $variant, array $variantSpec, array &$summary): void
    {
        $quantity = (int) $variantSpec['quantity'];
        $serials = [];
        for ($serialNumber = 1; $serialNumber <= $quantity; $serialNumber++) {
            $serials[] = $variantSpec['serial_prefix'] . '-' . str_pad((string) $serialNumber, 2, '0', STR_PAD_LEFT);
        }

        $referenceNumber = 'C2-OPENING-' . $variant->product_code;
        $transactionExists = DB::table('inventory_transactions')
            ->where('transaction_type', 'opening')
            ->where('reference_number', $referenceNumber)
            ->where('product_id', $variant->id)
            ->where('warehouse_id', $this->warehouseId)
            ->exists();

        if ($transactionExists) {
            $summary['opening_stock_units_existing'] += $quantity;
            return;
        }

        $stock = DB::table('inventory_product_warehouse')
            ->where('product_id', $variant->id)
            ->where('warehouse_id', $this->warehouseId)
            ->value('current_stock');
        $existingSerials = DB::table('inventory_product_serials')
            ->where('product_id', $variant->id)
            ->whereIn('serial_number', $serials)
            ->count();

        if ((int) $stock > 0 || $existingSerials > 0) {
            $summary['opening_stock_conflicts']++;
            return;
        }

        StockManagerService::addStock(
            $this->companyId,
            (int) $variant->id,
            $this->warehouseId,
            $quantity,
            'opening',
            $referenceNumber,
            null,
            $variantSpec['remarks'],
            null,
            $serials
        );
        $summary['opening_stock_units_added'] += $quantity;
        $summary['opening_serials_added'] += count($serials);
    }

    private function enableInventoryFeatures(array &$summary): void
    {
        $features = [
            'enable_category_attributes' => true,
            'enable_product_variants' => true,
            'enable_decimal_quantities' => true,
            'enable_uom_conversions' => true,
        ];
        $settings = DB::table('inventory_settings')->where('company_id', $this->companyId)->first();
        $now = now();

        if (!$settings) {
            DB::table('inventory_settings')->insert($features + [
                'company_id' => $this->companyId,
                'inventory_opening_locked' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $summaryCount = count($features);
        } else {
            $updates = [];
            foreach ($features as $name => $enabled) {
                if (!(bool) $settings->{$name}) {
                    $updates[$name] = $enabled;
                }
            }
            $summaryCount = count($updates);
            if ($updates) {
                $updates['updated_at'] = $now;
                DB::table('inventory_settings')->where('id', $settings->id)->update($updates);
            }
        }

        $summary['settings_toggles_enabled'] = $summaryCount;
    }

    private function attributeDefinitions(): array
    {
        return [
            'Brand' => ['JBL' => 'JBL', '4 Acoustic' => '4ACOUSTIC', 'Generic' => 'GEN'],
            'Speaker Type' => [
                'Line Array' => 'LINEARRAY',
                'Subwoofer' => 'SUB',
                'Monitor' => 'MON',
                'Main' => 'MAIN',
                'Front Fill' => 'FRONTFILL',
                'Stage Monitor / Wedge' => 'WEDGE',
                'Drum Fill' => 'DRUMFILL',
                'Side Fill' => 'SIDEFILL',
            ],
            'Panel Type' => [
                'Indoor' => 'INDOOR',
                'Outdoor' => 'OUTDOOR',
                'Curved' => 'CURVED',
                'Transparent' => 'TRANSPARENT',
                'Floor' => 'FLOOR',
                'Banner / Mesh' => 'BANNERMESH',
            ],
            'Connectivity' => ['Wireless' => 'WIRELESS', 'Wired' => 'WIRED'],
            'Mic Type' => [
                'Handheld' => 'HANDHELD',
                'Headset' => 'HEADSET',
                'Lavalier' => 'LAVALIER',
                'Vocal' => 'VOCAL',
                'Instrument' => 'INSTRUMENT',
                'Podium / Gooseneck' => 'PODIUM',
                'Boundary / Conference' => 'BOUNDARY',
            ],
            'Fixture Mode' => [
                'Beam' => 'BEAM',
                'Spot' => 'SPOT',
                'Wash' => 'WASH',
                'Hybrid' => 'HYBRID',
                'LED' => 'LED',
            ],
            'Signal Type' => ['Digital' => 'DIGITAL', 'Analog' => 'ANALOG'],
            'Power Type' => ['Active' => 'ACTIVE', 'Passive' => 'PASSIVE'],
            'Stand Style' => ['Boom' => 'BOOM', 'Straight' => 'STRAIGHT'],
            'Truss Shape' => ['Straight' => 'STRAIGHT', 'Corner' => 'CORNER'],
            'Stand Grade' => ['Standard' => 'STANDARD', 'Heavy Duty' => 'HEAVY', 'Follow Spot' => 'FOLLOW'],
            'Vendor' => ['Audio Inn by Qazzafi' => 'AUDIOINN'],
            'Inventory Section' => [
                'Sound Inventory' => 'SOUND',
                'Light Inventory' => 'LIGHT',
                'SMD Inventory' => 'SMD',
            ],
        ];
    }

    private function attributeBindings(): array
    {
        return [
            'Brand' => ['category' => 'Sound Inventory', 'sub_category' => 'PA System'],
            'Speaker Type' => ['category' => 'Sound Inventory', 'sub_category' => 'PA System'],
            'Panel Type' => ['category' => 'SMD Inventory', 'sub_category' => 'LED Screen'],
            'Connectivity' => ['category' => 'Sound Inventory', 'sub_category' => 'Microphones'],
            'Mic Type' => ['category' => 'Sound Inventory', 'sub_category' => 'Microphones'],
            'Fixture Mode' => ['category' => 'Light Inventory', 'sub_category' => 'Moving Lights'],
            'Signal Type' => ['category' => 'Sound Inventory', 'sub_category' => 'Audio Mixer'],
            'Power Type' => ['category' => 'Sound Inventory', 'sub_category' => 'DI / Audio'],
            'Stand Style' => ['category' => 'Sound Inventory', 'sub_category' => 'Stands'],
            'Truss Shape' => ['category' => 'Light Inventory', 'sub_category' => 'Rigging'],
            'Stand Grade' => ['category' => 'Light Inventory', 'sub_category' => 'Stands'],
            'Vendor' => ['category' => 'Sound Inventory', 'sub_category' => 'PA System'],
            'Inventory Section' => [
                ['category' => 'Sound Inventory'],
                ['category' => 'Light Inventory'],
                ['category' => 'SMD Inventory'],
            ],
        ];
    }

    private function sectionNameForCategory(string $categoryName): string
    {
        $sections = [
            'Sound Inventory' => 'Sound Inventory',
            'Light Inventory' => 'Light Inventory',
            'SMD Inventory' => 'SMD Inventory',
        ];

        return $sections[$categoryName];
    }

    private function variantFamilies(): array
    {
        return [
            [
                'name' => 'PA Speaker',
                'sku' => 'C2-PA-SPEAKER',
                'category' => 'Sound Inventory',
                'sub_category' => 'PA System',
                'template_attributes' => ['Vendor' => 'Audio Inn by Qazzafi'],
                'variants' => [
                    ['label' => 'Generic / Line Array', 'attributes' => ['Brand' => 'Generic', 'Speaker Type' => 'Line Array'], 'extra_attributes' => ['Vendor' => 'Audio Inn by Qazzafi'], 'brand' => 'Generic', 'quantity' => 8, 'serial_prefix' => 'C2-LAS', 'remarks' => 'Vendor: Audio Inn by Qazzafi | total 8 hai'],
                    ['label' => 'Generic / Subwoofer', 'attributes' => ['Brand' => 'Generic', 'Speaker Type' => 'Subwoofer'], 'extra_attributes' => ['Vendor' => 'Audio Inn by Qazzafi'], 'brand' => 'Generic', 'quantity' => 2, 'serial_prefix' => 'C2-SUB', 'remarks' => 'Vendor: Audio Inn by Qazzafi | total 2 hai'],
                    ['label' => '4 Acoustic / Monitor', 'attributes' => ['Brand' => '4 Acoustic', 'Speaker Type' => 'Monitor'], 'extra_attributes' => ['Vendor' => 'Audio Inn by Qazzafi'], 'brand' => '4 Acoustic', 'quantity' => 8, 'serial_prefix' => 'C2-4AM', 'remarks' => 'Vendor: Audio Inn by Qazzafi | total 8 hai'],
                    ['label' => 'JBL / Monitor', 'attributes' => ['Brand' => 'JBL', 'Speaker Type' => 'Monitor'], 'extra_attributes' => ['Vendor' => 'Audio Inn by Qazzafi'], 'brand' => 'JBL', 'quantity' => 4, 'serial_prefix' => 'C2-JBL-MON', 'remarks' => 'Vendor: Audio Inn by Qazzafi | total 4 hai'],
                    ['label' => 'JBL / Main', 'attributes' => ['Brand' => 'JBL', 'Speaker Type' => 'Main'], 'extra_attributes' => ['Vendor' => 'Audio Inn by Qazzafi'], 'brand' => 'JBL', 'quantity' => 4, 'serial_prefix' => 'C2-JBL-MAIN', 'remarks' => 'Vendor: Audio Inn by Qazzafi | total 4 hai'],
                    ['label' => 'Generic / Front Fill', 'attributes' => ['Brand' => 'Generic', 'Speaker Type' => 'Front Fill'], 'brand' => 'Generic'],
                    ['label' => 'Generic / Stage Monitor / Wedge', 'attributes' => ['Brand' => 'Generic', 'Speaker Type' => 'Stage Monitor / Wedge'], 'brand' => 'Generic'],
                    ['label' => 'Generic / Drum Fill', 'attributes' => ['Brand' => 'Generic', 'Speaker Type' => 'Drum Fill'], 'brand' => 'Generic'],
                    ['label' => 'Generic / Side Fill', 'attributes' => ['Brand' => 'Generic', 'Speaker Type' => 'Side Fill'], 'brand' => 'Generic'],
                ],
            ],
            [
                'name' => 'LED Panel',
                'sku' => 'C2-LED-PANEL',
                'category' => 'SMD Inventory',
                'sub_category' => 'LED Screen',
                'variants' => [
                    ['label' => 'Indoor', 'attributes' => ['Panel Type' => 'Indoor']],
                    ['label' => 'Outdoor', 'attributes' => ['Panel Type' => 'Outdoor']],
                    ['label' => 'Curved', 'attributes' => ['Panel Type' => 'Curved']],
                    ['label' => 'Transparent', 'attributes' => ['Panel Type' => 'Transparent']],
                    ['label' => 'Floor', 'attributes' => ['Panel Type' => 'Floor']],
                    ['label' => 'Banner / Mesh', 'attributes' => ['Panel Type' => 'Banner / Mesh']],
                ],
            ],
            [
                'name' => 'Microphone',
                'sku' => 'C2-MICROPHONE',
                'category' => 'Sound Inventory',
                'sub_category' => 'Microphones',
                'variants' => [
                    ['label' => 'Wireless / Handheld', 'attributes' => ['Connectivity' => 'Wireless', 'Mic Type' => 'Handheld']],
                    ['label' => 'Wireless / Headset', 'attributes' => ['Connectivity' => 'Wireless', 'Mic Type' => 'Headset']],
                    ['label' => 'Wireless / Lavalier', 'attributes' => ['Connectivity' => 'Wireless', 'Mic Type' => 'Lavalier']],
                    ['label' => 'Wired / Vocal', 'attributes' => ['Connectivity' => 'Wired', 'Mic Type' => 'Vocal']],
                    ['label' => 'Wired / Instrument', 'attributes' => ['Connectivity' => 'Wired', 'Mic Type' => 'Instrument']],
                    ['label' => 'Wired / Podium / Gooseneck', 'attributes' => ['Connectivity' => 'Wired', 'Mic Type' => 'Podium / Gooseneck']],
                    ['label' => 'Wired / Boundary / Conference', 'attributes' => ['Connectivity' => 'Wired', 'Mic Type' => 'Boundary / Conference']],
                ],
            ],
            [
                'name' => 'Moving Head Light',
                'sku' => 'C2-MOVING-HEAD-LIGHT',
                'category' => 'Light Inventory',
                'sub_category' => 'Moving Lights',
                'variants' => [
                    ['label' => 'Beam', 'attributes' => ['Fixture Mode' => 'Beam']],
                    ['label' => 'Spot', 'attributes' => ['Fixture Mode' => 'Spot']],
                    ['label' => 'Wash', 'attributes' => ['Fixture Mode' => 'Wash']],
                    ['label' => 'Hybrid', 'attributes' => ['Fixture Mode' => 'Hybrid']],
                    ['label' => 'LED', 'attributes' => ['Fixture Mode' => 'LED']],
                ],
            ],
            [
                'name' => 'Mixing Console',
                'sku' => 'C2-MIXING-CONSOLE',
                'category' => 'Sound Inventory',
                'sub_category' => 'Audio Mixer',
                'variants' => [
                    ['label' => 'Digital', 'attributes' => ['Signal Type' => 'Digital']],
                    ['label' => 'Analog', 'attributes' => ['Signal Type' => 'Analog']],
                ],
            ],
            [
                'name' => 'Stage Box',
                'sku' => 'C2-STAGE-BOX',
                'category' => 'Sound Inventory',
                'sub_category' => 'Audio Mixer',
                'variants' => [
                    ['label' => 'Digital', 'attributes' => ['Signal Type' => 'Digital']],
                    ['label' => 'Analog', 'attributes' => ['Signal Type' => 'Analog']],
                ],
            ],
            [
                'name' => 'DI Box',
                'sku' => 'C2-DI-BOX',
                'category' => 'Sound Inventory',
                'sub_category' => 'DI / Audio',
                'variants' => [
                    ['label' => 'Active', 'attributes' => ['Power Type' => 'Active']],
                    ['label' => 'Passive', 'attributes' => ['Power Type' => 'Passive']],
                ],
            ],
            [
                'name' => 'Microphone Stand',
                'sku' => 'C2-MICROPHONE-STAND',
                'category' => 'Sound Inventory',
                'sub_category' => 'Stands',
                'variants' => [
                    ['label' => 'Boom', 'attributes' => ['Stand Style' => 'Boom']],
                    ['label' => 'Straight', 'attributes' => ['Stand Style' => 'Straight']],
                ],
            ],
            [
                'name' => 'Lighting Truss',
                'sku' => 'C2-LIGHTING-TRUSS',
                'category' => 'Light Inventory',
                'sub_category' => 'Rigging',
                'variants' => [
                    ['label' => 'Straight', 'attributes' => ['Truss Shape' => 'Straight']],
                    ['label' => 'Corner', 'attributes' => ['Truss Shape' => 'Corner']],
                ],
            ],
            [
                'name' => 'Lighting Stand',
                'sku' => 'C2-LIGHTING-STAND',
                'category' => 'Light Inventory',
                'sub_category' => 'Stands',
                'variants' => [
                    ['label' => 'Standard', 'attributes' => ['Stand Grade' => 'Standard']],
                    ['label' => 'Heavy Duty', 'attributes' => ['Stand Grade' => 'Heavy Duty']],
                    ['label' => 'Follow Spot', 'attributes' => ['Stand Grade' => 'Follow Spot']],
                ],
            ],
        ];
    }

    private function variantSourceNames(): array
    {
        $names = [
            'Front Fill Speaker',
            'Stage Monitor / Wedge',
            'Drum Fill Speaker',
            'Side Fill Speaker',
            'Digital Mixing Console',
            'Analog Mixing Console',
            'Digital Stage Box',
            'Analog Stage Box / Snake',
            'Wireless Handheld Microphone',
            'Wireless Headset Microphone',
            'Wireless Lavalier Microphone',
            'Wired Vocal Microphone',
            'Wired Instrument Microphone',
            'Podium / Gooseneck Microphone',
            'Boundary / Conference Microphone',
            'DI Box - Active',
            'DI Box - Passive',
            'Microphone Stand - Boom',
            'Microphone Stand - Straight',
            'Moving Head Beam',
            'Moving Head Spot',
            'Moving Head Wash',
            'Moving Head Hybrid',
            'LED Moving Head',
            'Lighting Truss - Straight',
            'Lighting Truss - Corner',
            'Lighting Stand',
            'Heavy Duty Lighting Stand',
            'Follow Spot Stand',
            'Indoor LED Panel',
            'Outdoor LED Panel',
            'Curved LED Panel',
            'Transparent LED Panel',
            'LED Floor Panel',
            'LED Banner / Mesh Panel',
        ];
        $keys = [];
        foreach ($names as $name) {
            $keys[$this->normalizeName($name)] = true;
        }

        return $keys;
    }

    private function isStockSpeakerSourceRow(string $name): bool
    {
        return (bool) preg_match(
            '/^(Line Array Speaker|Subwoofer Speaker|4 Acoustic Monitor Speaker|JBL Monitor Speaker|JBL Main Speaker)\s+\d+\s+\(Audio Inn by Qazzafi\)$/i',
            trim($name)
        );
    }

    private function sectionName(string $section): string
    {
        $names = [
            'SOUND INVENTORY' => 'Sound Inventory',
            'LIGHT INVENTORY' => 'Light Inventory',
            'SMD INVENTORY' => 'SMD Inventory',
        ];

        return $names[$section] ?? $section;
    }

    private function normalizeName(string $name): string
    {
        return strtolower(trim(preg_replace('/[^a-z0-9]+/i', ' ', trim($name)) ?? ''));
    }

    private function printSummary(array $summary): void
    {
        $this->newLine();
        $this->info($this->dryRun ? 'C2 MASTER INVENTORY SEED — DRY RUN' : 'C2 MASTER INVENTORY SEED SUMMARY');
        $this->table(
            ['Measure', 'Count / Value'],
            [
                ['Source rows read', $summary['source_rows_read']],
                ['Target warehouse', $summary['target_warehouse_name'] . ' (' . $summary['target_warehouse_action'] . ', ID ' . ($summary['target_warehouse_id'] ?? 'pending') . ')'],
                ['Warehouse identifier', $summary['warehouse_identifier']],
                ['Company ID / Pcs unit ID', $summary['company_id'] . ' / ' . $summary['unit_id']],
                ['Templates', $summary['templates_total']],
                ['Variants', $summary['variants_total']],
                ['Standalone catalog products', $summary['standalone_catalog_total']],
                ['Duplicate source rows deduplicated', $summary['duplicates_deduplicated']],
                ['Attributes missing / to create', $summary['attributes_to_create']],
                ['Attribute values missing / to create', $summary['attribute_values_to_create']],
                ['Category-attribute mappings missing / to create', $summary['category_mappings_to_create']],
                ['Unit types missing / to create', $summary['unit_types_to_create'] ? implode(', ', $summary['unit_types_to_create']) : '(none)'],
                ['Unit types created', $summary['unit_types_created']],
                ['Opening stock units (expected)', $summary['opening_stock_units_expected']],
                ['Opening serials (expected)', $summary['opening_serials_expected']],
                ['Existing C2 products to reuse', $summary['existing_c2_products_reused']],
                ['New products planned', $summary['new_products_planned']],
                ['Product-name conflicts outside C2', $summary['product_name_conflicts']],
                ['Templates created / reused', $summary['templates_created'] . ' / ' . $summary['templates_reused']],
                ['Variants created / reused', $summary['variants_created'] . ' / ' . $summary['variants_reused']],
                ['Standalone products created / reused', $summary['standalone_products_created'] . ' / ' . $summary['standalone_products_reused']],
                ['Opening stock units added / already present', $summary['opening_stock_units_added'] . ' / ' . $summary['opening_stock_units_existing']],
                ['Opening serials added', $summary['opening_serials_added']],
                ['Opening stock conflicts skipped', $summary['opening_stock_conflicts']],
                ['Inventory feature toggles enabled', $summary['settings_toggles_enabled']],
            ]
        );

        $unitRows = [];
        foreach ($summary['unit_assignment_counts'] as $unit => $count) {
            $unitRows[] = [$unit, $count];
        }
        $this->line('Name-based unit assignments for planned products:');
        $this->table(['Unit Type', 'Products'], $unitRows ?: [['(none)', 0]]);
    }
}
