import docx
from docx.shared import Inches, Pt, RGBColor
from docx.enum.text import WD_ALIGN_PARAGRAPH

doc_path = r'D:\Abdullah\BADAR\Drive Backup\November\28-Nov\Date and time format issues fixing in procrutment.docx'
doc = docx.Document(doc_path)

def add_heading(text, level=1):
    p = doc.add_paragraph()
    p.paragraph_format.space_before = Pt(12)
    p.paragraph_format.space_after = Pt(4)
    run = p.add_run(text)
    run.font.bold = True
    if level == 1:
        run.font.size = Pt(16)
        run.font.color.rgb = RGBColor(31, 78, 121)
    elif level == 2:
        run.font.size = Pt(13)
        run.font.color.rgb = RGBColor(46, 117, 182)
    return p

# Main Title
h1 = add_heading('Procurement Module - Date & Time Standardization Progress Report', level=1)

p_meta = doc.add_paragraph()
p_meta.add_run('Date: ').bold = True
p_meta.add_run('29 November 2026\n')
p_meta.add_run('Target Branch: ').bold = True
p_meta.add_run('procurement-module\n')
p_meta.add_run('Reference Standard: ').bold = True
p_meta.add_run('Worksuite Core (Employees / Invoices / Tasks)\n')
p_meta.add_run('Audit & Execution Scope: ').bold = True
p_meta.add_run('Procurement Module Exclusively (Phases 1, 2, & 3)\n')

add_heading('1. Executive Summary', level=2)
p_summary = doc.add_paragraph(
    'This report documents the systematic audit and execution of date and time standardizations '
    'across the Procurement module in alignment with Worksuite Core architectural rules. '
    'All inputs are migrated to Worksuite datepicker with company date format, backend controllers parse dates '
    'strictly via company()->date_format into MySQL Y-m-d strings, and all live calculations utilize the company timezone.'
)

# Table of Phases
table = doc.add_table(rows=1, cols=4)
hdr_cells = table.rows[0].cells
headers = ['Phase / Component', 'Scope of Changes', 'Verification Result', 'Commit Status']
for i, h in enumerate(headers):
    hdr_cells[i].text = h
    for paragraph in hdr_cells[i].paragraphs:
        for run in paragraph.runs:
            run.font.bold = True

phases_data = [
    (
        'Prior: PR Module',
        'PR create/edit forms migrated to datepicker, backend parsing in PR controller & DR-to-PR service.',
        '100% Passed',
        'COMMITTED (60460e86)\nDate: 2026-11-28 15:23'
    ),
    (
        'Phase 1: Report & Contract Safe Fixes',
        'Fixed rfq_date -> issue_date in ProcurementReportController:81 & rfq-report.blade.php:45; applied company timezone to contract elapsed days in contracts/show.blade.php:8.',
        'All Tests Passed',
        'COMMITTED (3 Commits):\n• 1325db54\n• 1e7c1b78\n• 73f55153'
    ),
    (
        'Phase 2: RFQ Module Datepicker & Controller Parsing',
        'Migrated rfq/create.blade.php & rfq/edit.blade.php to date-picker class with datepickerConfig; updated RfqController (store & update) to parse company date format into canonical Y-m-d.',
        '14/14 Tests Passed',
        'COMMITTED (4 Commits):\n• 0dabd9b3\n• db2888d9\n• 6f30cd77\n• 2fbdd8d1'
    ),
    (
        'Phase 3: Vendor Quotations & Comparative Statement (CS)',
        'Migrated quotations/create.blade.php (quotation_date, valid_until) and cs/create.blade.php (evaluation_date) to Worksuite date-picker; updated VendorQuotationController and ComparativeStatementController with Carbon::createFromFormat try/catch parsing and deadline checks.',
        '13/13 Tests Passed (100%)',
        'COMMITTED (4 Commits):\n• ab284a23 (2026-11-29 12:14:55)\n• 4f0c5e54 (2026-11-29 12:15:16)\n• aed598b9 (2026-11-29 12:15:37)\n• 4eecc459 (2026-11-29 12:15:57)'
    ),
    (
        'Phase 4: Purchase Orders (PO) & GRN',
        'PO dates & GRN delivery challan dates.',
        'Queued',
        'Pending Lead Approval for Next Phase'
    ),
    (
        'Phase 5: Invoices, Payments & Remaining',
        'Purchase invoices, payment vouchers, contract forms.',
        'Queued',
        'Pending Lead Approval for Next Phase'
    ),
]

for item in phases_data:
    row_cells = table.add_row().cells
    for i, val in enumerate(item):
        row_cells[i].text = val

