# PMS Badar — Complete Procurement Flow Click-by-Click Demo & Walkthrough Guide

> **Language:** Simple Hinglish (Roman Urdu + English Technical Terms)  
> **Audience:** Junior Developers, Testers, aur Demo Presenters ke liye  
> **Example Scenario:** **100 Units of "Industrial Bearings"** ki complete procurement (PR se lekar Payment aur Auto-Close tak, with 2 Partial Shipments: 60 + 40).  
> **Rule:** Codebase ke exact active routes, permissions, aur database status logic par based hai.

---

## 🎯 Example Data Setup (Jo Hum Demo / Testing Mein Use Karenge)

- **Product:** Industrial Bearings (Code: `PRD-00010`, Home Warehouse: Main Store)
- **Target Quantity:** 100 Units
- **Estimated Unit Rate:** $50.00 (Total PR: $5,000.00)
- **Department:** Operations / Maintenance (Budget Available: >= $5,000.00)
- **Vendors:**
  - **Vendor A (Apex Supplies - VND-00001):** Quote = $48.00 / unit (Winning Vendor)
  - **Vendor B (Beta Traders - VND-00002):** Quote = $52.00 / unit
  - **Vendor C (Crest Corp - VND-00003):** Quote = $49.50 / unit

---

## 🧭 Step-by-Step Click-by-Click Walkthrough

```
+--------------------------------------------------------------------------------------------------------------------+
|                                             PROCUREMENT FLOW MAP                                                   |
+--------------------------------------------------------------------------------------------------------------------+
|                                                                                                                    |
|  [Step 1: PR Create] ---> [Step 2: PR Approve] ---> [Step 3: RFQ Publish] ---> [Step 4: 3 Quotes Entry]          |
|                                                                                                  |                 |
|  [Step 8: GRN 1 (60 Qty)] <--- [Step 7: PO Issue] <--- [Step 6: PO Create] <--- [Step 5: CS Eval & Approve] <----+ |
|         |                                                                                                          |
|  [Step 9: QC 1 (Pass 60)] ---> [Stock +60]                                                                         |
|         |                                                                                                          |
|  [Step 10: GRN 2 (40 Qty)] ---> [Step 11: QC 2 (Pass 40)] ---> [Stock +40 (Total 100)]                            |
|                                         |                                                                          |
|  [Step 14: PO & PR Auto-Close] <--- [Step 13: Payment $4,800] <--- [Step 12: 3-Way Match Invoice $4,800]          |
+--------------------------------------------------------------------------------------------------------------------+
```

---

### 🔹 STEP 1: Purchase Requisition (PR) Banayein

- **Kisko Login Karna Hai:** Requester (`Employee` ya `User` jiske paas `add_purchase_requisition` permission ho).
- **Menu Path:** Sidebar me `Procurement` ➡️ `Purchase Requisitions (PR)`.
- **URL:** `http://127.0.0.1:8000/account/procurement/pr/create`
- **Form Mein Kya Fill Karna Hai:**
  1. **Department:** Operations / Maintenance select karein.
  2. **Request Date & Required Date:** Aaj ki date / Requirement date dalein.
  3. **Priority:** `Medium` ya `High` choose karein.
  4. **Line Items Grid:**
     - Item Name: `Industrial Bearings`
     - Product: Catalog se `PRD-00010 - Industrial Bearings` choose karein.
     - Quantity: `100`
     - Estimated Unit Price: `50.00` (Total banega `$5,000.00`).
  5. **Remarks:** "Urgent factory maintenance requirement".
  6. **Action:** Click **"Submit for Approval"** (ya "Save as Draft" karke view se submit karein).
- **Result & Status:**
  - PR create ho kar save hogi (`PR-2026-0001`).
  - Status = **`pending_approval`**.
  - Stock Effect: **0 (Koi stock change nahi)**.
  - Budget Effect: Department budget se `$5,000.00` soft-block (hold) ho jayega.
- ⚠️ **Common Mistake / Blocker:**
  - Agar department budget me available balance `$5,000.00` se kam hoga, to system red error alert dega: *"Requisition total exceeds available department budget"*.

---

### 🔹 STEP 2: PR Approve Karein (HOD / Management)

- **Kisko Login Karna Hai:** HOD / Manager ya `Admin` jiske paas `approve_purchase_requisition` permission ho.
  *(Important: Non-admin requester khud approve nahi kar sakta — D1 Self-Approval Prevention block karega, except Admin who has all privileges).*
