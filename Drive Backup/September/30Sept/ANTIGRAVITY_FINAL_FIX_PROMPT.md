# PMS Badar: Final Fix Prompt (Procurement + Inventory + Vendor + RBAC)

Yeh document tumhara (Antigravity) **single work order** hai. Isko poora padho, phir **sirf Phase 1** se shuru karo.
Audits A se F ke findings is me merge hain. **Purani PDF/registry (BUG-01..22) par bharosa mat karo**, wo incomplete aur kahin galat hai
(misaal: usme likha hai GRN ledger me likhta hai, jabke GRN seedha `inventory_product_warehouse` ko increment karta hai).
Har item ko pehle **code me verify karo**, phir fix karo. Agar audit ke khilaf code mila (jaise koi check pehle se hai), to skip karke report me likho.

---

## 0. GLOBAL RULES (har phase par lagu)

1. **GIT: koi bhi git write command mat chalao.** Na `git add`, na `commit`, `push`, `checkout`, `reset`, `stash`, `clean`, `rebase`, `merge`, `branch`.
   Sirf read-only (`git status`, `git diff`, `git log`) allowed hain. Commit main khud karunga.
2. **Naye ROLES mat banao.** System me pehle se 3 roles hain (Employee, User, Admin). Unhi ko use karo. Access sirf existing
   Roles & Permissions (checkbox permissions) se chalega. Naye *permissions* sirf wahan add karo jahan is document me likha ho.
3. **Database safety:** `migrate:fresh`, `migrate:refresh`, `migrate:rollback`, `db:wipe`, `truncate`, ya koi bhi row delete mat karo.
   Sab migrations **additive aur re-runnable** hon. Jo migration existing data par chalegi (unique index, FK change), pehle **dry-run report** do
   (duplicates/violations ki list) aur user ke `APPLY` bolne ka wait karo.
4. **Scope:** sirf wo karo jo yahan likha hai. Koi refactor, rename, extra feature, ya "cleanup" mat karo. Kuch remove mat karo jo yahan remove karne ko nahi kaha.
5. **Email requirement (procurement flow) hi requirement hai.** Is me **Auto PR nahi hai**: min stock se PR khud nahi banni chahiye. Agar kahin auto-PR code mile to hata do.
6. **Har phase ke end par ruk jao** aur report do: (a) changed/new files ki list, (b) migrations ki list, (c) manual test steps (URL ke saath),
   (d) jo skip hua ya shak hai. Phir user ke `PROCEED PHASE N` ka wait karo.
7. Tests: sirf `tests/Feature/...` me Laravel feature tests likho. Project root me ad-hoc `test_*.php` scripts mat banao, aur na hi purani chhodo. Tests khud ke code ko pass karwane ke liye nahi, asal behavior check karne ke liye hon (concurrency, over-qty, 403, ledger row).
8. Existing formats rakho: `PR-202609-00001`, `PO-2026-0001`, `GRN-2026-0001` waghera. Format mat badlo, sirf generation atomic banao.
9. UI language English rakho, existing Worksuite style follow karo.
10. **Progress file (limit/session khatam hone ke liye):** project root me `FIX_PROGRESS.md` rakho aur **har numbered item (1.1, 1.2, ...) ke baad update karo**: phase, item, status (done/in progress/pending), changed files, migrations (run hui ya sirf bani), aur koi decision/skip. Agar tumhara limit, context ya session beech me khatam ho jaye, to naye session me is prompt ke saath `FIX_PROGRESS.md` padho aur **pehle unchecked item se** aage badho. Jo item done likha hai use dobara mat karo. Kaam chhote steps me karo (ek item = ek complete unit), adhoora item chhod ke aage mat jao. Ye file kaam ke baad user hata dega, isko commit/git ke liye mat chhedo.

