# QA Bug Fixes & Audit Report (6-Nov-2026)

---

## 1. Inventory & Stock Management Module

### Task 1.1: Stock Out User Assignment (Feature Enhancement)
* **Lead Report:** Stock Out create form mein target user/assignee select karne ka option nahi tha.
* **Root Cause & RBAC Alignment:**
  * Pehle Stock Out create form par requester name login user ke sath hardcoded readonly lock tha.
  * Worksuite Core RBAC ke mutabiq permissions check ki gayi (`manage_inventory_stock_out`).
* **Fix Implemented:**
  1. **Privileged Roles (`Admin` / `Manage Stock Out = All`):**
     * Form par searchable **"Requester Name"** dropdown provide kar diya gaya hai (`<select name="employee_id">`) jisme tamam active company employees available hain.
     * Jab user select hota hai, to uska official department automatically **Department** field mein sync/bind ho jata hai taake data integrity kharab na ho.
  2. **Standard Employees (`Manage Stock Out = Added / Owned / Both`):**
     * Unke liye unka apna naam fix **Readonly** lock rehta hai (koi dropdown nahi aata) taake security boundary maintain rahe.
  3. **Backend Security:**
     * Controller (`store` method) backend par strictly validate karta hai: sirf privilege user ka selected employee accept hoga, aur employee ka official department hi `department_id` mein database ke sath save hoga.
* **Commit:** `de4fdc5a`

---

### Task 1.2: Multiple Products in Stock Out (Bug Fix & Enhancement)
* **Lead Report:** Stock Out request create karte waqt multiple products add nahi ho rahe the ("Add Row" button click par response nahi de raha tha).
* **Root Cause:**
  * `stock-out/create.blade.php` ke JavaScript template literal (backticks) ke andar Blade ka `@foreach($products as $product)` raw loop chal raha tha. Product names ya codes mein single quotes/double quotes ya newlines aane se JS string toot jaati thi (`Uncaught SyntaxError`), jiski waja se `$('#add-row-btn').click()` listener execute hi nahi ho pata tha.
* **Fix Implemented:**
  1. Template literal se Blade loop ko completely remove kar ke safe pre-encoded JSON data (`allProducts` aur `allWarehouses`) se client-side rows generate ki gayi hain.
  2. XSS safety aur special character protection ke liye `escapeHtml()` helper implement kiya gaya.
  3. **Bidirectional Filtering & Clean Reset:**
     * Product ya Warehouse clear (`x`) karne par dependency clean restore hoti hai (bina temporary stock counts ke).
     * Ongoing AJAX requests ko clear karne par `.abort()` kiya gaya taake late response clean list ko overwrite na kare.
     * Flag guarding `try / finally` ke sath secure ki gayi.
  4. Backend controller pehle se hi multiple items ko iterate karke har product ki stock availability validate karta hai aur atomic transaction ke zariye sabhi items ka stock deduct aur ledger maintain karta hai.
* **Commit:** `03358e7e`

---

## 2. Purchase Quotation Module

### Task 2.1: Add Pricing Field in Quotation Creation (Audit & Clarification)
* **Lead Report:** Quotation create karte waqt pricing enter karne ka option available nahi hai.

* **Audit & Business Workflow Clarification for Lead / QA:**
  > **Friendly Note for QA / Lead Team:**
  > Procurement enterprise lifecycle ke mutabiq, **RFQ (Request For Quotation)** vendor ko rate mangne ke liye bheji jaati hai (jisme pricing nahi, sirf maangi gayi quantity aur specs hoti hain). 
  > 
  > Vendor se jab rates receive hote hain, to rates **"Record Vendor Quotation"** screen par enter kiye jaate hain. Yeh screen independent URL par nahi hoti balki hamesha published RFQ ke against navigate hoti hai:
  > 
  > **Navigation Path:**
  > 1. Go to **Procurement &rarr; RFQ List** (`account/procurement/rfq`).
  > 2. Open any Published RFQ details page (`account/procurement/rfq/{id}`).
  > 3. Click the button: **"Record Vendor Quotation"** (or use the link against an invited vendor: `account/procurement/quotations/create?rfq_id={id}&vendor_id={id}`).

* **Current Implementation Status:** **ALREADY 100% IMPLEMENTED & WORKING**
  * **Unit Price Input:** Quotation line items table mein har item ke samne mandatory **`Unit Price *`** field already available hai.
  * **Automated Calculations:**
    * Line Item Total = $\text{Quoted Qty} \times \text{Unit Price} + \text{Tax}$.
    * Subtotal (Excl. Tax), Total Tax Amount, Discount Amount, aur Net Quotation Total automatically real-time calculate hote hain.
  * **Live Verification:** Feature verified on URL: `http://127.0.0.1:8000/account/procurement/quotations/create?rfq_id=77&vendor_id=13` (screenshot confirmed).



---

### Task 2.6: Remove Unit Field/Column (Analysis & Recommended Approach)
* **Lead Report:** Unit aur Quantity fields users ke liye confusion create kar rahe hain. Quotation / RFQ screen se Unit column/field remove karein aur sirf Quantity retain karein.

* **Original Business Context & Purpose of Unit Field:**
  > **Technical & Business Context Note:**
  > Originally yeh field is liye provide ki gayi thi ke industrial/commercial procurement mein kai aisi items hoti hain jinki measurement unit variable hoti hai:
  > - **Cables / Wires / Pipes:** Length ya measurement units (e.g. `Meters`, `Feet`, `Coil`).
  > - **Chemicals / Paint / Liquids:** Volume units (e.g. `Liters`, `Gallons`, `Drums`).
  > - **Raw Material / Steel:** Weight units (e.g. `Kg`, `Tons`).
  > - **Standard Supplies:** Counting units (e.g. `Pcs`, `Boxes`, `Packets`).
  > 
  > Jab user `Quantity = 2` likhta hai, to sath mein `Unit = Coils` ya `Meters` define karne se vendor ko quotation quote karte waqt exact packaging aur unit scale ka pata chalta hai.

* **Recommended Implementation Approach:**
  * **Option A (UI Hide with Safe Default):** HTML/UI se visible column aur input box remove/hide kar diya jaye, aur background mein default unit `'Pcs'` submit ho. Is se database schema ya backend calculations break nahi honge aur user view bilkul simple aur clean ho jayega.
  * **Option B (Complete Removal):** Screen ke layouts, quotation tables aur PDF exports se Unit label completely strip out kar diya jaye taake sirf "Quantity" display ho.
  * *Note:* Lead ki requirement ke mutabiq yeh change clean tareeqay se next session mein implement kar diya jayega.
