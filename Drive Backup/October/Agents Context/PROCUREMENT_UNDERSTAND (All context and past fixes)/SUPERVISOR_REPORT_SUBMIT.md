Date: 9 October 2026


## 1. Purpose and Scope

This report explains, step by step, how the Inventory and Procurement processes work in the current system, how the two modules are linked, where stock is updated, how partial receipts are handled, who approves what, and which reports exist. It describes what the system does today, based on a review of the routes, controllers, services and database tables. Known limitations are listed openly in Section 13.

## 2. Executive Summary

- Procurement runs as a chain of stages: Purchase Requisition (PR) → RFQ → Vendor Quotation → Comparative Statement (CS) → Purchase Order (PO) → GRN with Quality Inspection → Purchase Invoice → Payment Voucher → automatic closing of PO and PR.
- Each document is created against the previous one and stores its parent's ID and number, so every transaction can be traced forward and backward.
- Procurement increases inventory at exactly one point: when a GRN passes Quality Inspection. Only the accepted quantity enters stock. Rejected and damaged quantities never do.
- All stock movements, from procurement or from the manual inventory screens, go through one central service and are recorded in a double-entry ledger. A database-level rule blocks negative stock.
- Partial receipts are supported: one PO can have many GRNs, the PO moves to Partial Received and then Fully Received, and the remaining quantity is calculated and enforced on every new GRN.
- Approvals use the existing Roles & Permissions, with multi-step approval matrices and a rule that the creator of a document cannot approve it.
- Open gaps are in Section 13. The main ones: orders placed by clients from the Products page do not yet deduct stock; there is no external vendor portal; barcode scanning on the GRN form is partial.

## 3. Inventory Process Flow

### 3.1 How inventory works

Stock is held per product per warehouse (table inventory\_product\_warehouse, column current\_stock). Every increase or decrease is written as a line in the stock ledger (table inventory\_transactions) with the transaction type, the source document, in-quantity, out-quantity, user and date. All movements pass through one central service (StockManagerService), so rules such as the negative-stock check are applied in one place.

### 3.2 Masters

**Products** (Products page). Created and edited by users with product permissions or by Admin. Saved: name, price, taxes, unit, category, home warehouse, minimum stock level, preferred vendor, brand, barcode and serial-tracking flag. A unique product code is generated automatically and is unique per company. When a product with a home warehouse is saved, a stock record with zero balance is created for that warehouse.

**Warehouses.** Name, code, location, contact person, phone and status (active or inactive).

### 3.3 Inward movements (stock increases)

| Operation | Who | Rule | Ledger type |
| --- | --- | --- | --- |
| Opening Stock | Store manager / Admin | One entry per product and warehouse. Admin can lock opening stock after the initial load. | opening |
| Manual Stock-In | Store keeper / Admin | Vendor purchases are not allowed here; they must come through PO → GRN. Choosing a warehouse filters the products and vice versa. | stock\_in |
| Inward Return | Store officer | Linked to the original stock-out; returned quantity cannot exceed the issued quantity. | return |
| Procurement GRN after Quality Inspection | Store / QC | Accepted quantity only (see Section 6). | grn |

### 3.4 Outward movement (Stock-Out / department issue)

1. A department employee creates a stock-out request.
2. The HOD approves it (status moves from pending\_hod to pending\_store).
3. The store manager approves and issues the items. Stock is reduced at this final step.

At the final step the system checks that the available stock covers the requested quantity; if not, the transaction stops. Serial numbers of issued items are marked as issued. Possible statuses: pending\_hod, pending\_store, issued, rejected.

### 3.5 Stock adjustments

A store auditor records a physical-count difference as an addition (found stock) or a deduction (damage, expiry, missing). The adjustment changes stock only after an Admin or manager approves it, and it is written to the ledger as an adjustment.

### 3.6 Transfers between warehouses

There is no dedicated transfer document at present. A transfer is done as a Stock-Out from the source warehouse and a Stock-In at the destination, both with the internal-transfer reason. This is listed as a limitation in Section 13.

### 3.7 Stock ledger

The Stock Ledger screen lists every movement with a running balance per product and warehouse. Each line stores its source type and source ID (for example the GRN that caused it), so any stock change can be traced back to the document that created it.

