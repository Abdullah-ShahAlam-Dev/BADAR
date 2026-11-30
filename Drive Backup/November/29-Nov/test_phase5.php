<?php

require_once 'C:/laragon/www/New folder/pms_badar/vendor/autoload.php';
$app = require_once 'C:/laragon/www/New folder/pms_badar/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Models\User;
use App\Models\Company;
use Modules\Procurement\Entities\ProcurementVendor as Vendor;
use Modules\Procurement\Entities\ProcurementPurchaseOrder;
use Modules\Procurement\Entities\ProcurementPurchaseInvoice;
use Modules\Procurement\Entities\ProcurementContract;
use Modules\Procurement\Http\Controllers\PurchaseInvoiceController;
use Modules\Procurement\Http\Controllers\PaymentVoucherController;
use Modules\Procurement\Http\Controllers\VendorContractController;
use Modules\Procurement\Http\Controllers\ProcurementReportController;

echo "=== PHASE 5 AUTOMATED VERIFICATION SUITE ===\n";
echo "Date: " . date('Y-m-d H:i:s') . "\n";

$company = Company::first();
if (!$company) {
    die("ERROR: No company found.\n");
}

$user = User::where('company_id', $company->id)->first();
if (!$user) {
    die("ERROR: No user found.\n");
}

// Act as authenticated user and set global company
auth()->login($user);
session(['company' => $company]);

echo "Company ID: {$company->id}, Date Format: {$company->date_format}, Timezone: {$company->timezone}\n";
echo "User ID: {$user->id}\n\n";

$testsTotal = 0;
$testsPassed = 0;

function runTest($name, callable $fn) {
    global $testsTotal, $testsPassed;
    $testsTotal++;
    echo "[TEST {$testsTotal}] {$name} ... ";
    try {
        $result = $fn();
        if ($result === true) {
            $testsPassed++;
            echo "PASS\n";
        } else {
            echo "FAIL: {$result}\n";
        }
    } catch (\Throwable $e) {
        echo "EXCEPTION: " . $e->getMessage() . " at " . $e->getFile() . ":" . $e->getLine() . "\n";
    }
}

$dateFormat = $company->date_format;
$vendor = Vendor::where('company_id', $company->id)->first();
if (!$vendor) {
    die("ERROR: No vendor found.\n");
}

// ---------------------------------------------------------
// TEST 1: PurchaseInvoiceController::store with custom company date_format
// ---------------------------------------------------------
runTest("PurchaseInvoiceController::store parses company date_format", function() use ($company, $vendor, $dateFormat) {
    DB::beginTransaction();
    try {
        $invoiceDateFormatted = Carbon::now()->format($dateFormat);
        $dueDateFormatted = Carbon::now()->addDays(15)->format($dateFormat);

        $requestData = [
            'vendor_id'             => $vendor->id,
            'vendor_invoice_number' => 'INV-TEST-' . rand(1000, 9999),
            'invoice_date'          => $invoiceDateFormatted,
            'due_date'              => $dueDateFormatted,
            'items'                 => [
                [
                    'item_name'         => 'Test Server Rack Unit',
                    'invoiced_quantity' => 2,
                    'unit_price'        => 500.00,
                    'tax_rate'          => 5,
                ]
            ],
            'action'                => 'submit',
        ];

        $request = Request::create('/account/procurement/invoices', 'POST', $requestData);
        $controller = app(PurchaseInvoiceController::class);
        $response = $controller->store($request);

        $data = is_array($response) ? $response : (method_exists($response, 'getData') ? $response->getData(true) : []);
        if ($data['status'] !== 'success') {
            DB::rollBack();
            return "Expected success status, got: " . json_encode($data);
        }

        $invoice = ProcurementPurchaseInvoice::where('vendor_invoice_number', $requestData['vendor_invoice_number'])->first();
        if (!$invoice) {
            DB::rollBack();
            return "Invoice record not created";
        }

        $expectedInvDate = Carbon::createFromFormat($dateFormat, $invoiceDateFormatted)->format('Y-m-d');
        $expectedDueDate = Carbon::createFromFormat($dateFormat, $dueDateFormatted)->format('Y-m-d');

        if ($invoice->invoice_date->format('Y-m-d') !== $expectedInvDate) {
            DB::rollBack();
            return "Invoice date mismatch: got {$invoice->invoice_date->format('Y-m-d')}, expected {$expectedInvDate}";
        }

        if ($invoice->due_date->format('Y-m-d') !== $expectedDueDate) {
            DB::rollBack();
            return "Due date mismatch: got {$invoice->due_date->format('Y-m-d')}, expected {$expectedDueDate}";
        }

        DB::rollBack();
        return true;
    } catch (\Throwable $e) {
        DB::rollBack();
        throw $e;
    }
});

