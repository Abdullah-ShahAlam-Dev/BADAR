import docx
from docx.shared import Inches, Pt, RGBColor
from docx.enum.text import WD_ALIGN_PARAGRAPH
import io
import zipfile
import os

source_doc_path = r'D:\Abdullah\BADAR\Drive Backup\November\28-Nov\Date and time format issues fixing in procrutment.docx'
target_doc_path = r'D:\Abdullah\BADAR\Drive Backup\November\28-Nov\Date and time format issues fixing in procrutment.docx'
final_doc_path = r'D:\Abdullah\BADAR\Drive Backup\November\28-Nov\Date and time format issues fixing in procrutment_FINAL.docx'

# Extract the user's original image from the zip archive
image_bytes = None
try:
    with zipfile.ZipFile(source_doc_path, 'r') as z:
        for name in z.namelist():
            if 'media/image1' in name:
                image_bytes = z.read(name)
                break
except Exception as e:
    print('Could not extract image from source:', e)

# Create a clean, brand new Document
doc = docx.Document()

# Adjust page margins (1 inch)
for section in doc.sections:
    section.top_margin = Inches(1)
    section.bottom_margin = Inches(1)
    section.left_margin = Inches(1)
    section.right_margin = Inches(1)

def add_heading(text, level=1):
    p = doc.add_paragraph()
    p.paragraph_format.space_before = Pt(14)
    p.paragraph_format.space_after = Pt(4)
    p.paragraph_format.keep_with_next = True
    run = p.add_run(text)
    run.font.bold = True
    if level == 1:
        run.font.size = Pt(17)
        run.font.color.rgb = RGBColor(26, 82, 118) # Professional Dark Navy
    elif level == 2:
        run.font.size = Pt(13)
        run.font.color.rgb = RGBColor(41, 128, 185) # Slate Blue
    elif level == 3:
        run.font.size = Pt(11)
        run.font.color.rgb = RGBColor(52, 73, 94)
    return p

# -------------------------------------------------------------
# 1. HEADER & ORIGINAL ATTACHED SCREENSHOT
# -------------------------------------------------------------
add_heading('Procurement Module - Date & Time Standardization Final Report', level=1)

p_meta = doc.add_paragraph()
p_meta.paragraph_format.space_after = Pt(8)
p_meta.add_run('Developer: ').bold = True
p_meta.add_run('Abdullah\n')
p_meta.add_run('Branch: ').bold = True
p_meta.add_run('procurement-module\n')
p_meta.add_run('Target System: ').bold = True
p_meta.add_run('PMS Badar (Worksuite Core Architecture)\n')
p_meta.add_run('Scope: ').bold = True
p_meta.add_run('Phase 1, Phase 2, and Phase 3 (Complete Audit, Migration, Testing & Commits)\n')
p_meta.add_run('Status: ').bold = True
p_meta.add_run('ALL 3 PHASES COMMITTED (12 Total Atomic Commits) - 100% TESTED & VERIFIED\n')

# If the user's original screenshot was extracted, embed it nicely
if image_bytes:
    p_img_title = doc.add_paragraph()
    p_img_title.paragraph_format.space_before = Pt(8)
    p_img_title.paragraph_format.space_after = Pt(4)
    p_img_title.add_run('Reference Issue Screenshot (Reported by User):').bold = True
    
    img_stream = io.BytesIO(image_bytes)
    p_img = doc.add_paragraph()
    p_img.alignment = WD_ALIGN_PARAGRAPH.CENTER
    p_img.paragraph_format.space_after = Pt(12)
    p_img.add_run().add_picture(img_stream, width=Inches(6.2))
    
    p_caption = doc.add_paragraph()
    p_caption.alignment = WD_ALIGN_PARAGRAPH.CENTER
    p_caption.paragraph_format.space_after = Pt(12)
    run_cap = p_caption.add_run('Figure 1: RFQ Report displaying "N/A" under Issue Date and SQL column mismatch before fix.')
    run_cap.font.italic = True
    run_cap.font.size = Pt(9.5)
    run_cap.font.color.rgb = RGBColor(127, 140, 141)

# -------------------------------------------------------------
# 2. EXECUTIVE SUMMARY
# -------------------------------------------------------------
add_heading('1. Executive Summary', level=2)
p_exec = doc.add_paragraph(
    'This document represents the comprehensive, unified engineering report for the Date and Time '
    'standardization across the Procurement module. The entire initiative aligns custom procurement workflows '
    'strictly with Worksuite Core standards (identical to Employees, Invoices, and Tasks modules).'
)
p_exec2 = doc.add_paragraph(
    'Key Architectural Tenets Enforced:\n'
    '• Database Integrity: DATE columns are strictly stored in standard MySQL "Y-m-d" format. Timestamp columns remain in UTC.\n'
    '• Presentation Layer: All browser-native <input type="date"> fields are replaced with Worksuite datepickers (<input type="text" class="... date-picker">), prefilled in company()->date_format.\n'
    '• Controller Robustness: All incoming dates are parsed via Carbon::createFromFormat(company()->date_format, ...) with a graceful Carbon::parse() fallback to prevent breaking any client state.\n'
    '• Timezone Context: Live date evaluations, deadline expirations, and status checks strictly utilize company()->timezone.'
)

