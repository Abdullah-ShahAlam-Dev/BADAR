<?php
/**
 * Phase 2D-2 Verification Script (Kept outside project root in Test Files/)
 */
$projectRoot = 'C:\\wamp64\\www\\pms_badar';
require $projectRoot . '/vendor/autoload.php';
$app = require $projectRoot . '/bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Modules\DailyReports\Entities\DailyReport;
use Modules\DailyReports\Entities\DailyReportSetting;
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
        [
            'auto_lock_enabled' => true,
            'slot_interval_minutes' => 120,
            'day_start_time' => '00:00:00',
            'day_end_time' => '23:59:00',
            'break_start_time' => '13:00:00',
            'break_end_time' => '14:00:00',
        ]
    );

    $ctrl = app(DailyReportController::class);
    $ctrl->company = $company;

    // 1. Empty create() renders slot_workspace & creates 0 DB rows
    $reqCreate = Request::create('/account/daily-reports/create', 'GET');
    $reqCreate->headers->set('X-Requested-With', 'XMLHttpRequest');
    app()->instance('request', $reqCreate);
    $resCreate = $ctrl->create();
    if (($resCreate['status'] ?? '') !== 'success' || !str_contains($resCreate['html'] ?? '', 'slot-workspace-root')) {
        $errors[] = 'create() did not render slot_workspace';
    }
    if (DailyReport::where('user_id', $user->id)->where('shift_type', 'day')->where('report_date', $today)->exists()) {
        $errors[] = 'create() must NOT create DB rows';
    }

    // 2. Quill empty "<p><br></p>" on slotSave creates 0 DB rows
    $resSlots = $ctrl->slots(Request::create('/account/daily-reports/slots', 'GET', ['report_date' => $today, 'shift_type' => 'day']));
    $firstSlotStart = $resSlots['slots'][0]['slot_start_utc'];
    $lastSlot = $resSlots['slots'][count($resSlots['slots']) - 1];
    if (\Carbon\Carbon::parse($lastSlot['slot_start_utc'], 'UTC')->gt(now('UTC')) && $lastSlot['editable'] !== false) {
        $errors[] = 'Future slot must have editable=false';
    }

    $ctrl->slotSave(Request::create('/account/daily-reports/slot-save', 'POST', [
        'report_date' => $today,
        'shift_type' => 'day',
        'slot_start_utc' => $firstSlotStart,
        'work_notes' => '<p><br></p>',
    ]));
    if (DailyReport::where('user_id', $user->id)->where('shift_type', 'day')->where('report_date', $today)->exists()) {
        $errors[] = 'Quill empty <p><br></p> must NOT create DB rows';
    }

    // 3. First non-empty save creates header + slots; edit() renders slot_workspace
    $resSave = $ctrl->slotSave(Request::create('/account/daily-reports/slot-save', 'POST', [
        'report_date' => $today,
        'shift_type' => 'day',
        'slot_start_utc' => $firstSlotStart,
        'work_notes' => '<p>Completed Phase 2D-2 UI</p>',
    ]));
    $reportId = $resSave['report_id'] ?? null;
    if (!$reportId) {
        $errors[] = 'Non-empty slotSave did not return report_id';
    }

    $resEdit = $ctrl->edit($reportId);
    if (($resEdit['status'] ?? '') !== 'success' || !str_contains($resEdit['html'] ?? '', 'slot-workspace-root')) {
        $errors[] = 'edit() on slot-based report did not render slot_workspace';
    }

    // 4. Submitted report renders read-only data-is-locked="1"
    $ctrl->finalSubmit($reportId);
    $resLockedView = $ctrl->create();
    if (!str_contains($resLockedView['html'] ?? '', 'data-is-locked="1"')) {
        $errors[] = 'Submitted slot report did not render with data-is-locked="1"';
    }

    // 5. Legacy report on edit() keeps old 3-field form
    $legacy = DailyReport::create([
        'company_id' => $company->id,
        'user_id' => $user->id,
        'report_date' => now($tz)->subDay()->toDateString(),
        'shift_type' => 'day',
        'is_slot_based' => false,
        'summary' => '<p>Legacy summary</p>',
        'status' => 'draft',
        'is_locked' => false,
    ]);
    $resLegacyEdit = $ctrl->edit($legacy->id);
    if (!str_contains($resLegacyEdit['html'] ?? '', 'update-daily-report-data-form')) {
        $errors[] = 'Legacy edit() did not render old 3-field edit form';
    }

    // 6. XSS sanitization test: <script> and <img onerror> stripped; safe tags + https href kept
    DailyReport::withoutGlobalScopes()->where('user_id', $user->id)->where('shift_type', 'day')->where('report_date', $today)->delete();
    $xssPayload = '<script>alert(1)</script><img src=x onerror=alert(1)><p><strong>Safe</strong> <a href="javascript:alert(1)">bad</a> <a href="https://example.com">ok</a></p>';
    $resXss = $ctrl->slotSave(Request::create('/account/daily-reports/slot-save', 'POST', [
        'report_date' => $today,
        'shift_type' => 'day',
        'slot_start_utc' => $firstSlotStart,
        'work_notes' => $xssPayload,
    ]));
    $savedSlot = \Modules\DailyReports\Entities\DailyReportSlot::find($resXss['slot_id']);
    if (
        str_contains($savedSlot->work_notes, '<script') ||
        str_contains($savedSlot->work_notes, 'onerror') ||
        str_contains($savedSlot->work_notes, '<img') ||
        str_contains($savedSlot->work_notes, 'javascript:') ||
        !str_contains($savedSlot->work_notes, '<strong>Safe</strong>') ||
        !str_contains($savedSlot->work_notes, 'https://example.com') ||
        !str_contains($savedSlot->work_notes, 'rel="noopener noreferrer"')
    ) {
        $errors[] = 'XSS sanitization failed: ' . $savedSlot->work_notes;
    }

    // 6b. Unicode / Emoji / Arabic preservation test
    $unicodePayload = '<p>Aaj kaam kiya ✅ Ali &amp; Ahmed <b>test</b> مرحبا</p>';
    $resUni = $ctrl->slotSave(Request::create('/account/daily-reports/slot-save', 'POST', [
        'report_date' => $today,
        'shift_type' => 'day',
        'slot_start_utc' => $firstSlotStart,
        'work_notes' => $unicodePayload,
    ]));
    $uniSlot = \Modules\DailyReports\Entities\DailyReportSlot::find($resUni['slot_id']);
    if (!str_contains($uniSlot->work_notes, '✅') || !str_contains($uniSlot->work_notes, 'مرحبا') || !str_contains($uniSlot->work_notes, '<b>test</b>')) {
        $errors[] = 'Unicode/Emoji preservation failed: ' . $uniSlot->work_notes;
    }

    // 7. Max length 20000 chars validation
    $tooLong = false;
    try {
        $ctrl->slotSave(Request::create('/account/daily-reports/slot-save', 'POST', [
            'report_date' => $today,
            'shift_type' => 'day',
            'slot_start_utc' => $firstSlotStart,
            'work_notes' => str_repeat('a', 20005),
        ]));
    } catch (\Illuminate\Validation\ValidationException $e) {
        $tooLong = true;
    }
    if (!$tooLong) {
        $errors[] = 'Expected ValidationException for work_notes > 20000 chars';
    }

    // 8. 1-hour interval (8+ slots) load time measurement
    DailyReportSetting::where('company_id', $company->id)->update(['slot_interval_minutes' => 60, 'day_start_time' => '09:00:00', 'day_end_time' => '18:00:00']);
    $t0 = microtime(true);
    $res1h = $ctrl->slots(Request::create('/account/daily-reports/slots', 'GET', ['report_date' => $today, 'shift_type' => 'day']));
    $elapsedMs = round((microtime(true) - $t0) * 1000, 1);
    echo "1h_interval_slots=" . count($res1h['slots'] ?? []) . ", load_ms=" . $elapsedMs . PHP_EOL;
} finally {
    DB::rollBack();
}

echo empty($errors)
    ? "ALL_PHASE_2D2_CHECKS_PASSED" . PHP_EOL
    : "ERRORS:" . PHP_EOL . implode(PHP_EOL, $errors) . PHP_EOL;
if (!empty($errors)) {
    exit(1);
}
