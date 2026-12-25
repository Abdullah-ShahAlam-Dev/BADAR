<?php
$projectRoot = 'C:\\laragon\\www\\New folder\\pms_badar';
require $projectRoot . '/vendor/autoload.php';
$app = require $projectRoot . '/bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Modules\DailyReports\Entities\DailyReport;
use Modules\DailyReports\Entities\DailyReportSlot;
use Modules\DailyReports\Http\Controllers\DailyReportController;

$errors = [];

DB::beginTransaction();
try {
    $admin = User::whereHas('roles', fn ($q) => $q->where('name', 'admin'))->whereNotNull('company_id')->first();
    $employee = User::where('company_id', $admin->company_id)
        ->whereDoesntHave('roles', fn ($q) => $q->where('name', 'admin'))
        ->first();

    $company = $admin->company;
    $tz = $company->timezone ?: 'UTC';
    $pastDate = now($tz)->subDays(2)->toDateString();

    $submittedAt = now()->subDays(2);
    $report = DailyReport::create([
        'company_id' => $company->id,
        'user_id' => $employee->id,
        'report_date' => $pastDate,
        'shift_type' => 'day',
        'is_slot_based' => true,
        'status' => 'submitted',
        'is_locked' => true,
        'locked_at' => $submittedAt,
        'submitted_at' => $submittedAt,
    ]);

    $slotStartUtc = Carbon::parse($pastDate . ' 09:00:00', $tz)->utc();
    $slot = DailyReportSlot::create([
        'daily_report_id' => $report->id,
        'company_id' => $company->id,
        'user_id' => $employee->id,
        'report_date' => $pastDate,
        'shift_type' => 'day',
        'slot_start_utc' => $slotStartUtc,
        'slot_end_utc' => $slotStartUtc->copy()->addHours(2),
        'slot_label' => '09:00 AM - 11:00 AM',
        'sort_order' => 1,
        'work_notes' => '<p>Original work</p>',
        'status' => 'submitted',
    ]);

    $ctrl = app(DailyReportController::class);
    $ctrl->company = $company;

    // 1. Admin edits submitted past-date slot report -> works, status/is_locked/submitted_at unchanged
    Auth::login($admin);
    session()->forget(['user', 'user_roles']);
    $reqAjax = Request::create('/account/daily-reports/' . $report->id . '/edit', 'GET');
    $reqAjax->headers->set('X-Requested-With', 'XMLHttpRequest');
    app()->instance('request', $reqAjax);
    $resAdminEdit = $ctrl->edit($report->id);
    if (!str_contains($resAdminEdit['html'] ?? '', 'data-can-edit-rbac="1"')) {
        $errors[] = 'Admin edit() did not pass data-can-edit-rbac="1"';
    }

    $resAdminSave = $ctrl->slotSave(Request::create('/account/daily-reports/slot-save', 'POST', [
        'report_id' => $report->id,
        'report_date' => $pastDate,
        'shift_type' => 'day',
        'slot_start_utc' => $slotStartUtc->toIso8601String(),
        'work_notes' => '<p>Admin corrected</p>',
    ]));
    $slot->refresh();
    $report->refresh();
    if (($resAdminSave['status'] ?? '') !== 'success' || !str_contains($slot->work_notes, 'Admin corrected')) {
        $errors[] = 'Admin could not update submitted slot work_notes';
    }
    if ($report->status !== 'submitted' || !$report->is_locked || $report->submitted_at->timestamp !== $submittedAt->timestamp) {
        $errors[] = 'Admin edit must NOT alter status, is_locked, or submitted_at';
    }

    // 2. Owner without edit_daily_report permission on locked report gets 409
    Auth::login($employee);
    session()->forget(['user', 'user_roles']);
    $perm = $employee->permission('edit_daily_report');
    if ($perm === 'none') {
        $res409 = $ctrl->slotSave(Request::create('/account/daily-reports/slot-save', 'POST', [
            'report_id' => $report->id,
            'report_date' => $pastDate,
            'shift_type' => 'day',
            'slot_start_utc' => $slotStartUtc->toIso8601String(),
            'work_notes' => '<p>Unauthorized</p>',
        ]));
        if ($res409->getStatusCode() !== 409) {
            $errors[] = 'Expected 409 for non-authorized user on locked report, got ' . $res409->getStatusCode();
        }
    }
} finally {
    DB::rollBack();
}

echo empty($errors)
    ? "ALL_RBAC_SLOT_EDIT_CHECKS_PASSED" . PHP_EOL
    : "ERRORS:" . PHP_EOL . implode(PHP_EOL, $errors) . PHP_EOL;
if (!empty($errors)) {
    exit(1);
}