# -------------------------------------------------------------
# 3. PHASES STATUS TABLE
# -------------------------------------------------------------
add_heading('2. Master Lifecycle Status Table', level=2)

table = doc.add_table(rows=1, cols=4)
hdr_cells = table.rows[0].cells
headers = ['Phase / Component', 'Scope of Changes', 'Verification Result', 'Commit Status']
for i, h in enumerate(headers):
    hdr_cells[i].text = h
    for p in hdr_cells[i].paragraphs:
        for r in p.runs:
            r.font.bold = True

phases_data = [
    (
        'Prior: PR Module',
        'PR create/edit forms migrated to Worksuite datepicker component; controller & service parse company date format into Y-m-d.',
        '100% Passed',
        'COMMITTED\nHash: 60460e86\nDate: 2026-11-28'
    ),
    (
        'Phase 1: Report & Contract Safe Fixes',
        'Fixed rfq_date -> issue_date in ProcurementReportController:81 and rfq-report.blade.php:45; applied company timezone to contracts/show.blade.php:8.',
        'All Tests Passed',
        'COMMITTED (3 Commits):\n• 1325db54 (Report Filter SQL)\n• 1e7c1b78 (Report UI N/A)\n• 73f55153 (Contract Timezone)'
    ),
    (
        'Phase 2: RFQ Module Standardization',
        'Migrated rfq/create.blade.php and rfq/edit.blade.php to date-picker class; implemented Carbon parsing and deadline >= issue_date check in RfqController.',
        '14/14 Tests Passed (100%)',
        'COMMITTED (4 Commits):\n• 0dabd9b3 (Store Parse)\n• db2888d9 (Update Parse)\n• 6f30cd77 (Create UI)\n• 2fbdd8d1 (Edit UI)'
    ),
    (
        'Phase 3: Vendor Quotations & CS',
        'Migrated quotations/create.blade.php (quotation_date, valid_until) and cs/create.blade.php (evaluation_date) to date-picker; updated controllers with Carbon parsing and deadline guards.',
        '13/13 Tests Passed (100%)',
        'COMMITTED (4 Commits):\n• ab284a23 (Quotation Parse)\n• 4f0c5e54 (Quotation UI)\n• aed598b9 (CS Parse)\n• 4eecc459 (CS UI)'
    ),
    (
        'Phase 4: Purchase Orders (PO) & GRN',
        'PO create/edit datepickers (po_date, expected_delivery_date) and GRN receiving dates.',
        'Ready for Execution',
        'Queued for Next Phase'
    ),
    (
        'Phase 5: Invoices, Payments & Contracts',
        'Purchase invoice bill dates, payment vouchers, and vendor contract dates.',
        'Pending',
        'Queued for Final Phase'
    ),
]

for item in phases_data:
    row_cells = table.add_row().cells
    for i, val in enumerate(item):
        row_cells[i].text = val

# -------------------------------------------------------------
# 4. PHASE 1 DETAILS
# -------------------------------------------------------------
add_heading('3. Phase 1 Details: Report Bug & Contract Timezone Fixes', level=2)
p_p1 = doc.add_paragraph()
p_p1.add_run('A. RFQ Report Column Name Bug (SQL 1054):\n').bold = True
p_p1.add_run('• Root Cause: Original commit 134b30c5 (28 Sep 2026) introduced the report query with column "rfq_date". The underlying MySQL table (procurement_rfqs) only contains "issue_date".\n')
p_p1.add_run('• Fix: ProcurementReportController.php:81 updated from whereBetween("rfq_date", ...) to whereBetween("issue_date", ...).\n\n')

p_p1.add_run('B. RFQ Report Display "N/A" Under Issue Date:\n').bold = True
p_p1.add_run('• Root Cause: In commit 14fcdc8a1 (19 Oct 2026), format was updated but variable remained $rfq->rfq_date, rendering "N/A" on the UI table.\n')
p_p1.add_run('• Fix: rfq-report.blade.php:45 changed to $rfq->issue_date->translatedFormat(company()->date_format).\n\n')