### Default decisions (user badal sakta hai, warna yehi maano)
| # | Decision |
|---|---|
| D1 | Koi user apna khud ka banaya document (PR/CS/PO/Invoice/Payment) approve nahi kar sakta. Config flag `PROCUREMENT_ALLOW_SELF_APPROVAL` (default false) taake testing me on kiya ja sake. |
| D2 | Ek document par ek user sirf ek approval step kar sakta hai (same flag ke tehat). |
| D3 | Over-budget par **sirf alert** (warning + notification), block nahi. |
| D4 | Project ka **existing behavior** (product ki home warehouse `products.warehouse_id`, Stock In usi warehouse me) rahega. Ye email ki requirement nahi hai, bas maujooda system ka design hai. Isi rule ko GRN par bhi lagana hai taake Stock In aur GRN ke rules alag na hon. |
| D5 | Vendor page ke header card me "Add New Vendor" button, purana "Add Vendor" button wahan shift ho (same route/permission). |
| D6 | Gate Pass Out ka inventory se koi link nahi banana (lead se confirm hona baaki). Chhedna nahi. |
| D7 | `view_*` permissions, preferred-vendor auto-suggest, Vendor Portal (email me sirf "option" hai): **abhi nahi** (Deferred). Escalation aur Vendor Performance ab **scope me hain** (email me likhe hain). |

---

## PHASE 1: Data safety aur document numbering

**1.1 Atomic numbering.** Ek `document_sequences` table (company_id, doc_type, period, last_number) aur `DocumentNumberService` banao jo
`DB::transaction` + `lockForUpdate()` use kare. Ye types cover karo: PR, RFQ, Quotation, CS, PO, GRN, QC, Invoice (internal), Payment, Adjustment,
Stock In/Out/Return/Opening reference numbers, Vendor code. Purane `count()+1` / `orderByDesc('id')` generators isi service par lagao.
Sequence ko **existing max number se seed karo** (migration me), taake koi number dobara na aaye.

**1.2 Unique indexes** `(company_id, <number_column>)` par: PR, RFQ, CS, PO, GRN, invoice internal number, payment voucher, adjustment.
Pehle duplicates ki dry-run list do, user `APPLY` bole tab index lagao. (Vendor code/NTN Phase 7 me.)

**1.3 Delete safety.**
- `procurement_grns.po_id` FK `onDelete('cascade')` ko `restrict` karo. Baaki procurement child FKs (items, inspections, invoices, payments) jahan cascade ho, unhe bhi check karke restrict karo. Sirf items/lines jo parent header ke saath hi jaate hain unme cascade rahe sakta hai.
- PR, RFQ, CS, PO, GRN, Invoice delete: agar koi child document maujood ho (`exists()`), delete block karo with clear message. Sirf soft delete.
- Invoice destroy: agar koi payment voucher (kisi bhi status me) linked ho to block.

**1.4 Negative stock DB guard.** Pehle DB version check karo. Agar CHECK constraint supported ho (MySQL >= 8.0.16 / MariaDB >= 10.2.1),
`inventory_product_warehouse.current_stock >= 0` add karo (pehle existing negative rows ki report do). Warna skip karke report me likho.

**Phase 1 tests:** concurrent number generation (2 parallel requests, alag numbers), PO delete with GRN blocked, invoice delete with payment blocked.

---

## PHASE 2: Inventory ledger, warehouse rule aur stock inward

**2.1 GRN inspection ko ledger se jodo (sabse important).** `GoodsReceivedNoteController::storeInspection` me raw
`DB::table('inventory_product_warehouse')->increment/insert` hatao. Uski jagah `StockManagerService::addStock(...)` call karo
(transaction_type `grn`/`purchase`, reference = GRN number). Sab `DB::transaction` me. Sirf **passed qty** stock me jaye. Idempotent rahe (`inventory_synced` flag).
Ek hi cheez do baar stock na barhaye (increment + addStock dono nahi).

**2.2 Ledger me source document.** `inventory_transactions` me nullable `source_type` aur `source_id` columns add karo. GRN, Stock In/Out, Adjustment, Return, Opening sab yeh bharein (jahan easily possible ho).

**2.3 Purani GRN receipts ka ledger backfill.** Do artisan commands:
- `inventory:reconcile`: **read-only** report: har product+warehouse ke liye `SUM(in_qty)-SUM(out_qty)` vs `current_stock`, aur mismatch list.
- `inventory:backfill-grn-ledger --dry-run` / `--apply`: jin `procurement_inspection_items` par `inventory_synced=1` hai lekin ledger row nahi, unke liye **sirf ledger rows** likhe (stock quantity ko touch na kare). Dry-run pehle, `APPLY` user bole tab.

