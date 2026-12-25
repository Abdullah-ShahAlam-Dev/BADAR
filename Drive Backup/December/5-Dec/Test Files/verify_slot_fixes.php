<?php
$projectRoot = 'C:\\laragon\\www\\New folder\\pms_badar';
require $projectRoot . '/vendor/autoload.php';
$app = require $projectRoot . '/bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Modules\DailyReports\Entities\DailyReportSetting;
use Modules\DailyReports\Http\Controllers\DailyReportController;

$errors = [];

DB::beginTransaction();
try {
    $user = User::whereHas('roles', fn ($q) => $q->where('name', 'admin'))->whereNotNull('company_id')->first()
        ?? User::whereNotNull('company_id')->first();
    Auth::login($user);
    $company = $user->company;
    $company->time_format = 'H:i';
    $company->save();
    session()->forget('company');

    $tz = $company->timezone ?: 'UTC';
    $today = now($tz)->toDateString();
    $ctrl = app(DailyReportController::class);
    $ctrl->company = $company;

    foreach ([60, 120, 180, 240] as $interval) {
        DailyReportSetting::updateOrCreate(
            ['company_id' => $company->id],
            [
                'slot_interval_minutes' => $interval,
                'pending_interval_minutes' => null,
                'effective_from' => null,
                'day_start_time' => '09:00:00',
                'day_end_time' => '18:00:00',
                'break_start_time' => '13:00:00',
                'break_end_time' => '14:00:00',
            ]
        );
        $res = $ctrl->slots(Request::create('/account/daily-reports/slots', 'GET', ['report_date' => $today, 'shift_type' => 'day']));
        if (empty($res['break_window']['start_utc']) || empty($res['break_window']['end_utc'])) {
            $errors[] = "Missing break_window start_utc/end_utc for interval $interval";
        }
        $firstLabel = $res['slots'][0]['slot_label'] ?? '';
        if (str_contains($firstLabel, 'AM') || str_contains($firstLabel, 'PM')) {
            $errors[] = "Expected 24h format for interval $interval, got: $firstLabel";
        }
    }
} finally {
    DB::rollBack();
}

echo empty($errors)
    ? "ALL_6_FIXES_VERIFIED" . PHP_EOL
    : "ERRORS:" . PHP_EOL . implode(PHP_EOL, $errors) . PHP_EOL;
if (!empty($errors)) {
    exit(1);
}
