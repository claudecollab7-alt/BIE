# BIE - Change Log

Running log of code and database changes. Newest entries at the top.
The same list is kept in `docs/BIE_Change_Log.xlsx` (tabs: **File Changes**, **Table Changes**).

Comment convention in code: short single-line `//` notes only. Each changed file carries a
dated one-liner near the top, just above the commented-out `ini_set` lines. Details live here.

---

## 2026-12-25 - Remaining flows checked: security, purchase side, service, masters, employees, reports

After uploading run `db/post_upload_251226_item_qty.sql`.

**Security**
- User Rights block the page and its data calls, not only the menu (`fnPageMenus`, `fnPageAllowed` in `inc/common/functions.php`): settings, masters, item prices, stock adjustment, HR, attendance, salary, reports. The day-to-day documents (indent, PO, GRN, quotation, sales order, DC, invoice, receipt, GRN payment) stay open, because staff without the menu use them every week.
- 10 wrong passwords in 15 minutes: the login waits. Session cookie is not readable by scripts.
- Delete links ask for the right and refuse a master that is in use. Certificate delete needs the HR right.
- Uploads cannot leave their folder; `.htaccess` in `project_img`, `docs`, `tests` stops programs there.
- Text typed by a user is escaped on the screens and in the queries; errors are not shown on the page (they are in the Error Log); shift timing form has the form token.
- A tick on a main menu gave the right to the sub menu with the same number. Corrected in `access.php`, `sidebar.php`, `mst_users_rights.php`.
- Small masters (`inc/common/master.php`): must fields, same name twice refused.

**Purchase side** (`inc/common/purchase_return.php`)
- Purchase Return listed and saved the rejected goods of every GRN. Now only of its own GRN, one return for each GRN, approve and reject checked.
- Stock Adjustment: quantity, stock and reason checked by the server, two users at once.
- PO Transfer and PO Close: double-save guard, a refused save says why.

**Service** (`inc/common/service_call.php`, `inc/common/repair.php`)
- Service Call: dates, mobile, engineer and charges checked, edit warning, keyword search in the report works.
- Repair Indent: prices come from the server, Remove takes out the right row, a changed customer or invoice is saved, the branch stays, no edit after it is sent.

**Masters** (`inc/common/item.php`, `item_price.php`, `party.php`, `proforma.php`)
- Item Price: saving a price wrote the stock shown on the page back to the user's own branch. A Kerala price saved from Head Office put the Kerala stock into Head Office. A price save does not touch the stock any more, and the Head Office price is also put in the item master.
- Item: must fields, numbers, discount, codes used twice, picture files only; cost and margin worked out by the server; the branch is saved on edit.
- Customer: an edit gave all branches of the customer new numbers, so older quotations, DCs and invoices lost their delivery address. The numbers are kept, a branch in use cannot be removed.
- Supplier: an edit does not change its branch or clear other fields any more. Same customer or supplier twice refused.
- Item Group: must fields, same name refused. Proforma: made from the approved quotation itself, once.

**Employees** (`inc/common/hr_pay.php`, `inc/common/attendance.php`)
- Attendance: the boxes to add and to correct a day had no form token, so every save was refused. Check out before check in, a later date and another employee's day are refused.
- Advance deduction: not more than the balance, on the advance that was chosen, and not after the salary of that month is issued.
- Issue Salary: month, amounts and deduction are compared with the records. The deduction was saved as 0 (without PF) and the paid days as 0 (PF).
- Employee: a new employee's certificates and first salary, and a login given later, are saved. Same biometric number or login name refused.
- Attendance and salary reports say when the month is not in the Month Master. They stopped half way.

**Reports and lists**
- Sales Order report: Pending, Partial and Completed list the same orders as the status shown.
- Sales List and Credit List: one row for each invoice with its total. The amount of the first item was taken.
- Lists do not stop when the S.No heading is clicked. Prints go back to the list when the number is not there. Item Stock History shows the branch.

Tests: `security_test.php`, `purchase_test.php`, `service_test.php`, `masters_test.php`, `hr_test.php`, `reports_test.php` new.

---

## 2026-12-24 - Receipt checked

Ninth and last round of the everyday-forms bug check. No database script.

**Receipt form** (`pay_receipt.php`, rules in the new `inc/common/receipt.php`)
- Checked on the server: ledger, pay mode, reference no., dates (not after today, a cheque may be dated later) and the cash details, which must add up to the amount.
- The same payment (mode, reference and amount) is refused a second time on one sales order. On another sales order it is saved and the user is told.
- No receipt on a cancelled sales order, one not sent to accounts, or one paid in full. Save is not shown there.
- Only for users with the menu Sales Order in Accounts or the Verifier role, in their branch.
- The customer comes from the sales order, not from the page. Who entered it is saved. Two receipts at the same moment get two numbers. Same-time edit warning.
- A credit sales order that was paid in full before its despatch lost its approval, so no DC could be made. It stays approved.
- The real sales order number, the exceeded amount and the credit due date are shown. Amounts keep their paise.

**Confirm payment and Mark as Credit Sales** (`so_verify.php`, `inc/cis_ajax/jquery_so_pay_status.php`)
- Only for a sales order that waits in accounts. An approved or cancelled one could be set back by it.
- Confirm needs a receipt, credit needs remarks. Who and when is saved also for Confirm payment and for a full payment.
- A payment confirm that was revoked on a fully paid order can be confirmed again. It was stuck.

**Credit approval** (`modal_so_det.php`, `lst_so_approval.php`, `app_api`)
- Not for a rejected or cancelled sales order. A rejected one became approved by it.
- An order that the sales order approver approved already stays approved.
- Goes back to the credit list with a message. Credit days up to 365 can be typed (it stopped at 99). An order paid in full is not revoked.

**Sales Order report** (`rpt_sales_order.php`): orders approved as credit sales are listed too. 11 orders of Rs 7,26,353 were missing.
**Invoice and proforma print**: sales order no. and date of such an order are printed. They were blank.
**List of receipts** (`inc/datatable/ajaxReceiptlist.php`): credit due date (red when it is over), credit waiting for approval, row numbers go on over the pages, search by date as shown, right sorting.
**Payment of a credit invoice** (`mng_credit.php`): checked on the server, not more than the balance; it said "updated" also when nothing was saved.
**Daily Check**: two new checks, received more than the sales order, and credit sales past the due date.

Tests: `tests/receipt_test.php` new.

---

## 2026-12-24 - Sales Order checked

Eighth round of the everyday-forms bug check. No database script.

**Sales Order form** (`gen_so.php`, rules in the new `inc/common/so.php`)
- Items, quantities, prices, charges, customer and total come from the approved quotation at each save. They were taken from the page and could be changed there.
- An edit keeps its number. It could take the last number of the year again, so two sales orders could have one number. Two saves at the same moment too.
- One quotation gives one sales order. A quotation that is not approved, deleted, invoiced or of another branch is refused.
- A sales order in accounts, approved or cancelled cannot be changed by its address.
- "Sales Order Ref" is saved, shown and printed. It was never saved: blank on every sales order.
- The date of a new sales order starts with today. It started with the date of the quotation. It can still be changed.
- "Send to Accounts" saves what was typed before it sends. The typed changes were lost.
- A rejected sales order shows the reason and can be sent for approval again with "Send for Approval". It was stuck.
- A fixed charge such as "1,750 - FA" keeps its value. It was saved as 1. The amounts were right.
- The branch can only be a branch of the customer. Same-time edit warning.

**Approval and cancel** (`print_sales_order.php`, `inc/cis_ajax/jquery_so_approval.php`, `modal_so_reject_dets.php`)
- A rejection needs a reason and its date is saved. Approved without remarks, the remarks of the sales order stay (also in `app_api`).
- Cancel needs a reason, works once, and only until a DC is made.

**Sales Order print** (`print_sales_order.php`)
- GST of each item and charge is the one saved on the sales order, not the rate of today.
- Discount and GST with decimals, round off, customer reference, right name at "Approved by", file name of the PDF.
- Not for users of another branch who do not see every branch.

**List** (`inc/datatable/ajaxSaleslist.php`): a cancelled or rejected sales order with credit days was shown as Approved; a second draft DC as Despatched. Row numbers go on over the pages, search by date as shown, links of the own branch only.
**Popups**: the real sales order number; they showed a made-up one. The money received is shown before a cancel.
**Quotation list**: no "Generate Sales Order" for a quotation of another branch.
**Daily Check**: new check, sales order not approved for more than 7 days.

Tests: `tests/so_test.php` new.

---

## 2026-12-24 - Delivery Challan checked

Seventh round of the everyday-forms bug check. No database script.

**Delivery Challan form** (`dc_add.php`, rules in the new `inc/common/dc.php`; three copies of the save are now one)
- Checked on the server at each save: not more than what is left on the sales order, not more than the free stock, at least one item, no minus. It took any quantity.
- "In Stock" is now "Free Stock": goods on another DC that is not invoiced yet are taken off. The same stock could be promised on two DCs.
- A DC waiting for approval, approved or invoiced cannot be changed by its address. Another branch's DC is refused.
- A DC is made only from an approved sales order of the own branch, and one at a time: finish the open DC of the sales order first.
- The DC number, customer and items come from the server, not from the page. Two saves at the same moment could take the same number.
- An edit keeps the DC date; it went to today. The date is from the sales order date up to today.
- Packing must be the same as This DC and the Box Count. A box shared by two items is counted once.
- "Saved" is shown only when it is saved. Same-time edit warning. Page title was "Sales Order".

**DC print** (`dc_print.php`)
- YOUR ORDER NO and ORDER DATE are the customer's order number and the sales order date. They were the DC's own number and date. (The order number is still blank on every sales order, that is part of the Sales Order round.)
- When the goods go to a branch of the customer: billed-to name, GSTIN and PAN are printed again, with the address of the branch. They were blank.
- "Approved by" is the user who approved it, "Rejected by" when rejected. It took the DC number as the user.
- Not for users of another branch who do not see every branch.

**Package list** (`package_list.php`): one sheet for each box again (box 1 and 2 came as one sheet "1,2"); Wooden Crate was missing.
**List** (`inc/datatable/ajaxDclist.php`): row numbers go on over the pages, search by DC no. and by the date as shown, the customer branch of the DC itself, reason of a rejection, no edit or invoice link for another branch.
**DC approval**: the date of a rejection is saved.
**Daily Check**: new check, delivery challan not invoiced for more than 3 days.

Tests: `tests/dc_test.php` new.

---

## 2026-12-24 - GRN Payment checked

Sixth round of the everyday-forms bug check. No database script.

**GRN Payment form** (`grn_pay_receipt.php`, both saves in the new `inc/common/grn_pay.php`)
- A payment is checked on the server: above zero, not more than the balance, pay mode with its number, date within the last 6 days. It took any value.
- No payment before the bill is entered, on a paid bill, on a draft GRN, or on a GRN that is billed on another GRN.
- Another branch's GRN is refused, also when its address is typed.
- One supplier bill is entered once. The whole amount again on a second GRN with the same party bill no. is refused; splitting it by goods is allowed.
- The form shows the goods value as per PO, and other GRNs with the same party bill no. It asks when the bill is over 10 % more than the goods.
- Multiple GRN list: GRN and bill number shown, same bill no. first. A GRN already billed is refused with a message; it was left out silently.
- A bill copy that cannot be taken stops the save; the bill was saved without it. Bill Copy is no longer marked as a must (it never was).
- Net banking and account transfer numbers can have letters. Credit Note and Debit Note were called Credit Card and Debit Card.
- Payments table shows paise. Only the fields of the pay mode picked are shown. Same-time edit warning.

**List** (`inc/datatable/ajaxGrnPaymentList.php`): row numbers go on over the pages, search by party bill no., blank bill date stays blank.
**GRN Payment Pending** (dashboard, page and approvals app): GRNs billed on another GRN are left out.
**Daily Check**: new check, supplier bill entered on two GRNs.

Tests: `tests/grn_pay_test.php` new.

---

## 2026-12-24 - Quotation checked

Fifth round of the everyday-forms bug check. No database script.

**Quotation form** (`quotation.php`, rules in the new `inc/common/quotation.php`; five copies of the save are now one)
- A quotation waiting for approval, approved or invoiced cannot be changed by its address. Requote makes the new version, as before. Another
  branch's quotation is refused.
- Price, GST and totals are worked out on the server. They were taken from the page. The rates of the user's own branch are used for a group too.
- Quantity must be above zero and keeps its decimals. An item is listed once: adding it again replaces its line, a group says which ones.
- An edit keeps the quotation's own date. A requote of an old quotation keeps the year of that quotation; the new year's numbers no longer jump.
- GST of a line is worked out after the discount. Extra charges: 1,750 was saved as 1, GST was sometimes missing, the same charge was added twice.
- Terms of a second principal were not filled in. Two saves at the same moment could take the same number. Same-time edit warning.

**Print** (`print_quotation.php`): GST % saved on the quotation, not today's HSN rate; a charge at its own rate; 12.5 % discount shown as 12.5;
empty terms and charges left out; other branches refused.
**List** (`inc/datatable/ajaxQuotationlist.php`): row numbers go on over the pages, search by the date as shown, no edit link for another branch.
**DC invoice**: extra charges use the same code as the quotation (`fnPostedCharges`), no change on screen.

Tests: `tests/quotation_test.php` new.

---

## 2026-12-24 - Invoice checked (direct, from quotation, from DC)

Fourth round of the everyday-forms bug check. One optional script: `db/post_upload_241226_invoice_gst.sql` (GST amounts of old lines).

**The three invoice forms** (`mng_invoice.php`, `quo_invoice.php`, `dc_invoice.php`, rules in the new `inc/common/invoice.php`)
- A saved invoice cannot be changed or saved again. Its stock was reduced a second time; 16 old invoices show this. Another branch's invoice,
  quotation or DC is refused.
- A quotation or DC is invoiced once, and only when approved. Its item lines are read on the server and cannot be changed from the page.
- Direct invoice: price is read on the server, discount follows the item's Min-Max (admin any), an item only once, quantity above zero.
- Stock is checked at Save Invoice for direct and quotation invoices, labour left out. DC invoices are not checked, the goods have left.
- GST of a line is worked out after the discount. The total is saved rounded to the rupee, as printed.
- Pay mode: its own fields are needed. Cash is accepted when the notes cover the bill (it never was).
- A draft keeps its own date. The discount was lost when an item was added. DC charges: 1,750 was saved as 1; the same charge replaces its line.
- The form was sent twice on one click. "Saved" was shown when the save failed. Same-time edit warning.

