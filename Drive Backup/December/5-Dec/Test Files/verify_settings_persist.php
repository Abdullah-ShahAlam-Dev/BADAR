<?php
require 'C:\\laragon\\www\\New folder\\pms_badar\\vendor\\autoload.php';
$app = require 'C:\\laragon\\www\\New folder\\pms_badar\\bootstrap\\app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Modules\DailyReports\Entities\DailyReportSetting;
use Modules\DailyReports\Http\Controllers\DailyReportSettingController;

DB::beginTransaction();
try {
    $admin = User::whereHas('roles', fn ($q) => $q->where('name', 'admin'))->whereNotNull('company_id')->first();
    Auth::login($admin);
    $ctrl = app(DailyReportSettingController::class);

    $req = Request::create('/account/daily-report-settings', 'POST', [
        'reporter_ids' => ['1', '2', '3'],
        'auto_lock_enabled' => '1',
        'load_mode_feature_enabled' => '1',
        'load_mode_user_ids' => ['4', '5'],
        'slot_interval_minutes' => '120',
        'day_start_time' => '09:00 AM',
        'day_end_time' => '06:00 PM',
        'break_start_time' => '01:00 PM',
        'break_end_time' => '02:00 PM',
        'load_start_time' => '06:00 PM',
        'load_end_time' => '09:00 AM',
        'load_auto_lock_time' => '09:30 AM',
    ]);
    $res = $ctrl->store($req);
    $setting = DailyReportSetting::where('company_id', $admin->company_id)->first();
    echo 'status=' . ($res['status'] ?? 'err')
        . ' | reporter_ids=' . json_encode($setting->reporter_ids)
        . ' | load_mode_user_ids=' . json_encode($setting->load_mode_user_ids) . PHP_EOL;
} finally {
    DB::rollBack();
}
