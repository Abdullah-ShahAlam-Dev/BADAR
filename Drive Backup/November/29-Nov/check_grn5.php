<?php
require_once 'c:/laragon/www/New folder/pms_badar/vendor/autoload.php';
$app = require_once 'c:/laragon/www/New folder/pms_badar/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

$grn = Modules\Procurement\Entities\ProcurementGrn::find(5);
echo "GRN 5 Status: " . ($grn ? $grn->status : 'NOT FOUND') . PHP_EOL;
echo "QC Count for GRN 5: " . Modules\Procurement\Entities\ProcurementQualityInspection::where('grn_id', 5)->count() . PHP_EOL;