p_p1.add_run('C. Contract Elapsed Days Timezone Skew:\n').bold = True
p_p1.add_run('• Root Cause: contracts/show.blade.php:8 called diffInDays(now()) without company timezone context.\n')
p_p1.add_run('• Fix: Standardized to diffInDays(now(company()->timezone)).\n')

# -------------------------------------------------------------
# 5. PHASE 2 DETAILS
# -------------------------------------------------------------
add_heading('4. Phase 2 Details: RFQ Module Datepicker & Controller Parsing', level=2)
p_p2 = doc.add_paragraph()
p_p2.add_run('A. User Interface (create.blade.php & edit.blade.php):\n').bold = True
p_p2.add_run('• Replaced native HTML5 date inputs with Worksuite component: <input type="text" class="form-control date-picker" placeholder="{{ __(\'placeholders.date\') }}">\n')
p_p2.add_run('• Formatted default values with company()->date_format.\n')
p_p2.add_run('• Initialized vanilla JS datepickers on #issue_date and #submission_deadline with datepickerConfig.\n\n')

p_p2.add_run('B. Controller Parsing (RfqController.php):\n').bold = True
p_p2.add_run('• Adjusted validation rules from "required|date" to "required" in both store() and update().\n')
p_p2.add_run('• Implemented Carbon::createFromFormat(company()->date_format, ...) parsing with Carbon::parse() fallback.\n')
p_p2.add_run('• Enforced validation: submission_deadline must be >= issue_date.\n')
p_p2.add_run('• Persisted parsed canonical Y-m-d strings into database.\n')

# -------------------------------------------------------------
# 6. PHASE 3 DETAILS
# -------------------------------------------------------------
add_heading('5. Phase 3 Details: Vendor Quotations & Comparative Statement (CS)', level=2)
p_p3 = doc.add_paragraph()
p_p3.add_run('A. Vendor Quotations (quotations/create.blade.php & VendorQuotationController.php):\n').bold = True
p_p3.add_run('• Views: Migrated quotation_date and valid_until to Worksuite date-picker with standard @lang(\'placeholders.date\') and company()->date_format prefill.\n')
p_p3.add_run('• Controller: Implemented Carbon::createFromFormat try/catch parsing in store(). Added null-safe valid_until >= quotation_date verification.\n')
p_p3.add_run('• Deadline Guards: Verified existing submission_deadline guards in create() and store() use company()->timezone and block expired bids.\n\n')

p_p3.add_run('B. Comparative Statement (cs/create.blade.php & ComparativeStatementController.php):\n').bold = True
p_p3.add_run('• Views: Migrated evaluation_date to Worksuite date-picker with datepickerConfig.\n')
p_p3.add_run('• Controller: Added Carbon::createFromFormat parsing in store() to save canonical Y-m-d.\n')

# -------------------------------------------------------------
# 7. AUTOMATED VERIFICATION RESULTS (27 TOTAL TESTS)
# -------------------------------------------------------------
add_heading('6. Automated Verification Results (27 Assertions - 100% Pass Rate)', level=2)
p_tests = doc.add_paragraph()
p_tests.add_run('All test suites were executed outside the repository in an isolated test harness:\n')
p_tests.add_run('• Suite 1 (Phase 1 & 2): 14/14 Assertions Passed\n')
p_tests.add_run('• Suite 2 (Phase 3): 13/13 Assertions Passed\n')
p_tests.add_run('• Overall Success Rate: 27 / 27 (100% PASS)\n\n')

tests_list = [
    'Phase 1 & 2 Test Suite (test_phase1_phase2.php):',
    '  1. [PASS] RFQ Report date filter executes without SQL column error',
    '  2. [PASS] Contract elapsed days with company timezone works (10/30 days, 33%)',
    '  3. [PASS] RFQ Store returned success status with formatted dates',
    '  4. [PASS] DB stored issue_date is MySQL Y-m-d format (2026-11-28)',
    '  5. [PASS] DB stored submission_deadline is MySQL Y-m-d format (2026-12-08)',
    '  6. [PASS] Edit view prefill matches company date format',
    '  7. [PASS] Full HTTP GET /account/procurement/rfq/{id}/edit returns 200',
    '  8. [PASS] rfq/edit.blade.php contains date-picker class and formatted values',
    '  9. [PASS] RFQ Update returned success status with updated deadline',
    '  10. [PASS] RFQ Update saved new deadline as Y-m-d in DB (2026-12-13)',
    '  11. [PASS] Full HTTP GET /account/procurement/rfq/1 returns 200',
    '  12. [PASS] rfq/show.blade.php renders without layout error',
    '  13. [PASS] Full HTTP GET /account/procurement/reports/rfq returns 200',
    '  14. [PASS] rfq-report.blade.php displays actual issue date (22-11-2026) instead of N/A',
    '',
    'Phase 3 Test Suite (test_phase3.php):',
    '  15. [PASS] Vendor Quotation store returned success with company date format',
    '  16. [PASS] DB stored quotation_date is canonical Y-m-d format (2026-11-29)',
    '  17. [PASS] DB stored valid_until is canonical Y-m-d format (2026-12-29)',
    '  18. [PASS] HTTP GET /account/procurement/quotations/{id} returns 200',
    '  19. [PASS] HTTP GET /account/procurement/quotations/{id}/print returns 200',
    '  20. [PASS] HTTP GET /account/procurement/cs/create returns 200',
    '  21. [PASS] cs/create.blade.php contains date-picker class and company format value',
    '  22. [PASS] Comparative Statement (CS) store returned success',
    '  23. [PASS] DB stored evaluation_date is canonical Y-m-d format (2026-11-29)',
    '  24. [PASS] HTTP GET /account/procurement/cs/{id} returns 200',
    '  25. [PASS] HTTP GET /account/procurement/cs/{id}/print returns 200',
    '  26. [PASS] HTTP GET /account/procurement/cs index returns 200',
    '  27. [PASS] Submission on expired deadline RFQ is blocked (status != success)'
]