- **Menu Path:** Sidebar ➡️ `Procurement` ➡️ `Purchase Requisitions (PR)` ➡️ Click `PR-2026-0001`.
- **URL:** `http://127.0.0.1:8000/account/procurement/pr/{id}`
- **Action:**
  1. Top right action bar me blue **"Approve"** button par click karein.
  2. Modal open hoga: Approval Remarks dalein (e.g., "Approved for RFQ process").
  3. Click **"Confirm Approval"**.
- **Result & Status:**
  - PR Status = **`approved`** (Green badge).
  - Authorization Timeline me Step 1 approved log record ho jayega.
  - Action bar me **"Create RFQ from this PR"** button active ho jayega.
- ⚠️ **Common Mistake / Blocker:**
  - Agar PR create karne wala non-admin employee khud approve karne ki koshish karega (except Admin, who has all privileges), to system error show karega: *"You created or requested this document, so you cannot approve it. Please ask your department HOD or another authorised approver to approve it."*

---

### 🔹 STEP 3: RFQ Create & Publish Karein

- **Kisko Login Karna Hai:** Procurement Officer (`manage_rfq` permission).
- **Menu Path:** PR Show view se direct **"Create RFQ from this PR"** click karein ya `Procurement` ➡️ `Requests for Quotation (RFQ)` ➡️ `+ Create RFQ`.
- **URL:** `http://127.0.0.1:8000/account/procurement/rfq/create?pr_id={id}`
- **Form Details:**
  - Linked PR automatic select hogi (`PR-2026-0001`).
  - Items grid automatic 100 units bearings pre-fill karega.
  - **Invited Vendors (Multi-select):** Vendor A (Apex), Vendor B (Beta), aur Vendor C (Crest) ko check/select karein.
  - **Submission Deadline:** Future date (e.g. 5 din baad) select karein.
  - Click **"Create & Publish RFQ"**.
- **Result & Status:**
  - RFQ generate hogi (`RFQ-2026-0001`).
  - RFQ Status = **`published`** (bids lene ke liye open).
  - Linked PR Status automatic change ho kar **`converted_to_rfq`** ban jayega.
- ⚠️ **Common Mistake / Blocker:**
  - Agar non-approved (Draft ya Pending) PR select karne ki koshish karenge to backend block kar dega: *"Only approved Purchase Requisitions can be converted to an RFQ"*.

---

### 🔹 STEP 4: 3 Vendors Ki Quotations Enter Karein

- **Kisko Login Karna Hai:** Procurement Officer (`manage_vendor_quotations`).
- **Menu Path:** `RFQ-2026-0001` Show page kholen (`/account/procurement/rfq/{id}`).
- **Action (Repeat 3 times for 3 Vendors):**
  1. **Quote 1 (Vendor A - Apex Supplies):**
     - Click **"Add Quote"** button on RFQ page.
     - Vendor: `Apex Supplies (VND-00001)`
     - Unit Price: `$48.00`, Qty: `100`, Delivery Timeline: `3 Days`, Warranty: `12 Months`.
     - Click **"Save Quotation"** -> Generates `QUOT-2026-0001`.
  2. **Quote 2 (Vendor B - Beta Traders):**
     - Click **"Add Quote"** again.
     - Vendor: `Beta Traders (VND-00002)`, Unit Price: `$52.00`, Delivery: `7 Days`.
     - Click **"Save Quotation"** -> Generates `QUOT-2026-0002`.
  3. **Quote 3 (Vendor C - Crest Corp):**
     - Click **"Add Quote"** again.
     - Vendor: `Crest Corp (VND-00003)`, Unit Price: `$49.50`, Delivery: `5 Days`.
     - Click **"Save Quotation"** -> Generates `QUOT-2026-0003`.
- **Result & Status:**
  - RFQ show page par Received Quotations table me 3 quotes display hone lagenge.
- ⚠️ **Common Mistake / Blocker:**
  - Agar RFQ ka deadline date guzar chuka ho ya RFQ status draft ho to system quote create nahi karne dega.

---

### 🔹 STEP 5: Comparative Statement (CS) Banayein aur Approve Karein

- **Kisko Login Karna Hai:** Procurement Officer (`manage_comparative_statements`).
- **Menu Path:** Sidebar ➡️ `Procurement` ➡️ `Comparative Statements (CS)` ➡️ `+ Create CS`.
- **URL:** `http://127.0.0.1:8000/account/procurement/cs/create?rfq_id={id}`
- **Form Details:**
  1. Linked RFQ select karein (`RFQ-2026-0001`).
  2. System teeno vendor quotes ka comparison grid load karega.
  3. Lowest Price (`$48.00` - Apex) auto highlight hoga.
  4. **Recommended Vendor:** `Apex Supplies` select karein.
  5. Recommendation Notes: "Lowest bid with fastest 3-day delivery timeline".
  6. Click **"Generate CS & Submit for Approval"**.
