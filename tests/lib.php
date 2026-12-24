<?php
// Helpers for the automatic tests. They work on the test copy only - see README.md
if (PHP_SAPI !== 'cli') {
	die('Run from the command line');
}
require dirname(__DIR__) . '/inc/common/config.php';
if (strpos(DB_NAME, 'test') === false) {
	die("Stopped: DB_NAME is '" . DB_NAME . "'. The tests write records, so they run only on a database with 'test' in its name.\n");
}

define('TEST_URL', getenv('BIE_TEST_URL') ? getenv('BIE_TEST_URL') : 'http://127.0.0.1:8090/');
define('TEST_PASSWORD', getenv('BIE_TEST_PASSWORD') ? getenv('BIE_TEST_PASSWORD') : 'test');

$db = new PDO("mysql:host=" . DB_HOST . ";dbname=" . DB_NAME, DB_USERNAME, DB_PASSWORD, array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION));
date_default_timezone_set('Asia/Kolkata');	// as the site: after midnight in India the test server can still be on the day before
$db->exec("SET sql_mode = '', time_zone = '+05:30'");
$passed = 0;
$failed = 0;

function check($name, $ok, $got = null)
{
	global $passed, $failed;
	$ok ? $passed++ : $failed++;
	echo ($ok ? '  ok    ' : '  FAIL  ') . $name . ($ok || $got === null ? '' : '   [got: ' . json_encode($got) . ']') . "\n";
}

function val($sql, $params = array())
{
	global $db;
	$st = $db->prepare($sql);
	$st->execute($params);
	return $st->fetchColumn();
}

function finish()
{
	global $passed, $failed;
	echo "\n$passed passed, $failed failed\n";
	exit($failed ? 1 : 0);
}

// one browser session
class Browser
{
	private $jar;

	public function __construct($login)
	{
		$this->jar = tempnam(sys_get_temp_dir(), 'bie');
		if ($login === null) {	// not logged in
			return;
		}
		$f = $this->form('index.php');
		$f['txt_username'] = $login;
		$f['txt_userpwd'] = TEST_PASSWORD;
		$f['LOGIN'] = '1';
		$this->post('index.php', $f);
		if (strpos($this->get('home.php'), 'Login to your account') !== false) {
			die("Login failed for $login\n");
		}
	}

	public function handle($page, $post = null)
	{
		$c = curl_init(TEST_URL . $page);
		curl_setopt_array($c, array(CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_COOKIEJAR => $this->jar, CURLOPT_COOKIEFILE => $this->jar, CURLOPT_TIMEOUT => 60));
		if ($post !== null) {
			curl_setopt($c, CURLOPT_POSTFIELDS, http_build_query($post));
		}
		return $c;
	}

	public function get($page)
	{
		return curl_exec($this->handle($page));
	}

	// http code of a post
	public function status($page, $data)
	{
		$c = $this->handle($page, $data);
		curl_exec($c);
		return curl_getinfo($c, CURLINFO_HTTP_CODE);
	}

	// the same fields with a new form token (a token works once), so that the rule is tested and not the token
	public function again($page, $f)
	{
		$new = $this->form($page);
		return array('csrf_token' => $new['csrf_token'], 'form_token' => $new['form_token']) + $f;
	}

	// two posts sent at the same moment
	public static function together($posts)
	{
		$m = curl_multi_init();
		foreach ($posts as $c) {
			curl_multi_add_handle($m, $c);
		}
		do {
			curl_multi_exec($m, $running);
			curl_multi_select($m);
		} while ($running > 0);
	}

	public function post($page, $data)
	{
		return curl_exec($this->handle($page, $data));
	}

	// the fields of the page's form as a browser would post them; name[] fields come as lists
	public function form($page, $form_name = 'thisForm')
	{
		$html = $this->get($page);
		$doc = new DOMDocument();
		@$doc->loadHTML('<?xml encoding="utf-8"?>' . $html);
		$x = new DOMXPath($doc);
		$out = array();
		foreach ($x->query("//form[@name='$form_name']//*[self::input or self::textarea or self::select]") as $el) {
			$n = $el->getAttribute('name');
			$type = strtolower($el->getAttribute('type'));
			if ($n == '' || $el->hasAttribute('disabled') || in_array($type, array('submit', 'button', 'file')) || (in_array($type, array('checkbox', 'radio')) && !$el->hasAttribute('checked'))) {
				continue;
			}
			$v = $el->tagName == 'textarea' ? $el->textContent : $el->getAttribute('value');
			if ($el->tagName == 'select') {	// the selected option, else the first one, as a browser sends it
				$o = $x->query(".//option[@selected]", $el);
				$o = $o->length ? $o->item($o->length - 1) : $x->query(".//option", $el)->item(0);
				$v = $o ? $o->getAttribute('value') : '';
			}
			if (substr($n, -2) == '[]') {
				$k = substr($n, 0, -2);
				$out[$k] = isset($out[$k]) && is_array($out[$k]) ? $out[$k] : array();
				$out[$k][] = $v;
			} else {
				$out[$n] = $v;
			}
		}
		// the pages set their dropdowns by script: document.thisForm.supp_id.value = "12";
		preg_match_all('/document\.' . $form_name . '\.(\w+)\.value\s*=\s*["\']([^"\']*)["\']/', $html, $m, PREG_SET_ORDER);
		foreach ($m as $set) {
			if (isset($out[$set[1]]) && $out[$set[1]] === '') {
				$out[$set[1]] = $set[2];
			}
		}
		return $out;
	}
}