### 3.8 Negative-stock protection

Two layers protect the balance. First, the central service checks available stock before any deduction. Second, the database has a rule that current\_stock can never be below zero, so even a faulty update is rejected.

### 3.9 Employee Asset Assignment

A separate custody register for company equipment (laptops, phones, SIM cards) given to employees, with serial number, assigned date, return date and status (assigned, returned, missing, damaged). The asset name is free text. This register is not linked to products or warehouse stock.

## 4. Procurement Process Flow

The procurement chain is: PR → Approval → RFQ → Vendor Quotation → Comparative Statement → PO (with approval) → GRN → Quality Inspection → Purchase Invoice → Payment → Closing. Every step is performed by a user and every next document is created against the previous one.

### Stage 1: Purchase Requisition (PR)

- **Who:** any employee with the add-PR permission.
- **What is saved:** auto-generated PR number, request date, required date, department, requester, priority, remarks, multiple item lines (item, quantity, estimated price, product) and attachments.
- **Controls:** the department budget is checked and the PR amount is held against the budget.
- **Statuses:** draft, pending approval, approved, rejected, sent back, converted to RFQ, closed.
- **Parent link:** none (first document of the chain).

### Stage 2: PR approval

- **Who:** a user who holds the Approve PR permission (the department HOD or a designated approver).
- **How:** approval runs through the approval matrix. If the matrix has several steps, each approval moves the PR to the next step; the last approval sets the status to approved. Every action is stored in the approval history.
- **Controls:** the creator or requester cannot approve their own PR. Rejection releases the budget hold.

### Stage 3: Request for Quotation (RFQ)

- **Who:** procurement officer with the RFQ permission.
- **How:** an RFQ is created manually from an approved PR. Items come from the PR. The officer selects vendors, sets the deadline and terms, and publishes the RFQ.
- **Controls:** only approved PRs can be converted; blacklisted vendors cannot be invited. On creation the PR status changes to Converted to RFQ.
- **Parent link saved:** PR ID and PR number.

### Stage 4: Vendor Quotation

- **Who:** procurement officer.
- **Where:** on the RFQ page, using the Add Quote button for each vendor.
- **What is saved:** vendor, item rates, quantity, tax, discount, delivery time, warranty, payment terms, validity and attachment. Several vendors can quote against one RFQ.
- **Controls:** the RFQ must be published and quotes are accepted only before the RFQ deadline.
- **Parent link saved:** RFQ ID.

### Stage 5: Comparative Statement (CS)

- **Who:** procurement officer.
- **How:** the system lays all quotations of the RFQ side by side (price, delivery time, warranty, vendor rating, purchase history) and highlights the lowest price. The officer records the recommended vendor and notes, then submits the CS for approval.
- **Controls:** at least one quotation must exist; a blacklisted vendor cannot be recommended.
- **Parent link saved:** RFQ ID and RFQ number.

### Stage 6: Purchase Order (PO)

- **Who:** procurement officer creates; approvers approve.
- **How:** the PO is created from an approved CS. The vendor, items, rates and payment terms are filled from the winning quotation; the officer adds the delivery warehouse and address.
- **Controls:** only one active PO is allowed per CS; the vendor must match the CS recommendation and must not be blacklisted.
- **Approval:** the PO goes through the approval matrix, with steps depending on the PO amount. On final approval the budget is consumed: the PR hold is released and the PO amount is charged to the department budget.
- **Issue:** the officer then issues the PO to the vendor (status Sent to Vendor).
- **Revisions:** every change to an approved PO stores a snapshot, so the full revision history is available. Attachments and a printable PDF are supported.
- **Parent link saved:** CS, RFQ and PR (ID and number of each).

### Stage 7: Goods Received Note (GRN)

- **Who:** store receiver.
- **How:** a GRN is created against a PO that is approved, sent to vendor or partially received. The receiver enters the quantity received per item, the receiving warehouse, delivery challan and gate pass details.
- **Controls:** the received quantity cannot exceed the pending quantity of the PO line. The check runs inside a database transaction with row locking, so two users cannot over-receive at the same time.
- **Effect:** the PO status is updated to Partial Received or Fully Received.
- **Parent link saved:** PO ID and PO number.