**2.4 Warehouse rule (D4), ek hi jagah.** `StockManagerService::addStock` me inward types (opening, stock_in, return, grn, positive adjustment) ke liye check:
`product.warehouse_id === target warehouse_id`, warna clear exception. Existing Stock In ka AJAX filter aur validation waise hi rahein.
GRN create/inspect par bhi yehi rule: agar GRN warehouse kisi item ki home warehouse se mismatch ho to GRN create par hi block karo (item ka naam aur dono warehouses message me).
`Product::booted()` ka silent "pehla active warehouse" fallback: abhi chhedna nahi (validation required hai), bas report me note karo agar koi path bina validation ke product banata ho.

**2.5 Serial-tracked products via GRN (pehle code me verify karo).** Ho sakta hai GRN inspection serial numbers capture na karta ho. Agar verify ho jaye ke aisa hai to jin products par `has_serial_tracking = true` ho, inspection me passed qty ke barabar serial numbers mandatory karo aur existing serial logic (`inventory_product_serials`, status `available`) reuse karo. Non-serial products par koi farq nahi.

**2.6 Manual Stock In.** Vendor purchase ka rasta band karo: reasons se `manual_entry` aur `extra_received` hata do (naye entries ke liye). `returned_item` aur `adjustment` rahein. Screen par note: "Vendor purchases must be received through PO -> GRN." Purani records ko mat chhedo.

**2.7 Opening Stock lock.** Ek Admin-controlled setting `inventory_opening_locked` (existing settings mechanism me) aur opening stock page par Admin ke liye "Lock/Unlock" toggle. Lock hone par store block. Same product+warehouse ki dusri opening entry bhi block (Admin unlock ke saath allow).

**2.8 Ledger page.** Running balance **per product (aur warehouse)** ho. Jab product filter na ho to balance column hide karo.

**Phase 2 tests:** GRN pass 90/reject 10 -> stock +90, ledger row (source = GRN), rejected se stock nahi. Product warehouse A ka ho aur GRN warehouse B: block. Serial product bina serials: block. Opening stock lock ke baad store: block.

---

## PHASE 3: Low stock aur inventory dashboard

**3.1** `Product` par `scopeLowStock()` aur `isLowStock()`: `minimum_stock > 0 AND total current_stock < minimum_stock` (warehouses ka sum, min stock product-level hi rahega). Ye scope **sab jagah** use ho: dashboard, product list, report, alert command.
**3.2** `current_stock` accessor har row par query na chalaye: list ke liye `withSum('warehouses as ... ', 'current_stock')` (N+1 nahi).
**3.3** `/account/inventory-products` (`ProductsDataTable`): **Current Stock** column add karo aur low par red "Low" badge. Filter `?low_stock=1` support karo. Baaki columns/filters waise hi.
**3.4** Inventory dashboard: "Low Stock Alerts" card ka count `scopeLowStock` se. Sab stat cards clickable ho kar filtered list par jayein (low stock -> `?low_stock=1`).
**3.5** `SendInventoryAlertsCommand` ko `app/Console/Kernel.php` me daily schedule karo. Dedupe: ek product ka alert ek din me sirf ek baar, aur stock recover hone tak repeat spam nahi (cache/table se track). **Auto PR nahi.**
**3.6** `Modules/Inventory/Resources/views/products/*` (dead views): pehle grep se confirm karo ke kahin render nahi hote, phir hata do.

**Phase 3 tests:** product min 10, stock 3 -> dashboard count me, list me red badge, filter me, alert command me. Stock 10+ -> nahi.

---

## PHASE 4: RBAC aur approvals (existing roles + permissions)

