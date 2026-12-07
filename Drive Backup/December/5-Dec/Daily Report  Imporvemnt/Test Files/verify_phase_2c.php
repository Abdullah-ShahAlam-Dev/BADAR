<?php
/**
 * Phase 2C Verification Script (Kept outside project root in Test Files/)
 */
$projectRoot = 'C:\\wamp64\\www\\pms_badar';
require $projectRoot . '/vendor/autoload.php';
$app = require $projectRoot . '/bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use App\Models\TaskHistory;
use App\Models\Ticket;
use App\Models\TicketActivity;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\DailyReports\Entities\DailyReport;
use Modules\DailyReports\Entities\DailyReportSlot;
use Modules\DailyReports\Services\PmsActivitySyncService;

$errors = [];

if (!Schema::hasTable('ticket_activities')) {
    $errors[] = 'Missing table ticket_activities';
}

$sync = app(PmsActivitySyncService::class);

// 1. Test known task_history row & [start, end) boundary
$th = TaskHistory::with('task')->latest('id')->first();
if ($th && $th->task) {
    $at = Carbon::parse($th->getRawOriginal('created_at'), 'UTC');
    $included = $sync->getActivitiesForWindow((int) $th->user_id, (int) $th->task->company_id, $at->copy(), $at->copy()->addSecond());
    $found = collect($included)->contains(fn ($i) => $i['source_type'] === 'task_history' && $i['source_id'] === (int) $th->id);
    if (!$found) {
        $errors[] = 'Expected task_history row at exact startUtc to be included';
    }

    // Boundary: activity at endUtc must be excluded [start, end)
    $excluded = $sync->getActivitiesForWindow((int) $th->user_id, (int) $th->task->company_id, $at->copy()->subMinute(), $at->copy());
    $foundAtEnd = collect($excluded)->contains(fn ($i) => $i['source_type'] === 'task_history' && $i['source_id'] === (int) $th->id);
    if ($foundAtEnd) {
        $errors[] = 'Expected task_history row at exact endUtc to be excluded';
    }
}

// 2. Empty window returns []
$empty = $sync->getActivitiesForWindow(1, 1, Carbon::parse('2000-01-01 00:00:00', 'UTC'), Carbon::parse('2000-01-01 01:00:00', 'UTC'));
if (!is_array($empty) || count($empty) !== 0) {
    $errors[] = 'Expected empty array for empty window';
}

