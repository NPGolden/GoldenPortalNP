<?php
/**
 * Golden A/S Customer Portal — mobile API (/customer/api/v1).                      GAS-CP-R52-001
 * Boots the portal headless (same modules as customer/index.php, no cookie session) and lets the
 * authenticated staff account act through the portal's own functions (fsr_*, isr_*, ts_*, tk_*, ai_*,
 * eq_*, wp_*, eng_*, cp_store_*). No table is written here that the portal does not write itself.
 */
declare(strict_types=1);
error_reporting(E_ALL); ini_set('display_errors', '0');
define('API_ROOT', __DIR__);
define('CP_ROOT', dirname(__DIR__, 2));                 // customer/
const API_VERSION = '0.5.0';
const API_APP_ID  = 'engineer';                          // default app (kept for compatibility); per request see api_app()
const API_APPS    = ['engineer' => '0.5.0', 'pm' => '1.0.0', 'customer' => '1.0.0', 'hr' => '1.0.0', 'employee' => '1.0.0'];   // R97-180 Golden A/S Employee (My HR only)   // R74-001 Golden HR   // app id → default minimum version (R66-001 Golden PM, R68-001 customer app)
/** The client application of this request from X-App (CS-01): 'pm', 'engineer' or 'customer'; anything else falls back to 'engineer' and fails the "Wrong application" check in index.php. */
function api_app(): string { $a = strtolower(trim((string)($_SERVER['HTTP_X_APP'] ?? API_APP_ID))); return isset(API_APPS[$a]) ? $a : API_APP_ID; }

$_SERVER['REQUEST_METHOD'] = $_SERVER['REQUEST_METHOD'] ?? 'GET';
ini_set('session.use_cookies', '0'); ini_set('session.use_only_cookies', '0'); ini_set('session.cache_limiter', '');

foreach (['db', 'cache', 'i18n', 'helpers', 'auth', 'pi', 'col', 'totp', 'pm', 'pm_actions', 'inv', 'lot', 'sn', 'prq', 'bom', 'po', 'si', 'fsr', 'isr', 'br', 'tm', 'pl', 'eq', 'fd', 'iss', 'rc', 'flt', 'vm', 'rs', 'wf', 'mn', 'rt', 'acc', 'kpi', 'sales', 'pd', 'psa', 'dns', 'drv', 'num', 'pi', 'cf', 'eng', 'ai', 'mt', 'bg', 'wp', 'rl', 'ob', 'scn', 'et', 'em', 'jo', 'oa', 'ts', 'version', 'tk', 'vh', 'of', 'wk', 'pipe', 'avatar', 'theme', 'ct', 'export', 'nf', 'iv', 'ar', 'rp', 'kb', 'lic', 'td', 'fk', 'wc', 'hr', 'hr2', 'hr3', 'hr4', 'hr5', 'hr6', 'pk', 'sgn', 'mailer', 'dl', 'io', 'erg', 'pyr', 'wl', 'pn', 'sv', 'apr', 'ism', 'isd', 'itk', 'pjd', 'acd', 'prf', 'rqr', 'eqp', 'ptl', 'dn', 'hre', 'soc', 'wl2', 'rem', 'ft', 'secmon', 'grt'] as $m) {   // R97-312: the modules behind My tools, delivery notes, wellness and reminders were never loaded here — the apps answered «nothing» while the web showed everything   // R97-233: mailer — without it every e-mail asked for from an app answered «outgoing e-mail is not set up»   // R97-200: wl + pn so that notifications raised through the apps also reach the phones; sv = versions in the stores
    $f = CP_ROOT . '/app/' . $m . '.php'; if (is_file($f)) require_once $f;
}
if (function_exists('sm_install')) sm_install();   // R97-388: hostile requests to the interface of the apps are counted too
date_default_timezone_set(tz_app());

require_once API_ROOT . '/lib/response.php';
require_once API_ROOT . '/lib/ratelimit.php';
require_once API_ROOT . '/lib/jwt.php';
require_once API_ROOT . '/lib/portal.php';
require_once API_ROOT . '/lib/portal_pm.php';
require_once API_ROOT . '/lib/portal_customer.php';
require_once API_ROOT . '/lib/portal_hr.php';
require_once API_ROOT . '/lib/portal_hr_more.php';   // R97-156 Golden HR 1.1.0: today, recruiting, job descriptions, HR year, expiring documents, equipment
require_once API_ROOT . '/lib/portal_hr_demo.php';   // R97-169 demonstration data set of Golden HR (accounts marked is_demo)
require_once API_ROOT . '/lib/portal_parts.php';   // R82-003 part ordering from the apps
require_once API_ROOT . '/lib/portal_dn.php';      // R97-280 delivery notes for the receiver (Service app)
require_once API_ROOT . '/lib/portal_itk.php';   // R97-402 IT tickets in the staff apps
require_once API_ROOT . '/lib/portal_drv.php';   // R97-358 «My transport» in the Employee app
require_once API_ROOT . '/lib/portal_tools.php';   // R97-291 «My tools» in the Service, PM and Employee apps
require_once API_ROOT . '/lib/portal_reminders.php';   // R97-310 personal reminders
require_once API_ROOT . '/lib/portal_wellness.php';   // R97-293 wellness in the Service, PM and Employee apps

