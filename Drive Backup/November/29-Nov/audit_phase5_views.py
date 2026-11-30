import os, re

views = [
    'Modules/Procurement/Resources/views/invoices/create.blade.php',
    'Modules/Procurement/Resources/views/payments/create.blade.php',
    'Modules/Procurement/Resources/views/contracts/create.blade.php',
    'Modules/Procurement/Resources/views/contracts/edit.blade.php',
    'Modules/Procurement/Resources/views/contracts/show.blade.php',
]

for v in views:
    if os.path.exists(v):
        content = open(v, encoding='utf-8', errors='ignore').read()
        print(f"=== {v} ===")
        for idx, line in enumerate(content.splitlines(), 1):
            if any(k in line for k in ['date', 'Date', 'type="date"']):
                if any(w in line for w in ['<input', 'name=', 'value=', 'datepicker']):
                    print(f"  L{idx:4d}: {line.strip()}")
    else:
        print(f"NOT FOUND: {v}")

print("=== Reports directory check ===")
rep_dir = 'Modules/Procurement/Resources/views/reports'
if os.path.exists(rep_dir):
    for f in os.listdir(rep_dir):
        if f.endswith('.blade.php'):
            content = open(os.path.join(rep_dir, f), encoding='utf-8', errors='ignore').read()
            date_inputs = [l.strip() for l in content.splitlines() if 'name="start_date"' in l or 'name="end_date"' in l or 'type="date"' in l]
            if date_inputs:
                print(f"  Report: {f} -> {len(date_inputs)} date inputs: {date_inputs[:2]}")

print("=== All files in reports directory ===")
for f in os.listdir(rep_dir):
    p = os.path.join(rep_dir, f)
    c = open(p, encoding='utf-8', errors='ignore').read()
    matches = [l.strip() for l in c.splitlines() if 'start_date' in l or 'end_date' in l or 'type="date"' in l or 'date-picker' in l or 'datepicker' in l]
    if matches:
        print(f"File: {f} ({len(matches)} matches)")
        for m in matches[:4]:
            print(f"   {m}")
