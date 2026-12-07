<?php
/**
 * Phase 2A Verification Script (Run from project root: php "<path>/verify_phase_2a.php")
 * Note: Kept outside project root per developer instruction.
 */
$projectRoot = 'C:\\wamp64\\www\\pms_badar';
require $projectRoot . '/vendor/autoload.php';
$app = require $projectRoot . '/bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\DailyReports\Entities\DailyReport;
use Modules\DailyReports\Services\DailyReportEnforcementService;
use Modules\DailyReports\Services\DailyReportLockService;

$errors = [];

foreach ([
    'daily_report_settings' => ['load_mode_feature_enabled', 'slot_interval_minutes', 'pending_interval_minutes', 'effective_from', 'day_start_time', 'day_end_time', 'break_start_time', 'break_end_time', 'load_start_time', 'load_end_time', 'load_auto_lock_time'],
    'daily_reports' => ['shift_type', 'is_slot_based'],
    'daily_report_slots' => ['id', 'daily_report_id', 'company_id', 'user_id', 'report_date', 'shift_type', 'slot_start_utc', 'slot_end_utc', 'slot_label', 'sort_order', 'work_notes', 'status', 'last_saved_at'],
    'daily_report_slot_activities' => ['id', 'daily_report_id', 'daily_report_slot_id', 'source_type', 'source_id', 'title', 'details', 'activity_at_utc', 'is_break_time'],
] as $table => $cols) {
    if (!Schema::hasTable($table)) {
        $errors[] = "Missing table: $table";
        continue;
    }
    foreach ($cols as $col) {
        if (!Schema::hasColumn($table, $col)) {
            $errors[] = "Missing column: $table.$col";
        }
    }
}

$total = DailyReport::withoutGlobalScopes()->count();
$dayCount = DailyReport::withoutGlobalScopes()->where('shift_type', 'day')->count();
if ($total !== $dayCount) {
    $errors[] = "Shift count mismatch: total=$total, day=$dayCount";
}

app(DailyReportLockService::class);
app(DailyReportEnforcementService::class);

echo empty($errors)
    ? "ALL_PHASE_2A_CHECKS_PASSED (total_reports=$total, day_reports=$dayCount)" . PHP_EOL
    : "ERRORS:" . PHP_EOL . implode(PHP_EOL, $errors) . PHP_EOL;