/** Act as a portal user for the rest of this request (the portal reads $_SESSION['cu_id']). */
const API_IDLE_ONLINE = 300;   // seconds without a touch after which an open app no longer counts as «online»
function api_act_as(int $uid): array {
    if (session_status() !== PHP_SESSION_ACTIVE) { session_id('api' . bin2hex(random_bytes(8))); session_start(); }
    $_SESSION['cu_id'] = $uid; unset($_SESSION['epoch']);   // R97-377: the token carries the epoch and JWT compares it with the account row that current_user() reads anyway — no extra statement
    /* R97-237: an app left open keeps calling the portal by itself (sync every 5 minutes, push token) — that is not a person at work.
       The app says how long ago the screen was last touched (X-Idle, seconds); after API_IDLE_ONLINE the call no longer marks the person online. */
    $idle = $_SERVER['HTTP_X_IDLE'] ?? null; if (is_string($idle) && ctype_digit($idle) && (int)$idle > API_IDLE_ONLINE) $GLOBALS['cp_no_presence'] = 1;
    $u = current_user();
    if (!$u) throw new ApiException(401, 'Account disabled');
    if (api_app() === 'customer') { if (($u['role'] ?? 'customer') !== 'customer' || empty($u['customer_id'])) throw new ApiException(403, 'Customer account required'); }   // R68-001: the customer app is for owner accounts only
    else {
        if (!in_array($u['role'] ?? '', ['staff', 'admin'], true)) throw new ApiException(403, 'Staff account required');
        if (!in_array(api_app(), ['hr', 'employee'], true) && function_exists('hr_only') && hr_only()) throw new ApiException(403, 'HR accounts use the web portal');
        if (function_exists('payx_only') && payx_only()) throw new ApiException(403, 'External accountant accounts use the web portal only');   // R97-382: no app access for the payroll scope
        if (api_app() !== 'employee' && function_exists('it_only') && it_only()) throw new ApiException(403, 'IT department accounts use the Golden Employee app and the web portal');   // R97-328: no projects, tickets or offers through the other apps   // R51 HR scope: no app access except Golden HR (R74-001)
    }
    $loc = (string)($_SERVER['HTTP_X_LANG'] ?? $u['locale'] ?? 'en'); locale(locale_valid($loc) ? $loc : 'en');
    return $u;
}
/** Private storage for rate limits (never /tmp on shared hosting — see GAS-CP session notes). */
/** R97-197: the push token of this device. Shape checked (Apple: hex; Google: URL-safe text); a token belongs to one device row only —
 *  a phone handed to a colleague must not deliver the notifications of the person who used it before. */
function api_push_token(array $in, array $u): void {
    $svc = in_array($in['service'] ?? '', ['apns', 'fcm', 'webpush'], true) ? (string)$in['service'] : 'fcm'; $tok = trim((string)($in['token'] ?? ''));
    if (!preg_match($svc === 'apns' ? '/^[0-9a-fA-F]{64,200}$/' : '/^[A-Za-z0-9_:.\-\/+=]{20,255}$/', $tok)) Response::error(422, 'Invalid token');
    q('UPDATE mob_devices SET push_token = NULL WHERE push_token = ? AND id <> ?', [$tok, (int)$u['device_id']]);
    q('UPDATE mob_devices SET push_token = ?, push_service = ? WHERE id = ?', [$tok, $svc, (int)$u['device_id']]); Response::json([], 204);
}
function api_private_dir(): string { $d = CP_ROOT . '/storage/private'; if (!is_dir($d)) @mkdir($d, 0700, true); return $d; }
/** API settings live in cp_settings (Settings › Mobile apps) with config.php fallbacks. */
function api_setting(string $k, string $def = ''): string { $v = function_exists('cp_setting') ? (string)(cp_setting($k, '') ?? '') : ''; return $v !== '' ? $v : (string)(cfg('api.' . substr($k, 4), $def) ?? $def); }
