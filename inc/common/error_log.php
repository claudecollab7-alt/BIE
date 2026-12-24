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
function fnLogError($e, $note = '')
{
	try {
		if (is_object($e) && method_exists($e, 'getMessage')) {
			$msg  = $e->getMessage();
			$file = basename($e->getFile());
			$line = $e->getLine();
		} else {
			$msg  = (string)$e;
			$bt   = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 1);
			$file = isset($bt[0]['file']) ? basename($bt[0]['file']) : '-';
			$line = isset($bt[0]['line']) ? $bt[0]['line'] : 0;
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
	fnLogError(is_object($e) ? $e->getMessage() : $e, 'refused');
}

// runs when a page ends: if an error stopped it, write the error and tell the user
function fnLogFatal()
{
	$e = error_get_last();
	if (!$e || !in_array($e['type'], array(E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR))) {
		return;
	}
	$msg = explode("Stack trace:", $e['message']);
	fnLogError($msg[0] . ' in ' . basename($e['file']) . ':' . $e['line'], 'page stopped');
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

}
