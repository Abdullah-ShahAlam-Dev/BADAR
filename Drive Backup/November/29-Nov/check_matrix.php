<?php

require_once 'c:/laragon/www/New folder/pms_badar/vendor/autoload.php';
$app = require_once 'c:/laragon/www/New folder/pms_badar/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

$company = App\Models\Company::first();
$companyId = $company ? $company->id : 1;
$steps = DB::table('procurement_approval_matrices')->get();
echo 'Total Matrix Rows in DB: ' . $steps->count() . PHP_EOL;
foreach ($steps as $s) {
    echo 'ID=' . $s->id . ', doc_type=' . $s->document_type . ', step=' . $s->step_order . ', min_amt=' . ($s->min_amount ?? 'null') . ', max_amt=' . ($s->max_amount ?? 'null') . ', approver_user_id=' . ($s->approver_user_id ?? 'null') . ', approver_role_id=' . ($s->approver_role_id ?? 'null') . PHP_EOL;
}
