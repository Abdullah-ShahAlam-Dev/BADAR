<?php

require 'vendor/autoload.php';
$app = require_once 'bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

echo "inventory_warehouses: " . (Schema::hasTable('inventory_warehouses') ? 'EXISTS' : 'MISSING') . "\n";
if (Schema::hasTable('inventory_warehouses')) {
    foreach (DB::select('DESCRIBE inventory_warehouses') as $c) {
        echo "  {$c->Field} ({$c->Type})\n";
    }
    $wh = DB::table('inventory_warehouses')->get();
    echo "Count: " . $wh->count() . "\n";
    foreach ($wh as $w) {
        echo "  ID: {$w->id} - " . ($w->name ?? $w->warehouse_name ?? 'N/A') . "\n";
    }
}