**4.1 Har action par permission check.** In controllers me har action (index/create/store/show/edit/update/destroy + custom actions) par `abort_403(...)`, PR jaisa pattern follow karke:
RFQ, VendorQuotation, ComparativeStatement, PurchaseOrder, GRN (+ inspect), PurchaseInvoice, PaymentVoucher, VendorContract, DepartmentBudget, ProcurementReport. PR ke `edit/update` par bhi `edit_purchase_requisition` check.
Mapping **sirf already registered permissions** se: `manage_procurement_rfq`, `manage_vendor_quotations`, `manage_comparative_statement`, `view_purchase_order`/`manage_purchase_order`,
`manage_goods_receiving`, `manage_quality_inspection`, `manage_purchase_invoice`, `manage_procurement_payments`, `manage_procurement_contracts`, `view_procurement_reports`, `manage_procurement_settings` (budget/settings).
(Note: `add_purchase_order` / `edit_purchase_order` registered nahi hain, unko use mat karo, actual DB permissions dekho.)
Admin ka existing bypass pattern wahi rahe.

**4.2 Approve actions ka sahi permission.**
- CS approve/reject -> `approve_comparative_statement`
- PO approve -> `approve_purchase_order`
- Payment approve -> naya `approve_procurement_payment` (email me Payment Approval alag step hai: Accounts -> Finance Head)
- Invoice approve -> `manage_purchase_invoice` hi rahe (email me Invoice ki alag approval nahi hai, sirf matching + duplicate check). Naya permission nahi.
Naya permission `approve_procurement_payment` module ki same registration migration/style me banao, default sirf admin ko. `manage_procurement_settings` ab kisi approve ke liye check na ho.
Note: PR (`approve_purchase_requisition`), CS (`approve_comparative_statement`), PO (`approve_purchase_order`) ke approve permissions pehle se create/edit permissions se alag hain, unhe waise hi rakho.

**4.3 Self-approval aur single-step (D1, D2).** PR, CS, PO, Invoice, Payment (jahan approve action ho): `created_by/requester_id == auth user` par approve block. Ek document par ek user ek se zyada step approve na kare (`procurement_approval_logs` dekho). Dono `PROCUREMENT_ALLOW_SELF_APPROVAL` flag se control hon.

**4.4 Matrix approver.** Agar approval matrix step par `approver_user_id` ya `approver_role_id` set hai to wahi approve kare; agar khali ho to sirf permission kaafi.

**4.5 Approval amount-based** PO aur Payment par bhi `ProcurementApprovalMatrix::getStepsFor(...)` se (PR jaisa).

**4.6 Approval logs** `ProcurementApprovalLog` me Payment, Invoice (jahan approve action hai) aur GRN/QC ke approve/reject/submit par bhi entries, aur unki show pages par history timeline (PR/PO wale card jaisa).

**4.7 Send Back** CS, PO, Invoice, Payment ke liye (status `sent_back`, remarks, log, requester edit karke dobara submit kare).

**4.8 Naye roles nahi.** Phase end par ek list do: kaun si permissions Roles & Permissions page se Employee/User roles ko deni hongi (requester: `add_purchase_requisition`, `view_purchase_requisition` waghera; approver: `approve_*`).

**Phase 4 tests:** bina permission wale user ka direct URL par har module ka POST/GET 403; requester apni PR approve nahi kar sakta; same user 2 steps nahi; galat permission wala approve nahi.

---

## PHASE 5: Procurement chain integrity

Har item pehle verify karo (audits me tazaad tha), phir enforce.