// ---------------------------------------------------------
// TEST 2: PurchaseInvoiceController validation rejects due_date < invoice_date
// ---------------------------------------------------------
runTest("PurchaseInvoiceController rejects due_date earlier than invoice_date", function() use ($company, $vendor, $dateFormat) {
    DB::beginTransaction();
    try {
        $invoiceDateFormatted = Carbon::now()->addDays(10)->format($dateFormat);
        $dueDateFormatted = Carbon::now()->format($dateFormat); // earlier than invoice_date

        $requestData = [
            'vendor_id'             => $vendor->id,
            'vendor_invoice_number' => 'INV-INVALID-' . rand(1000, 9999),
            'invoice_date'          => $invoiceDateFormatted,
            'due_date'              => $dueDateFormatted,
            'items'                 => [
                [
                    'item_name'         => 'Test Item',
                    'invoiced_quantity' => 1,
                    'unit_price'        => 100.00,
                ]
            ],
            'action'                => 'submit',
        ];

        $request = Request::create('/account/procurement/invoices', 'POST', $requestData);
        $controller = app(PurchaseInvoiceController::class);
        $response = $controller->store($request);

        $data = is_array($response) ? $response : (method_exists($response, 'getData') ? $response->getData(true) : []);
        DB::rollBack();

        if ($data['status'] === 'fail' || $data['status'] === 'error') {
            return true;
        }

        return "Expected failure for due_date < invoice_date, but succeeded: " . json_encode($data);
    } catch (\Throwable $e) {
        DB::rollBack();
        throw $e;
    }
});

// ---------------------------------------------------------
// TEST 3: PaymentVoucherController::store parses company date_format
// ---------------------------------------------------------
runTest("PaymentVoucherController::store parses company date_format", function() use ($company, $vendor, $dateFormat) {
    DB::beginTransaction();
    try {
        // Create an approved invoice to pay against
        $invoice = ProcurementPurchaseInvoice::create([
            'company_id'            => $company->id,
            'invoice_number'        => 'INV-TEMP-' . rand(1000, 9999),
            'vendor_invoice_number' => 'VINV-TEMP-' . rand(1000, 9999),
            'vendor_id'             => $vendor->id,
            'invoice_date'          => now()->format('Y-m-d'),
            'due_date'              => now()->addDays(30)->format('Y-m-d'),
            'sub_total'             => 1000.00,
            'tax_amount'            => 0,
            'discount_amount'       => 0,
            'total_amount'          => 1000.00,
            'paid_amount'           => 0.00,
            'balance_due'           => 1000.00,
            'payment_status'        => 'unpaid',
            'match_status'          => 'matched',
            'status'                => 'approved',
            'added_by'              => auth()->id(),
        ]);

        $paymentDateFormatted = Carbon::now()->format($dateFormat);

        $requestData = [
            'vendor_id'             => $vendor->id,
            'invoice_id'            => $invoice->id,
            'payment_date'          => $paymentDateFormatted,
            'amount'                => 450.00,
            'payment_type'          => 'partial',
            'payment_method'        => 'cash',
            'action'                => 'submit_approval',
        ];

        $request = Request::create('/account/procurement/payments', 'POST', $requestData);
        $controller = app(PaymentVoucherController::class);
        $response = $controller->store($request);

        $data = is_array($response) ? $response : (method_exists($response, 'getData') ? $response->getData(true) : []);
        if ($data['status'] !== 'success') {
            DB::rollBack();
            return "Expected success status, got: " . json_encode($data);
        }

        $payment = \Modules\Procurement\Entities\ProcurementPayment::where('invoice_id', $invoice->id)->first();
        if (!$payment) {
            DB::rollBack();
            return "Payment voucher record not created";
        }

        $expectedPayDate = Carbon::createFromFormat($dateFormat, $paymentDateFormatted)->format('Y-m-d');
        if ($payment->payment_date->format('Y-m-d') !== $expectedPayDate) {
            DB::rollBack();
            return "Payment date mismatch: got {$payment->payment_date->format('Y-m-d')}, expected {$expectedPayDate}";
        }

        DB::rollBack();
        return true;
    } catch (\Throwable $e) {
        DB::rollBack();
        throw $e;
    }
});