- **CS Approval:**
  - HOD / Management / Admin user CS show page (`/account/procurement/cs/{id}`) par ja kar **"Approve"** par click karega.
- **Result & Status:**
  - CS Number generate hoga (`CS-2026-0001`).
  - Status = **`approved`**.
  - CS Show page par **"Generate Purchase Order"** button enable ho jayega.
- ⚠️ **Common Mistake / Blocker:**
  - CS create karne ke liye RFQ par kam az kam 1 valid quotation hona zaroori hai. Blacklisted vendor ko recommend nahi kiya ja sakta.

---

### 🔹 STEP 6: Purchase Order (PO) Generate & Approve Karein

- **Kisko Login Karna Hai:** Procurement Officer banayega; Finance/Director approve karega.
- **Menu Path:** CS Show view se direct **"Generate Purchase Order"** click karein.
- **URL:** `http://127.0.0.1:8000/account/procurement/po/create?cs_id={id}`
- **Form Details:**
  - Winning Vendor (`Apex Supplies`), items (100 units bearings), rate (`$48.00`), total (`$4,800.00`) auto prefill ho jayenge.
  - **Delivery Warehouse:** `Main Store` select karein.
  - **Expected Delivery Date:** Date select karein.
  - Click **"Create Purchase Order"**.
- **PO Tiered Approval:**
  - Finance Head / Admin PO view (`/account/procurement/po/{id}`) par ja kar **"Authorize Purchase Order"** click karega.
  - Status transitions: `draft` ➡️ `pending_approval` ➡️ `approved`.
  - Budget Action: PR ka `$5,000.00` hold release ho jayega aur exact `$4,800.00` actual budget consume ho jayega.
- ⚠️ **Common Mistake / Blocker:**
  - **Single Active PO Rule:** Ek CS par sirf ek hi active PO ban sakta hai. Agar dobara banane ki koshish karenge to redirect error aayega: *"An active Purchase Order already exists for this Comparative Statement"*.

---

### 🔹 STEP 7: PO ko Vendor ko Issue Karein

- **Kisko Login Karna Hai:** Procurement Officer (`manage_purchase_order`).
- **URL:** `/account/procurement/po/{id}`
- **Action:** Header action bar me cyan **"Issue PO to Vendor"** button click karein.
- **Result & Status:**
  - PO Status = **`sent_to_vendor`** (Is status par Store department receiving shuru kar sakta hai).

---

### 🔹 STEP 8: First Shipment Receive Karein (GRN 1: 60 Units)

- **Kisko Login Karna Hai:** Store Keeper (`manage_grn`).
- **Menu Path:** Sidebar ➡️ `Procurement` ➡️ `Goods Received Notes (GRN)` ➡️ `+ Create GRN`.
- **URL:** `http://127.0.0.1:8000/account/procurement/grn/create?po_id={id}`
- **Form Details:**
  1. PO select karein (`PO-2026-0001`).
  2. Delivery Challan No: `DC-APEX-901`.
  3. Gate Pass No: `GP-IN-2026-042`.
  4. Receiving Warehouse: `Main Store`.
  5. **Items Grid:** Ordered: 100, Received Qty: **`60`** dalein.
  6. Click **"Save GRN"**.
- **Result & Status:**
  - GRN 1 generate hogi (`GRN-2026-0001`), Status = `pending_inspection`.
  - PO Status automatic update ho kar **`partial_received`** ban jayega.
  - Stock Effect: **0 (Abhi stock nahi badha, QC pending hai)**.
- ⚠️ **Common Mistake / Blocker:**
  - Agar received quantity me 100 se zyada (e.g. 105) dalenge to over-receipt error throw hoga.

---

### 🔹 STEP 9: GRN 1 ki Quality Inspection (QC) Karein — [STOCK UPDATE POINT]

- **Kisko Login Karna Hai:** Store Manager / Quality Inspector (`manage_quality_inspection`).
- **URL:** GRN 1 Show Page (`/account/procurement/grn/{id}`).
- **Action:**
  1. Blue **"Perform QC Inspection"** button click karein.
  2. Modal me items verify karein:
     - Received: `60`
     - **Accepted Qty:** `60` (Passed)
     - Rejected Qty: `0`
     - Damaged Qty: `0`
     - Overall Status: `Passed`
     - Remarks: "All 60 units verified and in good condition".
  3. Click **"Submit Inspection"**.
