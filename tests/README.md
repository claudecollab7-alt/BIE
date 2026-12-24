# Automatic tests

Each bug fixed gets a check here, so it cannot come back unseen. Run them before every upload.

They write records, so they run **only on a test copy**: they stop when the database name in `inc/common/config.php`
does not contain `test`. Do not upload this folder to the live server.

1. Make a database `bie_test` from the latest copy and run the newer `db/post_upload_*` scripts on it.
2. In the test copy of the files set `DB_NAME` to `bie_test` in `inc/common/config.php`.
3. Give the test users one password: `UPDATE tbl_user SET usr_logpwd = MD5('test:Tulips2015');`
4. Start the site: `php -S 127.0.0.1:8090` in the test copy (or set `BIE_TEST_URL` to its address).
5. Run from this folder:

| Test | What it checks |
|---|---|
| `php login_test.php` | Pages and data calls refuse a visitor without login or without the right |
| `php grn_test.php` | GRN draft, save, wrong values, saving twice, branches, stock and PO status, two users on one GRN |
| `php po_test.php` | PO Prepare, Generate PO and the PO form: wrong values, saving twice, two users at once, edit lock, prices and totals |
| `php indent_test.php` | Store Indent: wrong values, two users at once, edit lock after sending, other branches, print, list, delete links |
| `php invoice_test.php` | Direct, quotation and DC invoice: wrong values, prices, discount, GST, stock once, edit lock, two users at once, print, list |
| `php quotation_test.php` | Quotation: wrong values, prices, discount, GST, charges, edit lock, requote numbers, two users at once, print, list |
| `php grn_pay_test.php` | GRN Payment: bill, bill copy, wrong payments, balance, one bill on several GRNs, branches, two users at once, list |
| `php dc_test.php` | Delivery Challan: qty and stock limits, sales order, edit, packing, branches, two users at once, print, package list, list |
| `php so_test.php` | Sales Order: values from the quotation, number, edit, accounts, approve, reject, cancel, branches, two users at once, print, list |
| `php receipt_test.php` | Receipt: amounts, cash, references, dates, branches, two users at once, confirm, credit sales, list, payment of a credit invoice |
| `php purchase_test.php` | Purchase Return, Stock Adjustment, PO Transfer, PO Close: wrong values, saving twice, branches, stock |
| `php service_test.php` | Service Call and Repair Indent: wrong values, prices, edit, edit lock, spares, report, print |
| `php masters_test.php` | Item, item price (stock stays), item group, customer branches, supplier, proforma |
| `php hr_test.php` | Employee, salary package and setting, advance, deduction, debit note, attendance, salary reports, issue salary |
| `php reports_test.php` | Report filters and totals, list sorting, prints opened without a record |
| `php security_test.php` | User Rights by address, delete links, files, small masters, wrong passwords |
| `php admin_pages_test.php` | Error Log and Daily Check pages, changed ids in the address |

Every line says `ok` or `FAIL`; the last line gives the count.