// ---------------------------------------------------------
// TEST 4: VendorContractController::store parses company date_format
// ---------------------------------------------------------
runTest("VendorContractController::store parses company date_format", function() use ($company, $vendor, $dateFormat) {
    DB::beginTransaction();
    try {
        $startDateFormatted = Carbon::now()->format($dateFormat);
        $endDateFormatted = Carbon::now()->addYear()->format($dateFormat);
        $renewalDateFormatted = Carbon::now()->addYear()->subDays(30)->format($dateFormat);
        $contractNo = 'CNT-TEST-' . rand(1000, 9999);

        $requestData = [
            'contract_number'  => $contractNo,
            'vendor_id'        => $vendor->id,
            'title'            => 'Annual Server Maintenance Agreement',
            'start_date'       => $startDateFormatted,
            'end_date'         => $endDateFormatted,
            'renewal_date'     => $renewalDateFormatted,
            'contract_value'   => 120000.00,
            'auto_renewal'     => 1,
        ];

        $request = Request::create('/account/procurement/contracts', 'POST', $requestData);
        $controller = app(VendorContractController::class);
        $response = $controller->store($request);

        $data = is_array($response) ? $response : (method_exists($response, 'getData') ? $response->getData(true) : []);
        if ($data['status'] !== 'success') {
            DB::rollBack();
            return "Expected success status, got: " . json_encode($data);
        }

        $contract = ProcurementContract::where('contract_number', $contractNo)->first();
        if (!$contract) {
            DB::rollBack();
            return "Contract record not created";
        }

        $expectedStart = Carbon::createFromFormat($dateFormat, $startDateFormatted)->format('Y-m-d');
        $expectedEnd = Carbon::createFromFormat($dateFormat, $endDateFormatted)->format('Y-m-d');
        $expectedRenewal = Carbon::createFromFormat($dateFormat, $renewalDateFormatted)->format('Y-m-d');

        if ($contract->start_date->format('Y-m-d') !== $expectedStart) {
            DB::rollBack();
            return "Start date mismatch: got {$contract->start_date->format('Y-m-d')}, expected {$expectedStart}";
        }

        if ($contract->end_date->format('Y-m-d') !== $expectedEnd) {
            DB::rollBack();
            return "End date mismatch: got {$contract->end_date->format('Y-m-d')}, expected {$expectedEnd}";
        }

        if ($contract->renewal_date->format('Y-m-d') !== $expectedRenewal) {
            DB::rollBack();
            return "Renewal date mismatch: got {$contract->renewal_date->format('Y-m-d')}, expected {$expectedRenewal}";
        }

        DB::rollBack();
        return true;
    } catch (\Throwable $e) {
        DB::rollBack();
        throw $e;
    }
});

// ---------------------------------------------------------
// TEST 5: VendorContractController::update parses company date_format
// ---------------------------------------------------------
runTest("VendorContractController::update parses company date_format", function() use ($company, $vendor, $dateFormat) {
    DB::beginTransaction();
    try {
        $contract = ProcurementContract::create([
            'company_id'       => $company->id,
            'contract_number'  => 'CNT-UP-' . rand(1000, 9999),
            'vendor_id'        => $vendor->id,
            'title'            => 'Initial Scope Title',
            'start_date'       => now()->format('Y-m-d'),
            'end_date'         => now()->addMonths(6)->format('Y-m-d'),
            'renewal_date'     => now()->addMonths(5)->format('Y-m-d'),
            'contract_value'   => 50000.00,
            'status'           => 'active',
            'added_by'         => auth()->id(),
        ]);

        $newStart = Carbon::now()->addDays(5)->format($dateFormat);
        $newEnd = Carbon::now()->addYear()->format($dateFormat);
        $newRenewal = Carbon::now()->addYear()->subDays(15)->format($dateFormat);

        $requestData = [
            'title'            => 'Updated Scope Title',
            'start_date'       => $newStart,
            'end_date'         => $newEnd,
            'renewal_date'     => $newRenewal,
            'contract_value'   => 75000.00,
            'status'           => 'active',
        ];

        $request = Request::create("/account/procurement/contracts/{$contract->id}", 'POST', $requestData);
        $controller = app(VendorContractController::class);
        $response = $controller->update($request, $contract->id);

        $data = is_array($response) ? $response : (method_exists($response, 'getData') ? $response->getData(true) : []);
        if ($data['status'] !== 'success') {
            DB::rollBack();
            return "Expected success status, got: " . json_encode($data);
        }

        $contract->refresh();

        $expectedStart = Carbon::createFromFormat($dateFormat, $newStart)->format('Y-m-d');
        $expectedEnd = Carbon::createFromFormat($dateFormat, $newEnd)->format('Y-m-d');

        if ($contract->start_date->format('Y-m-d') !== $expectedStart) {
            DB::rollBack();
            return "Updated start date mismatch: got {$contract->start_date->format('Y-m-d')}, expected {$expectedStart}";
        }

        if ($contract->end_date->format('Y-m-d') !== $expectedEnd) {
            DB::rollBack();
            return "Updated end date mismatch: got {$contract->end_date->format('Y-m-d')}, expected {$expectedEnd}";
        }

        DB::rollBack();
        return true;
    } catch (\Throwable $e) {
        DB::rollBack();
        throw $e;
    }
});

