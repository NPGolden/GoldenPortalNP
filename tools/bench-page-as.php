<?php
/** GAS-CP-R97-454 - bench tool: opens one page of the portal through the real router as a given account (php tools/bench-page-as.php <user id> "p=page&id=.." [output file] [POST]). For a test bench only: it writes a session for that account. Run it for every page name as a customer account to review what customers can open. */
if (PHP_SAPI !== 'cli') exit;
$uid = (int)$argv[1]; if (($argv[4] ?? '') === 'POST') { $_SERVER['REQUEST_METHOD'] = 'POST'; $_POST = ['name' => 'x', 'q' => 'relay', 'text' => 'relay 24V']; $_SERVER['HTTP_X_CSRF'] = 'benchtok'; } parse_str($argv[2], $_GET); $out = $argv[3] ?? '';
$C = dirname(__DIR__) . '/customer'; chdir($C); $_SERVER += ['REQUEST_METHOD' => 'GET', 'HTTP_HOST' => 'localhost', 'REQUEST_URI' => '/customer/index.php?' . $argv[2], 'REMOTE_ADDR' => '127.0.0.1', 'SCRIPT_NAME' => '/customer/index.php', 'HTTPS' => 'on', 'HTTP_USER_AGENT' => 'bench'];
ini_set('display_errors', '1'); error_reporting(E_ALL & ~E_DEPRECATED); session_save_path('' . dirname(__DIR__) . '/customer/storage/sessions'); session_name('GASCP'); session_id('benchsweep' . $uid); $_COOKIE['GASCP'] = 'benchsweep' . $uid; session_start(); $_SESSION['cu_id'] = $uid; $_SESSION['csrf'] = 'benchtok'; session_write_close();
ob_start(); register_shutdown_function(function () use ($out) { $h = ob_get_clean(); $loc = ''; foreach (headers_list() as $x) if (stripos($x, 'Location:') === 0) $loc = trim(substr($x, 9));
  $fl = isset($_SESSION['flash']) ? json_encode($_SESSION['flash'], JSON_UNESCAPED_UNICODE) : ''; if ($out) file_put_contents($out, $h);
  fwrite(STDOUT, json_encode(['code' => http_response_code(), 'loc' => $loc, 'len' => strlen($h), 'flash' => mb_substr($fl, 0, 90), 'err' => preg_match('/(Fatal error|Uncaught)/', $h) ? mb_substr(strip_tags(substr($h, strpos($h, 'Fatal') ?: 0, 200)), 0, 160) : '']) . "\n"); });
require $C . '/index.php';
