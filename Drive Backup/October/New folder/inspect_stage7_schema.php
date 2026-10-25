<?php

require 'vendor/autoload.php';
$app = require_once 'bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use Illuminate\Support\Facades\DB;

$tables = [
    'procurement_grns',
    'procurement_grn_items',
    'procurement_quality_inspections',
    'procurement_inspection_items',
];

foreach ($tables as $t) {
    echo "=== {$t} ===\n";
    foreach (DB::select("DESCRIBE {$t}") as $c) {
        echo "  {$c->Field} ({$c->Type}) " . ($c->Null === 'YES' ? 'NULL' : 'NOT NULL') . " default: {$c->Default}\n";
    }
    echo "\n";
}