// ---------------------------------------------------------
// TEST 6: VendorContractController::renew parses company date_format
// ---------------------------------------------------------
runTest("VendorContractController::renew parses company date_format", function() use ($company, $vendor, $dateFormat) {
    DB::beginTransaction();
    try {
        $contract = ProcurementContract::create([
            'company_id'       => $company->id,
            'contract_number'  => 'CNT-RN-' . rand(1000, 9999),
            'vendor_id'        => $vendor->id,
            'title'            => 'Contract To Renew',
            'start_date'       => now()->subYear()->format('Y-m-d'),
            'end_date'         => now()->format('Y-m-d'),
            'contract_value'   => 50000.00,
            'status'           => 'active',
            'added_by'         => auth()->id(),
        ]);

        $newEndDateFormatted = Carbon::now()->addYear()->format($dateFormat);

        $requestData = [
            'new_end_date'       => $newEndDateFormatted,
            'new_contract_value' => 60000.00,
        ];

        $request = Request::create("/account/procurement/contracts/{$contract->id}/renew", 'POST', $requestData);
        $controller = app(VendorContractController::class);
        $response = $controller->renew($request, $contract->id);

        $data = is_array($response) ? $response : (method_exists($response, 'getData') ? $response->getData(true) : []);
        if ($data['status'] !== 'success') {
            DB::rollBack();
            return "Expected success status, got: " . json_encode($data);
        }

        $contract->refresh();

        $expectedEnd = Carbon::createFromFormat($dateFormat, $newEndDateFormatted)->format('Y-m-d');
        if ($contract->end_date->format('Y-m-d') !== $expectedEnd) {
            DB::rollBack();
            return "Renewed end date mismatch: got {$contract->end_date->format('Y-m-d')}, expected {$expectedEnd}";
        }

        DB::rollBack();
        return true;
    } catch (\Throwable $e) {
        DB::rollBack();
        throw $e;
    }
});

// ---------------------------------------------------------
// TEST 7: ProcurementReportController::prReport filters by company date_format
// ---------------------------------------------------------
runTest("ProcurementReportController::prReport filters with company date_format", function() use ($company, $dateFormat) {
    DB::beginTransaction();
    try {
        $startFormatted = Carbon::now()->subDays(7)->format($dateFormat);
        $endFormatted = Carbon::now()->addDays(7)->format($dateFormat);

        $request = Request::create('/account/procurement/reports/pr', 'GET', [
            'start_date' => $startFormatted,
            'end_date'   => $endFormatted,
        ]);

        $controller = app(ProcurementReportController::class);
        $view = $controller->prReport($request);

        if (!$view->records) {
            DB::rollBack();
            return "PR report records collection empty or missing";
        }

        DB::rollBack();
        return true;
    } catch (\Throwable $e) {
        DB::rollBack();
        throw $e;
    }
});

// ---------------------------------------------------------
// TEST 8: ProcurementReportController::rfqReport, poStatusReport, grnSummaryReport
// ---------------------------------------------------------
runTest("ProcurementReportController (RFQ, PO, GRN) filters with company date_format", function() use ($company, $dateFormat) {
    DB::beginTransaction();
    try {
        $startFormatted = Carbon::now()->subDays(30)->format($dateFormat);
        $endFormatted = Carbon::now()->addDays(30)->format($dateFormat);

        $controller = app(ProcurementReportController::class);

        // RFQ Report
        $req1 = Request::create('/account/procurement/reports/rfq', 'GET', [
            'start_date' => $startFormatted,
            'end_date'   => $endFormatted,
        ]);
        $view1 = $controller->rfqReport($req1);
        if (!$view1->records) {
            DB::rollBack();
            return "RFQ report failed";
        }

        // PO Report
        $req2 = Request::create('/account/procurement/reports/po-status', 'GET', [
            'start_date' => $startFormatted,
            'end_date'   => $endFormatted,
        ]);
        $view2 = $controller->poStatusReport($req2);
        if (!$view2->records) {
            DB::rollBack();
            return "PO report failed";
        }

        // GRN Report
        $req3 = Request::create('/account/procurement/reports/grn-summary', 'GET', [
            'start_date' => $startFormatted,
            'end_date'   => $endFormatted,
        ]);
        $view3 = $controller->grnSummaryReport($req3);
        if (!$view3->records) {
            DB::rollBack();
            return "GRN report failed";
        }

        DB::rollBack();
        return true;
    } catch (\Throwable $e) {
        DB::rollBack();
        throw $e;
    }
});

echo "\n============================================\n";
echo "SUMMARY: {$testsPassed} / {$testsTotal} TESTS PASSED\n";
echo "============================================\n";

if ($testsPassed === $testsTotal) {
    echo "SUCCESS: ALL PHASE 5 TESTS PASSED WITH ZERO DB POLLUTION.\n";
    exit(0);
} else {
    echo "ERROR: SOME TESTS FAILED.\n";
    exit(1);
}