**5.1 PR -> RFQ:** `pr_id` required; PR status `approved`; blacklisted vendors block; RFQ banne par PR `converted_to_rfq`.
**5.2 RFQ -> Quotation:** RFQ `published` aur deadline guzri na ho, warna block.
**5.3 Quotation -> CS:** RFQ valid, kam az kam ek quotation, recommended vendor blacklisted na ho.
**5.4 CS -> PO:** `cs_id` **required**, CS `approved`; ek CS par **sirf ek active (non-cancelled) PO**; PO `update()` par bhi blacklisted vendor check aur vendor CS ke selected vendor se match. (Email flow: PO approved quotation ke against hoti hai.)
**5.5 PO -> GRN:** PO status sirf `approved`/`sent_to_vendor`/`partial_received`; cancelled/closed par block. **Receive qty <= pending qty** (`ordered - received`), row lock ke saath, `DB::transaction` me.
**5.6 GRN -> Invoice:** naya pivot `procurement_invoice_grns (invoice_id, grn_id)`; purane `grn_id` column ko compatibility ke liye rakho aur existing invoices ka pivot backfill karo. Ek invoice multiple GRNs ke against ban sake (UI me multi-select). Invoice qty <= (accepted qty - pehle se invoiced qty) per GRN item. Sirf **inspected** GRN par invoice (`pending_inspection` par nahi). Duplicate invoice check waise hi.
**5.7 Invoice -> Payment:** payment sirf **approved** invoice par; amount <= `balance_due` hamesha. Advance payment (bina invoice) ke liye `procurement_payments` me nullable `po_id`; advance <= PO total minus pehle ke advances; baad me invoice ke saath adjust ho sake. `ProcurementPurchaseInvoice::payments()` relation add karo.
**5.8 PO Closing control.** PO auto `closed` ho jab: fully received + sab linked invoices matched + fully paid. Manual "Close PO" sirf `approve_purchase_order` permission + mandatory reason ke saath (authorized settlement), aur pending qty ya unpaid balance ho to hi reason zaroori. Bina iske close nahi.
**5.9 Parent reference fields.** Har child document me parent ka `*_id` aur `*_number` (aur jahan email me hai `parent type`) save ho. Missing nullable columns add karo aur existing rows parents se backfill karo. Naya `document_chains` table **mat** banao; chain live FK se hi resolve hoti rahe.
**5.11 Product master controls (email section 2).** Core `StoreProductRequest`/`UpdateProductRequest` me `product_code` unique (company scoped) validation; product name unique pehle se hai. Product creation ka access existing `add_product`/`manage_inventory_products` permission se hi control hota rahe.
**5.12 PR status `Closed` (email section 3):** PR tab `closed` ho jab uska PO `closed` ho jaye (auto), uske alawa manual close sirf reason ke saath. PR statuses email ke hisab se: Draft, Pending Approval, Approved, Rejected, Converted to RFQ, Closed.
**5.10 Direct-URL 422 fix:** `quotations/create` aur `grn/create` bina parent ke aayen to 422 ki jagah eligible RFQ / PO ka picker dikhao.

**Phase 5 tests:** full chain PR -> Payment; draft PR se RFQ block; draft CS se PO block; dusra PO same CS par block; GRN over-qty block; 2 GRN ek invoice me; over-payment block; PO auto closed.

---

## PHASE 6: Budget, revision, audit log, notifications

**6.1 Budget lifecycle (`BudgetService`, transaction + lock).** PR approve: `blocked += estimate`. PO approve: PR ka blocked hissa release, `consumed += PO total` (farq handle karo). PO cancel / PR reject: release. **Over-budget (D3): block nahi**, approver ko warning aur Finance/Admin ko notification.
**6.2 PO revision snapshot:** `procurement_po_revisions` (po_id, revision_number, JSON header+items, created_by). `createRevision` purani state archive kare; PO show par revisions ki list.
**6.3 Field-level audit log** procurement documents (PR, RFQ, Quotation, CS, PO, GRN, Invoice, Payment, Contract) ke liye: model `updated`/`created`/`deleted` par old/new values, user, time. Pehle dekho ke project me koi existing audit log infra reuse ho sakta hai (`InventoryLoggerService`/`InventoryEditLog`), warna ek chhota `procurement_audit_logs` table.
**6.4 Notifications** (Laravel notifications, in-app + mail, existing pattern): pending approval (submit par un users ko jinke paas approve permission hai), PO delivery due, GRN inspection pending, payment/invoice due, contract expiry. Daily schedule commands `Kernel.php` me register.
**6.5 PO attachment:** PO create/edit me file upload (existing `ProcurementDocumentFile` approach).

