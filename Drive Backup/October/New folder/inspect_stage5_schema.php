<?php

require 'vendor/autoload.php';
$app = require_once 'bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use Illuminate\Support\Facades\DB;

foreach (['procurement_comparative_statements', 'procurement_cs_items'] as $table) {
    echo "=== {$table} ===\n";
    $columns = DB::select("DESCRIBE {$table}");
    foreach ($columns as $c) {
        echo "  {$c->Field} ({$c->Type}) " . ($c->Null === 'YES' ? 'NULL' : 'NOT NULL') . " default: {$c->Default}\n";
    }
    echo "\n";
}
