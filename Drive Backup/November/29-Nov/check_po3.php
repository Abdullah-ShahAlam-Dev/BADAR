<?php

require_once 'c:/laragon/www/New folder/pms_badar/vendor/autoload.php';
$app = require_once 'c:/laragon/www/New folder/pms_badar/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

$po = Modules\Procurement\Entities\ProcurementPurchaseOrder::where('po_number', 'like', '%00003%')->orWhere('id', 3)->first();
if ($po) {
    echo 'PO ID: ' . $po->id . PHP_EOL;
    echo 'PO Number: ' . $po->po_number . PHP_EOL;
    echo 'Status: ' . $po->status . PHP_EOL;
    echo 'Approval Status: ' . $po->approval_status . PHP_EOL;
    echo 'Total: ' . $po->total_amount . PHP_EOL;
    echo 'Added By: ' . $po->added_by . ' (' . ($po->addedBy ? $po->addedBy->name : 'N/A') . ')' . PHP_EOL;
    echo 'Created At: ' . $po->created_at . PHP_EOL;
    echo 'Updated At: ' . $po->updated_at . PHP_EOL;
    
    echo '--- APPROVAL LOGS ---' . PHP_EOL;
    foreach ($po->approvalLogs as $log) {
        echo 'Log #' . $log->id . ': action=' . $log->action . ', step=' . $log->step_order . ', approver=' . $log->approver_id . ' (' . ($log->approver ? $log->approver->name : 'null') . '), remarks=' . $log->remarks . ', time=' . $log->action_taken_at . PHP_EOL;
    }

    echo '--- AUDIT LOGS ---' . PHP_EOL;
    $audits = DB::table('procurement_audit_logs')->where('auditable_type', 'like', '%PurchaseOrder%')->where('auditable_id', $po->id)->get();
    foreach ($audits as $a) {
        echo 'Audit #' . $a->id . ': event=' . $a->event . ', user_id=' . $a->user_id . ', time=' . $a->created_at . PHP_EOL;
        echo '  old_values: ' . $a->old_values . PHP_EOL;
        echo '  new_values: ' . $a->new_values . PHP_EOL;
    }
} else {
    echo 'PO not found' . PHP_EOL;
}
