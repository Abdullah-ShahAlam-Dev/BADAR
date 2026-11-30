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
use Modules\Procurement\Http\Controllers\VendorContractController;

echo "=== VENDOR CONTRACT TERMINATE HTTP TEST ===\n";

$company = Company::first();
$user = User::where('company_id', $company->id)->first();
auth()->login($user);
session(['company' => $company]);

$vendor = Vendor::where('company_id', $company->id)->first();

DB::beginTransaction();
try {
    // 1. Create a contract to terminate
    $contract = ProcurementContract::create([
        'company_id'       => $company->id,
        'contract_number'  => 'CNT-TERM-' . rand(1000, 9999),
        'vendor_id'        => $vendor->id,
        'title'            => 'Contract to be Terminated via HTTP Request',
        'start_date'       => now()->format('Y-m-d'),
        'end_date'         => now()->addYear()->format('Y-m-d'),
        'renewal_date'     => now()->addYear()->subDays(30)->format('Y-m-d'),
        'contract_value'   => 50000.00,
        'status'           => 'active',
        'terms_conditions' => 'Standard terms and SLA apply.',
        'added_by'         => $user->id,
    ]);

    echo "Initial Contract created: ID={$contract->id}, Status={$contract->status}\n";

    // 2. Dispatch real HTTP POST request to terminate()
    $request = Request::create("/account/procurement/contracts/{$contract->id}/terminate", 'POST', [
        'reason' => 'Vendor breached SLA clause 4.2 repeatedly.',
    ]);

    $controller = app(VendorContractController::class);
    $response = $controller->terminate($request, $contract->id);

    $responseData = is_array($response) ? $response : (method_exists($response, 'getData') ? $response->getData(true) : []);
    echo "HTTP Response Status: " . ($responseData['status'] ?? 'unknown') . "\n";
    echo "HTTP Response Message: " . ($responseData['message'] ?? '') . "\n";

    $contract->refresh();
    echo "Updated Contract Status: {$contract->status}\n";
    echo "Updated Contract Terms / Log:\n{$contract->terms_conditions}\n";

    if ($contract->status === 'terminated' && str_contains($contract->terms_conditions, '[TERMINATED on')) {
        echo "\nRESULT: PASS (Status is terminated, termination audit log appended correctly).\n";
    } else {
        echo "\nRESULT: FAIL\n";
    }

    DB::rollBack();
    echo "SAFETY: DB Transaction rolled back cleanly. No rows left in database.\n";
} catch (\Throwable $e) {
    DB::rollBack();
    echo "EXCEPTION: " . $e->getMessage() . " at " . $e->getFile() . ":" . $e->getLine() . "\n";
}