### Stage 8: Quality Inspection (QC)

- **Who:** store manager or quality inspector.
- **Where:** on the GRN page, using the Perform QC Inspection form.
- **What is saved:** accepted, rejected and damaged quantity per item, serial numbers for serial-tracked items, remarks, and the overall result (Passed, Failed or Partial Pass).
- **Effect:** this is the step that increases inventory (see Section 6). The posting is protected against being done twice.
- **Parent link saved:** GRN ID.

### Stage 9: Purchase Invoice

- **Who:** accounts officer.
- **How:** the vendor invoice is entered against the PO and one or more inspected GRNs. One invoice can cover several GRNs.
- **Controls:** three-way match between PO, GRN and invoice; the invoiced quantity cannot exceed the accepted quantity; duplicate invoice numbers are blocked; a GRN that is not yet inspected cannot be invoiced. The invoice then goes through approval.
- **Parent link saved:** PO ID and number, plus the linked GRNs.

### Stage 10: Payment Voucher

- **Who:** accounts officer creates; finance approvers approve.
- **How:** a payment voucher is created against an approved invoice. Advance, partial and full payments are supported, with payment method and bank account.
- **Controls:** the amount cannot exceed the invoice balance due; an advance payment cannot exceed the remaining PO balance; approval follows an amount-based matrix. After payment the invoice balance is reduced and outstanding and aging are tracked.
- **Parent link saved:** invoice ID and number, and PO ID and number for advances.

### Stage 11: Closing

When the PO is fully received, fully invoiced and fully paid, the system closes the PO automatically and then closes the PR if no other open PO exists on it. A PO or PR can also be closed manually by an authorised user, but a reason is mandatory and is recorded.

## 5. How Inventory and Procurement Are Linked

The two modules meet at one point: the Quality Inspection of a GRN. Procurement decides what was ordered and received; Inventory holds the stock and the ledger.

1. **Shared product master.** The same products table is used by PR, RFQ, quotation, PO, GRN and the stock screens.
2. **Shared warehouses.** The PO carries a delivery warehouse; the GRN receives into a warehouse; stock is stored per warehouse.
3. **One stock service.** Quality Inspection calls the same central stock service (StockManagerService) that Stock-In, Stock-Out, Returns and Adjustments use. So procurement stock follows exactly the same rules as manual stock.
4. **Ledger traceability.** Every stock line created by procurement stores the source type (GRN) and source ID, so the ledger can be traced back to the GRN, PO, RFQ and PR.
5. **Home warehouse rule.** A product that has a home warehouse can only be received into that warehouse; a mismatch is rejected.
6. **Purchases must go through PO and GRN.** The manual Stock-In screen does not allow vendor purchases, so stock from vendors cannot enter without the full procurement trail.

## 6. At Which Stage Inventory Is Updated Through Procurement

| Question | Answer |
| --- | --- |
| At which event does stock increase? | When Quality Inspection of a GRN is saved. It does not increase on PR, PO or on creating the GRN itself. |
| Which quantity is added? | Only the accepted quantity. Rejected and damaged quantities are recorded on the inspection but never enter stock. |
| What is updated? | The stock balance of the product in the receiving warehouse, and one new ledger line (in-quantity = accepted quantity, source = GRN). |
| Serial-tracked items? | Serial numbers are registered as available stock. The number of serials must match the accepted quantity and duplicates are blocked. |
| Is it safe against double posting? | Yes. The inspection runs in a database transaction with row locking and carries a flag that prevents the same GRN from posting stock twice. |
| What if the product's home warehouse differs from the receiving warehouse? | The receipt is rejected. |

## 7. How PR, Quotation, PO, GRN and Stock Are Linked

Every document stores the ID and number of its parent. This gives a complete chain from the original requisition to the payment and to the stock ledger.

