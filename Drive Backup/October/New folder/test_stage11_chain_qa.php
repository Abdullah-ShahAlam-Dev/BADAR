<?php

require_once __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Models\Company;
use App\Models\User;
use Modules\Procurement\Entities\ProcurementVendor as Vendor;
use Modules\Procurement\Entities\ProcurementPurchaseRequisition;
use Modules\Procurement\Entities\ProcurementRfq;
use Modules\Procurement\Entities\ProcurementComparativeStatement;
use Modules\Procurement\Entities\ProcurementPurchaseOrder;
use Modules\Procurement\Entities\ProcurementGrn;
use Modules\Procurement\Entities\ProcurementPurchaseInvoice;
use Modules\Procurement\Entities\ProcurementPayment;
use Modules\Procurement\Http\Controllers\DocumentChainController;
use Illuminate\Support\Facades\Route;

echo "=== STAGE 11 QA TEST: UNIVERSAL DOCUMENT CHAIN & UI ===\n\n";

$company = Company::first();
$user = User::first();
auth()->login($user);

$passed = 0;
$total = 0;

function assertTest($description, $condition) {
    global $passed, $total;
    $total++;
    if ($condition) {
        $passed++;
        echo " [PASS] {$description}\n";
    } else {
        echo " [FAIL] {$description}\n";
    }
}

// 1. Verify Routes Registered
$routes = [
    'procurement.chain.index',
    'procurement.chain.trace',
];

$allRoutesRegistered = true;
foreach ($routes as $r) {
    if (!Route::has($r)) {
        $allRoutesRegistered = false;
        echo " Missing route: {$r}\n";
    }
}
assertTest("1. Stage 11 Document Chain routes registered in web.php", $allRoutesRegistered);

// 2. Setup Full End-to-End Chain: PR -> RFQ -> CS -> PO -> GRN -> Invoice -> Payment
$vendor = Vendor::where('company_id', $company->id)->where('is_blacklisted', false)->first();

$team = \App\Models\Team::where('company_id', $company->id)->first();
$prNo = 'PR-CHAIN-' . time();
$pr = ProcurementPurchaseRequisition::create([
    'company_id' => $company->id,
    'pr_number' => $prNo,
    'department_id' => $team ? $team->id : null,
    'requester_id' => $user->id,
    'request_date' => now()->format('Y-m-d'),
    'required_date' => now()->addDays(14)->format('Y-m-d'),
    'priority' => 'high',
    'estimated_total' => 5000.00,
    'status' => 'approved',
]);

$rfqNo = 'RFQ-CHAIN-' . time();
$rfq = ProcurementRfq::create([
    'company_id' => $company->id,
    'rfq_number' => $rfqNo,
    'pr_id' => $pr->id,
    'pr_number' => $pr->pr_number,
    'title' => 'RFQ for Chain Test',
    'rfq_date' => now()->format('Y-m-d'),
    'submission_deadline' => now()->addDays(5)->format('Y-m-d'),
    'status' => 'published',
    'created_by' => $user->id,
]);

$csNo = 'CS-CHAIN-' . time();
$cs = ProcurementComparativeStatement::create([
    'company_id' => $company->id,
    'cs_number' => $csNo,
    'rfq_id' => $rfq->id,
    'rfq_number' => $rfq->rfq_number,
    'title' => 'CS for Chain Test',
    'cs_date' => now()->format('Y-m-d'),
    'status' => 'approved',
    'awarded_vendor_id' => $vendor->id,
    'awarded_amount' => 4500.00,
    'prepared_by' => $user->id,
]);

$poNo = 'PO-CHAIN-' . time();
$po = ProcurementPurchaseOrder::create([
    'company_id' => $company->id,
    'po_number' => $poNo,
    'cs_id' => $cs->id,
    'cs_number' => $cs->cs_number,
    'vendor_id' => $vendor->id,
    'po_date' => now()->format('Y-m-d'),
    'delivery_date' => now()->addDays(7)->format('Y-m-d'),
    'sub_total' => 4500.00,
    'tax_amount' => 450.00,
    'total_amount' => 4950.00,
    'status' => 'issued',
    'added_by' => $user->id,
]);

