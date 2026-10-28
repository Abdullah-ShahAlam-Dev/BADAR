<?php

require 'vendor/autoload.php';
$app = require_once 'bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use Illuminate\Support\Facades\DB;

foreach (['procurement_approval_logs', 'procurement_approval_matrices', 'procurement_document_files'] as $table) {
    echo "=== {$table} ===\n";
    foreach (DB::select("DESCRIBE {$table}") as $c) {
        if (str_contains($c->Field, 'type')) {
            echo "  {$c->Field}: {$c->Type}\n";
        }
    }
}