**Prints** (`invoice_print.php`, `quo_invoice_print.php`): GST % saved on the invoice, not today's HSN rate; IGST of a charge at its own rate;
total tax with the GST of the charges; our own state code (quotation and DC invoices printed the customer's); sign of the round off;
time of saving, not of printing; name and GST no. of an inactive customer; no 30-11--0001 for a blank DC date.
**Amount in words** (`number_to_words`): fourteen, forty, ninety spelt right; paise no longer read as rupees.
**List** (`inc/datatable/ajaxInvoiceList.php`): the Cash / Credit filter works, row numbers go on over the pages.
**Daily Check**: two new checks, invoice and stock not the same quantity, invoice left as draft. Labour is not listed as stock below zero.

Tests: `tests/invoice_test.php` new.

---

## 2026-12-24 - Store Indent checked

Third round of the everyday-forms bug check. No database script.

**Store Indent form** (`store_indent_add.php`, rules in the new `inc/common/indent.php`)
- Opening an indent showed today's date, and saving it changed the indent's date. It now shows and keeps its own date.
- An indent already sent to purchase cannot be changed or deleted (it could, after PO Prepare was made from it). Another branch's indent
  can be changed only by staff who see every branch (Task Settings, Store Indent viewer).
- Checked at save: item, qty above zero, MOQ, unit of the item, date not in the future, at least one item, an item only once.
  In Stock and MOQ are read on the server.
- Adding an item that is already in the list replaces its line, as was meant; it made a second line (13 old indents have one).
- The form was sent twice on one click. "Saved" was shown when the save failed. Two users at once could take the same number.
- Same-time edit warning. Item Code shows the purchase code, as on the print (747 items showed another code or none).

**List** (`inc/datatable/ajax_SiList.php`): deleted indents are not listed, filters are safe, row numbers go on over the pages.
**Print** (`store_indent_print.php`): own branch, or staff who see every branch; opened without an indent it goes to the list.

**Delete links** (`inc/cis_ajax/jquery_delete_records.php`): the user needs the menu right of the screen the link is on. Any staff user could
delete a user, supplier, branch or any other master with a hand-made call. Nobody can delete the own user or, unless admin, an admin.
`fnMenuCan` also finds menu rows saved with a line break in the page name.

Tests: `tests/indent_test.php` new.

---

## 2026-12-24 - PO Prepare and Purchase Order checked, save guards, Error Log and Daily Check pages

Second round of the everyday-forms bug check. Run **`db/post_upload_241226_error_log_daily_check.sql`** (two menu rows).

**For every form**
- Double-save guard: a second click on Save within 3 seconds is ignored (`inc/common/css-js.php`); the server's form token stays as the second check.
- `inc/common/save_guard.php` (new): one save at a time per document type, edit lock, and the same-time edit warning. When somebody else
  saved the document after the form was opened, the second save is refused with their name and the time. In use on PO, PO Prepare and GRN;
  each next form gets it in its own round.
- `inc/common/error_log.php`: a page stopped by an error is now recorded and the user sees a message instead of a blank page. A save
  refused by a rule is recorded too.
- An id in the address or form holding spaces, quotes or brackets is refused (`fnIdGuard` in `inc/common/functions.php`).
- Time zone name Asia/Calcutta -> Asia/Kolkata: a newer server does not know the old name and shows times 5:30 behind.

**Settings > Error Log** (`error_log_view.php`) and **Settings > Daily Check** (`daily_check.php`, checks in `inc/common/daily_check.php`): admin only.
The Daily Check lists odd records only, it changes nothing.

- `quo_invoice.php`, `dc_invoice.php`, `quo_proforma.php`: after changing the customer, the first option of Customer Branch held "0||" as its value, which the
  id check above would refuse. It is blank now.

**PO form** (`direct_purchase_order.php`, rules in the new `inc/common/po.php`)
- Item list of the supplier was empty (query error since 2026-11-17), so no item could be added. It also listed other suppliers' items (12 found 120, 412).
- An approved PO, or one waiting for approval, cannot be changed (a save turned it back to draft).
- Prices, GST and totals are worked out on the server. Qty must be above zero, supplier and date are needed, not a future date.
- The line GST amount was saved as 0 or half; totals were right. "Saved" is shown only when it was saved.
- A direct PO takes the next number of the year. Deleting a print detail no longer removes an item row.

**PO Prepare** (`po_prepare.php`, `po_prepare_print.php`)
- One PO Prepare per store indent. Minus qty, more than the indent, items not on the indent and "send to admin" without a supplier are refused.
- What is already ordered is shown and cannot be changed; opening and saving a PO no longer brings its items back into PO Prepare.
- The first supplier of the list is no longer chosen when none was saved. Remarks are saved.
- Generate PO is a button with the form token: a supplier whose first line had no qty got no PO, and two clicks made two sets of POs.

**PO list** (`inc/datatable/ajaxPoList.php`): drafts are counted, so the last rows can be reached; a row no longer shows the link of the row above.

Tests: `tests/po_test.php`, `tests/admin_pages_test.php` new; `tests/grn_test.php` has the two-users check.

---

## 2026-12-23 - Login gaps closed, GRN checks on the server, created / modified columns on all tables

First round of the everyday-forms bug check. GRN is the most used form, so it was done first.

**Login (urgent - upload first)**
- `mst_user.php`, `mst_users_add.php`, `mst_users_rights.php`, `user_actions.php` opened and saved **without any login**: anyone could
  make an admin user. They now need the login and the User menu right. The form makes staff users only, and an admin user
  is changed by an admin only (editing an admin here also turned them into staff).
- `myprofile.php` saves the logged-in user only - a changed id could set another user's password, the admin's too.
- The data calls in `inc/cis_ajax`, `inc/datatable`, `inc/auto`, `inc/popup` answer a logged-in user only (one check in
  `inc/common/functions.php`); about 100 answered anyone. The branch switch in the header is admin only on the server too.
- `excel_insert.php`, `update_stock.php`, `update_stock copy.php`, `test.php`: switched off. Opening one ran an old import again.
- `post_img()` takes pictures, PDF, Word, Excel, CSV and text files only. `db/.htaccess` stops the SQL files being downloaded.

**GRN** (`grn_add.php`, rules in the new `inc/common/grn.php`)
- A GRN saved from a **draft** left its PO at Partial after everything was received. The PO status now comes from the saved
  GRNs. `db/fix_po_grn_status_231226.sql` corrects the old POs (16 in the 17-11-26 copy).
- Checked at save, not only on the page: PO approved, item on the PO, qty not minus, rejected not above received, something
  received, supplier, GRN date and party bill date (not later than today), bill no. or DC no. Accepted, pending, unit and PO qty are
  worked out on the server. A fully rejected delivery can be saved. A refused save goes back to the form with the reason.
- Draft needs the form token, saves in one transaction, and says so when it was not saved (it always said it was).
- Two GRNs saved at the same moment no longer get the same number.
- A draft saved by a user of another branch keeps its branch and its stock goes there (it went to the user's branch).
- Branch users open and receive their own branch only; Head Office viewers as before.
- The supplier shown is the GRN's own (Update put back the PO's); it cannot change once the bill amount is entered.
- Party bill no. is 30 and GRN note 250 letters on the page, as in the table - longer text was cut without a word.
- A saved GRN cannot be cancelled (its stock stayed in). The PO list opens the draft GRN, not a later saved one.
- `inc/datatable/ajaxCostWorkSheet.php`: an item with no stock row stopped the Cost Work Sheet report.

**Created / modified by and date-time on all tables**: run **`db/post_upload_231226_audit_all_tables.sql`** - 49 tables that did not
have them (item lines of every document, item stock, stock flow, price history, user rights, small masters), filled by
triggers as on 11-11-26, no form change. Lines are written again at each edit, so on lines "created" is the last save of the document.

**Tests**: new `tests/` folder (`login_test.php`, `grn_test.php`) - run on the test copy before an upload; see `tests/README.md`.

---

## 2026-12-23 - Approvals app: admin logins only

MD approvals app (`app_api`): only admin logins can sign in and approve - user type A, the same admins as on the web. The sign-in now carries a mark that the
user was checked as an admin, because the other app cannot look the user up. Sign-ins without it are refused, so everyone
signs in once again. The app also refuses all sign-ins while `APP_TOKEN_SECRET` still has the sample text. Upload
`app_api` to both the BIE and Benzear servers together. No database change.

---

## 2026-12-14 - PO Transfer split into a list page and a form page

- **Purchase > PO Transfer** (`po_transfer.php`) now opens the list of PO transfers of the branch: search by transfer
  no. / PO no. / supplier, status (waiting for approval, approved, draft), from and to date (last 6 months to begin
  with). Each row has View, and Edit for a draft (revoked back). The + icon and the Add button (for PO Transfer
  Verifiers only) open the form.
- The form is now **`po_transfer_add.php`** - same From PO / To PO, transfer qty, price and discount, notes and Send for
  Approval as before. Cancel goes back to the list (or to the transfer, when correcting a draft). Users who are not
  PO Transfer Verifiers are sent back to the list.
- `po_transfer_view.php`: Edit and Send Again opens the form; Back goes to the list. No database change - the menu
  still points at `po_transfer.php`.

---

## 2026-12-10 - Letterhead templates and letters (the same flow as Benzear, BIE letterhead only)

- **Masters > Letterhead Templates** (`mst_letterhead.php`, `mst_letterhead_add.php`): name, ref no. code, status, an
  optional full A4 letterhead picture (JPG / PNG upload, prints behind the letter), optional header and footer made in
  CKEditor, page margins in mm and the text size; Preview prints a sample letter. An inactive template is not offered
  for new letters; old letters still print on it. Set up with the BIE letterhead (`img/letterheads/lh_bie_new.jpg`,
  from BIE Letterhead.dotx as in Benzear) - top 55 mm, bottom 60 mm (clear of the "House of Automobile..." line).
- **Masters > Letters** (`letter_list.php`, `letter_add.php`, `letter_print.php`): pick the letterhead (chosen already
  while BIE is the only one), Date, To, Subject (all optional - not printed when empty), Print Ref No. tick (starts
  unticked) and the letter in CKEditor, as wide as the printed text so lines break as on paper. SAVE & PRINT opens the
  A4 print; picture, header and footer repeat on every page. Ref no. LTR/0001/BIE/<finyr>. Edit, reprint, delete.
- Access by User Rights like any menu (admins see both); Letters right does not open Templates.
- CKEditor plugins justify, font, colorbutton, panelbutton added to `js/plugins/editors/ckeditor/plugins/` (4.12.1,
  the editor's own version) for the alignment, font, size and colour buttons.
- Helpers in `inc/common/letterhead.php`. Run **`db/post_upload_101226_letterhead.sql`** (`mst_letterhead`,
  `tbl_letter` with created / modified triggers, the BIE template, two menus under Masters).

---

## 2026-12-09 - GRN Payment Debit Note, and approval for PO Transfer (the same flows as Benzear)

**GRN Payment Debit Note** (GRN payment screen, box under the payments): closes the whole remaining balance of a Pending
/ Partial bill that will not be paid. Task Settings "GRN Payment Debit Note" (GRN_DN):
- **V** enters date and remarks and sends it for approval (number GDN/0001/BIE/<branch>/<finyr>) - seeded with the
  Accounts and Purchase users. While it waits or is approved no payment can be added and the bill amount cannot change
  (refused on the server too).
- **A** approves: the GRN is Completed, balance 0, the amount on `tbl_grn.grn_dn_amount`; the GRN payment list shows
  an orange "Debit Note" badge. Dashboard tile "GRN Debit Note InApproval". Admin only until users are given A.
- **R** revokes with a reason (the shared Revoke button, logged): approved -> waiting (the GRN reopens to what its
  payments give) -> draft (corrected and sent again with its number, or deleted).
- Report > GRN Debit Note Report (`rpt_grn_debit_note.php`). Not a payment - nothing goes to the accounts.

**PO Transfer approval**: Task Settings "PO Transfer" (PO_TRANSFER) - was PO approvers applying it straight away.
- **V** saves the transfer = sends it for approval; nothing changes on the POs yet (seeded with Purchase and Stores).
  Qty asked for by a transfer waiting for approval is held - another transfer cannot ask for it.
- **A** approves on `po_transfer_view.php`: checked again against the POs as they are now (refused with the reason
  if a PO changed), then applied to both POs. Dashboard tile "PO Transfer InApproval".
- **R** revokes a waiting transfer to draft; V edits it (`po_transfer.php?pt_id=`) and sends it again, or deletes it.
  An approved transfer is not revoked - make a transfer back. The PO print notes approved transfers only.
- Rules and moves moved to `inc/common/po_transfer.php`.

Run **`db/post_upload_091226_debit_note_po_transfer_approval.sql`** (after `post_upload_011226_po_transfer.sql`):
`tbl_grn_debit_note`, `tbl_grn.grn_dn_amount`, approval columns on `tbl_po_transfer`, request price / discount on
`tbl_po_transfer_details`, the two tasks with their senders, menus. Transfers already made read as approved.

---

## 2026-12-01 - PO Transfer screen (Purchase > PO Transfer)

Moves PO lines from one PO to another existing PO, like the Stock Adjustment screen: pick the From PO and the To PO
(suppliers shown read-only), type the qty to move per line and, if needed, the price / discount for the target line,
watch the target PO table and both PO values change, enter notes, Transfer. Logged as PT/0001/BIE/<branch>/<finyr>.

- **Who**: PO approvers of the branch (Task Settings: Purchase Order - Approver). Both POs of the user's branch.
- **What can move**: only the qty not yet received (ordered less accepted in saved GRNs); received qty stays with its
  GRN. Any stage except rejected; approved POs stay approved. Refused while a draft GRN is open on either PO.
- **Supplier**: the target can be another supplier, but only for items whose supplier list (or current supplier)
  has the target supplier, or that are already on the target PO; same unit needed when the item is already there.
- **Target line**: the item's line takes the qty and the price / discount given (whole line); else a new line with the
  source line's PO Prepare link, unit and GST. Old POs (2023-24) keep the rate in cost price with price 0 - that rate
  is used for them.
- **After**: line values recalculated, both PO values = sum of lines, GRN status recalculated (a received target
  reopens for GRN; a source with nothing pending is complete; a PO emptied by a transfer stays with value 0). The PO
  print shows "Revised by PO transfer PT/... : n item(s) moved to / received from ... - notes". GRN entry, PO report,
  PO item status and the PO list read the changed lines.
- Files: `po_transfer.php` (new), `po_print.php`, **`db/post_upload_011226_po_transfer.sql`** (tables
  `tbl_po_transfer`, `tbl_po_transfer_details` with created / modified triggers, menu, Task Settings note).

---

## 2026-11-24 - Item missing / blank on the DC

**Cause:** the DC page and the printed documents read an item's name, code and HSN only for an **active** item
(`item_status = 1`). An item deleted from the item list after it was put on a quotation / sales order then showed as
"-" with no code (and no HSN on the invoice print). SO/0110/BIE/KL/2627 (so_id 646): its item 171 EG-VRLA-BC-2 was
deleted between 28-10 and 11-11, while the same item lives on as item 6627. Second cause of a "missing" item: a line
whose This DC is 0 (stock at the user's branch is less than the SO qty) is saved but not printed on the DC.

- **Display** (24 files - DC add / print, invoice / quotation invoice / proforma prints, package list, GRN view,
  purchase return, PO prepare, quotation edit, repair pages, item group / supplier item popups): the item is read by
  its id whether active or deleted. Item pickers still offer active items only.
- **`inc/cis_ajax/jquery_delete_records.php`**: an item cannot be deleted while it has stock in any branch or is on a
  quotation / sales order of the active year that is not cancelled; item delete needs Task Settings ITEM creator.
- **`dc_add.php`**: Save names the lines with This DC 0 ("not printed on this DC") and asks before saving.
- **`db/fix_so_646_item_241126.sql`**: SO 646 and quotations 1375 - 1377 moved from item 171 to item 6627.

---

## 2026-11-19 - GRN entered twice (GRN/0258 and GRN/0260, same party bill 4896)

**Cause (code, in the GRN edit page since the start):** a saved GRN whose party bill no. was left blank shows as
"Pending" with an Edit link, so the bill no. can be typed in later. On that edit page every line of a fully received
PO showed 0, and UPDATE deleted the GRN's lines and saved them again from the page - so entering the bill no. set the
GRN's quantities to 0. Its stock stayed in, but the PO then looked not received and allowed a new GRN for the full
qty, which added the stock a second time.

- GRN/0258 (PO/0252, saved 23-10 16:06 with stock), bill no. entered 24-10 11:58 -> lines 0; GRN/0260 made 11:59:59
  for the same 32 units. The same happened to GRN/1055 -> GRN/1056 (PO 999, 30-01-2026, 27 units, a minute apart)
  and GRN/0413 -> GRN/0420 (PO 417, Sep 2024, 20 units).
- **Fix (`grn_add.php`)**: UPDATE on a saved GRN changes only the bill details, never the lines (a draft still
  updates its lines); the edit page shows the GRN's own quantities; Save GRN on a GRN already saved is refused (it
  would add the stock again - the button was only disabled on the page); a GRN that would take an item above its PO
  qty is refused on the server, with the PO row locked so two GRNs at once cannot both pass; no success message
  over a refusal.
- No database change for the fix. **`db/fix_double_grn_191126.sql`** (run once, safe to run again) takes the extra
  79 units out as stock adjustments (Decrease, next ADJ numbers, reason "Double GRN: ... are the same goods"), the
  same way the Stock Adjustment screen saves them, never below 0. Where the stock is already lower than the extra
  (items sold since), the result lists what could not be taken out - count those items.
- **`db/cancel_double_grn_191126.sql`** (run after the stock one, safe to run again): GRN/0258, GRN/1055 and GRN/0413
  marked Cancelled with the reason "Duplicate of GRN/... (same goods ...)" - the same fields the GRN cancel sets, header
  only. The GRN list shows them as Cancelled, and they drop out of the GRN payment lists, the GRN Payment Pending tile
  and the PO report. Kept, not deleted, so GRN numbers and the stock history stay whole.
- `grn_add.php`: a cancelled GRN cannot be updated or saved; no success message over a refused UPDATE.

---

## 2026-11-17 - Fixes from the 17-11 smoke test

Five findings, all confirmed in the code and fixed on the server side (the page checks stay as they were).

- **Salary issued twice** (`issue_salary.php`): a second post for the same employee, month and type (double click,
  two tabs) made a second salary and a second accounts entry. Now refused with "Salary for ... is already issued",
  inside one transaction with the employee row locked. No duplicates exist on live.
- **Receipt balance from the page** (`pay_receipt.php`): the new balance was the page's hidden field, so a changed
  page could clear an unpaid balance. Now worked out from the sales order (row locked), and "paid in full" is set when
  that balance reaches 0.
- **Negative receipts and overpayments** (`pay_receipt.php`): amount must be above 0 with up to 2 decimals, the pay
  mode one of the five, and not more than the balance + Rs. 10 (round-off, as live already has). A receipt on a paid
  order is refused. Six older orders on live have two full receipts minutes apart (SO ids 52, 288, 315, 536, 545,
  570) - their balance is minus the order value; for accounts to review.
- **Task Settings not checked on the save** (the buttons were hidden, the posts were open):
  - `mst_item_details.php` update - ITEM creator.
  - `direct_purchase_order.php` draft / update / finalize - PURCHASE_ORDER creator for the user's branch.
  - `inc/cis_ajax/jquery_store_location_dets.php` - STOCK_LOCATION creator (`jquery_modal_stock_det.php` shows the
    refusal instead of closing).
  - `grn_pay_receipt.php` - changing a bill amount already entered needs GRN_PAYMENT approver for the GRN's branch;
    the first entry stays open to every user.
- **Negative credit days** (`modal_so_det.php`): credit days must be a whole number 0 - 365 (a negative value made a
  due date before the order date).
- No database change. Tested on a copy of the 17-11 live database as admin and as the Kerala user (18 checks), and
  every menu page opened as both users without a PHP error.

---

## 2026-11-17 - Check of the 17-11 live database and files against git

`bie_db_171126.sql` and `BIE_171126.zip` compared with everything done so far.

- **Database**: every script is in except `db/post_upload_031126.sql` - quotation / SO / DC / packing / proforma
  quantities are still whole numbers (`int`) on live, so a part qty (0.5) on those is still rounded. Invoice qty is
  already decimal. Present: the 24 indexes, `tbl_item_uom_price`, `tbl_item_uom`, the 54 audit tables with their 108
  triggers (new rows have `created_by` set), the service call tables, task `SERVICE_CALL` and the two menus.
- **Files**: 428 files identical, 366 differ only in line endings, 7 differ in content: `config.php` (live name
  `bie_db` - confirmed), `excel_insert.php`, the icon css (formatting only), `dbhandler - Copy.php` (unused), and three
  that matter - `jquery_select_po_item.php` and `modal_update_items.php` (live has a fix git did not - now in git) and
  `select_spare_mapping_items.php` (live has the old copy - the 07-10 version is still to be uploaded).
- **Data**: PO/0269/BIE/KL/2627 is still at 0 - the MTR price and conversion for PUT-B-12-8-B are not set yet; no GRN
  in another unit since the fix; no service call yet; 4 items still have two stock rows.
- Tables used by code but not in live: old unused code only (`mst_products`, `mst_supplier`, `tbl_enquiry`, `tbl_amc`,
  `tbl_user_actions`, old `dbhandler` methods).

---

## 2026-11-16 - Service call register (the same flow as Benzear) and transfer from Benzear

- **`db/post_upload_161126_service_call.sql`** (run once on live): `tbl_service_call_register`, `tbl_sc_complaints`,
  `tbl_sc_complaint_details` (Benzear's columns, plus the transfer fields `src_system`, `src_sc_id`, `src_sc_no`,
  `src_*_name`, `src_transfer_by / _dtm`, `bie_received`, `src_complaint_id`), created / modified triggers,
  Task Settings `SERVICE_CALL` (V send for approval, A approve, R revoke), menu Service > Service Call Register and
  Report > Service Call Report (admins see them; give other users in User Rights). Safe to run again.
- **Pages** (Benzear's logic, BIE's layout): `service_call_list.php` (date / pending / from Benzear filter),
  `service_call_register.php` (state -> number `BIE-<state>-<finyr>-NNN`, customer from the list fills the details or a
  typed customer is found by GST / mobile / name or made new with its own Sundry Debtors ledger, address, service
  details, complaints added / removed on the page and saved together), `service_call_complete_list.php`,
  `service_call_complete.php` (phone / on site / in house, solving date, engineer, chart no, amounts, visits, spares used
  on site - recorded only, stock does not move - and a PDF / image review copy), `service_call_print.php` (send for
  approval when every complaint is completed, approve, revoke), `service_call_complaint_print.php`,
  `service_call_rept.php` (one row per complaint, filters, Excel). A call can't be changed once sent for approval.
- **Ajax**: `jquery_sc_complaints`, `jquery_sc_complaint_details`, `jquery_get_sc_no`, `jquery_get_invoices_by_supp`,
  `jquery_sc_customer`, `jquery_sc_approval_status`, `inc/auto/select_sc_items.php`; helpers in
  `inc/common/service_call.php`; revoke entries `SC_V` / `SC_A`.
- **Transfer from Benzear** (`docs/service_call_transfer.md`): Benzear writes the call and its open complaints into BIE's
  tables (same server) and reads the status back. The BIE list takes a transferred call in when it opens: BIE number,
  BIE branch of the state, state / district / city / principal ids by name (the two databases number them differently),
  customer found or made.
- Checked in the browser on the 11-11 copy: new call (blank / no complaint refused, `Oil <b>leak</b>` kept as text,
  customer C1405 made), second call with the same GST used the same customer, edit (complaint removed / added, number
  kept), complaint over phone, complaint on site (no engineer refused, qty 0 and a non-spare refused, a .php review copy
  refused, PDF saved, no stock movement), edit of spares, send for approval -> edit locked, approve, revoke, a repeated
  send refused, report. Transfer of Benzear KL-2627-019 and AP-2627-003 from the Benzear live copy: taken in as
  BIE-KL-2627-001 (Kerala branch, existing customer) and BIE-AP-2627-001 (Head Office, new customer); KL completed in
  BIE and read back from the Benzear side as completed.

---

## 2026-11-13 - Extra units (multiple UOM): conversion for stock and clean-ups

Stock was added in whatever unit the PO was in (20 items on the 11-11 copy got MTR / NOS / LEN qty as their main
unit), and the main unit could be changed with stock already there (PUT-B-12-8-B: 1,222 MTR became 1,222 NOS).

- **`db/post_upload_131126.sql`** (run once on live, after `post_upload_111126_audit.sql`): new `tbl_item_uom` - how
  many of the main unit one extra unit is (1 MTR = 100 NOS), with created / modified triggers; clears the extra-unit
  list where it is only the main unit or a unit that does not exist (7 items). Safe to run again.
- **Conversion** - Item Price screen, on each extra-unit card: "1 MTR = [ ] NOS", saved with SAVE UNIT PRICES; numbers
  above 0 only; red "GRN cannot receive in MTR until this is set" while empty.
- **GRN** (`grn_add.php`): stock goes in the main unit - a line in an extra unit is qty x conversion (stock flow
  remark "GRN receipt (5 MTR x 100)"); with no conversion the GRN is not saved and the message says which item and
  unit. A red line shows "1 MTR = 100 NOS in stock" or "No conversion". Main-unit lines as before. On live only
  PO/0269/BIE/KL/2627 is open with a line in another unit.
- **Main unit locked** (Item Price screen) once the item has stock in any branch or any stock movement; the UOM box is
  disabled with a note, the save keeps the unit.
- **Price history**: old HSN / old unit were written into each other's columns; now the right way round. Rows before
  2026-11-13 keep the old unit in `*_old_item_hsn`.
- **Store indent units** (`inc/cis_ajax/jquery_multi_uom.php`): main unit first and selected, then the real extra
  units; no "--Select UOM--" with a junk value (saved as 0) and no "NOT APPLICABLE". A blank unit is saved as the main
  unit. The MOQ check (main unit) runs only when the main unit is chosen.
- **PO unit** saved as the unit code (the name was cut to 4 letters: LITE, ROLL, NOT) - also stops LITER lines showing
  red on the GRN.
- **Item Details**: extra units saved without the main unit and without units that do not exist.
- **`db/uom_stock_check_131126.sql`** (read only): items received in another unit (20) and items whose main unit was
  changed with stock (28 changes) with their stock per branch - for a recount and Stock Adjustment.
- Checked on the 11-11 copy: unit list NOS (selected) + MTR; conversion `abc` refused, 100 saved; unit box locked on
  PUT-B-12-8-B, open on an item with no stock; GRN of 5 MTR refused without a conversion, then +500 NOS with it; a
  normal GRN adds 1 as before; history row has old unit 2 / old HSN 132.

---

## 2026-11-11 - Fixes from a test run (PO generation, unit prices, PO Prepare qty, prints, HSN / Designation / Division)

- **Generate PO** (`po_prepare_print.php`): the PO takes the branch selected at the top (number, branch, prices), so it is
  refused when that is not the indent's branch ("This indent is for Kerala - select that branch ..."); a Head Office
  admin made a Head Office PO for a Kerala indent, with the Head Office extra-unit price (0). A line to order still at 0
  takes the price set since on the Item Price screen; with none, the PO is not generated and the message names the
  lines (a prepare sent at 0 before the Send to Admin check made a 0 PO). Unit price read for the indent's branch.
  `fnPoPrepareLine` / `fnPoPrepareDetsData` moved to `inc/common/functions.php` for this.
- **Extra unit prices** (`mst_itemprice_history.php`): numbers only - a pasted `100abc` was saved as 100, discount
  `abc` as 0; a negative selling price (the number keys allow a leading minus) is refused. Checked on the page and on
  save. Main price form: its check used field names that do not exist (`new_price`) and threw, so it never ran; now it
  checks Item / Cost / Selling Price and lets the form post normally.
- **PO Prepare** (`po_prepare.php`): the save refuses a qty above the store indent (all supplier rows of an item
  together) - it was checked on the page only. A refused save goes back to the page with the reason. The page's
  `$err_found is not defined` error is gone (it was what let the form post; a normal submit now keeps the pressed button).
- **Prints**: "Created by ... on" shows no date when the row has none (PO 1333 printed "30-Nov--1") - `fnCreatedOn`;
  also on the quotation print.
- **HSN** (`mst_hsn.php`): a new HSN saved the code as the description; the duplicate check on add compared nothing -
  now the same code with the same rates is refused; the save script error (`document.hsnForm`) is gone.
- **Designation** (`mst_designation.php`): the duplicate check on edit had no AND before the name, so the SQL failed and
  a duplicate name was saved.
- **Division** (`mst_division.php`): the duplicate check on edit used a column that does not exist (`division`); now
  name or code as on add. A blank code is not compared (every division on live has a blank code).
- Not changed: `mst_product_add.php` reads `mst_products`, which does not exist; the page is on no menu or link.
- Checked in the browser on the 11-11 copy: each case above refused / saved as described; full PO Prepare flow
  (new save, red line, Send refused, price set, sent) and Generate PO (wrong branch refused, 0 line refused, price set
  -> PO at 55.10) with no script errors.

---

## 2026-11-11 - Created by / created dtm / modified by / modified dtm on every main table

Most tables had no record of who made or last changed a row; documents kept only `modify_by` + `modify_date_time`,
written when the document is made.

- **`db/post_upload_111126_audit.sql`** (run once on live, after `post_upload_111126.sql`): 54 tables - every master
  and document header the forms save to (masters, quotation / SO / DC / proforma / invoice / receipt / repair,
  store indent / PO prepare / PO / GRN / GRN payment / purchase return / stock adjustment, accounts, HR advances /
  debit notes / salary / attendance, users, items, unit prices, tasks).
  - adds `created_by`, `created_dtm`, `modify_by`, `modify_dtm` where missing (existing columns are kept as they are);
  - fills `created_by` / `created_dtm` of existing rows from `modify_by` / `modify_date_time` (or `update_by` /
    `update_dtm`, `created_dt`) - on these tables those are written when the record is made;
  - adds two triggers per table: on insert `created_by` = logged-in user, `created_dtm` = now; on update `modify_by` =
    logged-in user, `modify_dtm` = now, and `created_*` stay as they were. Times are India time whatever the server
    zone. A value a form writes itself is kept. So every form, page and popup fills them with no change to the form.
  - detail rows (item lines) are left out: they belong to their document, are deleted and written again on edit, and
    are read together with it (`SELECT *` joins - their own created / modified columns would replace the document's).
  - the triggers are dropped before the old rows are filled and made again after, so it is safe to run again.
- **Connection** (`inc/common/dbconnect.php`, `inc/common/dbhandler.php`): `fnDbSetUser()` puts the logged-in user on
  the database connection (`@bie_user_id`), which the triggers read. Every page that saves starts the session first.
- **Prints** - "Created by ... on" now reads `created_by` / `created_dtm` (`fnCreatedUser` / `fnCreatedDtm`, old
  `modify_*` for a row without them), because `modify_by` now changes on every edit or approval: invoice, quotation
  invoice, proforma, PO, DC, sales order, store indent, GRN view, purchase return view, sales repair.
- Checked on the 11-11 copy: every original column of the 54 tables reads the same before and after (row counts and
  checksums); 96 pages (every menu page plus 30 prints / forms) give the same text as before - the only difference is
  the order of same-date rows in the GRN payment list (the tables are rebuilt by ALTER). HSN made by Kerala ->
  created_by Kerala; changed by admin -> modify_by admin, created kept; PO made by Kerala prints "Created by Kerala"
  and still does after admin changes it.

---

## 2026-11-11 - Price per extra unit (multiple UOM) and PO Prepare prices

PO/0269/BIE/KL/2627 went out at 0: PUT-B-12-8-B (main unit NOS, extra unit MTR) was indented in MTR, PO Prepare
took the price only from the multi-UOM price history, no MTR price was ever entered, so the line was 0 and was sent
to admin and made into a PO without a stop.

- **`db/post_upload_111126.sql`** (run once on live, after `post_upload_031126.sql`): new `tbl_item_uom_price` - one
  current price per item + extra unit + branch (item price, discount, cost, selling, margin, created / modified by and
  time). Carries over the latest saved price where it is a real extra unit of the item (1 row on the 11-11 copy - the
  other 11 history rows were "NOT APPLICABLE" or the main unit). Safe to run again.
- **Item Price screen** (`mst_itemprice_history.php`): under the main price, one card per extra unit with every
  branch in a row (main-unit cost shown beside it), one SAVE UNIT PRICES button. A changed row updates its price and
  writes the old / new values to `tbl_multiuom_itemprice_history`; an unchanged row writes nothing; an empty row stays
  "Not set" (red). Price must be above 0 and discount below 100 - checked on the page and again on save.
  Before: each save added a history row and readers took the oldest one (a corrected price was never used), the
  form's validation posted the main form instead, and the branch select loaded any item's price for that unit.
- **Extra Unit Prices** report (`rpt_uom_price_missing.php`, button on the Item Price History list): items with an
  extra unit and the cost per branch, "Not set" in red, Set price link, Excel. 163 item units on the 11-11 copy have
  no price for at least one branch.
- **PO Prepare** (`po_prepare.php`): unit / price / GST of a line from one function (`fnPoPrepareLine`) for the screen
  and for every save - main unit: branch cost price; extra unit: its price for the indent's branch. A line with no
  price is red with the reason and a "set price" link; Send to Admin is refused (page and save) while a line to order
  has no price, and the page says which. The unit code now follows the indent unit (1268 had MTR saved as NOS).
  The line values are worked out on save, not taken from the page: with an item split between two suppliers the page
  posts one price per item but one qty per supplier row, so the save failed ("Column uom cannot be null") while the
  page said it was saved; now each supplier row is saved with its own qty x price.
- **PO** (`po_prepare_print.php`): a line in an extra unit gets that unit's list price in the item price column
  (was the main unit's).
- `inc/cis_ajax/jquery_get_item_details.php`: multi_uom mode reads this item's price (was any item's) and no longer
  runs on every call.
- **`db/fix_po_1333_111126.sql`**: after the MTR price for Kerala is set, puts it on PO 1333 and prepare 1268 (only
  while the PO is not approved).
- Checked: PO 1333's indent re-prepared on the 11-11 copy - red with "No MTR price for Kerala", Send to Admin stopped
  on the page and by the save, then MTR 55 set -> 20 x 55 = 1100 + 18% = 1298, sent, PO made at 55. 50 recent prepares
  (KL and HO) open with the same values as before; the only change is a red line on GT-BTS-12X14 (first stock row has
  KL cost 0) and an older MTR prepare of the same item now showing the current MTR price.

Seen, not changed: 4 items have two `tbl_item_stock` rows (TGT-LDS-1/2-20, GT-BTS-12X14, TGT-CP-1621-6,
TGT-EB-75-1743); pages read the first. The PO Prepare page logs "$err_found is not defined" on submit (old, the
form still submits).

---

## 2026-11-03 - Part quantity through quotation, sales order, DC, packing and proforma

Follows the invoice change of 30-10: the same 0.2 / 0.5 / 1.25 (up to 3 decimals) now goes all the way through.
These quantities were whole numbers too, so a 0.5 on a quotation was saved as 1 and carried on rounded.

- **`db/post_upload_031126.sql`** (run once on live, after `post_upload_301026.sql`): DECIMAL(12,3) for
  `tbl_quotation_details.quo_qty`, `tbl_sales_order_details.so_qty` / `so_avl_qty`, `tbl_sales_order.so_qty`,
  `tbl_dc_details.dc_qty` / `dc_dispatch_qty` / `bal_qty`, `tbl_package_box_details.total_qty` / `dispatch_qty`,
  `tbl_proforma_details.pro_qty`. Existing quantities keep their value - on the 28-10 copy every row count and total
  is the same before and after. Safe to run again.
- **Quotation**: the qty box already took a dot - only the table rounded it. Rows, total and print show 1.5.
- **DC** (`dc_add.php`): the Dispatch Qty box takes a dot; more than 3 decimals is refused; the stock / SO qty /
  balance checks work on decimals rounded to 3 places (a partial DC of 0.7 after 0.5 of 1.5 leaves 0.3, not
  0.30000000000000004); the qty left for a partial DC is rounded the same way. Packing: the box qty takes a dot and
  the box total must equal the dispatch qty to 3 places.
- **Display** (`fnQty`): quotation rows / total / print, SO rows / total / print, DC rows / print, proforma rows / total /
  print, invoices made from a quotation or DC, the sales order list dispatched / ordered badge, stock on the SO and DC
  pages. Existing documents look the same as before: 28 pages compared old against new on the 12-10 copy - no shown
  value changed, except stock now reads 3 instead of 3.000 on the DC page.
- Checked in the browser, end to end: quotation for 1.5 (price on 1.5, saved 1.500, reopened and printed 1.5) ->
  sales order 1.500 -> DC: 2 and 0.1234 refused, 0.5 dispatched (balance 1), partial DC: 1.1 refused, 0.7 dispatched
  (balance exactly 0.3) -> invoice from the first DC: 0.500, stock 127 -> 126.5, ledger out 0.500, print 0.5 ->
  proforma from the quotation 1.500, print 1.5. The Sales Order report popup shows ordered 1.5, DC 0.5 + 0.7 in
  approval, invoiced 0.5, to DC 0.3.

Seen, not changed: saving a DC throws "document.thisForm.submit is not a function" in the browser console (old,
the DC still saves).

---

## 2026-10-30 - Invoice: items sold in part quantity (0.2, 0.5, 1.25)

`tbl_invoice_details.inv_qty` was a whole number. On a non-strict server MariaDB silently rounds what goes in, so
a 0.5 typed on the invoice was saved as 1 and a 0.2 as 0 (checked: 0.5 -> 1, 0.2 -> 0, 1.25 -> 1). The stock columns
and the stock ledger already hold 3 decimals.

- **`db/post_upload_301026.sql`** (run once on live): `inv_qty` becomes `DECIMAL(12,3)`. Existing quantities keep their
  value - on the 28-10 copy all 8,145 invoice lines total 412,907 before and after. Safe to run again.
- **Invoice entry (`mng_invoice.php`)**: the Quantity box takes a decimal point; Add refuses 0, more than 3 decimals or
  text ("Please enter a Quantity above 0, with at most 3 decimals"). The item total-qty sum keeps decimals.
- **Display**: quantities show up to 3 decimals without trailing zeros - 0.5 shows 0.5, 2 shows 2 (not 2.000) - on the
  invoice entry rows, the invoice prints (`invoice_print.php`, `quo_invoice_print.php`) and the SO / DC invoice pages
  (`quo_invoice.php`, `dc_invoice.php`). New `fnQty()` in `inc/common/functions.php`.
- Checked in the browser: an invoice for 0.5 of an item (line price half the unit price), saved as draft, reopened,
  saved - `inv_qty` 0.500, the branch stock went 17 -> 16.5, the stock ledger row reads out 0.500 (17.000 -> 16.500),
  the print shows 0.5 with taxable value and GST on the half quantity. Existing invoices still print 10, 8 etc.

Not changed: quotation, sales order, DC and proforma quantities are still whole numbers - invoices made from them
(`quo_invoice.php`, `dc_invoice.php`) take whole quantities as before. Say if those should also take part qty.

---

## 2026-10-28 - Index file split from its check

Running `db/post_upload_261026.sql` in phpMyAdmin on live stopped at the first index with "#1044 Access denied for
user 'root'@'localhost' to database 'information_schema'" - nothing was added. The check query at the end of the file
reads information_schema, and phpMyAdmin then sent the whole batch there. The check is now its own read-only file,
`db/post_upload_261026_check.sql`. Run `post_upload_261026.sql`, then the check on its own. Tested on a copy of the
28-10 dump: the index file runs (and again), all 24 indexes are added, the check lists them.

---

## 2026-10-27 - Fixes from the list / report audit

The audit of 27-10 (run on `b645fda`, then rolled back) listed reproduced defects. Each one below was confirmed on
this code first, then fixed. Checked old against new with the unchanged code served side by side.

- **Search with an apostrophe** broke 20 lists and 3 reports (SQL error). Search / sort input now goes through
  `fnSqlText` (text inside a quoted SQL string), `fnSqlColumn` (sort column must be a plain column name) and
  `fnSqlDir` (asc / desc only), new in `inc/common/functions.php`; start / length are numbers. Applied to all
  29 list endpoints in `inc/datatable/` (not where the search was already quoted or bound) and to the keyword /
  customer / branch filters of the quotation branch, invoice and sales order reports. A sweep of all 31 lists
  - every sortable column both ways and an apostrophe in every search box - went from 25 failures to 0 (284 checks);
  searching `7620-1/2'` finds that item.
- **Stock List, all branches** (`rpt_all_store_stock_list.php`): on PHP 8 an item without a selling price or with an
  HSN not in the HSN list stopped the page at row 2,001 of 4,201 (type error, hidden). Missing price / GST count as 0;
  all 4,201 rows show. (On PHP 7.4 it was only a hidden warning.)
- **Branch Wise Stock, SO Stock List, Item Discount**: the list query also joined the stock table, so the 4 items
  with two stock rows were listed twice, and (branch wise) an item without a stock row lost its description. The join
  is gone (stock comes from the first stock row, as shown); no stock row shows 0.000. 4,205 -> 4,201 rows. The
  `branch_stock_field` condition that could never be true was removed.
- **Customer list**: sorting by # failed (no such column) - # is no longer sortable.
- **GRN Payment list**: sorting by supplier failed (`supp_id` is in both joined tables) - sorts by supplier name.
- **Prepare PO list**: sorting by status failed (status is worked out per row) - not sortable now; date sorts. The
  status filter (hidden on the page) looks at the PO prepare rows instead of a column the indent does not have.
- **Item Price History**: search named deleted columns (`new_selling_price` ...) - it now searches item code /
  purchase code / description and the branch's new price / qty in the history row. Price / qty columns sorted by old
  item-master fields - they sort by the values shown. One joined query (first stock row, user name). 1,341 history
  rows of items with no stock row showed the previous row's price / qty - now blank; all other rows unchanged
  (6,131 compared).
- **Invoice report**: chosen dates went back to the year start / end after Generate; Print / PDF pointed at a missing
  `rpt_division` (now wraps the report); title and empty row span the 5 columns.
- **Delete cancel** on 17 masters and the item grouping list: `return false()` threw a script error - `return false`.
- **DC list**: the Sales Details popup was given the DC id where it expects the SO id - now the SO; a DC without an SO
  shows the number without a link.
- **Spare mapping list**: the item name linked to a page that does not exist - it opens the item details popup.
- **Menu**: 5 menu URLs stored with a line break (New Employee, Staff List, Labour List, Designation, Employee Debit
  Note) never showed as active - the lookup ignores line breaks.

Not changed: the branch settings map "max qty" / "order min qty" to each other's stock columns (the price history
list shows them as before); invoices without a customer still look up a `tbl_enquiry` table that does not exist.

---

## 2026-10-27 - GRN bill due date, Item Discount max column

- **GRN Payments pending list** (`grn_payment_details_pending.php`): **Bill Due Date** was today + the supplier's
  credit days - the code added the days to a variable that was never set. Now party bill date + credit days, and
  the badge (green / amber / red) follows that date. A supplier with no credit days counts as 0 days (it would have
  shown 01-01-1970). Checked: all 498 pending GRNs match bill date + credit days from the database, badges right.
- **Item Discount report** (`rpt_item_discount.php`): **Max Discount** showed "-" whenever the min discount was 0 -
  it checked the min value. Now it shows whenever a max is set: 1,694 items on the 12-10 copy now show their HO max
  (more for Kerala / Rajapalayam). Checked: every min / max cell of all 4,337 rows matches the stock table.

---

## 2026-10-26 - Quotation branch report, invoice report, PO prepare list: lookups read once

The last three pages the crawl showed looking things up row by row. Output unchanged - 44 cases (every branch,
three date ranges, search, one customer; the PO prepare list for admin / purchase / kerala over years, statuses,
pages and 500 rows) compared old against new, all identical.

| Page | Queries before -> after | Whole page (with the 26-10 indexes) |
|---|---|---|
| Quotation branch report (`quotation_branch_rept.php`, 719 quotations) | 3,606 -> 17 | 3.0 s -> 1.3 s |
| Invoice report (`invoice_report.php`) | 901 -> 19 | 1.2 s -> 1.0 s |
| PO prepare list (`inc/datatable/ajaxPoPrepareList.php`, 25 a page) | about 450 -> 22 | 1.3 s -> 1.1 s |

- Lookups never shown are gone: quotation qty sum (quotation report), the insurance-pack sum (invoice report),
  indent ref / supplier / customer branch name (PO prepare list).
- Invoice report: an invoice without a customer still looks up `tbl_enquiry` as before - that table does not
  exist on the 12-10 copy, so such an invoice shows an error line, as it did before (none in the data).
- Fixed in the 26-10 lookup helpers: a COUNT for a document with no rows now gives the number 0 (it gave the text
  "0"), as the old per-row count did - Sales Order list "items" and the Sales Order report status. No SO in the data
  is affected.

---

## 2026-10-26 - Indexes on the link columns (`db/post_upload_261026.sql`)

Every menu page was opened with the query log on and each distinct query run through EXPLAIN (230 queries,
8,500 runs). The ones reading a whole table every time were lookups by a link column with no index - worst, the
quotation branch report summing quotation details 1,400 times a run, each reading all 6,200 detail rows.

**Run `db/post_upload_261026.sql` once on live** (phpMyAdmin, bie database). Only adds indexes, no data change, safe
to run again; it took 0.5 s on the 12-10 copy and lists the indexes at the end. 24 indexes:

- detail rows by their document: quotation details / pack, invoice pack, SO pack, store indent details,
  PO prepare details (by prepare and by indent), PO prepare (by indent), PO print details, package box details,
  item group details, attendance (by employee)
- documents by supplier / origin: quotation, PO, GRN, invoice (`supp_id`); SO by quotation; receipt by SO;
  DC by invoice
- item lookups: quotation / SO / PO / invoice details and spare mapping by `item_id`

| Page | Before -> after (whole page in the browser) |
|---|---|
| Quotation branch report | 3.0 s -> 1.7 s |
| PO prepare list | 1.3 s -> 0.95 s |

The full scans left are counts / lists on status columns of small tables (under 5,000 rows, once a page) - an index
does not help those. Checked: all pages / lists / reports compared earlier give the same output after the indexes
(72 + 63 + 44 cases).

---

## 2026-10-26 - Less work on every page: sidebar, menu lookup, shared connection

Every page ran 17-22 queries before its own work, mostly the sidebar: one query per main menu for the admin, two
(user rights, then sub menus) for everyone else. Now:

- **Sidebar** (`inc/common/sidebar.php`): every sub menu the user can see in one query (admin: all shown; others:
  the ones in their user rights for that main menu), grouped in PHP. Same menus, same order, same HTML.
- **Current menu** (`inc/common/active_menu.php`): the page's sub menu and main menu in one query (was two).
- **dbhandler** (`inc/common/dbhandler.php`): one connection shared by all `dbhandler` objects of a request - a page
  made 5-7 of them, each opening its own connection. It only runs reads and single inserts, no transactions, so
  sharing changes nothing; pages' own `dbconnect` connections (where transactions are) are untouched.
  New `GetRow($sql, $params)` (prepared, first row).
- **Quotation list** (`inc/datatable/ajaxQuotationlist.php`): the proforma of each quotation on the page in one query
  (was one per row).

| Page | Queries before -> after |
|---|---|
| Brand master (admin) | 20 -> 9 |
| Quotation list (sales user) | 49 -> 15 |
| Dashboard (sales user) | about 22 -> 11 |

Nothing is cached - menus and rights are still read on every page, so a rights change shows at once. Checked:
6 users (admin, sales, kerala, accounts, stores, rajapalayam) x 8 pages plus the quotation list data - all
byte-identical to before; the earlier report (44) and list (63) comparisons and the price screen / report popup
browser tests pass again.

---

## 2026-10-26 - Big reports shown 100 rows a page

After the query fix the server answers in under half a second, but the browser still drew every row at once -
38,000 cells and up to 2,000 item photos for the SO stock list, 4-9 s before the page could be used. The rows now
wait in a `<template>` (read but not drawn, photos not loaded) and `js/report_rows.js` shows them 100 a page with a
search box over all rows and Show 100 / 500 / 1000 / All. Excel, PDF and Print still take every row in the
original order: the rows are put back for that click (search box / pager hidden) and paged again after.

| Report | Page usable before -> after |
|---|---|
| SO Stock List (branch wise), 4,205 rows | 8.9 s -> 1.0 s |
| Stock List all branches, 2,001 rows with photos | 5.5 s -> 1.4 s |
| Branch Wise Stock, 4,205 rows | 4.3 s -> 1.0 s |
| Item Discount, 4,337 rows | 3.5 s -> 0.7 s |
| Stock List, 4,201 rows | 1.9 s -> 1.0 s |
| Item Details check, 4,201 rows | 2.1 s -> 0.5 s |

- Checked in the browser for each: 100 rows shown, search over all rows, Excel and Print carry every row (Excel
  file identical to the old one apart from `rowspan/colspan='1'` on the header cells), PDF of 709 rows = 29 pages,
  table back to 100 rows afterwards, no script errors. A result of one row (or "No records") stays a plain table.
- Files: `js/report_rows.js` (new), and the six reports (`<tbody><template id="rpt_rows">` around the rows plus
  the script tag).

---

## 2026-10-26 - Sales Order list and GRN Payments pending list: lookups read once

Same fix as the reports below, for the two list pages that still looked things up row by row. Output unchanged -
63 cases (every year / branch, several pages and sort orders, search, 500 rows at once, and the pending GRN list)
compared old against new, all identical.

| Page | Queries before -> after |
|---|---|
| Sales Order list (`inc/datatable/ajaxSaleslist.php`, 25 rows a page) | 392 -> 33 |
| GRN Payments pending (`grn_payment_details_pending.php`, all pending GRNs) | 1,512 -> 21 |

---

## 2026-10-26 - Faster reports: lookups read once per report, not once per row

Six reports looked up names, units, GST, stock and SO / DC / invoice figures with one query per row - up to 21,000
queries for one click. Each lookup is now read once for the whole report and picked from memory per row. The
output is unchanged: 44 filter combinations of the six reports were compared byte for byte, old against new, on the
12-10 live copy and again with the 23-10 item list (8,900 items) - all identical.

| Report | Queries before -> after | Time on the server (8,900 items) |
|---|---|---|
| SO Stock List (branch wise) `rpt_so_stock_list_branchwise.php` | 16,845 -> 28 | 13.9 s -> 0.4 s |
| Branch Wise Stock `rpt_branch_wise_stock.php` | 21,049 -> 27 | 5.8 s -> 0.2 s |
| Stock List, all branches `rpt_all_store_stock_list.php` | 14,035 -> 26 | 3.3 s -> 0.15 s |
| Stock List `rpt_store_stock_list.php` | 12,623 -> 21 | 3.6 s -> 0.16 s |
| Item Details check `rpt_item_details_check.php` | 12,621 -> 20 | 3.5 s -> 0.1 s |
| Sales Order Report `rpt_sales_order.php` | 5,891 -> 39 | 2.7 s -> 0.08 s |

- New `dbhandler` helpers: `GetMap($sql)` (key => value, first row per key, as `GetSingleReconrd` returns) and
  `MapValue($map, $key, $none)` (the value `GetSingleReconrd` would have given, also when nothing matches).
- Lookups whose results were never shown are gone (item type on the stock lists, the Sales Order report's per-DC
  invoice status / counts and enquiry name - these read columns the sales order does not have).
- The big reports still send every row to the browser (4.5 MB for the SO stock list on all items), so the page
  itself takes a few seconds to draw - paging them is the next step.

---

## 2026-10-23 - Principal "All" option, item counts on principal / brand, principal-brand pairs

- **Bulk Discount / Margin and Item Price Update:** the Principal dropdown had no "--- All ---" choice. It carried a
  `data-placeholder`, and the dropdown widget then takes the empty "All" option as its placeholder and hides it
  (Brand / Division have none, so theirs showed). Removed - All shows and clears the filter.
- **Principal and Brand masters:** new **Items** column (active items mapped). The delete icon shows only when the
  count is 0, and the delete call itself refuses a principal / brand still used by items (it only hid nothing before).
- **`db/principal_brand_sync_231026.sql`:** Stanely Black And Decker - STANLEY, Taparia Tools Ltd - TAPARIA, Chicago
  Pneumatics - CHICAGO PNEUMATIC, Shree Prayag Air Controls - SHREE PRAYAG (brand created; the others only if missing).
  Items with one of these principals get the brand, items with one of these brands get the principal, where the other
  side is empty or Not Applicable. Items that already have a different real principal or brand (e.g. HONDA + STANLEY,
  MULTIBRAND + TAPARIA) are listed and left as they are. On the 12-10 copy with the SPAC items: 1,505 Stanley,
  118 Taparia, 4,701 Shree Prayag items matched; about 24 listed.
- **Second version of the sync script** (after it ran on live 23-10): live principal codes are `STANELY` and `TAPARIA`,
  the script looked for `STAN` / `TAPA` and so skipped Stanley and Taparia completely; and Chicago's brand on live is
  `CP`, so the script made a new CHICAGO PNEUMATIC brand nobody uses. Principals are now found by name as well as
  code, Chicago uses brand CP, the unused duplicate brand is removed, and a pair it cannot find is shown instead of
  skipped. On the live copy of 23-10 it matches 1,508 Stanley, 118 Taparia and 32 Chicago items (Shree Prayag 4,702
  already were). Run `db/principal_brand_sync_231026.sql` again.
- **Optional `db/principal_brand_override_231026.sql`:** the 45 items with a STANLEY / TAPARIA / CP brand but another
  real principal (Customize 17, MULTIBRAND 23, HONDA 4, YAMAHA 2) get the brand's company as principal - only if
  that is wanted; it lists the changes first.

---

## 2026-10-22 - Purchase Order Report; items popup centred

- **Items popup** (Sales Order Report and the new Purchase Order Report) now follows the existing modals - centred,
  `bg-modal` header and footer, **Show all items** in the footer with a Close button. One shared file
  (`inc/common/doc_items_modal.php`).
- **Report > Purchase Order Report** (`rpt_purchase_order.php`): approved POs for a date range, search (PO no. /
  supplier), branch (PO viewers in Task Settings pick any branch or all, others see their own) and status. Columns:
  PO no., date, supplier, branch, PO value, items, items fully received, GRN numbers (GRNs in draft noted), status.
  Status per PO from the accepted qty on finalised GRNs (each GRN line repeats the PO qty, so it is not added up):
  Pending (nothing received), Partial, Completed (every item fully received). Any status opens the PO's items: ordered,
  received (GRNs in draft apart), accepted, rejected, returned (approved returns), still to receive, branch stock,
  stage (Not received / GRN in draft / Part received / Rejected, not returned / Completed), GRN and return numbers.
  Live data 12-10: 1,262 approved POs - 38 pending, 50 partial, 1,174 completed.
- `db/post_upload_221026.sql`: the menu (given to whoever has the Sales Order Report - admin today) and indexes on the
  PO / GRN / SO / DC / invoice link columns, which had none.

---

## 2026-10-22 - Sales Order Report: Partial opens the SO's items and their stage

- Clicking **Partial** opened `dc_add_view.php`, a page that does not exist. It now opens a popup with the SO's
  items: ordered, DC qty (approved; DCs waiting approval shown apart), invoiced, still to DC, still to invoice,
  branch stock, stage (Not dispatched / DC in approval / Part dispatched / Dispatched, not invoiced / Part invoiced /
  Completed) and the DC and invoice numbers with their qty. Pending items by default, **Show all items** for all.
- **Status fix:** the report added up `dc_qty`, which holds the ordered qty again on every DC - an SO sent in two or
  more DCs never showed Completed. It now adds up the dispatched qty (`dc_dispatch_qty`). On the local copy 10 of 596
  SOs change: 6 Partial -> Completed (e.g. SO/0080/BIE/KL/2627: 6 ordered, 3 + 3 sent and invoiced) and 4 Completed ->
  Partial (one DC raised for the whole order but only part sent).
- The report form called a `fnValidate()` that does not exist (a script error on every Generate Report) - removed.

---

## 2026-10-22 - GRN payment: status in the GRN payment list, bill amount edit, multiple GRN bills

Customer: the status in the GRN payment list was not right, and a bill amount could not be entered on edit.

**Multiple GRN bills never linked their GRNs (main cause of wrong status).** "Multiple GRN" lists every unbilled
GRN of the supplier, but the save only linked GRNs on the same PO. Of 23 multiple bills on live only 1 was
linked; the other GRNs stayed "Not Yet" though their bill was entered and paid on the main GRN, and some were
later given a bill of 1 to clear them. GRNs are now linked by supplier and branch (any PO); the dropdown leaves out
GRNs already on another bill; the main GRN lists only the GRNs actually linked; un-picking a GRN releases it.

**Editing a bill amount** set the status back to Pending even when part or fully paid, and kept the old balance;
the first bill amount was saved with balance 0. Status and balance now come from the payments made
(1 nothing paid, 2 part paid, 3 fully paid); a bill below the paid amount is refused on the server too.
Paying also works the balance out on the server. The payments table "Balance" took off only the first payment
and rounded off the paise - now all payments, to the paisa. The list shows status as saved and paid 0.00
instead of blank.

**"Not able to enter the bill amount on edit":** the Edit button is for GRN Payment approvers in Task Settings
(admin only today - it was hidden for everyone before 13-10, the old check used a session value never set).
Give the accounts user "GRN Payment - Approver" in Task Settings to let them correct a bill amount.

Also: GRN payment list page set its status filter before use (PHP 8 printed a warning inside the page script);
list filters / sort and the multiple-GRN save take ids only as numbers and quote the search text.

**Bill amount locked on a "Not Yet" GRN** (same day, from the customer's screen): the page took "no bill yet" to
mean the amount text was exactly `0.000`. A database holding the amount with 2 decimals sends `0.00`, so the page
thought a bill existed - bill amount read-only, payment section and Update shown instead of Save. The check is now
the number 0 (this check was in the page from the start). "Multiple" rows in the list now have the edit icon too;
it opens the payment page of the GRN they are billed on.

`db/grn_pay_status_fix_221026.sql` (run after uploading, safe to run again): links the GRNs of the old multiple
bills (22 on live), then sets status and balance from the payments; lists the 4 GRNs that sit on a multiple bill
but also got a bill of their own (GRN/0447, 0695, 0696 /2425-2526, GRN/0116/2627) for the customer to check.

---

## 2026-10-16 - Loader on the price screens, branches line, principal filter on the item list

- Bulk Discount / Margin and Item Price Update show a small "Please wait.." over the page while items load, a row or
  the bulk change saves, and (bulk) while a big list redraws after the value is typed - the preview now redraws
  300 ms after typing stops instead of on every key.
- Bulk Discount / Margin: Branches moved to their own (third) line, full width.
- Item Details list: Principal filter (name - code) next to Brand, works together with Brand and the search box.
  The list call now takes brand / principal only as numbers and quotes the search text - they went into the sql as
  typed, so a quote in the search broke the list.

---

## 2026-10-16 - Item prices: margin on cost everywhere, Bulk Discount / Margin and Item Price Update screens

**One rule on every screen** (`js/price_calc.js`, used by the item form, Item Price History and the two new screens):
cost price = item price less discount; margin % = (selling - cost) / cost x 100. Changing item price or discount
changes cost and margin only - the selling price changes only when margin or selling price is edited.
Item Price History used margin on item price and both screens rewrote the selling price whenever price or discount
was typed; both fixed. The margin shown after a branch is loaded is worked out on cost.

**Item Masters > Bulk Discount / Margin** (`item_bulk_discount.php`): choose principal / brand / division / item
type (any together) and branches (all by default); every matching item is listed per branch. Enter one discount %
(cost and margin follow, selling stays) or one margin % (selling follows, cost stays); the list shows old and new
values, rows can be removed, one Save changes them all in one transaction. Example: price 1000, selling 1000,
discount 28 -> 30: cost 720 -> 700, margin 38.89 -> 42.86. 10,740 rows save in under a second.

**Item Masters > Item Price Update** (`item_price_list.php`): same filters plus code / name search, one branch; each
item shows item price, discount, cost, margin and selling as boxes with a Save button on the row (Enter saves too).
Only that item in that branch is saved; the row turns green, unsaved rows yellow, negative margin red.

Both screens: Item creator in Task Settings (ITEM C) or admin. Every change writes a `tbl_itemprice_history` row per
item per branch (old and new). Head Office values are also kept in the item master copy (`tbl_item_details`), which
GRN uses to value stock.

`db/post_upload_161026.sql` (run before uploading): the two menus (given to Item creators - tick them in User Rights
for anyone made an Item creator later), an index on `tbl_item_stock.item_id` (every item price / stock lookup scanned
the whole table - a 10,740-row save went from 145 s to 0.7 s), and stored margins worked out again on cost (prices
untouched; about 2,800 items held 0, some held margin on item price; no cost or no selling price = 0).

---

## 2026-10-15 - SPAC items: item discount 28% to 30%

`db/spac_discount_30_151026.sql` (run in phpMyAdmin, safe to run again - only rows still at 28% change).
For every Shree Prayag Air Controls (SPAC) item, in each branch's prices (`tbl_item_stock`, HO / KL / RJPM) and the
item master copy (`tbl_item_details`): discount 30, cost price = item price less 30%, margin % = (selling - cost) /
cost x 100. Item price, selling price, min / max discount and stock stay as they are. One `tbl_itemprice_history`
row per item per branch with the old and new values. Example: price 715, selling 715 - cost 514.80 -> 500.50,
margin 38.89% -> 42.86%. Documents already made keep their own line prices.

---

## 2026-10-15 - Revoke: undo an approve / verify done by mistake

Customers kept asking to undo a wrong approval so the document can be corrected. Every task in Task Settings
that has an approve / verify step now also has a **Revoker** role (R). Nobody is given it yet, so only admin
users can revoke until users are added in Settings > Task Settings (per branch, like the other roles).

Where an approved document showed its Approve / Verify button, a **Revoke** button now shows instead (only to
Revokers of that document's branch). It asks for a reason, puts the document back and writes a row in
`tbl_revoke_log` (old values, reason, who, when); the print page then shows "Revoked by ... on ... - reason".

| Screen | Revoke takes it back to | Refused while |
|---|---|---|
| PO print | Draft - creator edits and sends again | a GRN is made against the PO (cancel the GRN first) |
| Supplier approve | Not approved | the supplier is used in a PO, GRN or purchase return |
| Purchase return view | Draft (a rejected return cannot be edited, so reject is no way back) | - |
| Quotation print | Draft | a sales order, invoice, proforma or requote is made from it |
| Sales order print | In approval (credit sales: back to credit approved) - approve again, or reject to send it back for editing | a DC or invoice is made |
| Receipt screen - credit approval | Credit requested | the sales order is approved (revoke that first), a DC / invoice is made |
| Receipt screen / receipt list - payment confirm, mark as credit | Payment pending | the sales order or the credit is approved (revoke those first), a DC / invoice is made |
| DC print | Draft | the DC is invoiced |
| Sales repair print - approve | In approval | - |
| Sales repair print - send for approval | Draft | the repair is approved (revoke that first) |
| Attendance reports - salary Issued | Not issued (Issue shows again); its accounts entry is deleted | - |

**Stock:** no approve or verify step moves stock - stock moves only when a GRN is finalized and when an invoice
is made. So a revoke never touches stock or the stock history; instead it is refused once a GRN, DC or invoice
has been made on top of the approval, and says which one.

Not given a revoke: GRN cancel, sales order cancel, GRN payment edit and the store indent approver are not
approvals; an item's branches can be changed again any time with the branch-wise link on the item list.

Run `db/post_upload_151026.sql` (after `post_upload_131026.sql`) before uploading the files.

---

## 2026-10-14 - Live error log (October): pages opened without a BIE login

The October log from live had two real errors and some failed logins.

**174 x `gen_so.php` and 7 x `modal_items_dets.php`: `SELECT  FROM tbl_item_stock ...` (empty column).**
The column is the branch's stock field, read for `$_SESSION['_user_branch']`, and every one of these lines
was logged with no user. Both times (09-10 15:51 and 12-10 18:37) it was Generate SO for quotation
083/BIE/HO/C0946 (87 items - one error per item). A normal BIE login cannot do this: it always sets the user
and the branch. What does is a session holding only `_user = "crm_user"` - the value another app built on
the same framework sets (`inc/dashboard/actions_default.php` in this project comes from such an app and uses
`_userid`). `isAdmin()` only checked `_user`, so such a session got into BIE pages with no user and no
branch. Reproduced: with that session the old Generate SO page showed 91 sql errors; now it goes to login.

- `isAdmin()` now also needs the user id and the branch (`fnIsLoggedIn()` in `functions.php`). Real BIE
  logins are unaffected.
- `inc/cis_ajax/modal_items_dets.php` had no login check at all (item prices and stock to anyone); it now
  needs a BIE login.

**Failed logins (33):** `admin@benzear.com`, `marketing`, `production`, `accounts1`, `ker` are not BIE users -
most likely people of the other app on the same server. `accounts` (16) is a BIE user: wrong passwords - the
stored hashes are clean and the login compares them the same way as before.

---

## 2026-10-14 - Invoice report showed a customer branch the customer does not have

`tbl_invoice` has two branch columns: `branch_id` is our branch that raised the invoice (1 = Head Office,
2 = Kerala) and `cus_branch_id` is the customer's branch / delivery address (0 = none). Saving is correct -
checked on PHP 7.4 and 8: a customer with no branches saves `cus_branch_id = 0`, a customer with a branch
saves the chosen one, and `branch_id` is always our branch.

`invoice_report.php` looked the customer branch up with `branch_id` instead of `cus_branch_id`, so every
Head Office invoice showed "Branch Name: BIKERZ YAMAHA - MUDICHUR" (customer branch 1) and every Kerala
invoice showed customer branch 2 - for customers like BENZEAR that have no branch at all. It now reads
`cus_branch_id`: no branch line when the customer has none, the real branch when one was chosen.
The invoice list, invoice prints and the other invoice screens already used `cus_branch_id`.

---

## 2026-10-13 - Fixes from the independent test report (critical and main only)

**Critical (in the code before Task Settings):** `inc/cis_ajax/jquery_delete_records.php` took the table,
column and value from the post with no login, so anyone reaching the site could change any value in any
table. It now needs a login and the csrf token, accepts only the 24 table / column pairs the delete links
use, always sets the status to 0 and binds the id. Every delete link still works.

Task Settings fixes:

- **Branch-only roles now work everywhere.** Sales repair checks its branch (`company_id`) on the buttons,
  the action and the dashboard count; salary Issue checks the employee's branch on the reports and now also
  on the server (`issue_salary.php` only hid the button before, and had no csrf check).
- **Named approver** on new POs, store indents and quotations takes an All-branch holder first, then a holder
  for the document's branch, else admin - a branch-only holder was ignored.
- **Task Settings** refuses user or branch ids that do not exist, and keeps Item and Stock Location rows at
  All branches (those screens are not per branch, so a branch row could never take effect).

Main fixes:

- **Approve / reject / verify only on a document that is waiting** - PO in approval, quotation / DC / purchase
  return sent and not decided, sales order verified and open, repair not yet sent / sent and not approved,
  credit SO waiting for credit approval. Otherwise nothing changes and the user is told it is not waiting.
- **Attendance work details** - users without the Employee viewer role now see only their own branch; the
  query had no branch filter, so every branch showed.
- **Employee list** called `ajaxEmployeeList.php` while the file is `ajaxEmployeelist.php` - fine on Windows,
  broken on a case-sensitive server. The url now matches.

Not changed, by agreement: edit screens that are protected only by hiding the button, repeat stock posting
on finalize, salary repeat issue, input validation and GRN-cancel stock reversal.

Checked on PHP 7.4 and 8, every task one by one for all 7 users, with the starting settings and again with
extra branch-only rows (Kerala as PO / repair / salary / credit / cancel / supplier / return / GRN approver for
Kerala, Stores as Item creator, viewers added and removed): every approve / verify / cancel action allowed
exactly when the settings say so for the document's branch, every button and list link shown exactly then,
viewer lists all-branch or own-branch as set; delete endpoint refuses no login, no token and other
columns while the colour master delete works; approving twice is refused; an inactive task stops
non-admins and its tile; named approver order and Task Settings validation as above.

---

## 2026-10-13 - A dashboard tile for every verify / approve job, counted for the user's branches

Rule: whoever is set in Task Settings to verify or approve something gets its tile, with the count of the
branches they hold it for, and the tile opens the list of exactly those documents. Tiles, counts and the
pages they open are defined once in `inc/common/task_queues.php`, so a tile and its page cannot differ.

| Tile | Task / role | Opens |
|---|---|---|
| Purchase Order InApproval | Purchase Order - approver | `lst_direct_po_approval.php` |
| Supplier InApproval | Supplier - approver | `lst_supplier.php?approve=0` |
| Quotation InApproval | Quotation - approver | `lst_quo_approval.php` |
| Sales Order InApproval (new) | Sales Order - approver | `lst_pending.php?q=SO_APPROVE` |
| Credit Sales Order InApproval | Credit Sales - approver | `lst_so_approval.php` |
| Sales Order Payment to Confirm (new) | Sales Order in Accounts - verifier | `lst_pending.php?q=PAY_CONFIRM` |
| Delivery Challan InApproval (new) | DC - approver | `lst_pending.php?q=DC_APPROVE` |
| Purchase Return InApproval (new) | Purchase Return - approver | `lst_pending.php?q=PR_APPROVE` |
| Sales Repair to Send for Approval (new) | Sales Repair - verifier | `lst_pending.php?q=REPAIR_SEND` |
| Sales Repair InApproval (new) | Sales Repair - approver | `lst_pending.php?q=REPAIR_APPROVE` |
| New Item InApproval | Item - approver | `lst_item_approval.php` |
| GRN Payment Pending | GRN Payment - approver | `grn_payment_details_pending.php` |

`lst_pending.php` (new) lists the waiting documents with an Open link to the screen where the job is
done. The existing approval lists now show only the branches the user approves for.

**Correction to the earlier entries.** Checking the live data for who really approves showed that the
sales order Approve / Reject buttons and the payment screen had **no user check** - only the remarks box
was admin-only. Kerala and Sales approve sales orders daily (301 and 294 so far), Purchase and Rajapalayam
have confirmed payments. The server check added earlier today would have stopped them. Now:

- Sales Order approver and Sales Order in Accounts verifier start with **every user** - head office users
  for all branches (they see every branch's orders), the others for their own branch. The buttons follow
  the same role, so a user removed in Task Settings no longer sees buttons that would be refused.
- **Sales Order Cancel** is its own task (admin), because cancel was admin-only while approve was open.
- `db/post_upload_131026.sql` has a second block for this; it runs once, also where the first version
  of the script was already run.

With the starting settings: admin sees all 12 tiles; Kerala, Rajapalayam and the head office users see
Quotation, Sales Order, Payment to Confirm and DC, counted for their branch (head office users: Sales
Order and Payment for every branch).

Checked on PHP 7.4 and 8, 12-10-26 live data plus test documents: for all 7 users every tile count equals
the rows on the page it opens and equals the count worked out in sql; Kerala opened the DC tile, opened
the DC, approved it and the tile went to 0; Accounts opened a payment from its tile; Sales was sent back
from a list that is not theirs and sees no rows on the PO approval list. Each action by each user: sales
order approve and payment confirm allowed for admin and head office users on a head office order,
cancel admin only, the rest unchanged. The script gives the same rows on a fresh copy of live and on a
copy where the first version had run, and adds nothing when run again.

---

## 2026-10-13 - Dashboard tiles checked: count = rows on the page it opens

Checked each tile as each of the 7 users on PHP 7.4 and 8 against the 12-10-26 live data: who sees it,
its count, where the link lands and how many rows that page lists.

| Tile | Shown to | Opens | Today |
|---|---|---|---|
| Purchase Order InApproval | Purchase Order approvers (All branches) | `lst_direct_po_approval.php` | 2 = 2 |
| Supplier InApproval | Supplier approvers | `lst_supplier.php?approve=0` | 1 = 1 |
| Quotation InApproval | Quotation approvers (All branches) | `lst_quo_approval.php` | 13 = 13 |
| Credit Sales Order InApproval | Credit Sales approvers | `lst_so_approval.php` | 1 = 1 |
| New Item InApproval | Item approvers | `lst_item_approval.php` | 9 = 9 |
| GRN Payment Pending | GRN Payment approvers | `grn_payment_details_pending.php` | 498 = 498 |

With today's settings only admin sees them, as before. Branch-only approvers (the quotation and DC
approvers of their own branch) do not get the tiles, which count every branch.

Three places where the tile and its page used different rules, fixed so they always agree:

- **Supplier** - the list opened at head office only, so a pending Kerala supplier was counted but not
  shown. Opened from the tile it now starts at All branches; opened from the menu it is unchanged.
- **Quotation** - the tile left out deleted quotations, the page did not. The page now leaves them out.
- **GRN Payment Pending** - the tile counted bill not done; the page lists bill and payment both not
  done. The tile now uses the page's rule.

Checked with a pending Kerala supplier, a deleted pending quotation and a GRN paid without a bill: 2 = 2,
13 = 13, 498 = 498.

---

## 2026-10-13 - Task Settings: who creates, verifies, approves and views, in one screen

**Run `db/post_upload_131026.sql` with these files.** It creates `mst_task` and `tbl_task_assign`,
adds the tasks below with starting rows that give every user exactly the access the code gave them,
and adds the menu Settings > Task Settings. Safe to run again (starting rows only go in once).

Before, these rules were typed into 70 files as user ids (`user_id == 1`, `== 9`), "head office"
(`branch == 1`) and the three `tbl_task_user` rows. Now every screen asks `fnTaskCan(task, role, branch)`
and the answer comes from Task Settings.

Roles: **Creator** creates / edits, **Verifier** sends for approval or confirms, **Approver** approves,
rejects and cancels, **Viewer** sees every branch on the lists. Each user row has a branch, or All.
Admin users (type A) can do every task and need no rows. Any one approver is enough.

| Task | Role - used for | Starting users (same as the old code) |
|---|---|---|
| Purchase Order | C - New PO button, edit links; A - approve / reject, dashboard tile; W - list | C, W: head office users. A: admin |
| Supplier | C - item mapping, delete any; A - approve, tile; W - list | C, W: head office. A: admin |
| Prepare Purchase Order | W - list | head office |
| Purchase Return | A - approve / reject; W - list | W: head office. A: admin |
| Quotation | A - approve / reject, tile; W - list | A: every user for their own branch. W: head office |
| Sales Order | A - approve / reject, tile; W - list | A: every user - head office for all branches, others their own (*corrected, see the tiles entry*). W: head office |
| Sales Order Cancel | A - cancel on the sales order list | admin |
| Credit Sales Approval | A - approve credit SO, tile | admin |
| Delivery Challan | A - approve / reject; W - list | A: every user for their own branch. W: head office |
| Invoice | W - list | head office |
| Sales Order in Accounts | V - confirm payment, mark credit, tile; W - list | V: every user - head office for all branches, others their own (*corrected*). W: head office |
| GRN | A - cancel GRN; W - list | head office |
| GRN Payment | A - edit paid amount, tile; W - list | W: head office. A: admin |
| Store Indent | A - named approver on new indents; W - list | W: head office. A: admin |
| Stock Location | C - update location | admin (user 9 in the old code does not exist) |
| Item | C - edit / price / branch / delete links; A - approve branch items, tile | admin |
| Sales Repair | V - send for approval; A - approve | admin |
| Employee / Staff / Labour | W - the HR lists | head office |
| Salary Issue | A - issue button on salary reports | admin |

Dashboard tiles show for users holding the approver role for All branches (a tile counts every branch).

Left as they are, on purpose: user-type checks (admin-only menus and user screen; the S / A checks on
the masters, which every user passes), new items from head office going straight in without approval,
and the stock column per branch on the stock list - these are about data, not people.
`tbl_task_user` is no longer read and can be dropped later.

One visible change: Purchase Return approve / reject now shows only to its approvers (admin); before,
it showed to anyone who opened the page, though the list is an admin-only menu.

Checked on PHP 7.4 and 8 against a copy of the 12-10-26 live data with the script run:
- every screen above opened as each of the 7 users on the old and the new code - 273 user / screen
  pairs, all the same apart from the three intended changes from the earlier entry (admin GRN amount
  Edit, csrf fields on supplier approve, item form user id) and row order the old code already varies;
- each approve / verify / cancel action called by each user - allowed exactly as before;
- changing the settings takes effect: Purchase user added as PO approver gets the tile and the button
  and can approve; Sales user's quotation viewer row removed shows only head office quotations;
- Task Settings: add task, add many users per role, viewer locked to All branches, duplicate code
  refused, non-admin sent back to the dashboard.

---

## 2026-10-13 - Approve / verify / reject checked on the server

Who sees each Approve, Reject, Verify and Cancel button is unchanged. What changed is that the
action behind the button now checks the same rule, so a user without the button cannot approve by
calling the page directly. Before, none of these checked who was calling, and the PO and purchase
return ones pasted the remarks straight into the sql.

| Action | Allowed (same as the button) | File |
|---|---|---|
| PO approve / reject | admin | `inc/cis_ajax/jquery_po_approval.php` |
| Quotation approve / reject | admin, or a user of the quotation's branch | `inc/cis_ajax/jquery_quo_approval.php` |
| Sales order approve / reject | see Task Settings - *corrected below: the buttons had no check, every user approves* | `inc/cis_ajax/jquery_so_approval.php` |
| DC approve / reject | admin, or a user of the DC's branch | `inc/cis_ajax/jquery_dc_approval.php` |
| Purchase return approve / reject | admin (the list is an admin-only menu) | `inc/cis_ajax/jquery_purchase_return_approval.php` |
| Sales repair send / approve | admin | `inc/cis_ajax/jquery_sales_repair_status.php` |
| Mark credit, confirm payment | see Task Settings - *corrected below: the screen had no check, every user confirms* | `jquery_so_pay_status.php`, `so_verify.php` |
| Supplier approve | admin | `mst_supplier_approve.php` |
| Credit SO approve | users of the credit-approval dashboard tile (admin) | `modal_so_det.php` |
| SO cancel | admin | `modal_so_reject_dets.php` |
| GRN cancel | admin or head office | `modal_grn_reject_dets.php` |
| Branch item update | admin at head office, or item-approval users | `branch_wise_item_update.php` |

Fixed on the way - these were broken before:

- **SO cancel, GRN cancel and credit SO approval never saved** since 2026-10-01. The modal forms post
  to themselves, the modal files had `session_start()` commented out, so the csrf check always
  failed. They now start the session when posted directly.
- **Ajax posts with their own `beforeSend`** (the approve buttons on PO, quotation and DC print, and
  others) sent no csrf token - the page's `beforeSend` replaced the global one. The token is now
  attached in `$.ajaxPrefilter`, which every ajax post goes through.
- **`$_SESSION['_userid']` is never set at login** (login sets `_user_id`). So DC verify-by, SO
  accounts verify-by, PO prepare / price history / GRN payment modified-by were saved empty, the
  admin Edit amount button on GRN payment never showed, and the admin price-required check on the
  item form never ran. Replaced by `_user_id`; admin now sees the GRN amount Edit button.
- Cancelled-by on SO and GRN, and approved-by on credit SO, were always saved as 1; now the user.

Checked on PHP 7.4 and 8 with users 1-7 calling each action: allowed exactly as listed above, a
post without the csrf token is refused; clicking the real buttons as an allowed user still works
(PO as admin, quotation and DC as Kerala, mark credit as accounts, credit SO approve as admin).

---

## 2026-10-12 - SPAC price list import

`db/import_spac_price_list_121026.sql` - run once in phpMyAdmin on the bie database. It adds the
4,702 items of `SPAC_PRICE_LIST_LP.xlsx` exactly as the item form would: principal Shree Prayag Air
Controls (SPAC), division Pneumatic, type Trading, all active branches, no multiple UOM, stock 0.

| Sheet column | Saved as |
|---|---|
| Category | category - AIR GUN, FRL, TUBING added; FITTING uses the existing FITTINGS |
| Description | item description, upper case |
| Supplier Item Code | supplier item code |
| Sales Item Code & Purchase Code | sales item code and purchase code |
| UOM | PCS = NOS, ROLL = ROLLS, SET = SET |
| HSN | 8 new codes added at 18% (9 + 9) |
| Item Price & selling price | item price and selling price |
| Item Discount | 0.28 = 28 %; cost = price less discount, margin from cost to selling (715 -> 514.80, 38.89 %) |
| SALE DISCOUNT | 0-10% = min 0, max 10 on every branch |

Row 442 (TG25-2331-08M) had `#N/A` for UOM and HSN: saved as NOT APPLICABLE and HSN NA (0 %).
P2S40X80 already exists as item 6626 under another principal; it is added again under SPAC.
A sales code already imported under SPAC is skipped, so a second run adds nothing.

Checked on a copy of the 12-10-26 live data, strict sql mode: 4,702 items and 4,702 stock rows
added, nothing on the second run; imported items open and update in the item form and come up in
the item search for every branch.

---

## 2026-10-12 - Item master: All branches, principal code, min / max discount

`mst_item_details.php`, new item and edit.

1. **Branch** has an **All** option. The branch picked on a new item is now saved - before,
   the dropdown was ignored and every item from a Head Office user was saved as branch 1.
   All saves every active branch (today `1,2,3`), the same value Branch Wise Item Update
   writes. Branch is required on a new item. On edit, an item mapped to every branch shows
   All; edit still does not change branches - that stays with Branch Wise Item Update.
   Items created by a non-Head-Office user still go to Item Approval as before.
2. **Principal** reads `Name - Code`, e.g. `Shree Prayag Air Controls Pvt Ltd - SPAC`.
3. **Min Discount / Max Discount** (from Item Price History) shown on a new item only,
   hidden on edit. Saved to every branch's min / max discount column in `tbl_item_stock`,
   alongside the price, discount and cost already written there. Blank saves 0. Min above
   max is refused.

No table changes.

Checked on PHP 7.4 and 8 against the 12-10-26 live data: new item with All saved
`branch_id 1,2,3`, with Kerala saved `2`; min 5 / max 30 landed in HO, KL and RJPM columns;
cost 514.80 from 715 less 28 %; min 40 / max 30 refused; edit shows All / Kerala and the
principal code, no discount fields, and Update still saves.

---

## 2026-10-07 - Item search boxes: suggestions in milliseconds instead of seconds

The type-ahead item boxes on Quotation and Store Indent (and the smaller ones on Repair
Indent and Spare Mapping) waited seconds before showing names.

Measured on the 06-10-26 data, PHP 8: one letter took 8.6 s on Quotation (2,865 items,
476 KB back) and 5 s on Store Indent. Typing "cp-7" at normal speed, the list showed after
8.3 s even though "cp-7" alone took 19 ms. Four causes:

1. Every match was returned, no limit - one letter matches most of the 4,225 active items.
2. Each match ran three to five more queries (stock, price, discounts, unit, GST) - tens of
   thousands of queries for one keystroke.
3. The session stayed open for the whole request, and PHP lets only one request per
   session run at a time, so each keystroke's search queued behind the slow one before it.
4. The typed text went straight into the SQL - a `'` crashed it (`inc/auto/error_log`).

Now (`inc/auto/item_search_lib.php`, used by `select_quotation_items.php` and
`select_store_indent_items.php`): the session is released as soon as the branch is read; one
query returns the best 30 matches - item code starting with the text first, then
description, then the rest - with unit and GST joined; one more query fetches the stock
fields for just those items, first stock row per item as before; the text is bound. The
branch visibility rule is unchanged. `select_repair_indent_items.php` and
`select_spare_mapping_items.php` release the session early too, and spare mapping binds its
text. Item Grouping's search box is commented out and was left alone.

Checked: old against new for 15 search terms on both pages, as a branch 1 and a branch 2
user - 60 comparisons, every suggestion identical field for field, identical lists up to 30
matches, the best 30 above that. One letter now 9 ms; typing "cp-7" the list is ready 9 ms
after the last key. On the real Quotation page, picking a suggestion still fills item, price,
unit and GST.

Correction: the "store indent item search fails, plugin include commented out" item from
earlier was wrong. These pages load jQuery UI from cdnjs, which the test machine could not
reach. On a normal connection the search box works.

---

## 2026-10-07 - Details rows: count() on a single value is fatal on PHP 8

The server runs PHP 8 - the error wording `count(): Argument #1 ($value)` only exists from
8.0 - although the database dumps report 7.4.6.

Every details save counted its posted rows with `count($_REQUEST['x'])`. When a field came in
as a single value instead of `x[]`, PHP 8 stops with "count(): Argument #1 ($value) must be of
type Countable|array, string given"; PHP 7 counted it as 1 row.

New `fnRowCount('x')` in `inc/common/functions.php` returns the number of posted rows, or 0
when the field is missing, empty or a single value. All 109 such counts in 20 files use it:
dc_add, dc_invoice, direct_purchase_order, gen_so, grn_add, grn_pay_receipt, mng_credit,
mng_invoice, mst_customer_new, mst_employee_add, mst_item_grouping, mst_itemprice_history,
pay_receipt, purchase_return_add, quo_invoice, quo_proforma, quotation, repair_indent_add,
spare_mapping, store_indent_add.

Where it came from in `quotation.php` and `dc_invoice.php`: the package dropdown was named
`pack_id`, the same as the posted package rows `pack_id[]`. With a package picked but not
added, only the dropdown's value arrived. PHP 8 crashed; PHP 7 saved a junk package row
built from it. The dropdown is now `name="pack_pick"` (id unchanged, the scripts read it by
id), so it can never stand in for the rows.

Checked on the real quotation screen (quotation 1357, a package picked but not added,
Update): old code on PHP 8 - the fatal above; old code on PHP 7.4 - one junk package row;
new code on both - saved, no stray row.

---

## 2026-10-06 - 06-10-26 database checked, principal master, every onclick button proven

### Database (`bie_db_061026.sql`)

Every change from this work is live: `tbl_stock_flow` columns, decimals and indexes,
`tbl_stock_adjustment`, menu rows 147 / 148 with six rights rows, `tbl_user_rights.sm_id` /
`mm_id` widened with the clamped rows gone, cash denominations (2000 off, 1 / 2 / 5 on in both
tables), no zeroed invoice or proforma amounts, the four temp tables dropped.

Every `INSERT` column list and `UPDATE ... SET` column in the code was then checked against
this schema. One real gap: **`mst_principal` has no `created_by`, `created_dtm`, `modify_by`,
`modify_dtm`**, which `mst_principal.php` writes, so adding or editing a principal always
failed with "Unknown column 'modify_by'". Same in the original code - the comparison had
marked it SAME because both versions failed alike. **`db/post_upload_061026.sql`** adds the
four columns (types as in the other masters, existing rows get 0 / NULL, safe to run twice).
Checked: update records who and when, a new principal saves.

The other unknown references are old and dead: `inc/cis_ajax/Untitled-1.php`,
`mst_product_add.php` (`mst_products`), `user_actions.php` (`tbl_user_actions`).

### Buttons with their own onclick - full list

The first inventory searched for `onclick=` case-sensitively and could not see buttons with
PHP inside the tag. Redone: 21 buttons in 10 files - the nine already listed plus
`mst_supplier_approve.php` (Approve / Reject, written `onClick`). With the rewritten lock
each one now posts its own name on the current code: Send to Purchase, Generate PO
(`po_prepare_print.php`, a purchase order created and its lines marked generated), GRN Draft
and Save GRN, invoice Update / Finalize, direct PO Update / Finalize, credit Update,
quotation Finalize, employee Update, supplier Approve / Reject, purchase return Finalize.
Draft on a brand new invoice or direct PO needs an item row first; it shares its
validation with the Update / Finalize buttons above.

### Correction

The "DataTables warning: Invalid JSON response" listed earlier as an old GRN list problem
was the test machine: its timezone database lacked the old name `Asia/Calcutta` that
`functions.php` sets, so every json response began with a notice. XAMPP has the name.
With it installed, every screen's ajax responses were rechecked on the current code - all
clean apart from `lst_employee.php` asking for `ajaxEmployeeList.php` while the file is
`ajaxEmployeelist.php`, which only matters on a case-sensitive (Linux) server.

---

## 2026-10-06 - Audit of every changed screen: save buttons, GRN rollback, stale reads, DC packing

Started from "Send to Purchase not working". Every screen changed since 22 Sep was then
checked by running the original code and the current code side by side on PHP 7.4 and
MariaDB, each against a copy of the live database (`bie_db_051026.sql`), opening every
screen and clicking every save button on real documents, then comparing the rows each
version wrote.

### Fixed

| Screen | What was wrong | Since |
|---|---|---|
| `inc/common/css-js.php` | Double-submit lock rewritten. Buttons whose own `onclick` calls `fnValidate()`, which calls `form.submit()`, posted without their name: Send to Purchase, invoice Draft / Update / Finalize, direct PO Draft / Update / Finalize, GRN Draft and Save GRN, credit Update, Generate PO. The page just reloaded. The lock no longer touches `form.submit()` or cancels a submission; it only disables the buttons once a submit is under way and drops later clicks. The single-use form token is the real guard. | 1 Oct |
| `grn_add.php` | New GRN from a PO: `db_commit` sat after `header(); die;`, so the GRN, its lines, the stock-in and the PO status were rolled back every time while the screen said "GRN Successfully Recorded". | 24 Sep |
| `grn_pay_receipt.php` | Paid total summed through `$dbconn`, a second connection that cannot see the payment just inserted, so a GRN paid in full was marked partly paid. Now read on `$conn`. | 24 Sep |
| `po_prepare.php` | Same - prepared qty summed without the lines just saved, so a complete PO went to admin as partial. | 24 Sep |
| `emp_advance_return_payment.php` | Same - repaid total left out the repayment being saved. | 24 Sep |
| `import_attendance.php` | Same, worse - the "already imported?" check still saw punches deleted a line earlier, skipped the re-insert, and the delete was committed. Re-importing an overlapping file dropped those punches. | 1 Oct |
| `mst_itemprice_history.php` | The multi-UOM form (`thisForm2`) had no csrf token, so its Save and Update were always rejected. Behind that, its insert read `branch_new_min_discount[]` / `branch_new_max_discount[]`, which those rows have never had, so it would have failed on a NOT NULL column anyway - true since the first commit. Now binds the column default 0 when the field is absent. Checked: the multi-UOM row now saves. | 24 Sep |
| `dc_add.php` | Packing took its box type and dispatch qty from the visible row. On a DC whose line it had itself completed, the page's own load-time check blanks those inputs (old behaviour), so saving it zeroed the packing and the box counts. Packing now carries its own box type and qty, loaded from the saved packing and set when packing, as the temp table did. | 1 Oct |
| `modal_so_det.php`, `modal_so_reject_dets.php`, `modal_grn_reject_dets.php` | Opened on their own they died on `csrf_fields()`. They now load the csrf and txn helpers themselves. In normal use they are included by their list pages and worked. | 1 Oct |

`inc/common/db_txn.php` gains `db_value($conn, $sql, $params)` - one value read on the
connection doing the work. Making `$dbconn` share `$conn` was tried and rejected: on PHP 7.4
any statement, even a SELECT, resets `lastInsertId()` to 0, so a lookup between an insert and
`lastInsertId()` would have saved detail rows against id 0.

### Data lost on the live server

GRN ids 1563, 1564, 1565, 1566, 1569, 1570, 1572, 1573 and 1576 are missing - each is a GRN
entered between 25 Sep and 3 Oct that was rolled back. Ids up to 1559 have no gaps. Their
stock was never added, so re-entering them after the upload is correct and safe.

### Checked and fine

- PHP 7.4 compatibility of the whole tree (PHPCompatibility, testVersion 7.4): nothing I wrote
  needs PHP 8. The one `match` is in the old `update_stock.php` import script.
- Every form that posts to a csrf-checked handler carries the matching token.
- No `die` / `exit` in any form between a write and its commit, anywhere.
- 183 screens and edit views opened in both versions: no new PHP, JS or AJAX errors.
- Save buttons compared old vs new: store indent, invoice, DC invoice, quotation invoice,
  GRN update - same rows, or differing only by the intended fixes (invoice Amount no longer
  zeroed, ledger rows carry direction / column / remark).

### Also confirmed end to end on the deployed vs fixed code

- New GRN from a PO: deployed code wrote nothing and burned a GRN id; fixed code writes the
  same rows as the original.
- Paying a GRN in full, PO prepare Draft / Send to Admin: fixed code matches the original.
- Advance repayment: deployed left the advance open with balance 0, fixed closes it.
- Attendance re-import: deployed 3 punches -> 0, fixed keeps 3 on every re-import. No
  attendance has been imported on the live server since June, so nothing was lost.
- Stock Adjustment: 202 -> 200 with an ADJ ledger row and the reason.
- Masters (brand, category, colour, department, designation, division, HSN, labour, principal,
  UOM, branch, city, state, district, salary package, item, item group, supplier, employee):
  same rows as the original. Customer differs only in that a trailing space on a branch name
  is now trimmed.
- No advances or GRN payments in the live data were affected by the stale reads.

### Left as it was (older than these changes)


- Opening a DC whose line that same DC completed shows "Dispatch Qty Must be Less Than the
  SO Qty" and blanks the qty, because "Despatched" includes the DC's own qty. Saving it then
  zeroes the qty in `tbl_dc_details`. Same in the original code.
- `user_actions.php` queries a column `inst_id` that `tbl_user_rights` does not have.

---

## 2026-10-06 - Stock List: Rajapalayam had a header but no cells

`rpt_all_store_stock_list.php`

The branch column headers were built by looping `mst_branch` - three active branches, so
three headers - but the row loop wrote exactly two cells, hardcoded:

```php
while ($obj1 = $result1->fetch()) {
    echo '<td align="right">' . $obj1->ho_stock . '</td>';
    echo '<td style="text-align: right;">' . $obj1->kl_stock . '</td>';
}
```

Every row was one cell short of its header, so the browser left the last column with
nothing under it - which is what looked like a merged Rajapalayam column. The figures were
not wrong, that column simply was never written.

Now the branch list is read once into `$rpt_branches` and both the header and the rows walk
it, each row taking that branch's own `branch_stock_field` from the item's stock row. A
branch added to `mst_branch` gets its column with no code change. Also:

- The branch list used to be a live cursor that the header loop drained, so it could only
  ever be read once. It is an array now.
- An item with no `tbl_item_stock` row used to produce **no** branch cells at all, leaving
  that row short by two. It now shows `0.000` under every branch.
- The per-item stock lookup is a prepared statement rather than the item id concatenated
  into SQL.
- The "No History found..!" colspan follows the branch count instead of being fixed at 10.

### Checks

`test_stocklist_cols.php` (19) renders the page's own table block against real tables:
header and body cell counts agree with three branches, with a fourth added to `mst_branch`,
and with only two; the values land under the right branch each time (`17|5|2`, then
`17|5|2|9`); an inactive branch is left out; an item with no stock row stays full width and
reads `0.000`; and the empty-state colspan spans every column.

---

## 2026-10-06 - Save and Generate Report stopped working - double-submit lock regression

My double-submit lock broke roughly 50 screens: every master add/edit, every report
filter, and the main document screens. Reported as "report not working" on Stock List and
"unable to create new items" in Item Masters; the cause is the same for both.

### What happened

Nearly every screen validates like this:

```html
<form name="thisForm" onSubmit="return fnValidate();">
```
```js
function fnValidate() {
    if (isNull(...)) { return false; }
    document.thisForm.submit();      // and then returns true, or nothing
}
```

That `document.thisForm.submit()` lands while the browser is already submitting the form.
The browser ignores it - a form cannot start a second submission while the submit event is
still being dispatched - and then carries on with its own submission, which is the one that
includes the clicked button, `SAVE=SAVE` or `Report=Report`. Every php handler is gated on
`isset($_POST['SAVE'])` or `isset($_POST['Report'])`, so that button name is what makes the
page do anything.

The lock wrapped `HTMLFormElement.prototype.submit`, so that ignored call still marked the
form as locked. The browser's real submission then reached the lock's submit handler, which
saw a locked form, took it for a second click and cancelled it. What reached php was the
programmatic submission - the whole form **except** the button name. So the page posted,
reloaded, and did nothing.

### The fix

`inc/common/css-js.php` now notes, in a capture-phase listener that runs before any inline
`onSubmit`, which form is mid-submit. A `form.submit()` for that same form is left alone:
no lock, no native call, so the browser's own submission proceeds carrying the button. A
`form.submit()` with no submit event behind it - from a link or a select - still locks as
before.

### Why the first test missed it

The old browser test replaced `HTMLFormElement.prototype.submit` with a counter, so nothing
was ever posted and it could only count submissions, not see what they contained. It
counted one submission and passed. Rewritten against a real server that records POST
bodies, so every case now asserts the button name and field values php would actually
receive.

### Checks

`jstest/run.js` (22) against Chromium and a real server: the `form.submit()` validation
pattern in both its shapes (returning true, and returning nothing) posts once with the
button name; double-clicking either still posts once; a failed validation posts nothing and
leaves the buttons usable, and submits properly once fixed; a plain `return true`
validation still works; a programmatic submit behind a link still posts once and is still
locked against a second click; two forms on a page stay independent; buttons still disable
once a submit goes through.

---

## 2026-10-05 - Server queries for the 05-10-26 database

Checked the new live dump (`db/bie_db_051026.sql`) against what the uploaded code
needs. Everything to run is in **`db/post_upload_051026.sql`**, step by step, with the
row count each step should report.

Already live, nothing to do: the `tbl_stock_flow` columns and indexes,
`tbl_stock_adjustment`, menu rows 147 / 148, and the cash denominations.

### What still has to be run

1. **`tbl_user_rights.sm_id` is a signed `TINYINT`.** It stops at 127, so the rights rows
   for sm_id 147 and 148 were both silently clamped to 127 when they were inserted -
   MariaDB is not in strict mode. The two new menus therefore never appeared for the
   branch users, and because 127 is a real menu (Employee Salary Setting under main menu
   23) those users now show it wrongly ticked on the rights screen. Widened to
   `SMALLINT`, `mm_id` with it. This had to be first: `mst_users_rights.php` deletes and
   re-inserts a user's whole rights set on save, so any save would have clamped them
   again.
2. **The six clamped rows** (auto_id 662-667, users 2 / 6 / 7, sm_id 127 under main menus
   3 and 20) are deleted. auto_id 507 - user 4, sm_id 127 under main menu 23 - is genuine
   and is left.
3. **Rights granted properly** for sm_id 147 and 148 to whoever holds the parent menu.
   Three users each. Admin needs no row.
4. **Invoice line Amount repair.** 111 lines across 35 invoices.
5. **Optional**: the GST split columns on those same 111 lines.
6. **Drop the four temp tables** once the uploaded screens are tested. Three are empty;
   `tbl_package_box_details_temp` holds 12 abandoned scratch rows. No code refers to any
   of them now.

### `db/invoice_value_repair.sql` was wrong - superseded

It rebuilt the zeroed `inv_value` as `net_value - tax_value`. Against the real data that
is wrong twice over: `tax_value` is also 0 on 106 of the 111 rows, and `net_value` is the
gross, so the subtraction hands back the gross. Its own cross-check then rejected all 111
rows, so it would have repaired nothing - it was written from the column names rather
than from the data.

The taxable value is `net_value / (1 + vat/100)`. That agrees with
`qty x unit_price` less the discount percent on all 111 rows, so step 4 uses it and
rebuilds `tax_value` in the same statement. Five rows (details_id 2183, 2424, 17242,
17246, 17725) carry a `tax_value` worked out on the undiscounted price; they are
corrected too.

Worth knowing: `invoice_print.php` recomputes the line value, tax and GST split from qty,
price, discount and the HSN master, so printed invoices were always correct, and
`tbl_invoice.inv_tot_value` was never affected. This repairs the stored columns the list
and edit screens read.

### Fixes after the first run on the server

- **Step 7 failed with `#1109 Unknown table 'tbl_user_rights' in information_schema`.**
  It was one `UNION ALL` whose first branch read `information_schema.COLUMNS`; MariaDB
  then looked for the plain table names in `information_schema` as well. Split into five
  separate queries, which also read better in phpMyAdmin. Steps 1 to 6 had already run -
  step 7 only reports.
- **Step 3 would have inserted duplicates on a second run.** There is no unique key on
  `(usr_id, mm_id, sm_id)`, so re-running the file would have doubled the rights rows.
  Both grants now skip anyone who already has the row.
- **Step 4b would have failed on a second run**, or overwritten the backup. Changed to
  `CREATE TABLE IF NOT EXISTS`, so the original backup is kept. Every step in the file is
  now safe to run twice.

### Checks

`test_postupload.php` (24) replays every data-changing statement against the real rows
parsed out of `bie_db_051026.sql`: 6 rights rows deleted and the genuine one kept, 3 + 3
granted with no duplicates, the sidebar query then returning both menus for users 2, 6 and
7, 111 invoice lines repaired with `inv_value + tax_value = net_value` and
`inv_value = qty x price less discount` on every one, no healthy row altered, 0 proforma
rows, and the optional step 5 confined to the same 111.

---

## 2026-10-02 - Item Stock History report: item optional, newest row on top

`rpt_item_stock_history_branch_wise.php`

- **Item is no longer mandatory.** Leaving the item blank now reports every item for the
  chosen branch and date range. `fnValidate()` was blocking the submit with an "Item ..!"
  alert, and the result block was guarded by `$_REQUEST['item_id'] != ''`, so a blank item
  silently rendered nothing. Both removed.
- **An Item column appears on the all-items run** (between Date and Type), showing
  `item_code ~ item_description`. A row whose item was removed from the master falls back
  to `Item <id>`. The single-item run keeps its nine columns as before - the heading
  colspan and the "No History found..!" colspan follow the column count instead of being
  hardcoded.
- **Item name comes from a join**, `LEFT JOIN tbl_item_details`, not a `GetSingleReconrd`
  per row. On an all-items run that would have been one query per line.
- **Newest first.** `ORDER BY auto_id ASC` became
  `ORDER BY sf.trans_date DESC, sf.auto_id DESC`, so the latest movement is on top and
  several movements on the same date are still in the order they were recorded, reversed.
- The item filter is appended to the `WHERE` only when an item is chosen; the parameter is
  bound either way. Branch, date range, `stock_status = 0` and `trans_qty > 0` are
  unchanged.
- `$_REQUEST['item_id']` is read once into `$rpt_item_id`, so the page no longer warns on a
  first visit with no item in the request.

The View All link from the Item Stock List modal still arrives with `item_id` set, so that
path is unchanged.

### Checks

`test_stockhist_rpt.php` (20) - a blank item returns every item in the branch and range,
rows come back date-descending then auto_id-descending, the join supplies the item name and
an orphan row falls back to its id, a chosen item still filters, and branch / zero-qty /
out-of-range rows are still excluded. `test_stockhist_render.php` (18) - the page's own
table block rendered against real tables: header and body cell counts agree in both modes,
the Item column only appears on the all-items run, remarks stay escaped, and the empty-state
colspan matches.

---

## 2026-10-01 - Login pages: query bound, csrf, session id regenerated

### `index.php`

The login query was built by string concatenation straight from `$_REQUEST`:

```php
$sql = "SELECT * FROM tbl_user WHERE usr_status = 1 AND usr_access=1
        AND usr_logname = '".$_REQUEST['txt_username']."'
        AND usr_logpwd LIKE BINARY '".StandardHash($_REQUEST['txt_userpwd'])."' ";
```

The username went in raw, so the password half of the `WHERE` could be commented out or
`OR`-ed away. All three of these logged in as the first active user before the fix:

| Username typed | Password |
|---|---|
| `admin@bie.com' -- ` | anything |
| `' OR '1'='1` | anything |
| `' UNION SELECT * FROM tbl_user WHERE usr_id=1 -- ` | anything |

Now a prepared statement with both values bound. Nothing else about who may log in changed:
same `usr_status = 1 AND usr_access = 1`, same `LIKE BINARY` hash compare, username trimmed.

Also on this page:

- `csrf_check('login')` on the post. A stale or replayed login post is bounced back to the
  form with a message instead of being run again.
- `session_regenerate_id(true)` on success, and the csrf / form tokens are dropped, so a
  session id fixed before login cannot be used after it.
- Failed logins are written to the error log with the username that was tried.
- The username field no longer ships `value="admin@bie.com"` prefilled.
- `autocomplete="username"` / `"current-password"` so password managers behave.

Messages on this page use `$_SESSION['_msg']` - that is the only key the login card renders.

### `admin_multi_logins.php`

Second login path, admin only. Same concatenated query, and it also did this:

```php
echo $sql = "SELECT * FROM tbl_user WHERE ... AND usr_logpwd = '".trim($_REQUEST['txt_userpwd'])."' ";
```

The query, with the password in it, was printed to the page. Removed. Query bound,
`csrf_check('admin_multi_logins')`, session id regenerated and tokens rotated on success.

**Left alone on purpose:** this page compares the typed password against `usr_logpwd`
without `StandardHash()`, while `index.php` hashes first. So the feature only succeeds if
somebody types the stored hash. Looks wrong, but changing it changes who can use the
screen, so it is a decision for the team, not a side effect of this fix.

### Not touched

Report filter forms. They only read, and they work.

### Checks

`test_login.php` (16) - real credentials still work, the five attack strings all fail
against the bound query and succeed against the old one, `tbl_user` survives an injected
`DROP`. `test_loginflow.php` (13) - first visit, retry after a wrong password, back-button
resubmit rejected, two tabs both work, tokens cleared at login, bare and forged posts
rejected.

---

## 2026-10-01 - Error log, double-submit lock, csrf and rollback everywhere

### Error log

`inc/common/error_log.php` (new). `fnLogError($e)` writes one line per error to
`logs/error_YYYY-MM.log`:

```
2026-10-01 10:41:38 | grn_add.php:412 | grn_add.php | user 7 Storekeeper | SQLSTATE[23000]: Duplicate entry...
```

Date, the file and line that threw, the page, the user, the message. One file per month.
Takes an exception or a plain string, plus an optional context note. It never throws - a
failed write must not break the page.

Added as the first statement of **136 catch blocks across 69 files**, so an error is
recorded even where the handler only set a session message or swallowed it. Several
handlers echoed the raw SQL error to the screen; the log now captures it properly.

`logs/` is created on first write with an `.htaccess` denying web access, and
`logs/.gitignore` keeps the files out of the repository.

Loaded from `inc/common/dbconnect.php`, not only `userclass.php`, so `fnLogError()` also
exists in the ajax endpoints - they include dbconnect directly and never load userclass.
`dbhandler.php` and `functions.php` require it too. Two places are deliberately not
logged: `error_log.php`'s own internal catch, which would recurse, and a commented-out
block in `inc/cis_ajax/Untitled-1.php`.

### Double-submit lock

`inc/common/css-js.php` - one handler covering every form, no page needed changing.

Once validation has let a submit through, the form is flagged and its buttons disabled. A
second submit while the flag is set is dropped. An alert from `fnValidate()` leaves the
buttons usable so the field can be fixed and retried.

Two details that matter:

- Buttons are disabled on a **zero timeout**, after the browser has read the form.
  Disabling them inside the submit event drops the clicked button's name from the post,
  and every handler here keys off `isset($_POST['SAVE'])`.
- **37 screens end `fnValidate()` with `document.thisForm.submit()`**, which does not fire
  the submit event, so a plain submit handler would miss them.
  `HTMLFormElement.prototype.submit` is wrapped to lock those too. Those screens also had
  a latent double submit: `fnValidate()` calls `submit()` and then returns `undefined`, so
  the native submission went ahead as well. The lock closes that.

The back button restores a cached page with its buttons disabled, so `pageshow` re-enables
them.

### CSRF, form tokens and rollback on the rest of the forms

Extended from the 16 main document forms to **all 56 forms that write to the database** -
every `mst_*` master, the payroll and attendance screens, `mng_credit.php`,
`pay_receipt.php`, `grn_pay_receipt.php`, `user_actions.php`, `mst_users_rights.php`,
`supp_items.php`, `spare_mapping.php` and the three approval modals.

Each gets a `csrf_check()` guard on every POST handler, `csrf_fields()` in the form, and
`db_begin` / `db_commit` / `db_rollback` around every try.

**Points to know**

- `mst_employee_add.php` needed hand work. Its UPDATE handler has a `}` at column zero
  inside the handler, which hid the end of the block from the bulk pass, and its SAVE
  handler ends with a three-way redirect by employee type - the commit had to go above the
  whole chain or only one of the three types would have committed.
- The three approval modals (`modal_grn_reject_dets.php`, `modal_so_det.php`,
  `modal_so_reject_dets.php`) close their handler with an indented brace, so they were
  also done by hand. They had no try/catch at all before.
- `checkattendance.php`, `emp_advance_return_payment.php` and `grn_pay_receipt.php`
  redirect to a URL with a query string; the failure redirect was pointed at a real listing
  page instead of a truncated one.
- **Not covered: `index.php`, the login page.** It is the highest-value csrf target, but
  breaking it locks everyone out of the application, so it is left alone pending a decision.
- Report filter forms that only read (the attendance reports, `admin_multi_logins.php`,
  `myprofile.php`, `mst_users_add.php`) are not covered either - a single-use token on a
  filter form gets in the way and there is nothing to double-enter.

---

## 2026-10-01 - Temp tables replaced by page rows

All four `*_temp` tables are gone. Form rows now live in the page as hidden array
inputs and post back with the form, following the GRN pattern from the other project.
Ajax endpoints only render markup; they write nothing.

| Temp table | Screens | Replaced by |
|---|---|---|
| `mst_customer_branch_temp` | `mst_customer_new.php` | `fnBranchRow()` + `br_*[]` arrays |
| `tbl_item_group_details_temp` | `mst_item_grouping.php` | `fnItemGroupRow()` + `ig_*[]` arrays |
| `tbl_dc_details_temp` | `dc_add.php` | `$dc_rows` array + `dc_item_id[]`, `dc_qty_h[]`, `dc_unit_h[]` |
| `tbl_package_box_details_temp` | `dc_add.php`, modal | CSV hidden fields on the item row |

**New** - `inc/common/form_rows.php` holds the shared row renderers, loaded from
`inc/common/userclass.php`. The page and the ajax endpoint render through the same
function, so a saved row and a just-added row cannot drift apart.

**Removed** - `add_packing_box.php`. The packing modal no longer writes to the
database, so the file had no callers left.

### Bugs this removed

Every temp table was shared across users, with no filter on the statements that
mattered:

- `DELETE FROM ..._temp` with **no WHERE** ran on page load in `mst_customer_new.php`
  (twice), `mst_item_grouping.php` and `dc_add.php`. Opening any of those screens wiped
  every other user's in-progress rows.
- The listing `SELECT`s had no filter either, so users saw each other's half-entered
  branches, group items and DC lines.
- Abandoned rows accumulated with nothing to clean them up.
- `trade_items` was read by `fnValidate()` in `mst_item_grouping.php` but never existed
  as a form field, so the "Please add Items to Group" guard threw a TypeError and never
  fired. The field now exists and holds the row count.
- A read-only user (type S) got no qty or position inputs on the group screen, so a save
  from there wrote blanks. Those values now post as hidden fields.
- The DC save handlers mixed temp values with posted arrays and matched them by array
  position, so the temp row order had to line up with the form row order.
- `jquery_modal_dc_pack_dets.php` counted poly bags into `$boxtype3`, overwriting the
  gunny bag count. Box types are now counted once, in javascript, from the rows on screen.
- `add_packing_box.php` counted box types across the whole sales order while the modal
  counted them per DC. Now consistently per DC.

### Behaviour changes to test

- **Customer branches** - Edit marks the row and ADD replaces it in place. The old code
  matched on name plus contact number, so editing a branch name silently created a duplicate.
- **Item groups** - pulling in an existing group adds the typed quantity to whatever the
  row already shows. The old code set an already-listed item to that group's own quantity
  plus the typed one, ignoring what was on screen, while a new item got only the typed one.
- **DC packing** - the modal's SAVE no longer round-trips to the server; it writes back
  into the row and recounts the box types in the browser.

**Data** - run `db/drop_temp_tables.sql` once the three screens are confirmed working.

---

## 2026-09-30 - Invoice Amount zeroed on edit, percentage charges computed 0

**Symptom** - on an invoice opened for edit (`dc_invoice.php?inv_id=...`), the Amount column
read 0.00 and any percentage-based charge (transport, packing) came out with GST Amount 0,
even with the HSN picked and GST % showing correctly.

**Cause 1 - the edit view posted a column that does not exist.** The edit branch renders the
Amount cell from `$obj->inv_value` but filled the hidden field that gets re-posted from
`$obj->quo_value`. The query is `SELECT * FROM tbl_invoice_details` with no join, and that
table has no `quo_value` column, so the field rendered empty. Saving wrote `''` into
`inv_value decimal(12,2)`, which MySQL stores as 0.00. Every other field in that branch reads
a real column, which is why only the Amount column was wrong.

Same defect in three places, all fixed:

| File | Was | Now |
|---|---|---|
| `dc_invoice.php` | `$obj->quo_value` | `$obj->inv_value` |
| `quo_invoice.php` | `$obj->quo_value` | `$obj->inv_value` |
| `quo_proforma.php` | `$obj->quo_value` | `$obj->pro_value` |

The create-from-quotation branches in the same files keep `$obj->quo_value` - they read
`tbl_quotation_details`, which does have that column.

**Cause 2 - the percentage base was read as formatted text.** `get_value()` in
`dc_invoice.php` sent `$("#quo_total_amt").text()`, the displayed value with its thousands
separator. PHP casting `"8,125.00"` stops at the comma and yields 8, so a 10% charge computed
on 8 instead of 8125. Now reads the raw hidden `#txt_quo_total_amt`, which the page already
carried and which the row recalc was already using. Fixing only cause 1 would have produced a
GST amount of 0.14 instead of 146.25, so both were needed.

**Data** - run `db/invoice_value_repair.sql`. Any invoice or proforma saved from its edit
screen before this fix already has `inv_value` / `pro_value` zeroed. `qty`, `unit_price`,
`vat`, `tax_value` and `net_value` were never affected, so the value is rebuilt as
`net_value - tax_value`, cross-checked against `qty x unit_price` less the discount. Rows
where the two disagree by more than a rupee are listed and left alone. Steps 1 and 2 are
read-only; read them before running step 3, and back the tables up first.

**Points to know**

- The save handlers were left as they are - they were correct once the field feeding them is.
- The invoice total was never wrong: `net_value` is stored separately, so the bug was silent.
  Only the Amount column and charges derived from it went to zero.
- Not changed: `inc/cis_ajax/jquery_quotation_package_cal.php` returns
  `gst_per ~ package_gst_val ~ package_gst_val` - the second slot should be
  `$package_taxable_val`, which is computed but never sent. In `dc_invoice.php` the element it
  feeds does not exist, so it is harmless there. In `quotation.php` it fills
  `#quo_pack_taxable_value`, which is forwarded to the row-add call, so that page stores the
  GST amount where the taxable value belongs. Left alone because it changes quotation
  behaviour and was outside this fix.
- `quotation.php` has the same formatted-text base as cause 2. Left alone for the same reason.

---

## 2026-09-25 - Cash denominations: 2000 retired, 1 / 2 / 5 added

The denomination list is data, not code. **Two tables hold the same list** and both were
updated so the screens stay in step:

| Table | Used by |
|---|---|
| `tbl_cash_details` | Sales Receipt (`pay_receipt.php`) |
| `mst_cash_details` | Invoice (`mng_invoice.php`, `quo_invoice.php`), Credit (`mng_credit.php`) |

**Data** - run `db/cash_denomination_update.sql` once (safe to re-run).

- 2000 set to `cash_status = 0` in both tables.
- 1.00, 2.00, 5.00 added as `cash_id` 8, 9, 10 in both tables.
- `db/bie.sql` updated to match, so a fresh install gets the same list.

**Code** - the dropdown was `ORDER BY cash_id`, so the new rows (ids 8-10) would have
appeared *below* 500. Changed to `ORDER BY cash_name` in `pay_receipt.php`,
`mng_invoice.php`, `quo_invoice.php` and `mng_credit.php`, giving
1, 2, 5, 10, 20, 50, 100, 200, 500.

**Points to know**

- 2000 is deactivated, **not deleted**. Old receipts store `cash_id` 7, and the screens that
  print them (`jquery_modal_cash_dts.php`, `jquery_modal_cash_invoice.php`,
  `modal_so_cash_details.php`, `fancybox_so_cash_details.php`) look the name up **without**
  checking `cash_status`, so history still shows 2000 correctly. Deleting the row would
  blank those out.
- `jquery_cash_receipt_details.php` does filter on `cash_status = '1'` when adding a row,
  which is correct - a retired denomination cannot be entered on a new receipt.
- `dc_invoice.php` saves denomination rows but has no dropdown of its own, so nothing to change there.

---

## 2026-09-24 - CSRF tokens, duplicate-submit guard, transaction rollback

### What changed

Every main document form now carries a CSRF token and a single-use form token, and every
POST handler runs inside a database transaction that rolls back on error.

**New files**

| File | Purpose |
|---|---|
| `inc/common/csrf.php` | CSRF token + single-use form tokens. `csrf_fields()`, `csrf_check()`, `csrf_fail()`, `csrf_check_ajax()`, `csrf_meta()` |
| `inc/common/db_txn.php` | `db_begin()`, `db_commit()`, `db_rollback()` - each a no-op if there is nothing to do, so nesting is safe |

**Forms covered** (csrf guard on every POST handler, hidden token fields in the form,
`db_begin` / `db_commit` / `db_rollback` around every try block)

| File | Handlers | Form token name |
|---|---|---|
| `gen_so.php` | SAVE, UPDATE, ACCOUNTS | `gen_so` |
| `quotation.php` | SAVE, UPDATE, FINALIZE | `quotation` |
| `quo_proforma.php` | SAVE | `quo_proforma` |
| `quo_invoice.php` | SAVE, UPDATE, FINALIZE | `quo_invoice` |
| `dc_add.php` | SAVE, UPDATE, FINALIZE | `dc_add` |
| `dc_invoice.php` | SAVE, UPDATE, FINALIZE | `dc_invoice` |
| `mng_invoice.php` | Draft, UPDATE, FINALIZE | `mng_invoice` |
| `po_prepare.php` | SAVE, UPDATE, send_to_admin | `po_prepare` |
| `direct_purchase_order.php` | Draft, UPDATE, FINALIZE | `direct_po` |
| `grn_add.php` | UPDATE, FINALIZE | `grn_add` |
| `store_indent_add.php` | SAVE, UPDATE, FINALIZE | `store_indent` |
| `repair_indent_add.php` | SAVE, UPDATE | `repair_indent` |
| `purchase_return_add.php` | SAVE, UPDATE, FINALIZE | `purchase_return` |
| `mst_item_details.php` | SAVE, UPDATE | `mst_item_details` |
| `mst_itemprice_history.php` | SAVE, SAVE1, UPDATE | `itemprice_history` |
| `stock_adjustment.php` | SAVE | `stock_adjustment` |

**Also changed**

- `inc/common/userclass.php` - loads `stock_flow.php`, `csrf.php`, `db_txn.php`.
- `inc/common/css-js.php` - renders the `csrf-token` meta tag and an `$.ajaxSetup` that
  attaches the token to every ajax POST, so existing scripts need no edit.
- `inc/cis_ajax/jquery_store_location_dets.php` - login + csrf check added. It had **no**
  login check at all before.

### Points to know

- **`quo_invoice.php`, `dc_invoice.php`, `gen_so.php`, `quo_proforma.php` had no try/catch
  at all.** In `quo_invoice.php` the `try {` was commented out. Ten handlers across those
  four files were running bare; try/catch was added along with the transaction.
- **`dbhandler` opens its own database connection**, separate from `$conn`. A `$dbconn`
  read inside a `$conn` transaction does not see uncommitted rows. The stock loops in
  `grn_add.php`, `mng_invoice.php`, `quo_invoice.php` and `dc_invoice.php` used to read
  stock through `$dbconn` and write through `$conn`; with a transaction that would have
  computed the wrong balance for a document listing the same item twice. Those loops now
  call `fnApplyStockMovement()`, which does everything on `$conn`. `$dbconn` is still used
  for master-data lookups (prices, ref codes), which is safe.
- **`db_commit()` placement.** In `direct_purchase_order.php` and `store_indent_add.php`
  the success path ends with `header(...); die();` *inside* the try. The commit has to come
  before that `die()`, otherwise PDO rolls the transaction back when the script ends and the
  whole document is lost.
- **Form tokens are single use.** Re-posting a form (back button, double click, refresh)
  is rejected with "This form was already submitted or your session expired."
- **`FORM_TOKEN_KEEP`** (`inc/common/csrf.php`) holds the newest 5 tokens per form name, so
  the same form works in several browser tabs. Set it to 1 for strict single-form behaviour.
- Not covered: `index.php` (login) and the other master/list forms.

---

## 2026-09-23 - Item Stock List + stock flow modal

**New files**

| File | Purpose |
|---|---|
| `lst_item_stock.php` | Item Masters > Item Stock List. Item stock by branch, server-side DataTable |
| `inc/datatable/ajaxItemStockList.php` | Rows for the above. One stock column per active branch |
| `modal_item_stock_flow.php` | Modal shell |
| `inc/cis_ajax/jquery_modal_item_stock_flow.php` | Modal body - last 10 movements for one item at one branch |

**Changed**

- `rpt_item_stock_history_branch_wise.php` - runs from `$_REQUEST` instead of `$_POST` so the
  modal's **View All** link can open it already filtered. Its query took `item_id` and
  `branch_id` straight into the SQL string; now bound and cast, since the page is reachable
  by GET.

**Points to know**

- Branch columns are read from `mst_branch.branch_stock_field`, so a new branch appears on
  its own. `rpt_all_store_stock_list.php` hardcodes `ho_stock` and `kl_stock` and prints a
  header for Rajapalayam with no data under it - that report was left as it is.
- Sorting is restricted to a known column map, because the sort column arrives from the browser.

---

## 2026-09-22 - Stock ledger + Stock Adjustment

Every change to `tbl_item_stock` now writes a matching `tbl_stock_flow` row.

**New files**

| File | Purpose |
|---|---|
| `inc/common/stock_flow.php` | `fnApplyStockMovement()` and helpers. The only place stock qty is changed |
| `stock_adjustment.php` | Stores > Stock Adjustment. Manual increase/decrease with a mandatory reason |
| `inc/cis_ajax/jquery_get_item_stock.php` | Current branch stock for one item |
| `db/stock_flow_upgrade.sql` | Database migration (see Table Changes below) |

**Changed**

| File | Change |
|---|---|
| `grn_add.php` | Stock block replaced with `fnApplyStockMovement()` |
| `mng_invoice.php` | Same |
| `quo_invoice.php` | Same |
| `dc_invoice.php` | Same |
| `mst_itemprice_history.php` | Current Stock box made read only; the price save no longer writes the qty column |
| `mst_item_details.php` | New item's stock row created through `fnEnsureItemStockRow()` instead of raw SQL |
| `update_stock.php`, `update_stock copy.php` | Non-zero opening stock logged to the ledger |
| `inc/cis_ajax/jquery_store_location_dets.php` | Column names validated; cannot touch a qty column |
| `rpt-item-stock-history.php` | Reason column, ADJ rows, signed quantities, per-row variable reset |
| `rpt_item_history.php` | Same. Its ADJ branch was a stub against an `hk_*` schema that does not exist here |
| `rpt_item_stock_history_branch_wise.php` | Same |

**Points to know**

- Balances move with a relative update (`col = col +/- :delta`), not read-then-overwrite,
  so two saves cannot lose each other.
- The branch column name is put into the SQL string, so it is validated against `mst_branch`
  before use.
- `mst_itemprice_history.php` compared the posted stock qty against
  `mst_branch.branch_stock_field` - a column name, not a quantity - so that condition was
  always true. Fixed.
- `tbl_item_details.item_curr_stock` is dead; every write to it was already commented out.
- `inc/common/table_class.php` `update_stock_new()` was left alone: the file is not included
  anywhere and the function sits inside a block comment spanning lines 28-358.
- Not covered: purchase return, store indent and repair indent still move goods without
  touching stock or the ledger; cancelling a finalised invoice or GRN does not reverse the qty.

---

## Database changes

Run `db/stock_flow_upgrade.sql` once. Sections 1 and 4 are listed below.

### `tbl_stock_flow` (altered)

| Column | Change | Notes |
|---|---|---|
| `trans_dir` | added `CHAR(1)` | `I` = in (+), `O` = out (-). Backfilled: GRN = I, INV/SALE = O |
| `trans_remarks` | added `VARCHAR(255)` | Reason / narration. Mandatory for ADJ rows |
| `stock_field` | added `VARCHAR(30)` | Which `tbl_item_stock` column was changed. Backfilled from `mst_branch` |
| `before_qty` | `INT` to `DECIMAL(12,3)` | Was truncating decimal stock |
| `trans_qty` | `INT` to `DECIMAL(12,3)` | Always a positive magnitude, see `trans_dir` |
| `rcvd_qty` | `INT` to `DECIMAL(12,3)` | |
| `after_qty` | `INT` to `DECIMAL(12,3)` | |
| `reje_qty` | `INT` to `DECIMAL(12,3)` | |
| `pend_qty` | `INT` to `DECIMAL(12,3)` | |
| `trans_type` | `VARCHAR(8)` to `VARCHAR(10)` | GRN, INV, ADJ, OPEN, RET |
| `idx_sf_item_branch_date` | index added | `(item_id, branch_id, trans_date)` |
| `idx_sf_trans` | index added | `(trans_type, trans_id)` |

### `tbl_stock_adjustment` (new)

`adj_id`, `adj_refno`, `adj_slno`, `adj_finyr`, `adj_date`, `branch_id`, `stock_field`,
`item_id`, `adj_type` (`I`/`D`), `adj_qty`, `before_qty`, `after_qty`, `item_price`,
`adj_reason`, `adj_status`, `created_by`, `created_dtm`.

### `mst_sub_menu` / `tbl_user_rights` (rows added)

| sm_id | mm_id | Name | URL |
|---|---|---|---|
| 147 | 20 (Stores) | Stock Adjustment | `stock_adjustment.php` |
| 148 | 3 (Item Masters) | Item Stock List | `lst_item_stock.php` |

Rights rows are granted to users who already have the parent menu.
