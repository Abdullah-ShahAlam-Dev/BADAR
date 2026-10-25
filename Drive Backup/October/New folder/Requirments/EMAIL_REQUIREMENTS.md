# Procurement Module Complete Flow — Lead's Email Requirements

> Source: email "please review" from Uzair Baig, Sat 26 Sep 2026.
> This file is the BASE requirement. Anything not listed here is NOT in scope unless the lead separately asks.
> Items the lead asked later (outside this email) must be tracked separately as "Lead Extra Changes".

## Objective
Company purchasing process ko properly manage karna, request se payment & delivery tak.

**Flow:** Department Request → Approval → RFQ → Quotation Comparison → Purchase Order → Goods Receive → Invoice → Payment

---

## 1. Vendor Management
**Vendor Master** — all vendors' complete record.
- Fields: Vendor Code, Vendor Name, Company Name, NTN/STRN, Contact Person, Phone, Email, Address, City, Country, Category, Bank Details, Payment Terms, Status
- Features: Vendor Documents Upload, Blacklist Vendor Option, Vendor Performance Tracking, Vendor Rating System

## 2. Item / Product Master
Centralized product database.
- Fields: Product Code, Product Name, Category, Brand, Unit, Description, Minimum Stock, Preferred Vendor
- Controls: Duplicate Product Block, Store Controlled Product Creation

## 3. Purchase Requisition (PR)
Departments create requests for required items.
- Workflow: Requester → HOD Approval → Procurement Department
- Fields: PR Number, Request Date, Department, Required Date, Priority, Item Details, Quantity, Remarks, Attachment, PR Status
- Statuses: Draft, Pending Approval, Approved, Rejected, Converted to RFQ, Closed
- Features: Multi Item Request, Attachment Support, Budget Check, Approval History

## 4. Approval Workflow Engine
Dynamic approval system. Example: Requester → HOD → Finance → Procurement Manager
- Features: Multi Level Approval, Approval by Amount, Send Back Option, Escalation System, Email Notifications

## 5. RFQ (Request For Quotation)
Procurement requests quotations from vendors.
- Fields: RFQ Number, PR Reference, Vendor List, Items, Required Date, Terms & Conditions
- Features: Multiple Vendors, Email RFQ, Vendor Portal Option, RFQ Deadline

## 6. Vendor Quotation Module
Vendor quotations are entered.
- Fields: Vendor, RFQ Reference, Item, Unit Price, Qty, Tax, Delivery Time, Warranty, Payment Terms
- Features: Multiple Quotations Compare, Attachment Upload, Currency Support

## 7. Comparative Statement (CS)
System generates quotation comparison.
- Parameters: Lowest Price, Delivery Time, Warranty, Vendor Rating, Previous Purchase History
- Features: Auto Lowest Price Highlight, Recommendation Section, Approval Workflow

## 8. Purchase Order (PO)
Issued against approved quotation.
- Fields: PO Number, Vendor, Delivery Address, Items, Qty, Rate, Tax, Discount, Total Amount, Delivery Date, Payment Terms, PO Status
- Statuses: Draft, Approved, Sent to Vendor, Partial Received, Fully Received, Closed, Cancelled
- Features: PDF PO Generate, Email Vendor, Partial Delivery Support, Revision History

## 9. Goods Receiving Note (GRN)
Store Department receives goods.
- Fields: GRN Number, PO Reference, Vendor, Received Qty, Rejected Qty, Damage Qty, Warehouse
- Features: Partial Receiving, Quality Inspection, Barcode Scanning, Auto Inventory Update
- Effects: Stock Increase, Inventory Ledger Update

## 10. Quality Inspection
Received items are verified.
- Fields: Inspection Status, Accepted Qty, Rejected Qty, Remarks
- Status: Passed, Failed, Partial Pass

## 11. Purchase Invoice Module
Vendor invoice entry.
- Fields: Invoice Number, Vendor, PO Reference, GRN Reference, Invoice Date, Tax, Amount
- Features: Invoice Matching, Duplicate Invoice Check