| Document | Parent stored | Fields saved |
| --- | --- | --- |
| PR | None (start of chain) | PR number |
| RFQ | PR | pr\_id, pr\_number |
| Vendor Quotation | RFQ | rfq\_id |
| Comparative Statement | RFQ | rfq\_id, rfq\_number |
| Purchase Order | CS, RFQ, PR | cs\_id/number, rfq\_id/number, pr\_id/number |
| GRN | PO | po\_id, po\_number |
| Quality Inspection | GRN | grn\_id |
| Purchase Invoice | PO and GRN(s) | po\_id, po\_number, linked GRNs through a link table (one invoice can cover many GRNs) |
| Payment Voucher | Invoice and PO | invoice\_id/number, po\_id/number |
| Stock ledger line | GRN | source\_type = GRN, source\_id |

**Traceability screen.** Every document page (PR, RFQ, quotation, CS, PO, GRN, invoice, payment) has a Related Documents tab showing the whole chain with clickable links and the live status of each document, so a user can move from PR to payment in one click each way.

**Protection of links.** Child documents block the deletion of their parent (for example a PO with a GRN cannot be deleted, and an invoice with a payment cannot be deleted). Quantity checks are applied at every step.

## 8. How Stock Availability and Purchase Requirements Are Determined

- **Purchase requirement is raised manually.** A PR is created by a department user. The system does not create PRs automatically.
- **Low-stock indicators help the decision.** Each product has a minimum stock level. A product is flagged as low when its total stock across warehouses is below that level. The flag appears as a Low badge on the product list, as a filter on the product list, and as a Low Stock card on the Inventory dashboard.
- **Daily alert.** A scheduled job sends one low-stock alert per product to the responsible users; the alert repeats only after the stock has recovered and fallen again. It never creates a PR.
- **Current stock visibility.** Current stock per product and warehouse is shown on the product list and in the Stock Ledger.
- **What the PR checks.** At PR creation the system checks the department budget. Stock availability is not an automatic gate on the PR; the requester decides using the indicators above.

## 9. What Happens on Partial or Full Receipt

1. Each PO line keeps its ordered quantity and a running total of received quantity.
2. One PO can have many GRNs. Example: GRN 1 receives 60 units and GRN 2 receives 40 units of a 100-unit order.
3. After each GRN the system compares total received with total ordered. If received is less than ordered, the PO status becomes **Partial Received**. When all lines are received, it becomes **Fully Received**.
4. Stock increases separately for each GRN, after that GRN's Quality Inspection, by its accepted quantity only.
5. If part of a delivery fails inspection, the rejected quantity does not enter stock and the accepted quantity does. The rejected quantity is visible in the GRN and in the Received Stock and Vendor Performance reports.
6. Invoicing follows the same logic: an invoice can only bill up to the accepted quantity of the GRNs it is linked to.

## 10. Handling of the Remaining Quantity on a Partially Received PO

- **Calculation.** Pending quantity of a line = ordered quantity minus quantity already received.
- **Visibility.** The GRN creation form shows ordered quantity, previously received quantity and the remaining balance for every item.
- **Over-receipt block.** If the entered quantity is more than the pending quantity, the GRN is rejected with a message naming the item and the pending quantity. The check is done under a database lock.
- **Further GRNs.** A new GRN can be created for the same PO as long as some quantity is pending.
- **Closing.** The PO closes automatically when it is fully received, fully invoiced and fully paid. If the vendor will not deliver the balance, an authorised user can close the PO manually with a mandatory reason, which is stored in the audit trail.
- **Monitoring.** The Pending Deliveries report lists POs that still have undelivered quantity, and a scheduled delivery-due alert warns about overdue POs.

## 11. Approvals and Responsibilities

Approvals use the existing Roles & Permissions screen. A user can approve only if the relevant permission is given by the Admin. No new roles were created.

