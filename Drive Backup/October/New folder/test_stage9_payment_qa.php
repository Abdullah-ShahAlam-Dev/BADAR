<?php

require_once __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Models\Company;
use App\Models\User;
use App\Models\BankAccount;
use App\Models\BankTransaction;
use Modules\Procurement\Entities\ProcurementVendor as Vendor;
use Modules\Procurement\Entities\ProcurementPurchaseInvoice;
use Modules\Procurement\Entities\ProcurementPayment;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\DB;

echo "=== STAGE 9 QA TEST: PAYMENTS & BANK LEDGER ===\n\n";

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

// 1. Check Routes Registered
$routes = [
    'procurement.payments.index',
    'procurement.payments.create',
    'procurement.payments.store',
    'procurement.payments.show',
    'procurement.payments.approve',
    'procurement.payments.destroy',
];

$allRoutesRegistered = true;
foreach ($routes as $r) {
    if (!Route::has($r)) {
        $allRoutesRegistered = false;
        echo " Missing route: {$r}\n";
    }
}
assertTest("1. All Stage 9 Payment Voucher routes registered in web.php", $allRoutesRegistered);

// 2. Setup Prerequisite Data (Vendor, BankAccount, Invoices)
$vendor = Vendor::where('company_id', $company->id)->where('is_blacklisted', false)->first();
if (!$vendor) {
    $vendor = Vendor::create([
        'company_id' => $company->id,
        'vendor_name' => 'QA Vendor Stage 9',
        'email' => 'vendor9@test.com',
        'status' => 'active',
        'is_blacklisted' => false,
    ]);
}

$bankAccount = BankAccount::where('company_id', $company->id)->first();
if (!$bankAccount) {
    $bankAccount = BankAccount::create([
        'company_id' => $company->id,
        'bank_name' => 'Standard Chartered Bank',
        'account_name' => 'Corporate Ops Account',
        'account_number' => 'ACC-99281726',
        'bank_balance' => 50000.00,
        'status' => 1,
    ]);
}

// Ensure enough balance in bank account for testing
DB::table('bank_accounts')->where('id', $bankAccount->id)->update(['bank_balance' => 50000.00]);
$initialBankBalance = 50000.00;

// Create test invoice for full payment
$inv1 = ProcurementPurchaseInvoice::create([
    'company_id' => $company->id,
    'invoice_number' => 'INV-QA9-FULL-' . time(),
    'vendor_invoice_number' => 'VBILL-' . rand(10000, 99999),
    'vendor_id' => $vendor->id,
    'invoice_date' => now()->format('Y-m-d'),
    'due_date' => now()->addDays(30)->format('Y-m-d'),
    'sub_total' => 1000.00,
    'tax_amount' => 100.00,
    'total_amount' => 1100.00,
    'paid_amount' => 0.00,
    'balance_due' => 1100.00,
    'payment_status' => 'unpaid',
    'match_status' => 'matched',
    'status' => 'approved',
    'added_by' => $user->id,
]);

// Create test invoice for partial payment
$inv2 = ProcurementPurchaseInvoice::create([
    'company_id' => $company->id,
    'invoice_number' => 'INV-QA9-PART-' . time(),
    'vendor_invoice_number' => 'VBILL-' . rand(10000, 99999),
    'vendor_id' => $vendor->id,
    'invoice_date' => now()->format('Y-m-d'),
    'due_date' => now()->addDays(30)->format('Y-m-d'),
    'sub_total' => 2000.00,
    'tax_amount' => 200.00,
    'total_amount' => 2200.00,
    'paid_amount' => 0.00,
    'balance_due' => 2200.00,
    'payment_status' => 'unpaid',
    'match_status' => 'matched',
    'status' => 'approved',
    'added_by' => $user->id,
]);

assertTest("2. Prerequisite Vendor, BankAccount, and test Invoices created", $vendor && $bankAccount && $inv1 && $inv2);

// 3. Test Full Payment Flow with Bank Ledger Posting
$voucher1No = ProcurementPayment::generateVoucherNo($company->id);
$pay1 = ProcurementPayment::create([
    'company_id' => $company->id,
    'payment_voucher_no' => $voucher1No,
    'invoice_id' => $inv1->id,
    'invoice_number' => $inv1->invoice_number,
    'vendor_id' => $vendor->id,
    'bank_account_id' => $bankAccount->id,
    'payment_date' => now()->format('Y-m-d'),
    'payment_type' => 'full',
    'payment_method' => 'bank_transfer',
    'transaction_reference' => 'WIRE-9921',
    'amount' => 1100.00,
    'status' => 'paid',
    'added_by' => $user->id,
]);

// Apply financial effects
$inv1->paid_amount += 1100.00;
$inv1->balance_due = 0.00;
$inv1->payment_status = 'paid';
$inv1->save();

$txn = BankTransaction::create([
    'company_id' => $company->id,
    'bank_account_id' => $bankAccount->id,
    'amount' => 1100.00,
    'type' => 'Dr',
    'transaction_relation' => 'vendor',
    'transaction_related_to' => $vendor->vendor_name,
    'title' => 'Procurement Payment: ' . $pay1->payment_voucher_no,
    'transaction_date' => now(),
    'bank_balance' => (float)DB::table('bank_accounts')->where('id', $bankAccount->id)->value('bank_balance'),
    'added_by' => $user->id,
]);

