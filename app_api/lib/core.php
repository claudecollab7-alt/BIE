<?php
// MD approvals app - shared API core (same file in BIE and Benzear app_api/lib/core.php)
// JSON in / out, signed login token, database connection, helpers.
// 2026-12-11 new
// 2026-12-23 only admin logins (api_admin_types), sign-ins given before this must sign in again

date_default_timezone_set('Asia/Kolkata');
ini_set('display_errors', '0');

define('APP_API_DIR', dirname(__DIR__));

if (!file_exists(APP_API_DIR . '/app_config.php')) {
	http_response_code(500);
	header('Content-Type: application/json');
	echo json_encode(array('ok' => false, 'error' => 'app_api/app_config.php is missing - copy app_config.sample.php and fill it in.'));
	exit;
}
require_once APP_API_DIR . '/app_config.php';

// ---------- output ----------

function api_out($data, $code = 200)
{
	while (ob_get_level() > 0) {
		ob_end_clean();
	}
	http_response_code($code);
	header('Content-Type: application/json; charset=utf-8');
	header('Cache-Control: no-store');
	echo json_encode(array('ok' => $code < 400) + $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
	exit;
}

function api_fail($msg, $code = 400)
{
	api_out(array('error' => $msg), $code);
}

function api_log($e, $note = '')
{
	$line = date('Y-m-d H:i:s') . ' ' . $note . ' ' . ($e instanceof Throwable ? get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine() : (string)$e) . "\n";
	if (!is_dir(APP_API_DIR . '/logs')) {
		@mkdir(APP_API_DIR . '/logs');
	}
	@file_put_contents(APP_API_DIR . '/logs/api_' . date('Y-m') . '.log', $line, FILE_APPEND);
}

// request body: JSON or form fields
function api_input()
{
	static $in = null;
	if ($in !== null) {
		return $in;
	}
	$in = $_GET;
	$raw = file_get_contents('php://input');
	if ($raw !== '' && $raw !== false) {
		$j = json_decode($raw, true);
		if (is_array($j)) {
			$in = $j + $in;
		}
	}
	$in = $_POST + $in;
	return $in;
}

function api_param($name, $default = '')
{
	$in = api_input();
	return isset($in[$name]) && !is_array($in[$name]) ? trim((string)$in[$name]) : $default;
}

// ---------- database ----------

function api_db()
{
	static $pdo = null;
	if ($pdo === null) {
		$pdo = new PDO('mysql:host=' . APP_DB_HOST . ';dbname=' . APP_DB_NAME . ';charset=utf8', APP_DB_USER, APP_DB_PASS, array(
			PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
			PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
			PDO::ATTR_EMULATE_PREPARES => false,
		));
	}
	return $pdo;
}

function api_rows($sql, $params = array())
{
	$st = api_db()->prepare($sql);
	$st->execute($params);
	return $st->fetchAll();
}

// first column of every row
function api_rows_col($sql, $params = array())
{
	$st = api_db()->prepare($sql);
	$st->execute($params);
	return $st->fetchAll(PDO::FETCH_COLUMN);
}

function api_row($sql, $params = array())
{
	$st = api_db()->prepare($sql);
	$st->execute($params);
	$r = $st->fetch();
	return $r ? $r : null;
}

function api_value($sql, $params = array())
{
	$st = api_db()->prepare($sql);
	$st->execute($params);
	return $st->fetchColumn();
}

// active financial year row from mst_finyear (finyr like '2627')
function api_finyear()
{
	static $fy = null;
	if ($fy === null) {
		$fy = api_row("SELECT finyr, finyr_name, finyr_startdt, finyr_enddt FROM mst_finyear WHERE finyr_active = 1 ORDER BY finyr_id DESC LIMIT 1");
		if (!$fy) {
			$fy = array('finyr' => '', 'finyr_name' => '', 'finyr_startdt' => '1900-01-01', 'finyr_enddt' => '2999-12-31');
		}
	}
	return $fy;
}

// password as the web stores it (StandardHash in inc/common/functions.php)
function api_hash_password($plain)
{
	return md5("$plain:Tulips2015");
}

// ---------- who may use the app ----------
// admin user types of this app, the same as on the web: BIE - A only (S is staff there),
// Benzear - S and A (fnIsAdminUser in inc/common/functions.php)

function api_admin_types()
{
	return APP_SOURCE == 'BZ' ? array('A', 'S') : array('A');
}

function api_is_admin_type($type)
{
	return in_array((string)$type, api_admin_types(), true);
}

// ---------- token ----------
// <payload>.<signature>, both base64url; payload {src, uid, name, adm, iat, exp}
// adm = 1: the app that signed the user in checked that it is an admin - the other app cannot look the user up
// APP_TOKEN_SECRET must be the same in BIE and Benzear so one login works for both.

function api_b64e($s)
{
	return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
}

function api_b64d($s)
{
	return base64_decode(strtr($s, '-_', '+/') . str_repeat('=', (4 - strlen($s) % 4) % 4));
}

// the sample text is not a secret - no sign-in until a real one is set in app_config.php
function api_check_secret()
{
	if (strlen(APP_TOKEN_SECRET) == 0 || strpos(APP_TOKEN_SECRET, 'change-me') === 0) {
		api_log('APP_TOKEN_SECRET in app_config.php is not set', 'config');
		api_fail('The app is not set up on the server yet. Please contact the administrator.', 503);
	}
}

function api_make_token($uid, $name)
{
	api_check_secret();
	$p = api_b64e(json_encode(array('src' => APP_SOURCE, 'uid' => (int)$uid, 'name' => $name, 'adm' => 1, 'iat' => time(), 'exp' => time() + APP_TOKEN_DAYS * 86400)));
	return $p . '.' . api_b64e(hash_hmac('sha256', $p, APP_TOKEN_SECRET, true));
}

function api_bearer()
{
	$h = '';
	if (!empty($_SERVER['HTTP_AUTHORIZATION'])) {
		$h = $_SERVER['HTTP_AUTHORIZATION'];
	} elseif (!empty($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
		$h = $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
	} elseif (function_exists('apache_request_headers')) {
		foreach (apache_request_headers() as $k => $v) {
			if (strtolower($k) == 'authorization') {
				$h = $v;
			}
		}
	}
	if (stripos($h, 'Bearer ') === 0) {
		return trim(substr($h, 7));
	}
	return api_param('token');
}

// the signed-in MD: who they are and the user id saved as approver in THIS database
function api_auth()
{
	static $me = null;
	if ($me !== null) {
		return $me;
	}
	api_check_secret();
	$t = api_bearer();
	$parts = explode('.', $t);
	if (count($parts) != 2 || !hash_equals(api_b64e(hash_hmac('sha256', $parts[0], APP_TOKEN_SECRET, true)), $parts[1])) {
		api_fail('Please sign in again.', 401);
	}
	$p = json_decode(api_b64d($parts[0]), true);
	if (!is_array($p) || empty($p['exp']) || $p['exp'] < time()) {
		api_fail('Your sign-in has expired. Please sign in again.', 401);
	}
	// given before the admin check was added
	if (empty($p['adm'])) {
		api_fail('Please sign in again.', 401);
	}
	// signed in on this app: that user; signed in on the other app: the MD user set for this app
	if ($p['src'] == APP_SOURCE) {
		$type = api_value("SELECT usr_type FROM tbl_user WHERE usr_id = :u AND usr_status = 1", array(':u' => (int)$p['uid']));
		if (!api_is_admin_type($type)) {
			api_fail('This user can no longer sign in.', 401);
		}
		$uid = (int)$p['uid'];
	} else {
		$uid = (int)APP_MD_USER_ID;
	}
	$me = array('src' => $p['src'], 'login_uid' => (int)$p['uid'], 'name' => $p['name'], 'uid' => $uid);
	return $me;
}

// ---------- small helpers ----------

// text from the database for the phone: tabs, line breaks and double spaces made single spaces
function api_txt($s)
{
	return trim(preg_replace('/\s+/u', ' ', (string)$s), " ,");
}

function api_num($v)
{
	return round((float)$v, 2);
}

function api_date($d)
{
	return ($d && substr($d, 0, 4) != '0000') ? date('d-m-Y', strtotime($d)) : '';
}

function api_dtm($d)
{
	return ($d && substr($d, 0, 4) != '0000') ? date('d-m-Y h:i A', strtotime($d)) : '';
}

function api_cors()
{
	header('Access-Control-Allow-Origin: *');
	header('Access-Control-Allow-Headers: Authorization, Content-Type');
	header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
	if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
		http_response_code(204);
		exit;
	}
}