$warehouse = \Illuminate\Support\Facades\DB::table('inventory_warehouses')->first();
$grnNo = 'GRN-CHAIN-' . time();
$grn = ProcurementGrn::create([
    'company_id' => $company->id,
    'grn_number' => $grnNo,
    'po_id' => $po->id,
    'po_number' => $po->po_number,
    'vendor_id' => $vendor->id,
    'warehouse_id' => $warehouse ? $warehouse->id : 1,
    'receiving_date' => now()->format('Y-m-d'),
    'status' => 'fully_accepted',
    'received_by' => $user->id,
]);

$invNo = 'INV-CHAIN-' . time();
$invoice = ProcurementPurchaseInvoice::create([
    'company_id' => $company->id,
    'invoice_number' => $invNo,
    'vendor_invoice_number' => 'BILL-' . rand(10000, 99999),
    'vendor_id' => $vendor->id,
    'po_id' => $po->id,
    'po_number' => $po->po_number,
    'grn_id' => $grn->id,
    'grn_number' => $grn->grn_number,
    'invoice_date' => now()->format('Y-m-d'),
    'sub_total' => 4500.00,
    'tax_amount' => 450.00,
    'total_amount' => 4950.00,
    'paid_amount' => 4950.00,
    'balance_due' => 0.00,
    'payment_status' => 'paid',
    'match_status' => 'matched',
    'status' => 'approved',
    'added_by' => $user->id,
]);

$payNo = 'PV-CHAIN-' . time();
$payment = ProcurementPayment::create([
    'company_id' => $company->id,
    'payment_voucher_no' => $payNo,
    'invoice_id' => $invoice->id,
    'invoice_number' => $invoice->invoice_number,
    'vendor_id' => $vendor->id,
    'payment_date' => now()->format('Y-m-d'),
    'payment_type' => 'full',
    'payment_method' => 'bank_transfer',
    'amount' => 4950.00,
    'status' => 'paid',
    'added_by' => $user->id,
]);

assertTest("2. Complete 7-tier procurement lifecycle test fixtures created", 
    $pr && $rfq && $cs && $po && $grn && $invoice && $payment);

// 3. Test Trace by PO Reference Number
$controller = new DocumentChainController();
$chainFromPo = $controller->traceByReference($poNo);

assertTest("3. Trace by PO resolves upstream PR and downstream Invoice & Payment", 
    !empty($chainFromPo) 
    && $chainFromPo['pr']['number'] === $prNo
    && $chainFromPo['rfq']['number'] === $rfqNo
    && $chainFromPo['cs']['number'] === $csNo
    && $chainFromPo['po']['number'] === $poNo
    && count($chainFromPo['grns']) >= 1
    && count($chainFromPo['invoices']) >= 1
    && count($chainFromPo['payments']) >= 1
);

// 4. Test Trace by Payment Voucher Reference Number
$chainFromPay = $controller->traceByReference($payNo);
assertTest("4. Trace by Payment Voucher navigates all the way back to root PO & PR", 
    !empty($chainFromPay)
    && $chainFromPay['po']['number'] === $poNo
    && $chainFromPay['pr']['number'] === $prNo
);

// 5. Test Trace by Invoice Reference Number
$chainFromInv = $controller->traceByReference($invNo);
assertTest("5. Trace by Invoice resolves full upstream lifecycle", 
    !empty($chainFromInv) && $chainFromInv['po']['number'] === $poNo);

// 6. Test Trace Modal API
$requestModal = \Illuminate\Http\Request::create('/account/procurement/document-chain/trace?type=po&id=' . $po->id, 'GET');
$responseModal = $controller->traceModal($requestModal);
$modalData = $responseModal->getData(true);

assertTest("6. Trace modal endpoint returns valid JSON with status 'success' and chain payload", 
    $modalData['status'] === 'success' && !empty($modalData['data']['po']));

// 7. HTTP View Endpoints Check
$httpKernel = $app->make(\Illuminate\Contracts\Http\Kernel::class);

$requestIndex = \Illuminate\Http\Request::create('/account/procurement/document-chain', 'GET');
$responseIndex = $httpKernel->handle($requestIndex);
assertTest("7. GET /account/procurement/document-chain returns HTTP 200", $responseIndex->getStatusCode() === 200);

$requestSearch = \Illuminate\Http\Request::create('/account/procurement/document-chain?search=' . $poNo, 'GET');
$responseSearch = $httpKernel->handle($requestSearch);
assertTest("8. GET /account/procurement/document-chain?search={$poNo} returns HTTP 200", $responseSearch->getStatusCode() === 200);

echo "\n============================================\n";
echo "STAGE 11 QA RESULTS: {$passed}/{$total} PASSED\n";
echo "============================================\n";
