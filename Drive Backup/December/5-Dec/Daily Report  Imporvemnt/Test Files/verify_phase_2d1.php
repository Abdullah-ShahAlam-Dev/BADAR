<?php
/**
 * Phase 2D-1 Verification Script (Kept outside project root in Test Files/)
 */
$projectRoot = 'C:\\wamp64\\www\\pms_badar';
require $projectRoot . '/vendor/autoload.php';
$app = require $projectRoot . '/bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use App\Models\Task;
use App\Models\TaskComment;
use App\Models\TaskboardColumn;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Modules\DailyReports\Entities\DailyReport;
use Modules\DailyReports\Entities\DailyReportFile;
use Modules\DailyReports\Entities\DailyReportSetting;
use Modules\DailyReports\Entities\DailyReportSlot;
use Modules\DailyReports\Entities\DailyReportSlotActivity;
use Modules\DailyReports\Http\Controllers\DailyReportController;
use Modules\DailyReports\Services\DailyReportLockService;
use Modules\DailyReports\Services\PmsActivitySyncService;
use Symfony\Component\HttpKernel\Exception\HttpException;

$errors = [];

DB::beginTransaction();
try {
    // Pick an admin/employee user with a company
    $user = User::whereHas('roles', fn ($q) => $q->where('name', 'admin'))->whereNotNull('company_id')->first()
        ?? User::whereNotNull('company_id')->first();

    Auth::login($user);

    $company = $user->company;
    $tz = $company->timezone ?: 'UTC';
    $today = now($tz)->toDateString();

    // Ensure clean state for today for this test user
    DailyReport::withoutGlobalScopes()->where('user_id', $user->id)->where('report_date', $today)->delete();

    // Ensure setting exists with a past day_start_time (00:00:00) so at least 1 slot is started regardless of clock time, and 23:00:00 for future slot test
    DailyReportSetting::updateOrCreate(
        ['company_id' => $company->id],
        [
            'auto_lock_enabled' => false, // test auto_lock_enabled OFF for slot reports!
            'slot_interval_minutes' => 120,
            'pending_interval_minutes' => null,
            'effective_from' => null,
            'day_start_time' => '00:00:00',
            'day_end_time' => '23:59:00',
            'break_start_time' => '13:00:00',
            'break_end_time' => '14:00:00',
        ]
    );

    $ctrl = app(DailyReportController::class);

    // 1. slots() rejects shift_type=load
    $resLoad = $ctrl->slots(Request::create('/account/daily-reports/slots', 'GET', ['shift_type' => 'load']));
    if ($resLoad->getStatusCode() !== 422) {
        $errors[] = 'Expected 422 for shift_type=load, got ' . $resLoad->getStatusCode();
    }

    // 2. slots() returns computed windows without creating DB rows
    $resSlots = $ctrl->slots(Request::create('/account/daily-reports/slots', 'GET', ['report_date' => $today, 'shift_type' => 'day']));
    if (($resSlots['status'] ?? '') !== 'success' || empty($resSlots['slots'])) {
        $errors[] = 'slots() did not return computed windows';
    }
    if (DailyReport::where('user_id', $user->id)->where('shift_type', 'day')->where('report_date', $today)->exists()) {
        $errors[] = 'slots() must NOT write to DB';
    }

    $firstSlotStart = $resSlots['slots'][0]['slot_start_utc'];
    $lastSlotStart = $resSlots['slots'][count($resSlots['slots']) - 1]['slot_start_utc'];

    // 3. slotSave with empty work_notes creates NOTHING
    $resEmpty = $ctrl->slotSave(Request::create('/account/daily-reports/slot-save', 'POST', [
        'report_date' => $today,
        'shift_type' => 'day',
        'slot_start_utc' => $firstSlotStart,
        'work_notes' => '   ',
    ]));
    if (!array_key_exists('report_id', $resEmpty) || $resEmpty['report_id'] !== null || DailyReport::where('user_id', $user->id)->where('shift_type', 'day')->where('report_date', $today)->exists()) {
        $errors[] = 'Empty slotSave must NOT create DB rows';
    }

    // 4. Invalid slot_start_utc rejected (422)
    $resInvalid = $ctrl->slotSave(Request::create('/account/daily-reports/slot-save', 'POST', [
        'report_date' => $today,
        'shift_type' => 'day',
        'slot_start_utc' => Carbon::parse($today . ' 00:17:00', $tz)->utc()->toIso8601String(),
        'work_notes' => 'Invalid window test',
    ]));
    if ($resInvalid->getStatusCode() !== 422) {
        $errors[] = 'Expected 422 for invalid slot_start_utc';
    }

    // 5. Future slot rejected (422) if last slot hasn't started yet
    if (Carbon::parse($lastSlotStart, 'UTC')->gt(now('UTC'))) {
        $resFuture = $ctrl->slotSave(Request::create('/account/daily-reports/slot-save', 'POST', [
            'report_date' => $today,
            'shift_type' => 'day',
            'slot_start_utc' => $lastSlotStart,
            'work_notes' => 'Future slot',
        ]));
        if ($resFuture->getStatusCode() !== 422) {
            $errors[] = 'Expected 422 for future slot';
        }
    }

    // 6. First non-empty slotSave creates header + all slots in ONE transaction
    $resSave1 = $ctrl->slotSave(Request::create('/account/daily-reports/slot-save', 'POST', [
        'report_date' => $today,
        'shift_type' => 'day',
        'slot_start_utc' => $firstSlotStart,
        'work_notes' => 'First slot work',
    ]));
    $reportId = $resSave1['report_id'] ?? null;
    if (!$reportId) {
        $errors[] = 'First non-empty slotSave did not return report_id';
    }
    $report = DailyReport::find($reportId);
    if (!$report || !$report->is_slot_based || $report->status !== 'draft') {
        $errors[] = 'Created header missing is_slot_based=true or status=draft';
    }
    $slotCount1 = DailyReportSlot::where('daily_report_id', $reportId)->count();
    if ($slotCount1 !== count($resSlots['slots'])) {
        $errors[] = "Expected $slotCount1 slots == " . count($resSlots['slots']);
    }

    // 7. Second slotSave updates same row (no duplicates)
    $ctrl->slotSave(Request::create('/account/daily-reports/slot-save', 'POST', [
        'report_date' => $today,
        'shift_type' => 'day',
        'slot_start_utc' => $firstSlotStart,
        'work_notes' => 'Updated slot work',
    ]));
    $slotCount2 = DailyReportSlot::where('daily_report_id', $reportId)->count();
    if ($slotCount2 !== $slotCount1) {
        $errors[] = 'Second slotSave duplicated rows';
    }

    // 8. Clear all notes -> Final Submit must reject with 422
    $ctrl->slotSave(Request::create('/account/daily-reports/slot-save', 'POST', [
        'report_date' => $today,
        'shift_type' => 'day',
        'slot_start_utc' => $firstSlotStart,
        'work_notes' => '',
    ]));
    $resFinalEmpty = $ctrl->finalSubmit($reportId);
    if ($resFinalEmpty->getStatusCode() !== 422) {
        $errors[] = 'Expected 422 on finalSubmit when all slots empty, got ' . $resFinalEmpty->getStatusCode();
    }

    // 9. Re-add work_notes -> Final Submit succeeds even with auto_lock_enabled=false!
    $ctrl->slotSave(Request::create('/account/daily-reports/slot-save', 'POST', [
        'report_date' => $today,
        'shift_type' => 'day',
        'slot_start_utc' => $firstSlotStart,
        'work_notes' => 'Final ready work',
    ]));
    $resFinalOk = $ctrl->finalSubmit($reportId);
    if (($resFinalOk['status'] ?? '') !== 'success') {
        $errors[] = 'finalSubmit failed for slot report with auto_lock_enabled=false';
    }
    $report->refresh();
    if ($report->status !== 'submitted' || !$report->is_locked) {
        $errors[] = 'Report not marked submitted/locked after finalSubmit';
    }
    $unsubmittedSlots = DailyReportSlot::where('daily_report_id', $reportId)->where('status', '!=', 'submitted')->count();
    if ($unsubmittedSlots !== 0) {
        $errors[] = 'Not all slots transitioned to submitted';
    }

    // 10. Submitted report returns 409 on slotSave
    $resLocked = $ctrl->slotSave(Request::create('/account/daily-reports/slot-save', 'POST', [
        'report_date' => $today,
        'shift_type' => 'day',
        'slot_start_utc' => $firstSlotStart,
        'work_notes' => 'After lock edit',
    ]));
    if ($resLocked->getStatusCode() !== 409) {
        $errors[] = 'Expected 409 on slotSave for locked report, got ' . $resLocked->getStatusCode();
    }

    // 11. Legacy report keeps exact old behavior (cannot edit/finalSubmit draft when auto_lock_enabled=false)
    $legacy = DailyReport::create([
        'company_id' => $company->id,
        'user_id' => $user->id,
        'report_date' => now($tz)->subDays(2)->toDateString(),
        'shift_type' => 'day',
        'is_slot_based' => false,
        'summary' => 'Legacy',
        'status' => 'draft',
        'is_locked' => false,
    ]);
    $lockSvc = app(DailyReportLockService::class);
    if ($lockSvc->canOwnerEditDraft($legacy, $user) || $lockSvc->canOwnerFinalSubmit($legacy, $user)) {
        $errors[] = 'Legacy draft should remain disallowed when auto_lock_enabled=false and past date';
    }

    // 12. Snapshot twice creates no duplicates
    $syncSvc = app(PmsActivitySyncService::class);
    $snap1 = $syncSvc->snapshotForReport($report);
    $snap2 = $syncSvc->snapshotForReport($report);
    if ($snap2 !== 0) {
        $errors[] = "Second snapshotForReport inserted $snap2 duplicate rows";
    }

    // 13. Yesterday's draft cannot be edited via slotSave (422)
    $yesterday = now($tz)->subDay()->toDateString();
    $resYesterday = $ctrl->slotSave(Request::create('/account/daily-reports/slot-save', 'POST', [
        'report_date' => $yesterday,
        'shift_type' => 'day',
        'slot_start_utc' => $firstSlotStart,
        'work_notes' => 'Yesterday edit attempt',
    ]));
    if ($resYesterday->getStatusCode() !== 422) {
        $errors[] = 'Expected 422 when editing yesterday via slotSave, got ' . $resYesterday->getStatusCode();
    }

    // 14. Legacy report (is_slot_based=false) existing for today returns 422 on slotSave (not 500)
    DailyReport::withoutGlobalScopes()->where('user_id', $user->id)->where('shift_type', 'day')->where('report_date', $today)->delete();
    DailyReport::create([
        'company_id' => $company->id,
        'user_id' => $user->id,
        'report_date' => $today,
        'shift_type' => 'day',
        'is_slot_based' => false,
        'summary' => 'Today legacy report',
        'status' => 'draft',
        'is_locked' => false,
    ]);
    $resLegacyBlock = $ctrl->slotSave(Request::create('/account/daily-reports/slot-save', 'POST', [
        'report_date' => $today,
        'shift_type' => 'day',
        'slot_start_utc' => $firstSlotStart,
        'work_notes' => 'Should not overwrite legacy',
    ]));
    if ($resLegacyBlock->getStatusCode() !== 422) {
        $errors[] = 'Expected 422 on slotSave when legacy report exists for today, got ' . $resLegacyBlock->getStatusCode();
    }

    // 15. file_id linking (own file linked, another user's file NOT linked) + slots() break-time & per-slot PMS activities
    DailyReport::withoutGlobalScopes()->where('user_id', $user->id)->where('shift_type', 'day')->where('report_date', $today)->delete();
    $otherUser = User::where('company_id', $company->id)->where('id', '!=', $user->id)->first();
    $ownFile = DailyReportFile::create(['company_id' => $company->id, 'user_id' => $user->id, 'daily_report_id' => null, 'filename' => 'own.txt']);
    $otherFile = $otherUser
        ? DailyReportFile::create(['company_id' => $company->id, 'user_id' => $otherUser->id, 'daily_report_id' => null, 'filename' => 'other.txt'])
        : null;

    $colId = TaskboardColumn::where('company_id', $company->id)->value('id');
    if ($colId) {
        $task = Task::create(['company_id' => $company->id, 'heading' => '2D1 Activity Task', 'board_column_id' => $colId, 'created_by' => $user->id]);
        $slot0MidUtc = Carbon::parse($resSlots['slots'][0]['slot_start_utc'], 'UTC')->addMinutes(15);
        $breakMidUtc = Carbon::parse($today . ' 13:30:00', $tz)->utc();
        TaskComment::create(['task_id' => $task->id, 'user_id' => $user->id, 'comment' => 'Slot activity', 'created_at' => $slot0MidUtc]);
        TaskComment::create(['task_id' => $task->id, 'user_id' => $user->id, 'comment' => 'Break activity', 'created_at' => $breakMidUtc]);

        $resWithAct = $ctrl->slots(Request::create('/account/daily-reports/slots', 'GET', ['report_date' => $today, 'shift_type' => 'day']));
        if (empty($resWithAct['slots'][0]['activities']) || empty($resWithAct['break_activities'])) {
            $errors[] = 'slots() did not return per-slot or break-time PMS activities';
        }
    }

    $resFileSave = $ctrl->slotSave(Request::create('/account/daily-reports/slot-save', 'POST', [
        'report_date' => $today,
        'shift_type' => 'day',
        'slot_start_utc' => $firstSlotStart,
        'work_notes' => 'With attachment',
        'file_id' => array_values(array_filter([$ownFile->id, $otherFile?->id])),
    ]));
    $ownFile->refresh();
    if ((int) $ownFile->daily_report_id !== (int) ($resFileSave['report_id'] ?? 0)) {
        $errors[] = 'Own file_id was not linked to daily_report_id';
    }
    if ($otherFile) {
        $otherFile->refresh();
        if ($otherFile->daily_report_id !== null) {
            $errors[] = 'Another user file_id must NOT be linked';
        }
    }

    // 16. Two-tab race simulation: calling persistSlotSave via reflection with header already created / retry path
    $refMethod = new ReflectionMethod(DailyReportController::class, 'persistSlotSave');
    $refMethod->setAccessible(true);
    $raceResult = $refMethod->invoke(
        $ctrl,
        $today,
        app(\Modules\DailyReports\Services\SlotGeneratorService::class)->computeWindows($today, 'day', DailyReportSetting::forCompany($company->id), $tz),
        Carbon::parse($firstSlotStart, 'UTC')->format('Y-m-d H:i:s'),
        'Tab 2 overwrite',
        [],
        now('UTC'),
        $tz
    );
    if (($raceResult['report_id'] ?? null) !== ($resFileSave['report_id'] ?? null)) {
        $errors[] = 'Two-tab concurrent save did not update the same report';
    }

    // 17. Non-reporter (not admin, not in reporter_ids) gets 403 on slotSave
    $nonAdmin = User::where('company_id', $company->id)
        ->whereDoesntHave('roles', fn ($q) => $q->where('name', 'admin'))
        ->first();
    if ($nonAdmin) {
        DailyReportSetting::where('company_id', $company->id)->update(['reporter_ids' => []]);
        session()->forget(['user', 'user_roles']);
        Auth::login($nonAdmin);
        $got403 = false;
        try {
            $ctrl->slotSave(Request::create('/account/daily-reports/slot-save', 'POST', [
                'report_date' => $today,
                'shift_type' => 'day',
                'slot_start_utc' => $firstSlotStart,
                'work_notes' => 'Unauthorized',
            ]));
        } catch (HttpException $e) {
            $got403 = ($e->getStatusCode() === 403);
        } catch (\Throwable $e) {
            if (method_exists($e, 'getStatusCode') && $e->getStatusCode() === 403) {
                $got403 = true;
            }
        }
        if (!$got403) {
            $errors[] = 'User not in reporter_ids did not receive 403 on slotSave';
        }
    }
} finally {
    DB::rollBack();
}

echo empty($errors)
    ? "ALL_PHASE_2D1_CHECKS_PASSED" . PHP_EOL
    : "ERRORS:" . PHP_EOL . implode(PHP_EOL, $errors) . PHP_EOL;
if (!empty($errors)) {
    exit(1);
}