- **Result & Status:**
  - QC report generate hogi (`QC-2026-0001`).
  - GRN 1 Status = **`inspected`**.
  - 💥 **REAL INVENTORY STOCK EFFECT:**
    - `inventory_product_warehouse.current_stock` Main Store me **+60** increment ho jayega.
    - `inventory_transactions` me row write hogi: `transaction_type = 'grn'`, `source_type = 'grn'`, `in_qty = 60`.

---

### 🔹 STEP 10: Second Shipment Receive Karein (GRN 2: Remaining 40 Units)

- **Kisko Login Karna Hai:** Store Keeper (`manage_grn`).
- **URL:** `/account/procurement/grn/create?po_id={id}`
- **Form Details:**
  1. Same PO select karein (`PO-2026-0001`).
  2. UI dikhayega: Ordered: `100`, Previously Received: `60`, **Pending: `40`**.
  3. Delivery Challan No: `DC-APEX-945`.
  4. Received Qty: **`40`** dalein.
  5. Click **"Save GRN"**.
- **Result & Status:**
  - GRN 2 generate hogi (`GRN-2026-0002`).
  - Cumulative quantity ab `100/100` poori ho gayi.
  - PO Status automatic update ho kar **`fully_received`** ban jayega.

---

### 🔹 STEP 11: GRN 2 ki Quality Inspection (QC) Karein — [STOCK UPDATE POINT]

- **Kisko Login Karna Hai:** Store Manager / Quality Inspector.
- **URL:** GRN 2 Show Page (`/account/procurement/grn/{id}`).
- **Action:**
  1. Click **"Perform QC Inspection"**.
  2. Accepted Qty: **`40`**, Rejected: `0`, Status: `Passed`.
  3. Click **"Submit Inspection"**.
- **Result & Status:**
  - 💥 **REAL INVENTORY STOCK EFFECT:**
    - Main Store warehouse stock me mazeed **+40** add honge (Total stock = **100 units**).
    - `inventory_transactions` ledger me doosri row log hogi (`in_qty = 40`).

---

### 🔹 STEP 12: Purchase Invoice Entry & 3-Way Matching

- **Kisko Login Karna Hai:** Accounts Officer (`manage_purchase_invoice`).
- **Menu Path:** Sidebar ➡️ `Procurement` ➡️ `Invoices & 3-Way Match` ➡️ `+ Record Invoice`.
- **URL:** `/account/procurement/invoices/create`
- **Form Details:**
  1. Vendor: `Apex Supplies`.
  2. PO Reference: `PO-2026-0001`.
  3. **Multi-GRN Selection:** `GRN-2026-0001` (60) aur `GRN-2026-0002` (40) dono ko select/link karein.
  4. Vendor Invoice Number: `INV-APEX-7781`.
  5. Invoice Date & Due Date dalein.
  6. Total Amount: `$4,800.00`.
  7. Click **"Save & Match Invoice"**.
- **Approval:**
  - Finance Manager Invoice show page (`/account/procurement/invoices/{id}`) par ja kar **"Approve Invoice"** karega.
- **Result & Status:**
  - Invoice Number generate hoga (`PINV-2026-0001`).
  - 3-Way Match Status = **`matched`** (Green badge: Rate $48 matched PO rate, 100 Qty matched inspected GRN qty).
  - Invoice Status = **`approved`**, Balance Due = **`$4,800.00`**.
- ⚠️ **Common Mistake / Blocker:**
  - Agar GRN inspection abhi pending ho to invoice us GRN ko include nahi kar sakti. Item-wise billed quantity inspected passed quantity se zyada nahi ho sakti.

---

### 🔹 STEP 13: Payment Voucher Disburse Karein

- **Kisko Login Karna Hai:** Accounts / Cashier (`manage_procurement_payments`).
- **Menu Path:** Sidebar ➡️ `Procurement` ➡️ `Payments & Bank Ledger` ➡️ `+ Record Payment Voucher`.
- **URL:** `/account/procurement/payments/create?invoice_id={id}`
- **Form Details:**
  1. Linked Invoice select karein (`PINV-2026-0001` - Balance: `$4,800.00`).
  2. Payment Type: `Full Payment`.
  3. Payment Method: `Bank Transfer`.
  4. Bank Account: Company Bank Account select karein.
  5. Amount: `$4,800.00`.
  6. Click **"Submit Payment Voucher"**.
- **Payment Approval:**
  - Finance Head Payment show page (`/account/procurement/payments/{id}`) par ja kar **"Approve & Release Payment"** click karega.