**6.6 Escalation (email section 4).** Setting (default 3 din, `ProcurementSetting` me) ke baad pending approval par approver ko reminder, aur phir Admin/`manage_procurement_settings` wale users ko escalation notification. Daily scheduled command, PR/CS/PO/Payment ke liye.
**6.7 Vendor Performance (email section 1 aur Vendor Reports).** Vendor show page par computed metrics: total POs, on-time delivery % (GRN date vs PO delivery date), rejection % (rejected / received), average rating. Reports me "Vendor Performance", "Delivery Delays", "Purchase History" (agar pehle se hain to bas sahi data check karo).
**6.8 Email-vs-code verification (naya kuch mat banao jab tak missing na ho).** Ye sab check karo aur sirf missing ho to add karo, report me table do (Item | Exists? | Fix):
   - RFQ publish/email vendors ko email bhejta hai (PDF ke saath), RFQ deadline enforce, Terms & Conditions field
   - Quotation: currency, attachment, delivery time, warranty, payment terms
   - CS: lowest price highlight, delivery, warranty, **vendor rating**, **previous purchase history** parameters, recommendation section
   - PO: PDF, email to vendor, statuses (Draft, Approved, Sent to Vendor, Partial Received, Fully Received, Closed, Cancelled)
   - GRN: received/rejected/damage qty, warehouse, barcode scanning (agar inventory scanner se jud sakta ho)
   - Quality Inspection statuses: Passed, Failed, Partial Pass
   - Payment: Advance/Partial/Full, outstanding tracking, **aging report**
   - Reports (email section 17): PR, RFQ, PO, GRN, Vendor Comparison; Pending Payments, Vendor Ledger, Purchase Summary; Received Stock, Pending Deliveries; Vendor Performance, Delivery Delays, Purchase History; Traceability: Document Flow Report, Pending Relation Report, Open vs Closed Documents

**Phase 6 tests:** PR approve -> blocked; PO approve -> consumed, blocked release; over-budget par warning + notification, approval block nahi; revision se purana snapshot; notification command dry-run.

---

## PHASE 7: UI, dashboards aur Vendor consolidation

**7.1 Related Documents tab** har show page par (PR, RFQ, Quotation, CS, PO, GRN, Invoice, Payment): parent, children, poori chain, har node clickable. Existing `DocumentChainController` / `procurement.chain.trace` reuse karo. Chain me **Vendor Quotation** step bhi dikhao. Saath me "Approval History" aur "Audit Log" tabs.
**7.2 Procurement dashboard:** controller ke computed counts (vendors, budgets) view me render karo; Pending Approvals (current user ke liye, permission ke hisab se), Pending GRN/QC, Pending Payments cards add karo; sab clickable filtered lists par.
**7.2b Lifecycle stepper clickable.** Procurement dashboard par jo lifecycle/stepper (PR -> RFQ -> ... -> Payment) dikh raha hai, uske **har step ko us module ke apne list page ka link** banao, aur user ke permission ke hisab se (permission na ho to step disabled). Mapping: PR -> `procurement.pr.index`, RFQ -> `procurement.rfq.index`, Quotation -> RFQ list (quotations ka alag index nahi hai, wo RFQ ke andar manage hoti hain), Comparative Statement -> `procurement.cs.index`, PO -> `procurement.po.index`, GRN -> `procurement.grn.index`, Quality Inspection -> GRN list (filter: pending inspection), Invoice -> `procurement.invoices.index`, Payment -> `procurement.payments.index`, PO Closed -> PO list (filter: closed). Har step par open documents ka chhota count badge (optional). Step ka design/CSS waisa hi rahe, sirf clickable ho.
**7.3 Vendor consolidation.** **Rakhna hai:** `/account/vendors` (WorkOrder `VendorController`), uska route, table, filters, columns, actions, permissions (`view_vendor`, `add_vendor`, `edit_vendor`, `delete_vendor`) sab waisa hi.
   **Khatam karna hai:** `/account/procurement/vendors` page (Procurement `VendorMasterController` ke UI views/routes).
   Steps (isi order me):
   1. **Feature gap port (delete se PEHLE, sab kuch).** Pehle procurement vendors page (`Modules/Procurement/Resources/views/vendors/*` + `VendorMasterController`) aur original `/account/vendors` ko compare karke ek **gap table** banao: Feature | Original me hai? | Procurement me hai? | Action. Jo cheez procurement page me hai aur original me nahi, wo **sab** original `/account/vendors` me add karo. Original ka koi feature, column, filter, button, action ya permission remove/change nahi hoga. Kam az kam ye check karo aur port karo:
      - "Vendor Master" header card (icon + title + subtitle "Centralized Supplier Directory, Performance Ratings, Blacklist & Document Management" + Add New Vendor button) aur uska **jo CSS/styling chahiye** (inline ya file), `Modules/WorkOrder/Resources/views/vendors/index.blade.php` me `Vendors` page title ke neeche. Purana "Add Vendor" button card me shift (D5), baaki top buttons (Work Orders, Procurement Dashboard, Department Budgets, Approval Mappings) waise hi. Icon library check karo (`bi bi-*` render ho raha hai ya nahi, warna project ka existing icon set).
      - Vendor show page/drawer par: dedicated **Vendor Rating card** (inline rating update), **blacklisted red alert banner** (reason ke saath), documents upload/list/download/delete, created-by/created-on meta card, jo bhi original me na ho.
      - List/filter side ka jo bhi extra procurement page me ho (jaise "All Vendors" dropdown ka matlab, live filter JS, blacklisted row highlight): pehle batao ke wo kya karta hai, phir port karo. Agar original ka filter pehle se wahi kaam karta ho to duplicate na banao.
      - Baaki jo bhi feature gap table me nikle.
   2. Procurement sidebar "Vendor Master" link `route('vendors.index')` par; active-state overlap theek karo.
   3. `procurement.vendors.*` GET routes ko `vendors.*` par redirect karo. (Abhi purana controller/views **delete nahi**.)
   4. Sab jagah `route('procurement.vendors...')` use ho raha ho (blade/JS) to update karo.
   5. **STOP aur user ko report do:** gap table, kya port hua, kya nahi (aur kyun), kahan test karna hai (`/account/vendors` list, show, create, edit, redirect). User khud check karega. **User `DELETE OLD VENDOR PAGE` bole tab hi** procurement vendor views, unke routes aur `VendorMasterController` ke UI actions (store/update/destroy/toggleBlacklist/updateRating/uploadDocument/deleteDocument) hatao. **`ProcurementVendor` class (relations wali) mat hatao**: wo PO/GRN/Invoice/RFQ me use hoti hai aur uska koi alag vendor logic nahi hai.