// 3. Transaction test: TicketObserver logging + snapshotForReport idempotency (rolled back cleanly)
DB::beginTransaction();
try {
    $user = User::whereNotNull('company_id')->first();
    if ($user) {
        Auth::login($user);

        $ticket = new Ticket();
        $ticket->user_id = $user->id;
        $ticket->subject = 'Phase 2C Test Ticket';
        $ticket->status = 'open';
        $ticket->priority = 'medium';
        $ticket->save();

        $createdAct = TicketActivity::where('ticket_id', $ticket->id)->where('type', 'created')->exists();
        if (!$createdAct) {
            $errors[] = 'TicketObserver did not log created activity';
        }

        // Force non-recent to simulate subsequent request update
        $ticket->wasRecentlyCreated = false;
        $ticket->status = 'resolved';
        $ticket->subject = 'Phase 2C Updated Subject';
        $ticket->save();

        $statusAct = TicketActivity::where('ticket_id', $ticket->id)->where('type', 'status_changed')->first();
        $updAct = TicketActivity::where('ticket_id', $ticket->id)->where('type', 'updated')->first();
        if (!$statusAct || $statusAct->old_value !== 'open' || $statusAct->new_value !== 'resolved') {
            $errors[] = 'TicketObserver did not log status_changed open->resolved';
        }
        if (!$updAct) {
            $errors[] = 'TicketObserver did not log updated for subject change';
        }

        // Test snapshotForReport idempotency
        $report = DailyReport::create([
            'company_id' => $user->company_id,
            'user_id' => $user->id,
            'report_date' => '2099-01-01',
            'shift_type' => 'day',
            'is_slot_based' => true,
            'status' => 'draft',
        ]);
        $nowUtc = now('UTC');
        DailyReportSlot::create([
            'daily_report_id' => $report->id,
            'company_id' => $user->company_id,
            'user_id' => $user->id,
            'report_date' => '2099-01-01',
            'shift_type' => 'day',
            'slot_start_utc' => $nowUtc->copy()->subMinutes(30),
            'slot_end_utc' => $nowUtc->copy()->addMinutes(30),
            'slot_label' => 'Test Slot',
            'sort_order' => 1,
        ]);

        $inserted1 = $sync->snapshotForReport($report);
        $inserted2 = $sync->snapshotForReport($report);
        if ($inserted1 < 1 || $inserted2 !== 0) {
            $errors[] = "Snapshot idempotency failed: first=$inserted1, second=$inserted2";
        }

        // 4. Test multi-user task_history label rule & CompanyScope with Auth::login($user)
        $userB = User::where('company_id', $user->company_id)->where('id', '!=', $user->id)->first();
        $cols = \App\Models\TaskboardColumn::where('company_id', $user->company_id)->take(3)->pluck('id')->values();
        if ($userB && $cols->count() >= 3) {
            $task = \App\Models\Task::create([
                'company_id' => $user->company_id,
                'heading' => 'Phase 2C Multi-User Label Test',
                'board_column_id' => $cols[0],
                'created_by' => $user->id,
            ]);
            $tNow = now('UTC');
            // Seed prior col[0] -> A moves to col[1] -> B moves to col[2] -> A edits while still in col[2]
            $h0 = TaskHistory::create(['task_id' => $task->id, 'user_id' => $user->id, 'details' => 'createActivity', 'board_column_id' => $cols[0], 'created_at' => $tNow->copy()->subMinutes(10)]);
            $h1 = TaskHistory::create(['task_id' => $task->id, 'user_id' => $user->id, 'details' => 'statusActivity', 'board_column_id' => $cols[1], 'created_at' => $tNow->copy()->subMinutes(5)]);
            $h2 = TaskHistory::create(['task_id' => $task->id, 'user_id' => $userB->id, 'details' => 'statusActivity', 'board_column_id' => $cols[2], 'created_at' => $tNow->copy()->subMinutes(3)]);
            $h3 = TaskHistory::create(['task_id' => $task->id, 'user_id' => $user->id, 'details' => 'statusActivity', 'board_column_id' => $cols[2], 'created_at' => $tNow->copy()->subMinutes(1)]);

            // Auth::login($user) is active so CompanyScope runs on all 5 queries
            $winActivities = $sync->getActivitiesForWindow((int) $user->id, (int) $user->company_id, $tNow->copy()->subMinutes(6), $tNow->copy()->addMinute());
            $byId = collect($winActivities)->where('source_type', 'task_history')->keyBy('source_id');

            if (!isset($byId[$h1->id]) || !str_starts_with($byId[$h1->id]['details'], 'Status changed')) {
                $errors[] = 'Expected h1 (col0->col1 by A) to be labeled Status changed';
            }
            if (isset($byId[$h2->id])) {
                $errors[] = 'User B row h2 must NOT appear in User A results';
            }
            if (!isset($byId[$h3->id]) || $byId[$h3->id]['details'] !== 'Task updated') {
                $errors[] = 'Expected h3 (col2->col2 by A after B) to be labeled Task updated, got: ' . ($byId[$h3->id]['details'] ?? 'missing');
            }
        }
    }
} finally {
    DB::rollBack();
}

echo empty($errors)
    ? "ALL_PHASE_2C_CHECKS_PASSED" . PHP_EOL
    : "ERRORS:" . PHP_EOL . implode(PHP_EOL, $errors) . PHP_EOL;
if (!empty($errors)) {
    exit(1);
}
