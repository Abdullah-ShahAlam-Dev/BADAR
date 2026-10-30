# 💰 04: Money Flow & Financial Integrity Gaps Backlog

> **Status:** Open Backlog / Architecture Deficiencies  
> **Domain:** Procurement & Accounts Payable Money-Flow Pipeline

---

## 🚨 1. Critical Financial Gaps Identified

### Gap P-1: Record Payment Button Hidden Until Invoice Fully Approved
- **Location:** `Modules/Procurement/Resources/views/invoices/show.blade.php:66`
- **Current Code:**
  ```blade
  @if($invoice->status === 'approved' && $invoice->balance_due > 0)
      <a href="...payments/create?invoice_id={{ $invoice->id }}">Record Payment Voucher</a>
  @endif
  ```
- **The Problem:** Agar koi invoice partial payment ya advance payment mangti hai, ya status 'submitted' ya 'pending_approval' par ho lekin finance department ko advance voucher post karna ho, to button invisible hota hai. Finance team payment create nahi kar sakti jab tak complete multi-tier approval execute na ho jaye.
- **Suggested Fix:**
  - Controller me explicit `$canRecordPayment` rule define karein.
  - Advance payment / partial payment workflow ko allow karein with appropriate permission checks (`record_payment_voucher`).

---

### Gap P-2: Missing Database Transaction & Row Locking (`lockForUpdate`) in Invoice Creation
- **Location:** `Modules/Procurement/Http/Controllers/PurchaseInvoiceController@store`
- **The Problem:**
  - Jab invoice create hoti hai, to ye check kiya jata hai ke invoiced quantity GRN accepted quantity se exceed na kare:
    `if ($totalInvoiced + $newInvoicedQty > $grnAcceptedQty) abort(...)`
  - **Concurrency Hazard:** Yahan na to `DB::beginTransaction()` use kiya gaya hai aur na hi GRN/PO item rows par `lockForUpdate()`.
  - Agar do users ek hi waqt me ek hi GRN par do invoices create karein, to dono checks simultaneously pass ho jayenge aur **double billing / over-invoicing** ho jayegi!
- **Suggested Fix:**
  - Enclose entire invoice creation in `DB::transaction(function() { ... })`.
  - Use `ProcurementPoItem::where('id', ...)->lockForUpdate()->first()` aur `ProcurementGrnItem::where('id', ...)->lockForUpdate()->first()`.

---

### Gap P-3: Department Budget Variance Reconciliation Gap
- **Location:** `Modules/Procurement/Services/BudgetService.php` & `PurchaseInvoiceController`
- **The Problem:**
  - Requisition (PR) approve hone par department budget block hota hai (`blocked_amount`).
  - PO generate hone par budget consume ho jata hai (`consumed_amount`).
  - **Lekin jab Final Invoice aati hai:** Agar invoice amount PO amount se mukhtalif ho (maslan vendor discount deta hai ya pricing variance hoti hai), to budget service **reconcile nahi hoti**!
  - Agar PO 100,000 ka tha aur Invoice 90,000 ki aayi, to 10,000 ka budget permanently "consumed" rehta hai aur department ko wapis credit nahi hota!
- **Suggested Fix:**
  - Invoice approval aur closure ke waqt `BudgetService::reconcileInvoiceVariance($invoice)` introduce karein jo PO vs Invoice difference ko department budget me adjust kare.

---

### Gap P-4: Cash Payment Ledger Entry Gap (Double-Entry Missing)
- **Location:** `Modules/Procurement/Http/Controllers/PaymentVoucherController@store`
- **The Problem:**
  - Jab payment method 'cash' select hota hai, to Payment Voucher create ho jata hai aur invoice ka `paid_amount` update ho jata hai.
  - **Lekin Cash in Hand / Petty Cash Ledger me koi entry debit/credit nahi hoti!**
  - Bank payments ke liye bank account select hota hai, lekin cash payment ledger ke kisi specific cash account se link nahi hoti, jis ki wajah se cash books reconcile nahi hotin.
- **Suggested Fix:**
  - Cash payments ke liye default company Cash Account configure karein aur double-entry journal entry post karein:
    - *Debit:* Accounts Payable (Vendor Account)
    - *Credit:* Petty Cash / Main Cash Account

---

### Gap P-5: Freight & Landed Cost Distribution Missing
- **Location:** `procurement_purchase_orders`, `procurement_grns`, `procurement_purchase_invoices`
- **The Problem:**
  - PO, GRN aur Invoices me freight charges, shipping fees, customs duties ya octroi ko line items ke andar allocate karne ka koi mechanism nahi hai.
  - Sirf flat `tax_amount` aur `discount_amount` exists.
  - Is ki wajah se raw material ki **Per-Unit Landed Cost (Inventory Valuation)** accurate nahi aati.
- **Suggested Fix:**
  - PO aur Invoice me `freight_amount` field add karein.
  - Landed cost distribution algorithm banayein jo freight ko items ke weight ya value ke hisab se unit cost me absorb kare.

---

## 🧪 2. "Verify Nahi Ho Saka" (Live Environment Test Gaps)

Darj-zail workflows static code analysis me identify hue hain lekin live staging/production environment me manually test / verify hona baaki hain:

| # | Workflow / Feature | Verification Gap (Kyun verify nahi ho saka) | Risk Level | Required Action |
| :-: | :--- | :--- | :---: | :--- |
| **1** | **Vendor Portal External Login & Quotation Submission** | External vendor authentication credentials aur live vendor portal route testing nahi hui ke vendor apne portal se quotation PDF upload aur bid submit kar sakta hai ya nahi. | 🟡 Medium | Test vendor account create karke live RFQ quotation submit karein. |
| **2** | **Cheque Clearing Lifecycle State Machine** | Jab payment method `cheque` hota hai, to status `pending` se `cleared` ya `bounced` par transition hone par bank balance kab deduct hota hai. | 🔴 High | Cheque bounce hone par reverse invoice balance reconciliation verify karein. |
| **3** | **Non-Admin (HOD / Employee) Role & Permission Enforcement** | Saare automated tests admin account se chale hain. Normal employee login karke PR reject ya approve karne par exact permission gating check nahi hui. | 🟡 Medium | Role-switcher test suite banayein jo non-admin user se har route hit kare. |
| **4** | **Multi-Currency Exchange Rate Fluctuations** | Foreign currency POs me GRN aur Invoice create hone ke darmian exchange rate change hone par forex gain/loss posting verify nahi hui. | 🟡 Medium | Multi-currency invoice payment test karein. |
