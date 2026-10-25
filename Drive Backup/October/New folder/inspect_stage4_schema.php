<?php

require 'vendor/autoload.php';
$app = require_once 'bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use Illuminate\Support\Facades\DB;

$stage4Tables = [
    'procurement_rfqs',
    'procurement_rfq_items',
    'procurement_rfq_vendors',
    'procurement_vendor_quotations',
    'procurement_quotation_items',
];

foreach ($stage4Tables as $table) {
    echo "=== {$table} ===\n";
    $columns = DB::select("DESCRIBE {$table}");
    foreach ($columns as $c) {
        echo "  {$c->Field} ({$c->Type}) " . ($c->Null === 'YES' ? 'NULL' : 'NOT NULL') . " default: {$c->Default}\n";
    }
    echo "\n";
}