## 12. Payment Management
Accounts Department releases payment.
- Payment Types: Advance Payment, Partial Payment, Full Payment
- Fields: Payment Voucher, Vendor, Invoice Reference, Payment Method, Bank, Amount
- Features: Outstanding Tracking, Aging Report, Payment Approval

## 13. Contract Management
Long term vendor agreements.
- Fields: Contract Number, Vendor, Validity, Renewal Date, Terms

## 14. Inventory Integration
Procurement directly connected to Inventory. Effect: PO → GRN → Inventory Increase

## 15. Budget Control
Department budget tracking.
- Features: Budget Allocation, Budget Consumption, Over Budget Alert

## 16. Approval Matrix
- PR Approval: Requester → HOD
- RFQ Approval: Procurement Manager
- PO Approval: Finance → Management
- Payment Approval: Accounts → Finance Head

## 17. Reports
- Procurement: PR Report, RFQ Report, PO Report, GRN Report, Vendor Comparison
- Financial: Pending Payments, Vendor Ledger, Purchase Summary
- Inventory: Received Stock, Pending Deliveries
- Vendor: Vendor Performance, Delivery Delays, Purchase History

## 18. Notifications & Alerts
Pending Approval Alert, PO Delivery Due Alert, GRN Pending Alert, Payment Due Alert, Contract Expiry Alert

## 19. Roles & Permissions
- Admin: Full Access
- Requester: Create PR
- HOD: Approve Requests
- Procurement Officer: RFQ / PO Management
- Store Department: GRN / Inventory
- Finance: Budget & Payment
- Auditor: Reports Only

> Project decision (user/lead): only the 3 existing roles (Employee, User, Admin) are used; approval rights come via existing Roles & Permissions. Track this as a decision, not an email item.

## 20. Important Controls
Duplicate PO Block, Duplicate Invoice Block, Negative Stock Block, Audit Logs Maintain, Approval History Maintain, Every Transaction Traceable, Attachment Support, Revision Tracking, Partial Receiving Support, Partial Payment Support

## 21. Complete Procurement Flow
Department Request → HOD Approval → Procurement Review → RFQ Creation → Vendor Quotations → Quotation Comparison → PO Approval → PO Issued → Goods Receive (GRN) → Quality Inspection → Invoice Entry → Payment Process → PO Closed

---

## Document Relation / Traceability Requirement
Every document has a unique reference number; the next document is created against the previous document's reference.

Example: PR-0001 → RFQ-0001 (against PR-0001) → PO-0001 (against RFQ-0001) → GRN-0001 (against PO-0001) → INV-0001 (against GRN-0001) → PAY-0001 (against INV-0001)

**Parent-Child:** every document stores Parent Document Type, Parent Document ID, Parent Reference Number.
- PO table: po_id, po_number, rfq_id, rfq_number
- GRN table: grn_id, grn_number, po_id, po_number
- Payment table: payment_id, invoice_id

### System Features
1. **Complete Traceability** — opening any document shows previous document, next document, complete chain.
2. **Reference Navigation** — directly open PR → RFQ → PO → GRN → Invoice → Payment.
3. **Partial Relation Support** — one PO can have multiple GRNs; one Invoice can be against multiple GRNs.
4. **Document Status Auto Update** — e.g. PO qty 100, GRN received 60 → PO status Partial Received, Remaining 40 Pending.
5. **Closing Control** — a document does not close until the next process is complete or authorized settlement is done.

### Gate Pass Relation Example
- Outward Gate Pass GP-OUT-001, Return Entry GP-RET-001
- Relation: parent_gatepass_id, parent_gatepass_number
- System tracks: which item left on which Gate Pass, which Return document it came back on, pending qty.

### UI Requirements
Document screen has a "Related Documents" tab: Parent Document, Child Documents, Linked Transactions.

### Audit & Reporting
Reports: Document Flow Report, Pending Relation Report, Open vs Closed Documents, Missing Return Items.

### Important Controls (Relations)
Invalid Reference Not Allowed, Deleted Document's Relation Must Not Break, Quantity Validation, Partial Relation Supported, Complete Audit Trail, One Click Document Tracking.
