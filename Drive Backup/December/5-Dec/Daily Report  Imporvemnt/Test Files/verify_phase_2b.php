<?php
/**
 * Phase 2B Verification Script (Kept outside project root in Test Files/)
 */
$projectRoot = 'C:\\wamp64\\www\\pms_badar';
require $projectRoot . '/vendor/autoload.php';
$app = require $projectRoot . '/bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use Carbon\Carbon;
use Illuminate\Support\Facades\Schema;
use Modules\DailyReports\Entities\DailyReportSetting;
use Modules\DailyReports\Services\SlotGeneratorService;

$errors = [];

if (!Schema::hasColumn('daily_report_settings', 'load_mode_user_ids')) {
    $errors[] = 'Missing column daily_report_settings.load_mode_user_ids';
}

$svc = app(SlotGeneratorService::class);
$tz = \App\Models\Company::value('timezone') ?: 'UTC';

// 1. Test 2h Day with 1-2 PM break -> 4 slots: 9-11, 11-1, 2-4, 4-6
$setting = new DailyReportSetting([
    'slot_interval_minutes' => 120,
    'day_start_time' => '09:00:00',
    'day_end_time' => '18:00:00',
    'break_start_time' => '13:00:00',
    'break_end_time' => '14:00:00',
    'load_start_time' => '18:00:00',
    'load_end_time' => '09:00:00',
]);

$day2h = $svc->computeWindows('2026-12-07', 'day', $setting, $tz);
if (count($day2h) !== 4) {
    $errors[] = 'Expected 4 slots for 2h day with break, got ' . count($day2h);
}

// 2. Test 2h Day WITHOUT break -> 5 slots (last 5-6 PM)
$settingNoBreak = clone $setting;
$settingNoBreak->break_start_time = null;
$settingNoBreak->break_end_time = null;
$day2hNoBreak = $svc->computeWindows('2026-12-07', 'day', $settingNoBreak, $tz);
if (count($day2hNoBreak) !== 5 || $day2hNoBreak[4]['slot_label'] !== '5:00 PM - 6:00 PM') {
    $errors[] = 'Expected 5 slots ending 5:00 PM - 6:00 PM without break';
}

// 3. Test 2h Load (6 PM - 9 AM next day) -> 8 slots (last 8-9 AM)
$load2h = $svc->computeWindows('2026-12-07', 'load', $setting, $tz);
if (count($load2h) !== 8 || $load2h[7]['slot_label'] !== '8:00 AM - 9:00 AM') {
    $errors[] = 'Expected 8 slots ending 8:00 AM - 9:00 AM for 2h load';
}

// 4. Test 4 D7 Load date-attribution examples
$ex1 = $svc->resolveLoadReportDate($setting, Carbon::parse('2026-12-06 01:00:00', $tz), $tz);
$ex2 = $svc->resolveLoadReportDate($setting, Carbon::parse('2026-12-06 07:00:00', $tz), $tz);
$ex3 = $svc->resolveLoadReportDate($setting, Carbon::parse('2026-12-06 15:00:00', $tz), $tz);
$ex4 = $svc->resolveLoadReportDate($setting, Carbon::parse('2026-12-06 19:00:00', $tz), $tz);
if ($ex1 !== '2026-12-05' || $ex2 !== '2026-12-05' || $ex3 !== '2026-12-06' || $ex4 !== '2026-12-06') {
    $errors[] = "D7 Load date mismatch: $ex1, $ex2, $ex3, $ex4";
}

// 5. Test D8 effective interval read-only resolution
$settingD8 = new DailyReportSetting([
    'slot_interval_minutes' => 120,
    'pending_interval_minutes' => 60,
    'effective_from' => '2026-12-08',
]);
if ($svc->getEffectiveIntervalMinutes($settingD8, '2026-12-07') !== 120) {
    $errors[] = 'D8 today should remain 120';
}
if ($svc->getEffectiveIntervalMinutes($settingD8, '2026-12-08') !== 60) {
    $errors[] = 'D8 effective date should become 60';
}

if (empty($errors)) {
    echo "ALL_PHASE_2B_CHECKS_PASSED (day2h=" . count($day2h) . ", day2hNoBreak=" . count($day2hNoBreak) . ", load2h=" . count($load2h) . ")" . PHP_EOL;
} else {
    echo "ERRORS:" . PHP_EOL . implode(PHP_EOL, $errors) . PHP_EOL;
    exit(1);
}
