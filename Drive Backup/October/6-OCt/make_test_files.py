"""
Test file generator for the bulk Product Import.

Run:  python make_test_files.py      (needs: pip install openpyxl)
Makes 4 files in the same folder:
  test_mixed.xlsx      -> ~25 rows, valid + invalid cases (see test_mixed_expected.csv)
  test_limit_ok.xlsx   -> exactly LIMIT_OK rows   (must import)
  test_limit_over.xlsx -> LIMIT_OK + 1 rows       (must be rejected up front)
  test_mixed_expected.csv -> expected result for every row of test_mixed.xlsx

ONLY import these on your LOCAL / TEST database. Valid rows create real products.
Every product name starts with "ZZ TEST" so you can search and delete them later.
"""
import csv
import random
from openpyxl import Workbook
from openpyxl.styles import Font

# ======================= EDIT THESE TO MATCH YOUR SYSTEM =======================
# (category, sub category under that category) - sub category MUST belong to category
CATEGORY_PAIRS = [
    ("Computers And Printers", "Accessories"),
]
UNITS = ["Pcs"]
WAREHOUSES = ["Test Warehouse B"]
BRANDS = ["NEW BRAND"]

LIMIT_OK = 1000          # change if you change MAX_IMPORT_ROWS in the code
# Mimic the real template: "Instructions" sheet first, "Products" second.
# Set False to produce a file with only the "Products" sheet.
ADD_INSTRUCTIONS_SHEET_FIRST = True
# ================================================================================

HEADINGS = [
    "Product Name (*)", "Price (*)", "Category Name", "Sub Category Name",
    "HSN/SAC Code", "Unit Type", "Warehouse (*)", "Brand",
    "Minimum Stock", "Description",
]

random.seed(7)  # same dummy data every run
THINGS = ["Mouse", "Keyboard", "Monitor", "Laptop Stand", "USB Cable", "Webcam",
          "Headset", "Router", "Printer Ink", "Office Chair", "Desk Lamp",
          "Pen Drive", "HDMI Cable", "Power Strip", "Notebook", "Stapler"]
ADJ = ["Wireless", "Wired", "Premium", "Basic", "Compact", "Heavy Duty",
       "Slim", "Portable", "Official", "Standard"]
NOTES = ["Dummy product for import testing", "Test item - safe to delete",
         "Office use", "Generated test data", ""]


def pick_valid(i):
    cat, sub = CATEGORY_PAIRS[i % len(CATEGORY_PAIRS)]
    return cat, sub, UNITS[i % len(UNITS)], WAREHOUSES[i % len(WAREHOUSES)], BRANDS[i % len(BRANDS)]


def name(prefix, n):
    return f"ZZ TEST {prefix} {n:04d} {random.choice(ADJ)} {random.choice(THINGS)}"


def full_row(nm, i, price=None):
    cat, sub, unit, wh, brand = pick_valid(i)
    price = price if price is not None else round(random.choice([100, 250.5, 499, 1999, 75, 3200]) + (i % 7), 2)
    return [nm, price, cat, sub, "", unit, wh, brand, i % 50, random.choice(NOTES)]


def min_row(nm, i):
    wh = WAREHOUSES[i % len(WAREHOUSES)]
    return [nm, 150 + i, "", "", "", "", wh, "", "", ""]


def new_workbook(rows):
    wb = Workbook()
    if ADD_INSTRUCTIONS_SHEET_FIRST:
        ins = wb.active
        ins.title = "Instructions"
        ins["A1"] = "Test file - Instructions sheet (must be ignored by the import)"
        ins["A3"] = "Product Name"          # deliberately similar text, must NOT be read as data
        ws = wb.create_sheet("Products")
    else:
        ws = wb.active
        ws.title = "Products"
    ws.append(HEADINGS)
    for c in ws[1]:
        c.font = Font(bold=True)
    for r in rows:
        ws.append(r)
    return wb