**7.4 Vendor data integrity:**
   - `vendors.city` column add, create/edit/show forms me field.
   - Vendor code **auto-generated aur readonly** (Phase 1 ki sequence service se, format `VND-00001`). Generator purane `VEND-`/`TEST-VND-` codes se na toote.
   - **Dry-run report pehle:** duplicate `vendor_code` (jaise `VEND-00001` do baar), duplicate NTN, khali NTN `''`. `APPLY` par: khali NTN ko NULL, duplicate codes ko unique banao (sirf duplicate wali dusri rows ko naya code, kuch delete nahi). Phir unique `(company_id, vendor_code)` aur `(company_id, ntn)`, aur `StoreVendor`/`UpdateVendor` validation.
   - Blacklisted vendor check: PO update, CS store/update, Quotation entry par bhi.
   - Phase end par ek list: kaun si vendor permissions Roles page se Employee/User roles ko deni hongi (redirect ke baad 403 se bachne ke liye).
**7.5** Sidebar duplicate "Products / Inventory Products": abhi sirf report me note karo, mat chhedo.

**Phase 7 tests:** har show page par Related Documents chain, dashboard cards click, `/account/procurement/vendors` -> `/account/vendors` redirect, header card render, duplicate vendor code save error.

---

## PHASE 8: Gate Pass relation (email "Gate Pass Relation Example", Audit G)
Email: Outward `GP-OUT-001`, Return Entry `GP-RET-001`, return me `parent_gatepass_id` + `parent_gatepass_number`. Track: kaun sa item kis Gate Pass se gaya, kis Return document se wapis aya, pending qty. Report: Missing Return Items.
**Rule: maujooda approval flow (HOD -> Store -> Security), permissions aur status values (`open`, `completed`, etc.) mat badlo.** Existing inline "Record Item Returns" flow rahega, usko document ka roop dena hai.