- **Result & Status:**
  - Payment Voucher generate hoga (`PV-2026-0001`), Status = **`paid`**.
  - Linked Invoice (`PINV-2026-0001`) ka `balance_due` decrement ho kar **`$0.00`** ho jayega.
- ⚠️ **Common Mistake / Blocker:**
  - System overpayment allow nahi karta (`Amount > Invoice Balance Due` hone par validation error aayega).

---

### 🔹 STEP 14: System Auto-Close (PO aur PR Automatic Close)

- **Execution:** Step 13 me payment approve hote hi backend automatic `ProcurementPurchaseOrder::checkAndAutoClose()` trigger karega.
- **System Verification:**
  1. `Total Ordered (100) == Total Received (100)`? -> **YES**
  2. `All linked invoices matched`? -> **YES**
  3. `All linked invoices balance due == $0.00`? -> **YES**
- **Final Document State:**
  - `PO-2026-0001` Status = **`closed`** (Dark badge).
  - `PR-2026-0001` Status = **`closed`** (Dark badge).
  - Universal Document Chain show view par PR se lekar Payment tak saari nodes **Green (Completed)** ho jayengi.

---

## 🛑 Where Documents Can Get Stuck (Troubleshooting Table)

Agar flow me koi document aage nahi badh raha, to is table se check karein ke kaunsa action pending hai:

| Document | Current Status | Kis Cheez Ka Wait Kar Raha Hai? | Action Kisko Lena Hai? | Solution / Next Step |
|---|---|---|---|---|
| **Purchase Requisition (PR)** | `draft` | Approval ke liye submit nahi hua | Requester (Creator) | PR show page khol kar **"Submit for Approval"** click karein. |
| **Purchase Requisition (PR)** | `pending_approval` | HOD / Manager approval ka wait hai | HOD / Matrix Approver | HOD login kare (Creator nahi, except Admin who has all privileges) aur PR show page se **"Approve"** click karein. |
| **Purchase Requisition (PR)** | `sent_back` | Requisition me correction required hai | Requester (Creator) | PR edit view kholen, required changes karein aur dobara submit karein. |
| **Purchase Requisition (PR)** | `approved` | RFQ create hone ka wait hai | Procurement Officer | Action bar se **"Create RFQ from this PR"** click karein. |
| **RFQ** | `draft` | Publish nahi hua | Procurement Officer | RFQ show page se **"Publish RFQ"** click karein. |
| **RFQ** | `published` | Vendor quotations ka wait hai | Procurement Officer | RFQ show page par ja kar **"Add Quote"** se vendor bids enter karein. |
| **Comparative Statement (CS)** | `draft` / `pending_approval` | Approval ka wait hai | HOD / Procurement Head | CS show view par **"Approve CS"** click karein. |
| **Purchase Order (PO)** | `draft` / `pending_approval` | Finance authorization ka wait hai | Finance Approver | PO show view se **"Authorize Purchase Order"** click karein. |
| **Purchase Order (PO)** | `approved` | Store receiving ke liye issue nahi hua | Procurement Officer | PO show view se **"Issue PO to Vendor"** click karein (Status `sent_to_vendor` hoga). |
| **Goods Received Note (GRN)** | `pending_inspection` | Quality Inspection (QC) ka wait hai | Store Manager / QC Inspector | **Stock abhi nahi badhega.** GRN view se **"Perform QC Inspection"** submit karein. |
| **Purchase Invoice (PINV)** | `draft` / `submitted` | Invoice approval aur 3-way match | Finance Manager | Invoice view se rates aur quantities verify karke **"Approve Invoice"** karein. |
| **Payment Voucher (PV)** | `pending_approval` | Disbursement approval ka wait hai | Finance Head / Director | Payment view se **"Approve & Release Payment"** click karein. |
| **Purchase Order (PO)** | `fully_received` (Not Closed) | Invoice payment pending hai | Accounts Department | Linked invoice par full payment voucher record karke approve karein (auto-close ho jayega). |

---

## 🔍 Code Audit Verification Notes

- Tamam menu URLs, button names, modal dialogs, status transitions, aur permission strings ko direct active Laravel controller files (`PurchaseRequisitionController`, `RfqController`, `ComparativeStatementController`, `PurchaseOrderController`, `GoodsReceivedNoteController`, `PurchaseInvoiceController`, `PaymentVoucherController`) se 100% verify kiya gaya hai.
- **Zero "TO VERIFY" Ambiguities:** Har step code me as-built execute hota hai.
