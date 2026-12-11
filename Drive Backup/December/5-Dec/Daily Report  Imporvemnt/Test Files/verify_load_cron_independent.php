<?php
$projectRoot = 'C:\\wamp64\\www\\pms_badar';
require $projectRoot . '/vendor/autoload.php';
$app = require $projectRoot . '/bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Modules\DailyReports\Entities\DailyReport;
use Modules\DailyReports\Entities\DailyReportSetting;

$errors = [];

DB::beginTransaction();
try {
    $admin = User::whereHas('roles', fn ($q) => $q->where('name', 'admin'))->whereNotNull('company_id')->first();
    $company = $admin->company;
    $tz = $company->timezone ?: 'UTC';
    $today = now($tz)->toDateString();
    $yesterday = now($tz)->subDay()->toDateString();

    DailyReportSetting::updateOrCreate(
        ['company_id' => $company->id],
        [
            'auto_lock_enabled' => false,
            'load_mode_feature_enabled' => false,
            'load_auto_lock_time' => '09:30:00',
        ]
    );

    $loadDraft = DailyReport::create([
        'company_id' => $company->id,
        'user_id' => $admin->id,
        'report_date' => $yesterday,
        'shift_type' => 'load',
        'is_slot_based' => true,
        'status' => 'draft',
        'is_locked' => false,
    ]);

    $dayDraft = DailyReport::create([
        'company_id' => $company->id,
        'user_id' => $admin->id,
        'report_date' => $yesterday,
        'shift_type' => 'day',
        'is_slot_based' => true,
        'status' => 'draft',
        'is_locked' => false,
    ]);

    Carbon::setTestNow(Carbon::parse($today . ' 09:35:00', $tz));
    Artisan::call('daily-reports:auto-lock-load');

    $loadDraft->refresh();
    $dayDraft->refresh();

    if ($loadDraft->status !== 'submitted' || !$loadDraft->is_locked) {
        $errors[] = 'Load draft was NOT locked when both checkboxes were OFF';
    }
    if ($dayDraft->status !== 'draft' || $dayDraft->is_locked) {
        $errors[] = 'Day draft was touched by load cron';
    }
} finally {
    Carbon::setTestNow();
    DB::rollBack();
}

echo empty($errors)
    ? "LOAD_CRON_INDEPENDENT_TEST_PASSED" . PHP_EOL
    : "ERRORS:" . PHP_EOL . implode(PHP_EOL, $errors) . PHP_EOL;
if (!empty($errors)) {
    exit(1);
}