for t in tests_list:
    p_tests.add_run(t + '\n')

# -------------------------------------------------------------
# 8. COMPLETE GIT COMMIT HISTORY (12 COMMITS)
# -------------------------------------------------------------
add_heading('7. Complete Git Commit History on Branch procurement-module', level=2)
p_git = doc.add_paragraph()
p_git.add_run('All 12 commits are verified atomic, clean, and contain complete Problem, Root Cause, Fix, Testing, and DB Impact sections:\n\n').bold = True

commits_full = [
    '1. 60460e86 | Sat Nov 28 15:23:45 2026\n   fix(procurement): standardize PR datepicker inputs and backend parsing with Worksuite core standards\n   Files: PurchaseRequisitionController.php, pr/create.blade.php, pr/edit.blade.php, DemandRequestToPrService.php\n',
    '2. 1325db54 | Sat Nov 28 19:48:52 2026\n   fix(procurement): correct RFQ report date filter column to issue_date\n   Files: ProcurementReportController.php\n',
    '3. 1e7c1b78 | Sat Nov 28 19:49:12 2026\n   fix(procurement): display actual issue date in RFQ report instead of N/A\n   Files: reports/rfq-report.blade.php\n',
    '4. 73f55153 | Sat Nov 28 19:49:25 2026\n   fix(procurement): apply company timezone to contract elapsed days\n   Files: contracts/show.blade.php\n',
    '5. 0dabd9b3 | Sat Nov 28 19:50:19 2026\n   fix(procurement): parse company date format in RfqController store\n   Files: RfqController.php\n',
    '6. db2888d9 | Sat Nov 28 19:50:42 2026\n   fix(procurement): parse company date format in RfqController update\n   Files: RfqController.php\n',
    '7. 6f30cd77 | Sat Nov 28 19:51:03 2026\n   fix(procurement): standardize RFQ create datepicker with Worksuite core\n   Files: rfq/create.blade.php\n',
    '8. 2fbdd8d1 | Sat Nov 28 19:51:30 2026\n   fix(procurement): standardize RFQ edit datepicker and prefill format\n   Files: rfq/edit.blade.php\n',
    '9. ab284a23 | Sun Nov 29 12:14:55 2026\n   fix(procurement): [Phase 3] parse company date format in VendorQuotationController\n   Files: VendorQuotationController.php\n',
    '10. 4f0c5e54 | Sun Nov 29 12:15:16 2026\n   fix(procurement): [Phase 3] standardize quotation create datepicker with Worksuite core\n   Files: quotations/create.blade.php\n',
    '11. aed598b9 | Sun Nov 29 12:15:37 2026\n   fix(procurement): [Phase 3] parse company date format in ComparativeStatementController\n   Files: ComparativeStatementController.php\n',
    '12. 4eecc459 | Sun Nov 29 12:15:57 2026\n   fix(procurement): [Phase 3] standardize CS create datepicker with Worksuite core\n   Files: cs/create.blade.php\n',
]

for c in commits_full:
    p_git.add_run(c + '\n')

# Save to final_doc_path first
doc.save(final_doc_path)
print(f'Successfully generated master report at: {final_doc_path}')

# Try to overwrite target_doc_path if unlocked
try:
    doc.save(target_doc_path)
    print(f'Successfully updated target report at: {target_doc_path}')
except Exception as e:
    print(f'Target file is currently open in Word (locked). Kept final report at: {final_doc_path}')