| Stage | Created by | Approved by (permission) | Approval type | Reject / send back |
| --- | --- | --- | --- | --- |
| Purchase Requisition | Any employee | Approve PR permission (HOD or designated approver) | Multi-step matrix; creator cannot approve own PR | Rejection marks the PR rejected and releases the budget hold |
| RFQ | Procurement officer | Publishing by the officer | Single step | Cancel or delete before quotations exist |
| Comparative Statement | Procurement officer | Approver with CS permission | Matrix; preparer cannot approve own CS | Send back with remarks |
| Purchase Order | Procurement officer | Approve PO permission | Amount-based matrix; creator cannot approve | Reject or send back for rate edit |
| GRN and Quality Inspection | Store receiver and QC | Store manager / inspector (QC permission) | Inspection result Passed, Failed or Partial Pass | Rejected quantity adds no stock |
| Purchase Invoice | Accounts officer | Invoice management permission | Three-way match then approval; creator cannot approve | Reject blocks payment; send back for correction |
| Payment Voucher | Accounts officer | Approve payment permission | Amount-based matrix; creator cannot approve | Reject or send back |
| Stock-Out | Department employee | HOD, then store manager | Two-step | Rejected request issues nothing |
| Stock Adjustment | Store auditor | Admin / manager | Single step | Not applied until approved |

Every approval, rejection and send-back is stored in an approval history with user, time and remarks. Field-level changes are kept in an audit log.

## 12. Reports and How Records Carry Forward

### 12.1 Reports available

| Stage | Report |
| --- | --- |
| Requisition | Purchase Requisitions report |
| RFQ and quotation | RFQ and invitations report; Vendor Bid Comparison report |
| Purchase Order | PO status and fulfilment report; Pending Deliveries; Delivery Delays |
| GRN and inspection | GRN summary; Received Stock and QC acceptance; Stock Traceability and Movement |
| Invoice and payment | Pending Vendor Payments; Accounts Payable Aging; Vendor Ledger and Statement |
| Overall | Purchase Summary; Complete Purchase History; Vendor Performance (acceptance rate, on-time delivery) |
| Inventory | Stock Ledger with running balance; low-stock dashboard |
| Gate Pass | Missing Return Items report |

### 12.2 How data is carried to the next stage

1. PR to RFQ: items, quantities and product references are copied into the RFQ.
2. RFQ to Quotation: RFQ items fill the quotation grid; the vendor only enters rates and terms.
3. Quotations to CS: all quotations of the RFQ are collected into one comparison.
4. CS to PO: the recommended vendor, items, approved rates and payment terms fill the PO.
5. PO to GRN: ordered quantity and previously received quantity are shown so only the pending balance can be received.
6. GRN to Inspection: received quantity is split into accepted, rejected and damaged.
7. Inspection to Stock: accepted quantity goes to the stock balance and the ledger.
8. PO and GRN to Invoice: the allowed invoice quantity comes from accepted GRN quantity.
9. Invoice to Payment: the invoice balance due fills the voucher amount.
10. Payment to Closing: when the balance is zero and the PO is fully received, the PO and PR close.

## 13. Known Limitations and Open Items

| Item | Detail | Status |
| --- | --- | --- |
| Client orders and stock | When a client places an order from the Products page cart, the order and invoice are created but warehouse stock is not deducted, and available stock is not checked. This is outside the procurement chain and needs a decision on when to deduct stock (at order or at delivery). | Open, needs approval of design |
| Approval popup on PR | If an approval is refused (for example by the rule that a creator cannot approve their own PR), the screen shows a confusing popup and the Approve button stays. The approval rule itself works as designed. | Open, small UI fix |
| External vendor portal | Quotations are entered internally by procurement staff. There is no separate vendor login. | Not built |
| Barcode scanning on GRN | Barcode lookup exists in Inventory; scanner support is not embedded in the GRN form. | Partial |
| Warehouse transfer | No dedicated transfer document; done with Stock-Out and Stock-In. | Limitation |
| Employee assets | Asset register is separate from products and stock. | Limitation |
| Manual steps | RFQ, PO, GRN, invoice and payment are created by users, step by step, against the previous document. This is the intended design. | By design |

## 14. Controls Built Into the Flow

- Unique document numbers are generated safely even when many users save at the same time.
- A parent document cannot be deleted while child documents exist.
- Duplicate PO per CS and duplicate invoice numbers are blocked.
- Over-receipt, over-invoicing and overpayment are blocked.
- Negative stock is blocked in the service and in the database.
- Blacklisted vendors cannot be invited, recommended or used on a PO.
- Department budget is held at PR, consumed at PO, and over-budget cases raise an alert.
- Complete approval history and field-level audit logs are kept.
- Scheduled alerts cover pending approvals, delivery due, payment due and contract expiry.
