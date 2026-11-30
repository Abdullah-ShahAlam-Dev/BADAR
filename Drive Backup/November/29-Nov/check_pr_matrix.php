<?php
require_once 'c:/laragon/www/New folder/pms_badar/vendor/autoload.php';
$app = require_once 'c:/laragon/www/New folder/pms_badar/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

$rows = DB::table('procurement_approval_matrices')->where('document_type', 'pr')->get();
foreach ($rows as $r) {
    $roleName = $r->approver_role_id ? (DB::table('roles')->where('id', $r->approver_role_id)->value('name') ?? $r->approver_role_id) : 'Any Approver/HOD';
    $userName = $r->approver_user_id ? (DB::table('users')->where('id', $r->approver_user_id)->value('name') ?? $r->approver_user_id) : 'Any';
    $max = $r->max_amount ? ('Rs ' . $r->max_amount) : 'Unlimited';
    echo "PR Rule ID: {$r->id} | Step: {$r->step_order} | Amount: Rs {$r->min_amount} to {$max} | Required Role: {$roleName} | User: {$userName}" . PHP_EOL;
}