def make_mixed():
    rows, expected = [], []   # expected: (excel_row, case, outcome, reason)

    def add(row, case, outcome, reason=""):
        rows.append(row)
        expected.append((len(rows) + 1, case, outcome, reason))   # +1 = heading row

    n = 0
    # 8 fully valid rows
    for _ in range(8):
        n += 1
        add(full_row(name("Valid", n), n), "Fully valid row", "IMPORTED")
    # 3 valid rows, only required columns
    for _ in range(3):
        n += 1
        add(min_row(name("Min", n), n), "Valid, only required columns (Name, Price, Warehouse)", "IMPORTED")

    cat, sub, unit, wh, brand = pick_valid(0)

    n += 1
    r = full_row(name("NoWH", n), n); r[6] = ""
    add(r, "Warehouse blank", "REJECTED", "Warehouse is required")

    n += 1
    r = full_row(name("BadWH", n), n); r[6] = "No Such Warehouse"
    add(r, "Warehouse does not exist", "REJECTED", "Warehouse 'No Such Warehouse' not found")

    n += 1
    r = full_row(name("NoPrice", n), n); r[1] = ""
    add(r, "Price blank", "REJECTED", "Price is required")

    n += 1
    r = full_row(name("TextPrice", n), n); r[1] = "abc"
    add(r, "Price = abc", "REJECTED", "Price must be a number >= 0")

    n += 1
    r = full_row(name("NegPrice", n), n); r[1] = -5
    add(r, "Price = -5", "REJECTED", "Price must be a number >= 0")

    n += 1
    r = full_row(name("BadCat", n), n); r[2] = "Fake Category"; r[3] = ""
    add(r, "Category does not exist", "REJECTED", "Category 'Fake Category' not found")

    n += 1
    r = full_row(name("BadSub", n), n); r[3] = "Sub Category That Does Not Exist"
    add(r, "Sub category does not exist / not under the category", "REJECTED", "Sub Category not found or not under Category")

    n += 1
    r = full_row(name("SubNoCat", n), n); r[2] = ""
    add(r, "Sub category filled but Category blank", "REJECTED", "Sub Category needs a Category")

    n += 1
    r = full_row(name("BadBrand", n), n); r[7] = "Brand That Does Not Exist"
    add(r, "Brand does not exist", "REJECTED", "Brand not found")

    n += 1
    r = full_row(name("BadUnit", n), n); r[5] = "Unit That Does Not Exist"
    add(r, "Unit does not exist", "REJECTED", "Unit not found")

    n += 1
    r = full_row(name("TextMin", n), n); r[8] = "abc"
    add(r, "Minimum Stock = abc", "REJECTED", "Minimum Stock must be a whole number >= 0")

    n += 1
    r = full_row(name("NegMin", n), n); r[8] = -3
    add(r, "Minimum Stock = -3", "REJECTED", "Minimum Stock must be a whole number >= 0")

    n += 1
    r = full_row(name("DecMin", n), n); r[8] = 2.5
    add(r, "Minimum Stock = 2.5", "REJECTED", "Minimum Stock must be a whole number >= 0")

    r = full_row("", n, price=100)
    add(r, "Product Name blank, other columns filled", "IGNORED", "Rows without a Product Name are ignored silently")

    dup_name = rows[0][0]
    r = full_row(dup_name, n + 1)
    add(r, "Same name as row 2 (repeated in this file)", "REJECTED", "Repeated in this file (row 2)")

    r = full_row(dup_name.upper(), n + 2)
    add(r, "Same name as row 2 but UPPERCASE", "REJECTED", "Names are matched case-insensitively -> repeated")

    n += 1
    r = full_row(f"ZZ TEST HTML {n:04d} <b>bold</b> 999", n); r[3] = "Sub Typo For HTML Test"
    add(r, "Name has HTML, sub category wrong", "REJECTED",
        "Error list must show the name as plain text (<b>bold</b> literally, NOT bold)")

    n += 1
    r = full_row(f"  ZZ TEST Spaces {n:04d}  ", n)
    add(r, "Name with leading/trailing spaces", "IMPORTED", "Name should be trimmed")

    return rows, expected


def make_many(prefix, count):
    rows = []
    for i in range(1, count + 1):
        rows.append(full_row(f"ZZ TEST {prefix} {i:04d} {random.choice(ADJ)} {random.choice(THINGS)}", i))
    return rows


def main():
    rows, expected = make_mixed()
    new_workbook(rows).save("test_mixed.xlsx")
    with open("test_mixed_expected.csv", "w", newline="", encoding="utf-8") as f:
        w = csv.writer(f)
        w.writerow(["Excel row", "Case", "Expected outcome", "Expected reason / note"])
        w.writerows(expected)

    new_workbook(make_many("Bulk", LIMIT_OK)).save("test_limit_ok.xlsx")
    new_workbook(make_many("Over", LIMIT_OK + 1)).save("test_limit_over.xlsx")

    imported = sum(1 for e in expected if e[2] == "IMPORTED")
    rejected = sum(1 for e in expected if e[2] == "REJECTED")
    ignored = sum(1 for e in expected if e[2] == "IGNORED")
    print(f"test_mixed.xlsx: {len(rows)} rows -> expect {imported} imported, {rejected} rejected, {ignored} ignored")
    print(f"test_limit_ok.xlsx: {LIMIT_OK} rows -> must import")
    print(f"test_limit_over.xlsx: {LIMIT_OK + 1} rows -> must be rejected up front")
    print("See test_mixed_expected.csv for the expected result of each row.")


if __name__ == "__main__":
    main()