add_heading('2. Phase 3 Details: Vendor Quotations & Comparative Statement (CS)', level=2)
p_p3 = doc.add_paragraph()
p_p3.add_run('A. Vendor Quotations (quotations/create.blade.php & VendorQuotationController.php):\n').bold = True
p_p3.add_run('• Views: Replaced native HTML5 type="date" inputs on quotation_date and valid_until with standard Worksuite <input type="text" class="... date-picker"> formatted in company()->date_format. Initialized vanilla JS datepicker on both inputs with datepickerConfig.\n')
p_p3.add_run('• Controller: Added Carbon::createFromFormat(company()->date_format, ...) parsing with Carbon::parse() fallback for quotation_date and optional valid_until. Enforced validation check that valid_until >= quotation_date. Adjusted validation rules from "required|date" to "required".\n')
p_p3.add_run('• Deadline Guards: Verified existing RFQ submission_deadline checks in create() and store() utilize company()->timezone and block expired submissions.\n\n')

p_p3.add_run('B. Comparative Statement (cs/create.blade.php & ComparativeStatementController.php):\n').bold = True
p_p3.add_run('• Views: Replaced native HTML5 type="date" input on evaluation_date with Worksuite date-picker formatted in company()->date_format. Initialized datepicker on #evaluation_date with datepickerConfig.\n')
p_p3.add_run('• Controller: Implemented Carbon::createFromFormat(company()->date_format, ...) with Carbon::parse() fallback in store() to save canonical Y-m-d in database. Adjusted validation rule from "required|date" to "required".\n\n')

add_heading('3. Automated Test Results - Phase 3', level=2)
p_tests = doc.add_paragraph()
p_tests.add_run('Test Script Location: ').bold = True
p_tests.add_run(r'D:\Abdullah\BADAR\Drive Backup\November\28-Nov\test_phase3.php' + '\n')
p_tests.add_run('Total Assertions Executed: 13 | Total Passed: 13 | Total Failed: 0 (100% Pass Rate)\n\n')

test_cases_p3 = [
    '1. [PASS] Phase 3: Vendor Quotation store returned success with company date format inputs',
    '2. [PASS] Phase 3: DB stored quotation_date is canonical Y-m-d format',
    '3. [PASS] Phase 3: DB stored valid_until is canonical Y-m-d format',
    '4. [PASS] Phase 3: Full HTTP GET /account/procurement/quotations/{id} returns 200',
    '5. [PASS] Phase 3: Full HTTP GET /account/procurement/quotations/{id}/print returns 200',
    '6. [PASS] Phase 3: Full HTTP GET /account/procurement/cs/create returns 200',
    '7. [PASS] Phase 3: cs/create.blade.php contains date-picker class and company format value',
    '8. [PASS] Phase 3: Comparative Statement (CS) store returned success with company date format input',
    '9. [PASS] Phase 3: DB stored evaluation_date is canonical Y-m-d format',
    '10. [PASS] Phase 3: Full HTTP GET /account/procurement/cs/{id} returns 200',
    '11. [PASS] Phase 3: Full HTTP GET /account/procurement/cs/{id}/print returns 200',
    '12. [PASS] Phase 3: Full HTTP GET /account/procurement/cs index returns 200',
    '13. [PASS] Phase 3: Submission on expired deadline RFQ is blocked (status != success)',
]
for tc in test_cases_p3:
    p_tests.add_run(tc + '\n')

add_heading('4. Changed Files List - Phase 3', level=2)
p_files = doc.add_paragraph()
p_files.add_run('Branch: procurement-module\n').bold = True
p_files.add_run('Modified Files (4 files, +61 / -9 lines):\n')
p_files.add_run('1. Modules/Procurement/Http/Controllers/VendorQuotationController.php (+29 / -3)\n')
p_files.add_run('2. Modules/Procurement/Resources/views/quotations/create.blade.php (+18 / -2)\n')
p_files.add_run('3. Modules/Procurement/Http/Controllers/ComparativeStatementController.php (+12 / -3)\n')
p_files.add_run('4. Modules/Procurement/Resources/views/cs/create.blade.php (+11 / -1)\n\n')
p_files.add_run('Status: Phases 1, 2, and 3 COMMITTED. Working tree clean. Ready for Phase 4.\n')

try:
    doc.save(doc_path)
    print('Successfully updated Word Document report at original path!')
except PermissionError:
    try:
        fallback_path = r'D:\Abdullah\BADAR\Drive Backup\November\28-Nov\Date and time format issues fixing in procrutment_updated.docx'
        doc.save(fallback_path)
        print(f'Original file is currently OPEN in Word (locked). Saved to: {fallback_path}')
    except PermissionError:
        latest_path = r'D:\Abdullah\BADAR\Drive Backup\November\28-Nov\Date and time format issues fixing in procrutment_latest.docx'
        doc.save(latest_path)
        print(f'Saved to: {latest_path}')
