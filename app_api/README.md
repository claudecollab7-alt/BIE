# app_api - MD Approvals mobile app API

Used by the **MD Approvals** Flutter app (repo `BenzearMD`). BIE and Benzear each have their own copy of this folder; the app
talks to both. One sign-in works for both apps.

## Who can sign in

Admin logins only, the same admins as on the web: BIE usr_type `A`, Benzear usr_type `S` or `A` (`api_admin_types()` in
`lib/core.php`). The app that signs the user in checks this and marks the token; both apps accept only marked tokens.
Upload `app_api` to **both** servers together. Everyone signs in once again after the 2026-12-23 change.

## What it does

| Route (`index.php?r=`) | What |
|---|---|
| `ping` | server check (no sign-in) |
| `login` | user name + password (tbl_user, admins only: usr_type `A`; same password check as the web) → signed token |
| `companies` | the company of this app (BIE or Benzear) |
| `dashboard` | approval pending count per module, current financial year |
| `list` | waiting documents of one module: no, date, customer / supplier, value |
| `detail` | full document for the phone preview + the buttons allowed |
| `action` | approve / reject (same rules as the web) |
| `device` | phone registration for push notifications |

The waiting rules, the approve / reject updates and their "still waiting?" checks follow the web screens; each one names the
web file it follows (see `lib/queues.php`, `lib/actions.php`). Change both together.

## Setup on the server (once)

1. Run `db/post_upload_111226_md_app.sql` on the database (adds `tbl_app_device`, `tbl_app_push_seen`).
2. Copy `app_api/app_config.sample.php` to `app_api/app_config.php` and fill it in:
   - database (same as `inc/common/config.php`)
   - `APP_TOKEN_SECRET`: a long random text, **the same in BIE and Benzear**. The app refuses every sign-in
     while the sample text is still there
   - `APP_MD_USER_ID`: the user saved as "Approved by" when the MD signed in with the *other* app's login
   - Firebase project id and service-account key path (for push)
3. The app must reach the server from the internet: router port-forward to this PC and a domain with HTTPS
   (for example Let's Encrypt with win-acme on Apache).
4. Push: Windows Task Scheduler → run `app_api\cron_push.bat` every 5 minutes. The first run only notes what is already
   waiting; after that each new document in an approval queue sends one notification.

Test in a browser: `https://<your-domain>/<site>/app_api/index.php?r=ping` should show `{"ok":true,...}`.

## BIE note

BIE approvals are plain updates copied from the web (`inc/cis_ajax/jquery_*_approval.php`, `modal_so_det.php`,
`mst_supplier_approve.php`, `grn_pay_receipt.php`). PO transfer approval calls the web's own `fnPtApprove()`.
New Item and GRN Payment Pending are listed for viewing only - they need prices / amounts typed in on the web.
BIE branch logins (Kerala, sales, accounts...) are usr_type `S` (staff) and cannot sign in to the app.
