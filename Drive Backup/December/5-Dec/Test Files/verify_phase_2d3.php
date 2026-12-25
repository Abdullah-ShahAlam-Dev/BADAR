<?php
$projectRoot = 'C:\\laragon\\www\\New folder\\pms_badar';
require $projectRoot . '/vendor/autoload.php';
$app = require $projectRoot . '/bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Modules\DailyReports\Entities\DailyReport;
use Modules\DailyReports\Entities\DailyReportSetting;
use Modules\DailyReports\Entities\DailyReportSlot;
use Modules\DailyReports\Entities\DailyReportSlotActivity;
use Modules\DailyReports\Http\Controllers\DailyReportController;

$errors = [];

DB::beginTransaction();
try {
    $user = User::whereHas('roles', fn ($q) => $q->where('name', 'admin'))->whereNotNull('company_id')->first()
        ?? User::whereNotNull('company_id')->first();
    Auth::login($user);
    $company = $user->company;
    $tz = $company->timezone ?: 'UTC';
    $today = now($tz)->toDateString();

    DailyReport::withoutGlobalScopes()->where('user_id', $user->id)->where('report_date', $today)->delete();
    DailyReportSetting::updateOrCreate(
        ['company_id' => $company->id],
        ['auto_lock_enabled' => false, 'slot_interval_minutes' => 120, 'day_start_time' => '09:00:00', 'day_end_time' => '18:00:00', 'break_start_time' => '13:00:00', 'break_end_time' => '14:00:00']
    );

    $ctrl = app(DailyReportController::class);
    $ctrl->company = $company;

    // (a) Legacy report show()
    $legacy = DailyReport::create([
        'company_id' => $company->id,
        'user_id' => $user->id,
        'report_date' => now($tz)->subDays(3)->toDateString(),
        'shift_type' => 'day',
        'is_slot_based' => false,
        'summary' => '<p>Legacy work summary</p>',
        'status' => 'submitted',
        'is_locked' => true,
    ]);
    $reqAjax = Request::create('/account/daily-reports/' . $legacy->id, 'GET');
    $reqAjax->headers->set('X-Requested-With', 'XMLHttpRequest');
    app()->instance('request', $reqAjax);
    $resLegacyShow = $ctrl->show($legacy->id);
    if (!str_contains($resLegacyShow['html'] ?? '', 'Legacy work summary')) {
        $errors[] = 'Legacy show() did not render summary';
    }

    // (b) Slot draft + (d) break-time activity
    $slotReport = DailyReport::create([
        'company_id' => $company->id,
        'user_id' => $user->id,
        'report_date' => $today,
        'shift_type' => 'day',
        'is_slot_based' => true,
        'status' => 'draft',
        'is_locked' => false,
    ]);
    $slot1 = DailyReportSlot::create([
        'daily_report_id' => $slotReport->id,
        'company_id' => $company->id,
        'user_id' => $user->id,
        'report_date' => $today,
        'shift_type' => 'day',
        'slot_start_utc' => \Carbon\Carbon::parse($today . ' 09:00:00', $tz)->utc(),
        'slot_end_utc' => \Carbon\Carbon::parse($today . ' 11:00:00', $tz)->utc(),
        'slot_label' => '09:00 AM - 11:00 AM',
        'sort_order' => 1,
        'work_notes' => '<p>Slot 1 draft work</p>',
        'status' => 'draft',
    ]);
    DailyReportSlot::create([
        'daily_report_id' => $slotReport->id,
        'company_id' => $company->id,
        'user_id' => $user->id,
        'report_date' => $today,
        'shift_type' => 'day',
        'slot_start_utc' => \Carbon\Carbon::parse($today . ' 14:00:00', $tz)->utc(),
        'slot_end_utc' => \Carbon\Carbon::parse($today . ' 16:00:00', $tz)->utc(),
        'slot_label' => '02:00 PM - 04:00 PM',
        'sort_order' => 2,
        'work_notes' => null,
        'status' => 'draft',
    ]);

    $resDraftShow = $ctrl->show($slotReport->id);
    if (!str_contains($resDraftShow['html'] ?? '', 'Slot 1 draft work')) {
        $errors[] = 'Slot draft show() did not render slot work_notes';
    }

    // (c) Submitted slot report (snapshot path + break-time activity)
    $slotReport->status = 'submitted';
    $slotReport->is_locked = true;
    $slotReport->save();
    DailyReportSlotActivity::create([
        'daily_report_id' => $slotReport->id,
        'daily_report_slot_id' => null,
        'source_type' => 'task_comment',
        'source_id' => 999999,
        'title' => 'Lunch Break Task',
        'details' => 'Commented during break',
        'activity_at_utc' => \Carbon\Carbon::parse($today . ' 13:30:00', $tz)->utc(),
        'is_break_time' => true,
    ]);
    $resSnapShow = $ctrl->show($slotReport->id);
    if (!str_contains($resSnapShow['html'] ?? '', 'Lunch Break Task')) {
        $errors[] = 'Submitted slot show() did not render break-time snapshot activity';
    }

    // index() withCount check (Slots filled 1/2)
    $reqIndex = Request::create('/account/daily-reports', 'GET');
    app()->instance('request', $reqIndex);
    $viewIndex = $ctrl->index();
    $indexData = $viewIndex->getData();
    $foundSlotReport = collect($indexData['reports']->items())->firstWhere('id', $slotReport->id);
    if (!$foundSlotReport || (int) $foundSlotReport->filled_slots_count !== 1 || (int) $foundSlotReport->total_slots_count !== 2) {
        $errors[] = 'index() withCount did not return filled=1, total=2';
    }
} finally {
    DB::rollBack();
}

echo empty($errors)
    ? "ALL_PHASE_2D3_CHECKS_PASSED" . PHP_EOL
    : "ERRORS:" . PHP_EOL . implode(PHP_EOL, $errors) . PHP_EOL;
if (!empty($errors)) {
    exit(1);
}
