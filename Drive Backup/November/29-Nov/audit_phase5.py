import os, re

files = {
    'Invoice Controller': 'Modules/Procurement/Http/Controllers/PurchaseInvoiceController.php',
    'Payment Controller': 'Modules/Procurement/Http/Controllers/PaymentVoucherController.php',
    'Contract Controller': 'Modules/Procurement/Http/Controllers/VendorContractController.php',
    'Report Controller': 'Modules/Procurement/Http/Controllers/ProcurementReportController.php'
}

for name, path in files.items():
    print(f"=== {name} ({path}) ===")
    content = open(path, encoding='utf-8', errors='ignore').read()
    has_carbon = bool(re.search(r'use\s+Carbon\\Carbon;', content))
    print(f"  use Carbon\\Carbon: {has_carbon}")
    # find lines with date
    for idx, line in enumerate(content.splitlines(), 1):
        if any(w in line for w in ['date', 'Date', 'start_date', 'end_date', 'due_date', 'invoice_date', 'payment_date', 'renewal_date']):
            if any(k in line for k in ['validate', 'create', 'update', 'whereBetween', 'whereDate', 'Carbon', 'request->']):
                print(f"  L{idx:4d}: {line.strip()}")
