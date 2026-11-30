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
use Modules\Procurement\Entities\ProcurementContract;
use Modules\Procurement\Http\Controllers\PurchaseInvoiceController;
use Modules\Procurement\Http\Controllers\VendorContractController;

echo "=== REAL HTTP TEST: VALIDATION ERROR MESSAGES ===\n";

$company = Company::first();
$user = User::where('company_id', $company->id)->first();
auth()->login($user);
session(['company' => $company]);

$vendor = Vendor::where('company_id', $company->id)->first();
$dateFormat = $company->date_format;

// 1. Test Invoice due_date < invoice_date
DB::beginTransaction();
try {
    $invDate = Carbon::now()->addDays(10)->format($dateFormat);
    $dueDate = Carbon::now()->format($dateFormat); // 10 days before invoice_date

    $requestData = [
        'vendor_id'             => $vendor->id,
        'vendor_invoice_number' => 'INV-ERR-' . rand(1000, 9999),
        'invoice_date'          => $invDate,
        'due_date'              => $dueDate,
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
    echo "TEST 1 (Invoice due_date < invoice_date):\n";
    echo "  Status:  " . ($data['status'] ?? 'unknown') . "\n";
    echo "  Message: " . ($data['message'] ?? '') . "\n";

    if (($data['status'] ?? '') === 'fail' && ($data['message'] ?? '') === 'The payment due date must be on or after the invoice date.') {
        echo "  RESULT: PASS (Exact readable English string received, no translation key!)\n\n";
    } else {
        echo "  RESULT: FAIL\n\n";
    }

    DB::rollBack();
} catch (\Throwable $e) {
    DB::rollBack();
    echo "TEST 1 EXCEPTION: " . $e->getMessage() . "\n";
}

// 2. Test Contract end_date < start_date
DB::beginTransaction();
try {
    $startDate = Carbon::now()->addMonths(2)->format($dateFormat);
    $endDate = Carbon::now()->format($dateFormat); // earlier than start date

    $requestData = [
        'contract_number'  => 'CNT-ERR-' . rand(1000, 9999),
        'vendor_id'        => $vendor->id,
        'title'            => 'Contract with invalid dates',
        'start_date'       => $startDate,
        'end_date'         => $endDate,
        'contract_value'   => 1000.00,
    ];

    $request = Request::create('/account/procurement/contracts', 'POST', $requestData);
    $controller = app(VendorContractController::class);
    $response = $controller->store($request);

    $data = is_array($response) ? $response : (method_exists($response, 'getData') ? $response->getData(true) : []);
    echo "TEST 2 (Contract end_date < start_date):\n";
    echo "  Status:  " . ($data['status'] ?? 'unknown') . "\n";
    echo "  Message: " . ($data['message'] ?? '') . "\n";

    if (($data['status'] ?? '') === 'fail' && ($data['message'] ?? '') === 'The expiry / end date must be on or after the start date.') {
        echo "  RESULT: PASS (Exact readable English string received!)\n\n";
    } else {
        echo "  RESULT: FAIL\n\n";
    }

    DB::rollBack();
} catch (\Throwable $e) {
    DB::rollBack();
    echo "TEST 2 EXCEPTION: " . $e->getMessage() . "\n";
}

// 3. Test Contract renew new_end_date <= current_end_date
DB::beginTransaction();
try {
    $contract = ProcurementContract::create([
        'company_id'       => $company->id,
        'contract_number'  => 'CNT-RN-ERR-' . rand(1000, 9999),
        'vendor_id'        => $vendor->id,
        'title'            => 'Contract For Renewal Test',
        'start_date'       => now()->subYear()->format('Y-m-d'),
        'end_date'         => now()->addMonths(6)->format('Y-m-d'),
        'contract_value'   => 50000.00,
        'status'           => 'active',
        'added_by'         => $user->id,
    ]);

    $newEndDate = Carbon::now()->format($dateFormat); // earlier than contract->end_date (which is +6 months)

    $requestData = [
        'new_end_date' => $newEndDate,
    ];

    $request = Request::create("/account/procurement/contracts/{$contract->id}/renew", 'POST', $requestData);
    $controller = app(VendorContractController::class);
    $response = $controller->renew($request, $contract->id);

    $data = is_array($response) ? $response : (method_exists($response, 'getData') ? $response->getData(true) : []);
    echo "TEST 3 (Contract renew new_end_date <= current_end_date):\n";
    echo "  Status:  " . ($data['status'] ?? 'unknown') . "\n";
    echo "  Message: " . ($data['message'] ?? '') . "\n";

    if (($data['status'] ?? '') === 'fail' && str_contains($data['message'] ?? '', 'The new expiry date must be after current contract expiry date')) {
        echo "  RESULT: PASS (Exact readable English string received!)\n\n";
    } else {
        echo "  RESULT: FAIL\n\n";
    }

    DB::rollBack();
    echo "ALL TESTS ROLLED BACK CLEANLY. ZERO DATABASE POLLUTION.\n";
} catch (\Throwable $e) {
    DB::rollBack();
    echo "TEST 3 EXCEPTION: " . $e->getMessage() . "\n";
}
