<?php
// MD approvals app - settings. Copy this file to app_config.php (kept out of git) and fill it in.
// APP_TOKEN_SECRET must be the SAME in BIE and Benzear app_api so one login works for both apps.

define('APP_SOURCE', 'BIE');                         // this app: BIE or BZ
define('APP_COMPANY_NAME', 'BENZEAR INDUSTRIAL EQUIPMENTS (P) LTD');

// database - same as inc/common/config.php
define('APP_DB_HOST', 'localhost');
define('APP_DB_USER', 'root');
define('APP_DB_PASS', '');
define('APP_DB_NAME', 'bie');

// sign-in token: a long random text (40+ characters), same in both apps; days a sign-in lasts
define('APP_TOKEN_SECRET', 'change-me-to-a-long-random-text-same-in-both-apps');
define('APP_TOKEN_DAYS', 30);

// when the MD signs in with a Benzear login, this BIE user is saved as "Approved by" here
define('APP_MD_USER_ID', 1);

// the web app folder (for the PO transfer approval, which runs the web's own code)
define('APP_WEB_DIR', dirname(__FILE__) . '/..');

// push notifications - Firebase project id and the service account key file (keep the key outside htdocs)
define('APP_FCM_PROJECT_ID', '');
define('APP_FCM_KEY_FILE', 'C:/xampp/secure/firebase-service-account.json');