**8.1 Return Entry document.** Naya table `gate_pass_returns` (id, company_id, return_number `GP-RET-YYYY-0001`, parent_gatepass_id, parent_gatepass_number, returned_at, received_by, remarks, timestamps, softDeletes). `gate_pass_item_returns` me nullable `return_id` add karo. Har baar jab Store "Record Item Returns" submit kare to **ek Return Entry banaye** (ek submit = ek GP-RET) aur uski lines `gate_pass_item_returns` me `return_id` ke saath jayein. Purani return rows ka backfill: dry-run pehle, `APPLY` par har purani row ke liye ek Return Entry (pass ke hisab se grouped) aur `return_id` set.
**8.2 Numbering.** Naye outward passes ka number `GP-OUT-YYYY-0001` (Phase 1 ki sequence service se). **Purane numbers (`GP-YYYY-0001`) ko mat chhedo.** Return Entries `GP-RET-...`.
**8.3 Parent columns.** `gate_pass_requests` me nullable `parent_gatepass_id`, `parent_gatepass_number` sirf tab jab koi standalone return document banta ho; abhi ke flow me parent link `gate_pass_returns` ke zariye hai. (Agar standalone Return Gate Pass ka form hai/banta hai to wahan parent required aur items parent se auto-populate.)
**8.4 Qty validation.** Return + settle qty <= pending qty (pehle se hai, row lock aur DB::transaction ke saath). Pending qty ka accessor `pending_quantity` item model par. Invalid/nonexistent parent reference allowed nahi.
**8.5 Status ka display.** DB status values wahi rahen. UI me derived badge: `Out` (exit hua, koi return nahi), `Partially Returned`, `Returned` (sab items settle). Sirf label/filter, DB enum nahi badalna.
**8.6 Integrity (HIGH).** `GatePassController@update` ka `$gatePass->items()->delete()` hatao: items ko `id` ke hisab se update/sync karo, aur jis item par returns/settlements darj hon uski quantity ya wo item delete/badalna block karo. Exit (security allow) ke baad items edit block. `destroy`: agar pass `open` ho ya usse jude returns hon to block. Return history par cascade delete na ho (FK `restrict`).
**8.7 UI.** Gate Pass show page par **Related Documents** card: parent outward pass ya child Return Entries (GP-RET numbers) ke clickable links, item-wise Sent / Returned / Settled / Pending table.
**8.8 Report: Missing Return Items** (`view_gate_pass_reports` permission): item-wise qty sent, returned, settled, pending, expected return date, overdue days; filters (date, status, overdue only). Plus email ke "Document Flow / Open vs Closed" jaisi jo reports Phase 6.8 me verify hui hon unme Gate Pass shamil ho agar natural fit ho.
**8.9 Skip:** Security inward return verification ka alag flow (email me nahi hai). Gate Pass ka stock/inventory se link nahi (D6).
**Phase 8 tests:** ek outward pass, 2 partial returns (GP-RET-1, GP-RET-2), pending sahi, over-return block, pass update se returns na mitaye, delete block, report me pending dikhe.

## DEFERRED (abhi mat karna)
Auto PR (email me hai hi nahi), `view_*` permissions, preferred vendor auto-suggest, Vendor Portal, warehouse-level min stock, Gate Pass Out ka stock deduct hona (lead se confirm baaki), Security inward return verification, sidebar duplicate cleanup.

## FINAL DELIVERABLE (Phase 7 ke baad)
1. Poori changed files ki list phase-wise.
2. Migrations ki list (order ke saath).
3. Jo verify karne par audit ke khilaf nikla (already OK tha) uski list.
4. Roles & Permissions page par Employee/User roles ko kaun si permissions deni hain (checklist).
5. End-to-end manual test script: PR -> RFQ -> Quotation -> CS -> PO -> GRN (partial, 2 warehouse-valid) -> QC -> Invoice (2 GRNs) -> Payment (partial + full) -> PO closed, aur har document par Related Documents.

**Ab sirf PHASE 1 shuru karo. Pehle 1 page ka plan (kaun si files/tables), phir code.**
