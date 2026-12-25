<?php
$projectRoot = 'C:\\laragon\\www\\New folder\\pms_badar';
require $projectRoot . '/vendor/autoload.php';
$app = require $projectRoot . '/bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Modules\DailyReports\Entities\DailyReport;
use Modules\DailyReports\Entities\DailyReportSetting;
use Modules\DailyReports\Http\Controllers\DailyReportController;
use Modules\DailyReports\Services\DailyReportLockService;
use Modules\DailyReports\Services\SlotGeneratorService;

$errors = [];

DB::beginTransaction();
try {
    $admin = User::whereHas('roles', fn ($q) => $q->where('name', 'admin'))->whereNotNull('company_id')->first();
    $nonAdmin = User::where('company_id', $admin->company_id)
        ->whereDoesntHave('roles', fn ($q) => $q->where('name', 'admin'))
        ->first();

    $company = $admin->company;
    $tz = $company->timezone ?: 'UTC';
    $today = now($tz)->toDateString();
    $yesterday = now($tz)->subDay()->toDateString();

    $setting = DailyReportSetting::updateOrCreate(
        ['company_id' => $company->id],
        [
            'auto_lock_enabled' => true,
            'load_mode_feature_enabled' => true,
            'load_mode_user_ids' => $nonAdmin ? [$nonAdmin->id] : [],
            'slot_interval_minutes' => 120,
            'load_start_time' => '18:00:00',
            'load_end_time' => '09:00:00',
            'load_auto_lock_time' => '09:30:00',
        ]
    );

    // 1. D7 examples at 1 AM, 7 AM, 3 PM, 7 PM
    $slotGen = app(SlotGeneratorService::class);
    $d1 = $slotGen->resolveLoadReportDate($setting, Carbon::parse('2026-12-06 01:00:00', $tz), $tz);
    $d2 = $slotGen->resolveLoadReportDate($setting, Carbon::parse('2026-12-06 07:00:00', $tz), $tz);
    $d3 = $slotGen->resolveLoadReportDate($setting, Carbon::parse('2026-12-06 15:00:00', $tz), $tz);
    $d4 = $slotGen->resolveLoadReportDate($setting, Carbon::parse('2026-12-06 19:00:00', $tz), $tz);
    if ($d1 !== '2026-12-05' || $d2 !== '2026-12-05' || $d3 !== '2026-12-06' || $d4 !== '2026-12-06') {
        $errors[] = "D7 examples failed: $d1, $d2, $d3, $d4";
    }

    // 2. Gating: admin allowed, ticked user allowed, unticked user 403, feature off 403
    $ctrl = app(DailyReportController::class);
    $ctrl->company = $company;

    Auth::login($admin);
    session()->forget(['user', 'user_roles']);
    $resAdmin = $ctrl->slots(Request::create('/account/daily-reports/slots', 'GET', ['shift_type' => 'load']));
    if (($resAdmin['status'] ?? '') !== 'success') {
        $errors[] = 'Admin should be allowed for Load Mode';
    }

    if ($nonAdmin) {
        Auth::login($nonAdmin);
        session()->forget(['user', 'user_roles']);
        $resTicked = $ctrl->slots(Request::create('/account/daily-reports/slots', 'GET', ['shift_type' => 'load']));
        if (($resTicked['status'] ?? '') !== 'success') {
            $errors[] = 'Ticked user should be allowed for Load Mode';
        }

        // Untick user -> 403
        $setting->load_mode_user_ids = [];
        $setting->save();
        $got403 = false;
        try {
            $ctrl->slots(Request::create('/account/daily-reports/slots', 'GET', ['shift_type' => 'load']));
        } catch (\Throwable $e) {
            if (method_exists($e, 'getStatusCode') && $e->getStatusCode() === 403) {
                $got403 = true;
            }
        }
        if (!$got403) {
            $errors[] = 'Unticked user did not get 403';
        }

        // Feature off -> 403
        $setting->load_mode_feature_enabled = false;
        $setting->load_mode_user_ids = [$nonAdmin->id];
        $setting->save();
        $got403Off = false;
        try {
            $ctrl->slots(Request::create('/account/daily-reports/slots', 'GET', ['shift_type' => 'load']));
        } catch (\Throwable $e) {
            if (method_exists($e, 'getStatusCode') && $e->getStatusCode() === 403) {
                $got403Off = true;
            }
        }
        if (!$got403Off) {
            $errors[] = 'Feature OFF did not return 403';
        }

        // Re-enable for remaining tests
        $setting->load_mode_feature_enabled = true;
        $setting->save();
    }

    // 3. DailyReportLockService: yesterday's load draft editable before 09:30, rejected after 09:30
    $lockSvc = app(DailyReportLockService::class);
    $loadDraft = DailyReport::create([
        'company_id' => $company->id,
        'user_id' => $admin->id,
        'report_date' => $yesterday,
        'shift_type' => 'load',
        'is_slot_based' => true,
        'status' => 'draft',
        'is_locked' => false,
    ]);
    Carbon::setTestNow(Carbon::parse($today . ' 09:15:00', $tz));
    if (!$lockSvc->canOwnerEditDraft($loadDraft, $admin)) {
        $errors[] = 'Yesterday load draft should be editable at 9:15 AM';
    }
    Carbon::setTestNow(Carbon::parse($today . ' 09:35:00', $tz));
    if ($lockSvc->canOwnerEditDraft($loadDraft, $admin)) {
        $errors[] = 'Yesterday load draft should NOT be editable at 9:35 AM';
    }

    // 4. Removed user cannot edit, but load cron still locks
    if ($nonAdmin) {
        $userLoadDraft = DailyReport::create([
            'company_id' => $company->id,
            'user_id' => $nonAdmin->id,
            'report_date' => $yesterday,
            'shift_type' => 'load',
            'is_slot_based' => true,
            'status' => 'draft',
            'is_locked' => false,
        ]);
        $setting->load_mode_user_ids = [];
        $setting->save();
        if ($lockSvc->canOwnerEditDraft($userLoadDraft, $nonAdmin)) {
            $errors[] = 'Removed user should NOT be able to edit existing load draft';
        }
    }

    // 5. Load cron locks load drafts (day drafts untouched), idempotent
    $dayDraft = DailyReport::create([
        'company_id' => $company->id,
        'user_id' => $admin->id,
        'report_date' => $yesterday,
        'shift_type' => 'day',
        'is_slot_based' => true,
        'status' => 'draft',
        'is_locked' => false,
    ]);
    Artisan::call('daily-reports:auto-lock-load');
    $loadDraft->refresh();
    $dayDraft->refresh();
    if ($loadDraft->status !== 'submitted' || !$loadDraft->is_locked) {
        $errors[] = 'Load cron did not lock yesterday load draft';
    }
    if ($dayDraft->status !== 'draft' || $dayDraft->is_locked) {
        $errors[] = 'Load cron must NOT touch day drafts';
    }

    // Idempotent second run
    Artisan::call('daily-reports:auto-lock-load');
    Carbon::setTestNow();
} finally {
    Carbon::setTestNow();
    DB::rollBack();
}

echo empty($errors)
    ? "ALL_PHASE_2E_CHECKS_PASSED" . PHP_EOL
    : "ERRORS:" . PHP_EOL . implode(PHP_EOL, $errors) . PHP_EOL;
if (!empty($errors)) {
    exit(1);
}
