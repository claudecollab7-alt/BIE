<?php
// Error logging. Call fnLogError($e) as the first line of every catch block.
// Writes logs/error_YYYY-MM.log - one file per month. Read it on Settings > Error Log (error_log_view.php).
// 2026-12-24 a page stopped by an error is logged too, with a message to the user (it was a blank page); refused saves are logged as "refused"

if (!defined('BIE_ERROR_LOG_LOADED')) {
define('BIE_ERROR_LOG_LOADED', 1);

define('BIE_LOG_DIR', dirname(dirname(dirname(__FILE__))) . '/logs');

// Keeps the log directory present and not readable over the web.
function fnLogDir()
{
	$dir = BIE_LOG_DIR;
	if (!is_dir($dir)) {
		@mkdir($dir, 0775, true);
	}
	$deny = $dir . '/.htaccess';
	if (is_dir($dir) && !file_exists($deny)) {
		@file_put_contents($deny, "Require all denied\nDeny from all\n");
	}
	return $dir;
}

/**
 * Writes one line per error: date | file:line | page | user | message.
 * $e may be an Exception or a plain message string.
 * Never throws - a failed log must not break the page.
 */
function fnLogError($e, $note = '', $at = '')
{
	try {
		if (is_object($e) && method_exists($e, 'getMessage')) {
			$msg  = $e->getMessage();
			$file = basename($e->getFile());
			$line = $e->getLine();
		} else {
			$msg  = (string)$e;
			$bt   = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 2);
			$bt   = isset($bt[1]['file'], $bt[0]['file']) && $bt[0]['file'] == __FILE__ ? $bt[1] : $bt[0];	// from fnLogRefused(): its caller
			$file = isset($bt['file']) ? basename($bt['file']) : '-';
			$line = isset($bt['line']) ? $bt['line'] : 0;
		}

		if ($at != '') {
			list($file, $line) = explode(':', $at);
		}

		$page = isset($_SERVER['SCRIPT_NAME']) ? basename($_SERVER['SCRIPT_NAME']) : 'cli';
		$user = isset($_SESSION['_user_id']) ? $_SESSION['_user_id'] : '-';
		$name = isset($_SESSION['_user_name']) ? $_SESSION['_user_name'] : '';

		// keep it to one line so the log stays greppable
		$msg = trim(preg_replace('/\s+/', ' ', $msg));
		if ($note != '') {
			$msg = $note . ' - ' . $msg;
		}

		$row = sprintf("%s | %s:%s | %s | user %s %s | %s" . PHP_EOL,
			date('Y-m-d H:i:s'), $file, $line, $page, $user, $name, $msg);

		@file_put_contents(fnLogDir() . '/error_' . date('Y-m') . '.log', $row, FILE_APPEND | LOCK_EX);
	} catch (Exception $ignored) {
		// logging must never break the page
	}
}

// a save refused by a rule (wrong qty, changed by another user, ...) - what users run into
function fnLogRefused($e)
{
	fnLogError($e, 'refused');
}

// runs when a page ends: if an error stopped it, write the error and tell the user
function fnLogFatal()
{
	$e = error_get_last();
	if (!$e || !in_array($e['type'], array(E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR))) {
		return;
	}
	$msg = explode("Stack trace:", $e['message']);
	fnLogError(preg_replace('/^Uncaught | in \S+:\d+$/', '', trim($msg[0])), 'page stopped', basename($e['file']) . ':' . $e['line']);
	if (headers_sent() || PHP_SAPI === 'cli' || strpos($_SERVER['SCRIPT_NAME'], '/app_api/') !== false) {	// the mobile app has its own answer
		return;
	}
	while (ob_get_level() > 0) {
		ob_end_clean();
	}
	http_response_code(500);
	echo '<div style="font-family:Arial;margin:60px auto;max-width:520px;text-align:center">'
		. '<h3>This page stopped because of an error</h3><p>The error is recorded and the admin can see it in the Error Log.</p>'
		. '<p>If you were saving, please check the list first, then try again.</p><p><a href="home.php">Back to the dashboard</a></p></div>';
}
register_shutdown_function('fnLogFatal');

// the entries of one month (YYYY-MM), newest first: time, where, page, user, text, type (Error / Refused / Login)
function fnLogRead($month)
{
	$file = BIE_LOG_DIR . '/error_' . $month . '.log';
	if (!preg_match('/^\d{4}-\d{2}$/', $month) || !is_file($file)) {
		return array();
	}
	$f = fopen($file, 'rb');
	$skip = filesize($file) - 3000000;	// the last 3 MB of a very long file
	if ($skip > 0) {
		fseek($f, $skip);
		fgets($f);
	}
	$out = array();
	while (($line = fgets($f)) !== false) {
		$p = explode(' | ', rtrim($line), 5);
		if (count($p) == 5) {
			$type = strpos($p[4], 'refused - ') === 0 ? 'Refused' : (strpos($p[4], 'login - failed login') === 0 ? 'Login' : 'Error');
			$out[] = array('time' => $p[0], 'where' => $p[1], 'page' => $p[2], 'user' => $p[3], 'text' => $type == 'Refused' ? substr($p[4], 10) : $p[4], 'type' => $type);
		}
	}
	fclose($f);
	return array_reverse($out);
}

// errors (not refusals, not failed logins) since a date
function fnLogCount($since)
{
	$n = 0;
	foreach (array_unique(array(substr($since, 0, 7), date('Y-m'))) as $m) {
		foreach (fnLogRead($m) as $r) {
			$n += ($r['type'] == 'Error' && $r['time'] >= $since) ? 1 : 0;
		}
	}
	return $n;
}

}