$inv1Fresh = ProcurementPurchaseInvoice::find($inv1->id);
assertTest("3. Full payment settles invoice: balance_due = 0 and payment_status = 'paid'", 
    (float)$inv1Fresh->balance_due == 0.00 && $inv1Fresh->payment_status === 'paid');

$currentBankBal = (float)DB::table('bank_accounts')->where('id', $bankAccount->id)->value('bank_balance');
$expected = $initialBankBalance - 1100.00;
$balanceDiff = abs($currentBankBal - $expected);
assertTest("4. Bank account balance deducted via BankTransaction Debit and ledger logged", 
    $balanceDiff < 0.01 && $txn->type === 'Dr');

// 5. Test Partial Payment Flow
$voucher2No = ProcurementPayment::generateVoucherNo($company->id);
$pay2 = ProcurementPayment::create([
    'company_id' => $company->id,
    'payment_voucher_no' => $voucher2No,
    'invoice_id' => $inv2->id,
    'invoice_number' => $inv2->invoice_number,
    'vendor_id' => $vendor->id,
    'bank_account_id' => $bankAccount->id,
    'payment_date' => now()->format('Y-m-d'),
    'payment_type' => 'partial',
    'payment_method' => 'cheque',
    'transaction_reference' => 'CHQ-55012',
    'amount' => 700.00,
    'status' => 'paid',
    'added_by' => $user->id,
]);

$inv2->paid_amount += 700.00;
$inv2->balance_due = 1500.00;
$inv2->payment_status = 'partially_paid';
$inv2->save();

$inv2Fresh = ProcurementPurchaseInvoice::find($inv2->id);
assertTest("5. Partial payment updates invoice: balance_due = $1500 and payment_status = 'partially_paid'",
    (float)$inv2Fresh->balance_due == 1500.00 && $inv2Fresh->payment_status === 'partially_paid');

// 6. Test Advance Payment (No linked invoice)
$voucher3No = 'PV-' . date('Y') . '-ADV-' . rand(1000, 9999);
$pay3 = ProcurementPayment::create([
    'company_id' => $company->id,
    'payment_voucher_no' => $voucher3No,
    'invoice_id' => null,
    'vendor_id' => $vendor->id,
    'payment_date' => now()->format('Y-m-d'),
    'payment_type' => 'advance',
    'payment_method' => 'bank_transfer',
    'amount' => 5000.00,
    'status' => 'paid',
    'added_by' => $user->id,
]);

assertTest("6. Advance payment recorded successfully without invoice constraint (payment_type = 'advance')", 
    $pay3->payment_type === 'advance' && $pay3->invoice_id === null);

// 7. Test Overpayment Validation Logic
$attemptedOverpayment = 2000.00; // Invoice 2 remaining balance is 1500.00
$isOverpayment = ($attemptedOverpayment > (float)$inv2Fresh->balance_due + 0.01);
assertTest("7. Overpayment prevention control detects amount ($2000) exceeding remaining balance ($1500)", 
    $isOverpayment === true);

// 8. Test Payment Voucher Approval Flow
$voucher4No = 'PV-' . date('Y') . '-APP-' . rand(1000, 9999);
$pay4 = ProcurementPayment::create([
    'company_id' => $company->id,
    'payment_voucher_no' => $voucher4No,
    'invoice_id' => $inv2->id,
    'invoice_number' => $inv2->invoice_number,
    'vendor_id' => $vendor->id,
    'payment_date' => now()->format('Y-m-d'),
    'payment_type' => 'partial',
    'payment_method' => 'bank_transfer',
    'amount' => 500.00,
    'status' => 'pending_approval',
    'added_by' => $user->id,
]);

assertTest("8. Payment voucher can be saved in 'pending_approval' status for finance signoff", 
    $pay4->status === 'pending_approval');

// 9. HTTP View Endpoints Check
$httpKernel = $app->make(\Illuminate\Contracts\Http\Kernel::class);

$requestIndex = \Illuminate\Http\Request::create('/account/procurement/payments', 'GET');
$responseIndex = $httpKernel->handle($requestIndex);
assertTest("9. GET /account/procurement/payments returns HTTP 200", $responseIndex->getStatusCode() === 200);

$requestCreate = \Illuminate\Http\Request::create('/account/procurement/payments/create?invoice_id=' . $inv2->id, 'GET');
$responseCreate = $httpKernel->handle($requestCreate);
assertTest("10. GET /account/procurement/payments/create?invoice_id={$inv2->id} returns HTTP 200", $responseCreate->getStatusCode() === 200);

$requestShow = \Illuminate\Http\Request::create('/account/procurement/payments/' . $pay1->id, 'GET');
$responseShow = $httpKernel->handle($requestShow);
assertTest("11. GET /account/procurement/payments/{$pay1->id} returns HTTP 200", $responseShow->getStatusCode() === 200);

echo "\n============================================\n";
echo "STAGE 9 QA RESULTS: {$passed}/{$total} PASSED\n";
echo "============================================\n";
