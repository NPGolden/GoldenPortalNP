<?php
/** GOLDEN Customer Portal — front controller. GAS-APP-CP-001 */
declare(strict_types=1);
error_reporting(E_ALL);
ini_set('display_errors', '0');
if (is_dir(__DIR__ . '/storage') && is_writable(__DIR__ . '/storage')) { ini_set('log_errors', '1'); ini_set('error_log', __DIR__ . '/storage/php-errors.log'); }   // R69-001: PHP errors land where Settings › About › Diagnostics reads them

require __DIR__ . '/app/db.php';
require __DIR__ . '/app/cache.php';
perf_errors_install();                // R97-046: warnings carry the page and the version
require __DIR__ . '/app/clk.php';    // R70-004 world clocks per user
require __DIR__ . '/app/pk.php';     // R71-001 passkeys
require __DIR__ . '/app/pipe.php';   // R75-001 sales pipeline
require __DIR__ . '/app/finrep.php'; // R76-002 financial statement
require __DIR__ . '/app/pi.php';     // proformas / ledger (before col.php: COL_SELECT uses its amount constants — R95-004)
require __DIR__ . '/app/col.php';    // R78-001 collections + management gate
require __DIR__ . '/app/inv.php';
require __DIR__ . '/app/prq.php';    // R80-001 purchase requisitions
require __DIR__ . '/app/bom.php';    // R80-002 engineering BOM revisions
require __DIR__ . '/app/po.php';     // R80-003 RFQs and purchase orders
require __DIR__ . '/app/ut.php';   // R83-001 utilization
require __DIR__ . '/app/org.php';  // R85-001 organisations
require __DIR__ . '/app/stc.php';  // R87-001 stock control
require __DIR__ . '/app/sn.php';   // R97-252 serial numbers and company assets
require __DIR__ . '/app/eqp.php';  // R97-290 register of the company equipment, linked to the ISO measuring equipment register
require __DIR__ . '/app/ptl.php';  // R97-291 company tools on projects
require __DIR__ . '/app/ilk.php';  // R88-001 item links · software licences
require __DIR__ . '/app/rfo.php';  // R88-001 RFO to several suppliers
require __DIR__ . '/app/dn.php';   // R88-001 delivery notes
require __DIR__ . '/app/si.php';     // R81-001 supplier invoices · payment requests · payments    // R79-001 inventory · suppliers · pricing rules  // R69-002 block cache, query meter, house-keeping
require __DIR__ . '/app/i18n.php';
require __DIR__ . '/app/helpers.php';
require __DIR__ . '/app/auth.php';
require __DIR__ . '/app/totp.php';
require __DIR__ . '/app/pm.php';
require __DIR__ . '/app/pm_actions.php';
require __DIR__ . '/app/fsr.php';
require __DIR__ . '/app/isr.php';
require __DIR__ . '/app/fc.php';     // R77-001 function checks
require __DIR__ . '/app/br.php';
require __DIR__ . '/app/tm.php';
require __DIR__ . '/app/pl.php';
require __DIR__ . '/app/eq.php';
require __DIR__ . '/app/fd.php';
require __DIR__ . '/app/iss.php';
require __DIR__ . '/app/rc.php';
require __DIR__ . '/app/flt.php';
require __DIR__ . '/app/vm.php';
require __DIR__ . '/app/rs.php';
require __DIR__ . '/app/wf.php';
require __DIR__ . '/app/mn.php';
require __DIR__ . '/app/rt.php';
require __DIR__ . '/app/acc.php';
require __DIR__ . '/app/kpi.php';
require __DIR__ . '/app/sales.php';
require __DIR__ . '/app/pd.php';
require __DIR__ . '/app/um.php';    // R97-355: personal menu
require __DIR__ . '/app/psa.php';
require __DIR__ . '/app/stepup.php';   // R97-383: authenticator code and automatic lock for the pages that hold secrets
require __DIR__ . '/app/erg.php';   // R97-379: ERGANI console (digital work card)
require __DIR__ . '/app/pyr.php';   // R97-382: payroll, stage 1 — roles, payroll record, periods with the locked sheet of changes, lists
require __DIR__ . '/app/lot.php';   // R97-370: lots of an inventory item (drums of cable)
require __DIR__ . '/app/dns.php';   // R97-364: delivery notes ready in the warehouse / shipped, dispatch fields
require __DIR__ . '/app/drv.php';   // R97-358: transport by our own people — collections from suppliers and deliveries, programmed per person and day   // R97-353: subcontract orders approved by the project manager, then Accounting; listed in Payables
require __DIR__ . '/app/num.php';
require __DIR__ . '/app/cf.php';
require __DIR__ . '/app/eng.php';   // R47-001
require __DIR__ . '/app/ai.php';    // R50-001
require __DIR__ . '/app/hr.php';    // R51-001
require __DIR__ . '/app/hr2.php';   // R54-001
require __DIR__ . '/app/hr3.php';   // R56-001
require __DIR__ . '/app/hr4.php';   // R55-001
require __DIR__ . '/app/hr5.php';   // R61-001
require __DIR__ . '/app/hr6.php';   // R62-001
require __DIR__ . '/app/hr7.php';   // R64-001 targets, auto-metrics, personal gate
require __DIR__ . '/app/hrs.php';   // R97-063 HR assessments
require __DIR__ . '/app/spm.php';   // R97-076 merge of doubled sub-projects
require __DIR__ . '/app/ism.php';   // R97-080 IT & Cybersecurity › ISO 27001 (ISMS)
require __DIR__ . '/app/diag.php';  // R69-001 diagnostics
require __DIR__ . '/app/secmon.php'; sm_install();   // R97-388 cyber-attack monitoring
require __DIR__ . '/app/grt.php';   // R97-398 wishes to contacts
require __DIR__ . '/app/rcr.php';    // R89-001 recruiting
require __DIR__ . '/app/pmt.php';    // R93-001 work permits
require __DIR__ . '/app/vd.php';     // R93-005 vessel documents
require __DIR__ . '/app/jd.php';     // R97-121 HR job descriptions
require __DIR__ . '/app/hry.php';    // R97-122 the HR year
require __DIR__ . '/app/hre.php';    // R97-124 equipment issued to employees, handover
require __DIR__ . '/app/hrf.php';    // R97-125 process flow of a person: onboarding, handover
require __DIR__ . '/app/pol.php';    // R97-146 delivery lots of a purchase order
require __DIR__ . '/app/pdc.php';    // R97-227 delivery check: delivery note / invoice against the order, read by the assistant
require __DIR__ . '/app/rcr_actions.php';
require __DIR__ . '/app/io.php';         // R97-182 In / Out: attendance punches with position
require __DIR__ . '/app/io_actions.php';
require __DIR__ . '/app/ft.php';         // R97-190 recycle bin for uploaded files
require __DIR__ . '/app/wl.php';         // R97-194 wellness
require __DIR__ . '/app/rem.php';   // R97-310 personal reminders
require __DIR__ . '/app/eqs.php';   // R97-311 equipment: service agreements, visits, free manhours
require __DIR__ . '/app/itk.php';
require __DIR__ . '/app/crm.php';   // R97-403: CRM — opportunities before the offer, activities, accounts
require __DIR__ . '/app/crm2.php';  // R97-404: CRM — competitors, win / loss, the year against its target
require __DIR__ . '/app/crm3.php';
require __DIR__ . '/app/crm4.php';
require __DIR__ . '/app/crm5.php';  // R97-405: CRM — satisfaction questionnaires, complaints of the quality register seen from the CRM
require __DIR__ . '/app/pjd.php';    // R97-337: Project Director — first step of the approvals
require __DIR__ . '/app/hsr.php';    // R97-346: health and safety incidents reported to the customer
require __DIR__ . '/app/ctp.php';    // R97-463: several e-mail addresses and phones per contact
require __DIR__ . '/app/ctn.php';    // R97-464: the assistant proposes the name day on the contact form
require __DIR__ . '/app/flags.php';  // R97-452: picture of the flag of a vessel
require __DIR__ . '/app/vid.php';    // R97-451: identification of the vessel - search and confirmation
require __DIR__ . '/app/acd.php';    // R97-341: accounting documents for acceptance by e-mail
require __DIR__ . '/app/prf.php';    // R97-343: where a requisition stands; quotations asked from it; follow-up of the suppliers asked
require __DIR__ . '/app/pjx.php';    // R97-352: project dashboard — columns shown, Excel, PDF, e-mail
require __DIR__ . '/app/pjb.php';    // R97-344: project dashboard — board of sub-projects by subject, forecast delivery, foreseen delays
require __DIR__ . '/app/rqr.php';    // R97-343: the quotation of a supplier read from his document (Excel, PDF, scan) into the RFQ
require __DIR__ . '/app/supn.php';   // R97-334: Suppliers – Notes (Purchasing only)   // R97-328 IT tickets of the personnel, IT department scope
require __DIR__ . '/app/isd.php';   // R97-325 ISO 27001 incidents sent to users / departments, answers within the incident, several owners
require __DIR__ . '/app/hro.php';   // R97-321 HR: onboarding / leaving checklist across departments
require __DIR__ . '/app/wl2.php';  // R97-293 wellness II: field staff, quiet hours, company information, questions
require __DIR__ . '/app/pn.php';         // R97-196 push notifications to the phones
require __DIR__ . '/app/sv.php';         // R97-200 versions in the stores: update banner in the apps, announcement
require __DIR__ . '/app/mailer.php'; // R91-003 outgoing mail (SMTP)
require __DIR__ . '/app/web.php';    // R90-001 website statistics feed
require __DIR__ . '/app/nl.php';         // R97-039 Web Sales › Newsletters
require __DIR__ . '/app/apr.php';        // R97-161 My approvals — the register of every approval process per user (after the modules it reads; every provider is guarded)
require __DIR__ . '/app/mi.php';         // R97-027 Web Sales tabs + marine intelligence (news feeds)
require __DIR__ . '/app/webstats.php';   // R95-001 website visitor statistics (pulled from goldenas.com.gr)
require __DIR__ . '/app/hra.php';   // R67-001 HR Assistant — guided flows with HR approval
require __DIR__ . '/app/cel.php';   // R62-004 celebrations
require __DIR__ . '/app/act.php';   // R62-005 fleet & activity
require __DIR__ . '/app/soc.php';   // R63-001 community
require __DIR__ . '/app/mt.php';
require __DIR__ . '/app/bg.php';
require __DIR__ . '/app/wp.php';
require __DIR__ . '/app/rl.php';
require __DIR__ . '/app/ob.php';
require __DIR__ . '/app/scn.php';   // R97-462: scanned codes — inventory item of a barcode / QR / DataMatrix, assistant search for an unknown code
require __DIR__ . '/app/et.php';
require __DIR__ . '/app/em.php';
require __DIR__ . '/app/jo.php';
require __DIR__ . '/app/oa.php';
require __DIR__ . '/app/ts.php';
require __DIR__ . '/app/version.php';
require __DIR__ . '/app/tk.php';
require __DIR__ . '/app/vh.php';
require __DIR__ . '/app/of.php';
require __DIR__ . '/app/wk.php';
require __DIR__ . '/app/avatar.php';
require __DIR__ . '/app/theme.php';
require __DIR__ . '/app/ct.php';
require __DIR__ . '/app/export.php';
require __DIR__ . '/app/nf.php';
require __DIR__ . '/app/iv.php';
require __DIR__ . '/app/party.php';   // R95-003 billing party
require __DIR__ . '/app/vo.php';      // R95-005 vessel ownership periods
require __DIR__ . '/app/cn.php';      // R95-006 customer credit notes
require __DIR__ . '/app/xs.php';      // R96-001 executive summary block: milestones, safety log, S-curve
require __DIR__ . '/app/sb.php';      // R97-001 System Budgets (core) + GLD-BUD Excel import
require __DIR__ . '/app/sbc.php';     // R97-048 System Budgets consistency checks
require __DIR__ . '/app/sbp.php';     // R97-049 System Budgets procurement step
require __DIR__ . '/app/yards.php';   // R97-052 known shipyards → Yard role, on approval
require __DIR__ . '/app/sgn.php';     // R97-057 customer signs on the engineer's device
require __DIR__ . '/app/dl.php';      // R97-058 acceptance by e-mail link
require __DIR__ . '/app/ar.php';
require __DIR__ . '/app/rp.php';
require __DIR__ . '/app/kb.php';
require __DIR__ . '/app/cr.php';                                                                                   // R59-001
require __DIR__ . '/app/lic.php';
date_default_timezone_set(tz_app());                                                     // R46-002: "today" and every date() in the company's zone
require __DIR__ . '/app/td.php';
require __DIR__ . '/app/fk.php';
require __DIR__ . '/app/wc.php';
perf_mark('code');                     // R97-365: the modules are loaded — the part of "start" spent reading the code

if (defined('CP_TICK')) return;   // R97-196: customer/tick.php (the clock job) needs the modules, not a page
session_boot();
i18n_boot();
// R95-004: one-off ledger conversion (proforma_invoices → invoice rows + links) on the first request after the migration; guarded by the ledger_v2 setting
if (function_exists('pi_ledger_convert') && function_exists('cp_setting') && cp_setting('ledger_v2', '') !== '1') { try { pi_ledger_convert(); } catch (Throwable $e) { error_log('[ledger_v2] ' . $e->getMessage()); } }
// R97-005: the storage folder is closed to the web — checked once a day (and right after every release: the cache key carries the version)
if (function_exists('cache_get') && cache_get('stg_guard') === null) { try { cp_storage_guard(); cache_set('stg_guard', 1, 86400); } catch (Throwable $e) { error_log('storage_guard: ' . $e->getMessage()); } }
// R96-003: payments now keep the proforma they were received for — refresh the paid / part-paid status of the ledger once after the update
if (function_exists('ppay_for_col') && function_exists('cp_setting') && cp_setting('pay_origin', '') !== '1' && ppay_for_col()) { try { cp_setting_set('pay_origin', '1'); foreach (all("SELECT id FROM proformas WHERE kind = 'proforma' AND status NOT IN ('draft','cancelled') AND id IN (SELECT proforma_id FROM pi_links)") as $x) pi_refresh_status((int)$x['id']); } catch (Throwable $e) { error_log('pay_origin: ' . $e->getMessage()); } }

header('X-Frame-Options: SAMEORIGIN');
/* Dynamic pages must never be cached: a cached copy re-shows stale flash
 * messages and stale lists (e.g. a user table without the person you just
 * added). File streaming below sets its own short-lived cache instead. */
header('Cache-Control: no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
/* R53-001: Content-Security-Policy (inline scripts carry the per-request nonce; styles stay inline-capable) and Permissions-Policy.
 * Mode from Settings › Login history: on (default) | report (Content-Security-Policy-Report-Only, violations in storage/csp.log) | off. */
$cspMode = function_exists('sec_csp_mode') ? sec_csp_mode() : 'on';
if ($cspMode !== 'off') {
    $csp = "default-src 'self'; script-src 'self' 'nonce-" . csp_nonce() . "'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; font-src 'self' data:; connect-src 'self' https://api.open-meteo.com; frame-src 'self'" . ((string)($_GET['p'] ?? '') === 'community' ? ' https://www.youtube-nocookie.com' : '') . "; frame-ancestors 'self'; object-src 'none'; base-uri 'self'; form-action 'self'" . ($cspMode === 'report' ? '; report-uri index.php?p=csp_report' : '');
    header(($cspMode === 'report' ? 'Content-Security-Policy-Report-Only: ' : 'Content-Security-Policy: ') . $csp);
}
header('Permissions-Policy: camera=(self), microphone=(), geolocation=(' . ((string)($_GET['p'] ?? '') === 'my_run' ? 'self' : '') . '), payment=(), usb=(), interest-cohort=()');   // R97-358: the position may be read only on «My transport», for the press Collected / Delivered

$page = preg_replace('/[^a-z0-9_]/', '', (string)($_GET['p'] ?? 'dashboard'));
perf_mark('route');                    // R97-046: end of "boot"

/* ------------------------------------------------------------- POST */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $page === 'csp_report') { $raw = (string) file_get_contents('php://input'); if (strlen($raw) < 8192) @file_put_contents(__DIR__ . '/storage/csp.log', date('c') . ' ' . preg_replace('/\s+/', ' ', $raw) . "\n", FILE_APPEND | LOCK_EX); http_response_code(204); exit; }   // R53-001
// R97-044: background sweep called by the page itself (servers that cannot detach). Signed-in users only, same origin only, throttled and locked inside nf_sweep(); returns nothing.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $page === 'bg') { if (!current_user() || !in_array((string)($_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin'), ['same-origin', 'none'], true)) { http_response_code(403); exit; } http_response_code(204); header('Cache-Control: no-store'); if (function_exists('nf_sweep_detached')) nf_sweep_detached(); exit; }
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $page === 'ai') { require_login(); ai_endpoint(); }
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $page === 'vid_ai') { require_login(); if (function_exists('vid_ai_endpoint')) vid_ai_endpoint(); http_response_code(404); exit; }   // R97-451: the assistant searches the identification of a vessel (JSON; token checked by header inside)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $page === 'ctn_ai') { require_login(); if (function_exists('ctn_ai_endpoint')) ctn_ai_endpoint(); http_response_code(404); exit; }   // R97-464: the assistant proposes the name day of a contact (JSON; token checked by header inside)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $page === 'ob_part') { require_login(); if (function_exists('ob_part_endpoint')) ob_part_endpoint(); http_response_code(404); exit; }   // R97-445: assistant on the free line of an offer (JSON; token checked by header inside)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $page === 'scan') { require_login(); if (function_exists('scn_endpoint')) scn_endpoint(); http_response_code(404); exit; }   // R97-462: scanned code looked up in the inventory / searched by the assistant (JSON; token checked by header inside)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $page === 'pk') { pk_endpoint(); }   // R71-001: passkey JSON endpoint (its own CSRF / challenge checks)   // R50-001: assistant endpoint (JSON; CSRF checked by header inside)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    up_overflow_check();   // R76-003: oversized upload → clear message, not "session expired"
    csrf_check();
    $cpPacked = isset($_POST['_packed']); if (!$cpPacked) { $cpN = 0; array_walk_recursive($_POST, function () use (&$cpN) { $cpN++; }); $cpLim = (int) ini_get('max_input_vars'); if ($cpLim > 0 && $cpN >= $cpLim) { flash('bad', t('err.form_cut')); redirect((string)$page, array_intersect_key($_GET, ['id' => 1])); } }   // R97-103: a form cut by max_input_vars is refused, never half saved
    try { post_unpack(); } catch (Throwable $e) { flash('bad', $e->getMessage()); redirect((string)$page, array_intersect_key($_GET, ['id' => 1])); }   // R97-103
    if (function_exists('cache_forget') && ($cuPost = current_user())) cache_forget('badges:' . (int)$cuPost['id']);   // R69-002: an action may change what waits for me
    $action = (string)($_POST['action'] ?? '');
    try {
        if (pwc_must(current_user()) && !in_array($action, ['password_change', 'logout'], true)) redirect('password_change');   // R97-167: first the own password
        if (function_exists('drv_carrier_post')) drv_carrier_post();   // R97-389: carrier chosen from the vehicles
        if (function_exists('su_handle_action')) { if (su_handle_action($action)) exit; su_guard_action($action); }   // R97-383: pages that hold secrets open with the authenticator code; their actions are refused while locked
        if (function_exists('hr_only') && hr_only() && !in_array($action, HR_ACTIONS, true)) throw new RuntimeException(t('err.noaccess'));   // R51-001: HR scope
        if (function_exists('emp_only') && emp_only() && !in_array($action, EMP_ACTIONS, true) && !(function_exists('it_only') && it_only() && in_array($action, IT_ACTIONS, true))) throw new RuntimeException(t('err.noaccess'));   // R54-001: employee scope
        if (function_exists('payx_only') && payx_only() && !in_array($action, PAYX_ACTIONS, true)) throw new RuntimeException(t('err.noaccess'));   // R97-382: the external accountant — payroll and the own account, nothing else
        if (function_exists('pa_only') && pa_only() && !in_array($action, PA_ACTIONS, true)) throw new RuntimeException(t('err.noaccess'));     // R75-005: assistant scope
        if (lic_locked() && !in_array($action, ['login', 'twofa', 'logout', 'lic_install', 'lic_remove', 'theme_save', 'account_save', 'avatar_save', 'twofa_begin', 'twofa_confirm', 'twofa_off'], true)) { flash('bad', t('lic.locked_title')); redirect('license'); }   // R22-001
        if (function_exists('jd_handle_action') && jd_handle_action($action)) exit;   // R97-121
        if (function_exists('hry_handle_action') && hry_handle_action($action)) exit;   // R97-122
        if (function_exists('hre_handle_action') && hre_handle_action($action)) exit;   // R97-124
        if (function_exists('eqp_handle_action') && eqp_handle_action($action)) exit;   // R97-290
        if (function_exists('ptl_handle_action') && ptl_handle_action($action)) exit;   // R97-291
        if (function_exists('pol_handle_action') && pol_handle_action($action)) exit;   // R97-146
        if (function_exists('rcr_handle_action') && rcr_handle_action($action)) exit;
        if (function_exists('io_handle_action') && io_handle_action($action)) exit;   // R97-182
        if (function_exists('ft_handle_action') && ft_handle_action($action)) exit;   // R97-190
        if (function_exists('wl_handle_action') && wl_handle_action($action)) exit;   // R97-194
        if (function_exists('wl2_handle_action') && wl2_handle_action($action)) exit;   // R97-293
        if (function_exists('rem_handle_action') && rem_handle_action($action)) exit;   // R97-310
        if (function_exists('eqs_handle_action') && eqs_handle_action($action)) exit;   // R97-311
        if (function_exists('hro_handle_action') && hro_handle_action($action)) exit;   // R97-321
        if (function_exists('pn_handle_action') && pn_handle_action($action)) exit;   // R97-196
        if (function_exists('sv_handle_action') && sv_handle_action($action)) exit;   // R97-200
        if (function_exists('mi_handle_action') && mi_handle_action($action)) exit;   // R97-027
        if (function_exists('nl_handle_action') && nl_handle_action($action)) exit;   // R97-039
        if (function_exists('yd_handle_action') && yd_handle_action($action)) exit;   // R97-052
        if (function_exists('sgn_handle_action') && sgn_handle_action($action)) exit;   // R97-057
        if (function_exists('dl_handle_action') && dl_handle_action($action)) exit;   // R97-058
        if (function_exists('hrs_handle_action') && hrs_handle_action($action)) exit;   // R97-063
        if (function_exists('spm_handle_action') && spm_handle_action($action)) exit;   // R97-076
        if (function_exists('itk_handle_action') && itk_handle_action($action)) exit;   // R97-328
        if (function_exists('grt_handle_action') && grt_handle_action($action)) exit;   // R97-398
        if (function_exists('supn_handle_action') && supn_handle_action($action)) exit;   // R97-334
        if (function_exists('crm_handle_action') && crm_handle_action($action)) exit;   // R97-403
        if (function_exists('erg_handle_action') && erg_handle_action($action)) exit;   // R97-379
        if (function_exists('pyr_handle_action') && pyr_handle_action($action)) exit;   // R97-382
        if (function_exists('hsr_handle_action') && hsr_handle_action($action)) exit;   // R97-346
        if (function_exists('vid_handle_action') && vid_handle_action($action)) exit;   // R97-451
        if (function_exists('acd_handle_action') && acd_handle_action($action)) exit;   // R97-341
        if (function_exists('isd_handle_action') && isd_handle_action($action)) exit;   // R97-325
        if (function_exists('ism_handle_action') && ism_handle_action($action)) exit;   // R97-080
        if (function_exists('ws_handle_action') && ws_handle_action($action)) exit;   // R95-001
        if (function_exists('web_handle_action') && web_handle_action($action)) exit;   // R90-001   // R89-001 recruiting actions (always redirect)
        if (pm_handle_action($action, $page)) exit;     // PM-tool actions (always redirect)
        switch ($action) {
            case 'login':
                $r = attempt_login((string)($_POST['email'] ?? ''), (string)($_POST['password'] ?? ''));
                if ($r['ok']) redirect(!empty($r['twofa']) ? 'twofa' : 'dashboard');
                flash('bad', $r['error']);
                redirect('login');

            case 'twofa':
                $r = attempt_twofa((string)($_POST['code'] ?? ''));
                if ($r['ok']) redirect('dashboard');
                flash('bad', $r['error']);
                redirect($r['restart'] ? 'login' : 'twofa');

            /* ---- account page: authenticator self-service ---- */
            case 'twofa_begin':
                require_login();
                $_SESSION['acct_enrol_secret'] = totp_secret();
                redirect('account', ['setup' => 1, '_r' => uniqid()]);
            case 'twofa_confirm': {
                $au = require_login();
                $secret = (string)($_SESSION['acct_enrol_secret'] ?? '');
                if ($secret === '' || !totp_verify($secret, (string)($_POST['code'] ?? ''))) { flash('bad', t('twofa.bad')); redirect('account', ['setup' => 1, '_r' => uniqid()]); }
                q('UPDATE customer_users SET totp_secret = ?, totp_enabled = 1 WHERE id = ?', [$secret, $au['id']]);
                unset($_SESSION['acct_enrol_secret']);
                login_log((int)$au['id'], (string)$au['email'], 'twofa_enrolled');
                flash('good', t('a.twofa_done'));
                redirect('account', ['_r' => uniqid()]);
            }
            case 'twofa_off': {
                $au = require_login();
                if (sec_twofa_must($au)) { flash('bad', t('a.twofa_required_note')); redirect('account'); }   // R97-255: also by the General Manager role
                if (!password_verify((string)($_POST['password'] ?? ''), (string)$au['password_hash'])) { flash('bad', t('a.twofa_badpass')); redirect('account'); }
                q('UPDATE customer_users SET totp_secret = NULL, totp_enabled = 0 WHERE id = ?', [$au['id']]);
                flash('good', t('a.twofa_disabled'));
                redirect('account', ['_r' => uniqid()]);
            }

            case 'logout':
                $lu = require_login();
                login_log((int)$lu['id'], (string)$lu['email'], 'logout'); ls_end('logout');   // R97-123
                presence_leave((int)$lu['id']);
                session_unset(); session_destroy();
                header('Location: index.php?p=login'); exit;

            case 'wc_hours_save': { wc_hours_save((string)($_POST['cal'] ?? '')); flash('good', t('wc.saved')); redirect('admin_calendars', ['cal' => $_POST['cal'] ?? '', 'year' => (int)($_GET['year'] ?? date('Y')), '_r' => uniqid()]); }
            case 'wc_assign_save': { wc_assign_save(); flash('good', t('wc.saved')); redirect('admin_calendars', ['cal' => $_POST['cal'] ?? '', '_r' => uniqid()], '#assign'); }   // R97-184
            case 'wc_cal_save': { wc_calendar_save(); flash('good', t('wc.saved')); redirect('admin_calendars', ['cal' => strtoupper((string)($_POST['code'] ?? '')), '_r' => uniqid()]); }
            case 'wc_generate': { $n = wc_generate((string)($_POST['cal'] ?? ''), (int)($_POST['year'] ?? date('Y'))); flash('good', t('wc.generated', ['n' => $n])); redirect('admin_calendars', ['cal' => $_POST['cal'] ?? '', 'year' => (int)($_POST['year'] ?? date('Y')), '_r' => uniqid()]); }
            case 'wc_holiday_add': { wc_holiday_add((string)($_POST['cal'] ?? ''), (string)($_POST['date'] ?? ''), (string)($_POST['name'] ?? '')); flash('good', t('wc.saved')); redirect('admin_calendars', ['cal' => $_POST['cal'] ?? '', 'year' => (int) substr((string)($_POST['date'] ?? ''), 0, 4), '_r' => uniqid()]); }
            case 'wc_holiday_delete': { wc_holiday_delete((int)($_POST['id'] ?? 0)); flash('good', t('wc.deleted')); redirect('admin_calendars', ['cal' => $_GET['cal'] ?? '', 'year' => (int)($_GET['year'] ?? date('Y')), '_r' => uniqid()]); }
            case 'wc_import': {
                require_cp_admin(); require_once __DIR__ . '/app/xlsx.php';
                if (empty($_FILES['xlsx']['tmp_name']) || !is_uploaded_file($_FILES['xlsx']['tmp_name'])) throw new RuntimeException(t('err.upload'));
                $res = wc_import($_FILES['xlsx']['tmp_name'], !empty($_POST['dry'])); $res['kind'] = 'holidays'; $res['dry'] = !empty($_POST['dry']); $_SESSION['cp_import_result'] = $res;
                redirect('admin_calendars', ['cal' => $_GET['cal'] ?? '', 'year' => (int)($_GET['year'] ?? date('Y')), '_r' => uniqid()]);
            }
            case 'fkc_save': { fk_save(); flash('good', t('fkc.saved')); redirect('admin_file_kinds', ['_r' => uniqid()]); }
            case 'fkc_delete': { fk_delete((string)($_POST['skey'] ?? '')); flash('good', t('fkc.deleted')); redirect('admin_file_kinds', ['_r' => uniqid()]); }
            case 'tdk_save': { td_kind_save(); flash('good', t('tdk.saved')); redirect('admin_task_kinds', ['_r' => uniqid()]); }
            case 'wf_deck_save': { $vid = (int)$_POST['vessel_id']; $did = wf_deck_save($vid); flash('good', t('wf.saved')); redirect('vessel_decks', ['id' => $vid, 'deck' => $did, '_r' => uniqid()]); }
            case 'wf_deck_delete': { $vid = (int)$_POST['vessel_id']; wf_deck_delete((int)$_POST['id'], $vid); flash('good', t('wf.deleted')); redirect('vessel_decks', ['id' => $vid, '_r' => uniqid()]); }
            case 'wf_area_save': { $vid = (int)$_POST['vessel_id']; wf_area_save($vid); flash('good', t('wf.saved')); redirect('vessel_decks', ['id' => $vid, 'deck' => (int)($_POST['deck_id'] ?? 0) ?: (int)($_GET['deck'] ?? 0), '_r' => uniqid()], '#wf-areas'); }
            case 'wf_area_delete': { $vid = (int)$_POST['vessel_id']; wf_area_delete((int)$_POST['id'], $vid); flash('good', t('wf.deleted')); redirect('vessel_decks', ['id' => $vid, 'deck' => (int)($_GET['deck'] ?? 0), '_r' => uniqid()], '#wf-areas'); }
            case 'wf_save': { $wid = (int)$_POST['id']; wf_save_from_post($wid); flash('good', t('wf.draft_saved')); redirect('wf', ['id' => $wid, '_r' => uniqid()]); }
            case 'wf_issue': { $wid = (int)$_POST['id']; $r = wf_issue($wid); flash('good', t('wf.issued_ok', ['r' => $r['revision']])); redirect('wf', ['id' => $wid, '_r' => uniqid()]); }
            case 'wf_reopen': { $wid = (int)$_POST['id']; wf_reopen($wid); flash('good', t('wf.reopened')); redirect('wf', ['id' => $wid, '_r' => uniqid()]); }
            case 'wf_delete': { $wid = (int)$_POST['id']; $wfp = wf_get($wid); wf_delete($wid); flash('good', t('wf.deleted')); redirect('projects', ['project' => (int)($wfp['project_id'] ?? 0), '_r' => uniqid()]); }
            case 'wf_comment_add': { $wid = (int)$_POST['id']; wf_comment_add($wid); flash('good', t('wf.reply_sent')); redirect('wf', ['id' => $wid, '_r' => uniqid()], '#wf-replies'); }
            case 'wf_comment_delete': { $wid = wf_comment_delete((int)$_POST['id']); flash('good', t('wf.deleted')); redirect('wf', ['id' => $wid, '_r' => uniqid()], '#wf-replies'); }
            case 'rs_save': { $rid = rs_save_from_post(); flash('good', t('rs.saved')); redirect('rs', ['id' => $rid, '_r' => uniqid()]); }
            case 'rs_import': { [$n, $sk, $nt] = rs_import($_FILES['file'] ?? [], !empty($_POST['mk_vessels'])); flash($nt ? 'warn' : 'good', t('rs.imp_done', ['n' => $n, 's' => $sk]) . ($nt ? ' — ' . implode(' · ', $nt) : '')); redirect('cyber', ['status' => '', '_r' => uniqid()]); }   // R97-091
            case 'rs_renewal_offer': { $rid = (int)($_POST['id'] ?? 0); $oid = rs_renewal_offer($rid, (int)($_POST['project_id'] ?? 0)); flash('good', t('rs.ren_created')); redirect('offer', ['id' => $oid, '_r' => uniqid()]); }
            case 'rs_weekly_now': { if (!rs_sales_can()) throw new RuntimeException(t('err.noaccess')); flash('good', t('rs.wk_sent', ['r' => rs_weekly(true)])); redirect('cyber', ['_r' => uniqid()]); }   // R97-092
            case 'rs_weekly_toggle': { if (!(is_cp_admin() || mgmt_can())) throw new RuntimeException(t('err.noaccess')); cp_setting_set('rs_weekly_on', !empty($_POST['on']) ? '1' : '0'); flash('good', t('rs.saved')); redirect('cyber', ['_r' => uniqid()]); }
            case 'rs_renew': { $rid = (int)($_POST['id'] ?? 0); rs_renew($rid); flash('good', t('rs.renewed')); redirect('rs', ['id' => $rid, '_r' => uniqid()]); }
            case 'rs_delete': { rs_delete((int)$_POST['id']); flash('good', t('rs.deleted')); redirect('cyber', ['_r' => uniqid()]); }
            case 'rs_session_add': case 'rs_session_delete': {
                if ($action === 'rs_session_add') rs_session_add((int)$_POST['contract_id'], (int)($_POST['ticket_id'] ?? 0) ?: null, (string)($_POST['date'] ?? ''), (float) str_replace(',', '.', (string)($_POST['hours'] ?? '0')), trim((string)($_POST['note'] ?? '')) ?: null);
                else rs_session_delete((int)$_POST['id']);
                flash('good', t('rs.session_saved')); [$bp, $bid] = explode(':', (string)($_POST['back'] ?? 'cyber:0')) + [1 => 0];
                redirect($bp === 'ticket' ? 'ticket' : ($bp === 'rs' ? 'rs' : 'cyber'), $bid ? ['id' => (int)$bid, '_r' => uniqid()] : ['_r' => uniqid()], $bp === 'ticket' ? '#rs-card' : '');
            }
            case 'vm_merge': {                                                                       // R30-001
                require_cp_admin();
                $mid = (int)($_POST['master_id'] ?? 0); $dups = array_map('intval', (array)($_POST['dup_ids'] ?? []));
                $r = vm_merge($mid, $dups);
                $rn = trim((string)($_POST['rename'] ?? '')); if ($rn !== '' && $rn !== (string) scalar('SELECT name FROM vessels WHERE id = ?', [$mid])) { vm_alias_add($mid, (string) scalar('SELECT name FROM vessels WHERE id = ?', [$mid]), 'rename'); q('UPDATE vessels SET name = ? WHERE id = ?', [mb_substr(vm_canonical($rn), 0, 120), $mid]); }
                flash('good', t('vm.merged', ['n' => count(array_filter($dups, fn($d) => $d && $d !== $mid)), 'm' => (string) scalar('SELECT name FROM vessels WHERE id = ?', [$mid]), 'x' => array_sum($r['moved'])]));
                redirect('admin_vessel_merge', ['_r' => uniqid()]);
            }
            case 'vm_map_import': {
                require_cp_admin();
                if (empty($_FILES['file']['tmp_name'])) throw new RuntimeException(t('im.file'));
                $_SESSION['vm_map_result'] = vm_merge_map($_FILES['file']['tmp_name'], !empty($_POST['dry']));
                if (empty($_POST['dry'])) flash('good', t('vm.map_done'));
                redirect('admin_vessel_merge', ['_r' => uniqid()]);
            }
            case 'vm_related_set': { require_staff(); vm_related_set((int)$_POST['vessel_id'], (int)($_POST['company_id'] ?? ($_POST['customer_id'] ?? 0)), (string)($_POST['role'] ?? 'other'), trim((string)($_POST['note'] ?? '')) ?: null); flash('good', t('vm.related_saved')); redirect('vessel', ['id' => (int)$_POST['vessel_id'], '_r' => uniqid()], '#vm-related'); }
            case 'vm_related_remove': { require_staff(); vm_related_remove((int)$_POST['id']); flash('good', t('vm.related_removed')); redirect('vessel', ['id' => (int)$_POST['vessel_id'], '_r' => uniqid()], '#vm-related'); }
            case 'xs_save': { require_staff(); $pid = (int)($_POST['project_id'] ?? 0); $kind = ($_POST['kind'] ?? '') === 'month' ? 'month' : 'week'; $ref = (string)($_POST['ref'] ?? ''); $P = xs_period($kind, $ref); $st = ($_POST['status'] ?? '') === 'final' ? 'final' : 'draft'; $old = xs_summary_get($pid, $P['key']); xs_summary_save($pid, $P['key'], (string)($_POST['body'] ?? ''), $st, $st === 'draft' && !empty($old['ai']) && trim((string)($_POST['body'] ?? '')) === trim((string)$old['body'])); flash('good', t(trim((string)($_POST['body'] ?? '')) === '' ? 'xs.cleared' : ($st === 'final' ? 'xs.released' : 'xs.draft_saved'))); xs_return($pid, $kind, $ref); }
            case 'xs_ai': { require_staff(); $pid = (int)($_POST['project_id'] ?? 0); $kind = ($_POST['kind'] ?? '') === 'month' ? 'month' : 'week'; $ref = (string)($_POST['ref'] ?? ''); $r = xs_ai_draft($pid, $kind, $ref); flash(!empty($r['ok']) ? 'good' : 'bad', !empty($r['ok']) ? t('xs.ai_done') : (string)($r['error'] ?? t('ai.failed'))); xs_return($pid, $kind, $ref); }
            case 'ms_save': { require_staff(); $pid = ms_save_from_post(); flash('good', t('ms.saved')); redirect('project_ms', ['project' => $pid, '_r' => uniqid()], '#ms'); }
            case 'ms_delete': { require_staff(); $pid = ms_delete((int)($_POST['id'] ?? 0)); flash('good', t('ms.deleted')); redirect('project_ms', ['project' => $pid, '_r' => uniqid()], '#ms'); }
            case 'ms_seed': { require_staff(); $pid = (int)($_POST['project_id'] ?? 0); if (!xs_can_edit($pid) || !xs_project($pid)) throw new RuntimeException(t('err.noaccess')); $n = ms_seed($pid); flash('good', t('ms.seeded', ['n' => $n])); redirect('project_ms', ['project' => $pid, '_r' => uniqid()], '#ms'); }
            case 'sf_save': { require_staff(); $pid = sf_save_from_post(); flash('good', t('sf.saved')); redirect('project_ms', ['project' => $pid, '_r' => uniqid()], '#sf'); }
            case 'sf_delete': { require_staff(); $pid = sf_delete((int)($_POST['id'] ?? 0)); flash('good', t('sf.deleted')); redirect('project_ms', ['project' => $pid, '_r' => uniqid()], '#sf'); }
            // R97-001 System Budgets — every action re-checks sb_can() in app/sb.php
            case 'sb_create': { require_staff(); $from = (int)($_POST['from'] ?? 0); $src = $from ? sb_get($from) : null; if ($from && (!$src || !sb_can())) throw new RuntimeException(t('err.notfound')); $bid = $src ? sb_copy($src, (string)($_POST['title'] ?? '')) : sb_create((string)($_POST['title'] ?? '')); if (function_exists('sb_prio') && sb_prio() && in_array($_POST['priority'] ?? '', SB_PRIORITIES, true)) sb_set_priority($bid, (string)$_POST['priority']); $b = sb_get($bid); flash('good', t('sb.created_ok', ['n' => sb_label($b)])); redirect('system_budget', ['id' => $bid]); }
            case 'sb_head': { require_staff(); $bid = (int)($_POST['id'] ?? 0); $rr = sb_save_head_from_post($bid); flash('good', t('sb.saved') . ($rr ? ' ' . t('sb.rerated', ['n' => $rr['changed'], 'k' => $rr['kept']]) . ($rr['nocard'] ? ' ' . t('sb.rerate_nocard', ['n' => $rr['nocard']]) : '') : '')); redirect('system_budget', ['id' => $bid, '_r' => uniqid()], '#head'); }
            case 'sb_descr': { require_staff(); $bid = (int)($_POST['id'] ?? 0); sb_save_description_from_post($bid); flash('good', t('sb.saved')); redirect('system_budget', ['id' => $bid, '_r' => uniqid()], '#descr'); }
            case 'sb_min_profit': { require_staff(); if (!sb_can_reopen()) { flash('bad', t('err.noaccess')); redirect('system_budgets'); } $mv = max(0.0, min(900.0, sb_num((string)($_POST['min'] ?? '40')))); cp_setting_set('sb_min_profit', rtrim(rtrim(number_format($mv, 2, '.', ''), '0'), '.')); if (function_exists('audit')) audit('sb_min_profit', 'cp_settings', 0, (string)$mv); flash('good', t('sb.min_saved', ['m' => rtrim(rtrim(number_format($mv, 1, ',', ''), '0'), ',')])); redirect('system_budgets', ['_r' => uniqid()]); }
            case 'sb_rerate': { require_staff(); $bid = (int)($_POST['id'] ?? 0); $rr = sb_rerate_all($bid); flash('good', t('sb.rerated', ['n' => $rr['changed'], 'k' => 0])); redirect('system_budget', ['id' => $bid, '_r' => uniqid()], '#labour'); }
            case 'sb_labour': { require_staff(); $bid = (int)($_POST['id'] ?? 0); $n = sb_save_labour_from_post($bid); flash('good', t('sb.lines_saved', ['n' => $n])); redirect('system_budget', ['id' => $bid, '_r' => uniqid()], '#labour'); }
            case 'sb_parts': { require_staff(); $bid = (int)($_POST['id'] ?? 0); $n = sb_save_parts_from_post($bid); flash('good', t('sb.lines_saved', ['n' => $n])); redirect('system_budget', ['id' => $bid, '_r' => uniqid()], '#parts'); }
            case 'sb_part_inv': { require_staff(); $bid = (int)($_POST['id'] ?? 0); sb_add_inv_part($bid, (int)($_POST['item_id'] ?? 0), sb_num((string)($_POST['qty'] ?? '1'))); flash('good', t('sb.part_added')); redirect('system_budget', ['id' => $bid, '_r' => uniqid()], '#parts'); }
            case 'sb_exp': { require_staff(); $bid = (int)($_POST['id'] ?? 0); $n = sb_save_expenses_from_post($bid); flash('good', t('sb.lines_saved', ['n' => $n])); redirect('system_budget', ['id' => $bid, '_r' => uniqid()], '#expenses'); }
            case 'sb_status': { require_staff(); $bid = (int)($_POST['id'] ?? 0); sb_set_status($bid, (string)($_POST['to'] ?? '')); flash('good', t('sb.status_ok')); redirect('system_budget', ['id' => $bid, '_r' => uniqid()]); }
            // R97-049 procurement step
            case 'sbp_request': { require_staff(); $bid = (int)($_POST['id'] ?? 0); sbp_request($bid, (string)($_POST['note'] ?? '')); flash('good', t('sbp.sent')); redirect('system_budget', ['id' => $bid, '_r' => uniqid()]); }
            case 'sbp_recall': { require_staff(); $bid = (int)($_POST['id'] ?? 0); sbp_recall($bid); flash('good', t('sbp.recalled')); redirect('system_budget', ['id' => $bid, '_r' => uniqid()]); }
            case 'sbp_use_alt': { require_staff(); $bid = (int)($_POST['id'] ?? 0); sbp_use_alt($bid, (int)($_POST['part'] ?? 0)); flash('good', t('sbp.alt_used')); redirect('system_budget', ['id' => $bid, '_r' => uniqid()], '#procurement'); }
            case 'sbp_ai': {   // R97-331 · R97-332: answered at once; the research runs after the page (or in the clock job), the page asks for the state
                require_staff(); $bid = (int)($_POST['id'] ?? 0); sbp_ai_start($bid);
                header('Location: ' . url('system_budget_proc', ['id' => $bid, '_r' => uniqid()]) . '#sbp-ai');
                if (function_exists('nf_can_detach') && nf_can_detach()) { if (session_status() === PHP_SESSION_ACTIVE) session_write_close(); if (function_exists('fastcgi_finish_request')) fastcgi_finish_request(); else litespeed_finish_request(); ignore_user_abort(true); @set_time_limit(240); sbp_ai_work($bid); }
                exit;
            }
            case 'sbp_save': { require_staff(); $bid = (int)($_POST['id'] ?? 0); $n = sbp_save($bid, !empty($_POST['return'])); if (!empty($_POST['return'])) { sbp_return($bid, (string)($_POST['note'] ?? '')); flash('good', t('sbp.returned', ['n' => $n])); redirect('system_budgets_proc', ['_r' => uniqid()]); } flash('good', t('sbp.saved', ['n' => $n])); redirect('system_budget_proc', ['id' => $bid, '_r' => uniqid()]); }
            case 'sbp_required': { require_staff(); if (!sb_can_reopen()) throw new RuntimeException(t('err.noaccess')); cp_setting_set('sb_proc_required', !empty($_POST['on']) ? '1' : '0'); flash('good', t('sbc.saved')); redirect('system_budget_checks', ['_r' => uniqid()], '#settings'); }
            // R97-048 consistency checks
            case 'sbc_recalc': { require_staff(); sb_guard(); $bid = (int)($_POST['id'] ?? 0); sb_recalc($bid); sb_event($bid, 'recalc'); flash('good', t('sbc.recalc_done')); redirect('system_budget', ['id' => $bid, '_r' => uniqid()], '#checks'); }
            case 'sbc_override': { require_staff(); $bid = (int)($_POST['id'] ?? 0); sbc_override($bid, (string)($_POST['reason'] ?? '')); flash('good', t('sbc.ov_done')); redirect('system_budget', ['id' => $bid, '_r' => uniqid()], '#checks'); }
            case 'sbc_ai': { require_staff(); $bid = (int)($_POST['id'] ?? 0); $n = sbc_ai_review($bid); flash('good', t('sbc.ai_done', ['n' => $n])); redirect('system_budget', ['id' => $bid, '_r' => uniqid()], '#checks'); }
            case 'sbc_settings': { require_staff(); sbc_settings_save(); flash('good', t('sbc.saved')); redirect('system_budget_checks', ['_r' => uniqid()]); }
            case 'sb_priority': { require_staff(); $bid = (int)($_POST['id'] ?? 0); sb_set_priority($bid, (string)($_POST['priority'] ?? '')); flash('good', t('sb.pr_saved')); if (!empty($_POST['back_list'])) redirect('system_budgets', ['_r' => uniqid()]); redirect('system_budget', ['id' => $bid, '_r' => uniqid()]); }   // R97-006
            case 'sb_comment': { require_staff(); $bid = (int)($_POST['id'] ?? 0); sb_comment_add($bid, (string)($_POST['body'] ?? '')); flash('good', t('sb.comment_ok')); redirect('system_budget', ['id' => $bid, '_r' => uniqid()], '#comments'); }
            case 'sb_doc_add': { require_staff(); $bid = (int)($_POST['id'] ?? 0); $n = sb_files_add($bid); flash($n ? 'good' : 'bad', $n ? t('sb.doc_added', ['n' => $n]) : t('sb.doc_none')); redirect('system_budget', ['id' => $bid, '_r' => uniqid()], '#docs'); }   // R97-190
            case 'sb_delete': { require_staff(); sb_delete((int)($_POST['id'] ?? 0)); flash('good', t('sb.deleted_ok')); redirect('system_budgets'); }
            // R97-002 revisions, copy, templates, ticket
            case 'sb_revise': { require_staff(); $bid = (int)($_POST['id'] ?? 0); $n = sb_revise($bid, (string)($_POST['note'] ?? '')); flash('good', t('sb.rev_ok', ['r' => 'R' . $n])); redirect('system_budget', ['id' => $bid, '_r' => uniqid()]); }
            case 'sb_restore': { require_staff(); $bid = (int)($_POST['id'] ?? 0); $n = sb_restore($bid, (int)($_POST['rev'] ?? -1)); flash('good', t('sb.restore_ok', ['r' => 'R' . (int)$_POST['rev'], 'n' => 'R' . $n])); redirect('system_budget', ['id' => $bid, '_r' => uniqid()]); }
            case 'sb_copy': { require_staff(); sb_guard(); $bid = (int)($_POST['id'] ?? 0); $src = sb_get($bid); if (!$src) throw new RuntimeException(t('err.notfound')); if (isset($_POST['rev']) && $_POST['rev'] !== '') { $src = sb_revision_get($src, (int)$_POST['rev']); if (!$src) throw new RuntimeException(t('err.notfound')); }
                $tpl = !empty($_POST['template']); $nid = sb_copy($src, (string)($_POST['title'] ?? ''), $tpl); $b = sb_get($nid); flash('good', t($tpl ? 'sb.tpl_ok' : 'sb.copy_ok', ['n' => sb_label($b)])); redirect('system_budget', ['id' => $nid]); }
            case 'sb_tpl_delete': { require_staff(); sb_delete_template((int)($_POST['id'] ?? 0)); flash('good', t('sb.deleted_ok')); redirect('system_budgets', ['tab' => 'templates']); }
            case 'vessels_imp_upload': { require_cp_admin(); $tk = vm_imp_stash($_FILES['file'] ?? []); redirect('vessels_import', ['t' => $tk]); }
            case 'vessels_imp_apply': { require_cp_admin(); [$nv, $nf] = vm_imp_apply((string)($_POST['t'] ?? ''), (array)($_POST['pick'] ?? [])); flash('good', t('vi.done', ['v' => $nv, 'f' => $nf])); redirect('vessels', ['_r' => uniqid()]); }
            case 'sb_from_sub': { require_staff(); $sid = (int)($_POST['sub_id'] ?? 0); $bid = sb_from_sub($sid, (string)($_POST['priority'] ?? 'normal'), trim((string)($_POST['target_date'] ?? '')) ?: null); $b = sb_get($bid); flash('good', t('sb.sub_ok', ['n' => sb_label($b), 't' => (string)$b['title']])); redirect('subproject', ['id' => $sid, '_r' => uniqid()], '#sb'); }
            case 'sb_from_ticket': { require_staff(); $bid = sb_from_ticket((int)($_POST['ticket_id'] ?? 0)); $b = sb_get($bid); flash('good', t('sb.tk_ok', ['n' => sb_label($b)])); redirect('system_budget', ['id' => $bid]); }
            // R97-003 BOM import with review, inventory proposals, AI description draft
            case 'sb_bom_upload': { require_staff(); $bid = (int)($_POST['id'] ?? 0); $st = sb_bom_stage($bid, $_FILES['file'] ?? []); flash($st['warn'] ? 'warn' : 'good', t('sb.bom_staged', ['n' => $st['rows'], 'm' => $st['matched'], 'a' => $st['ai']]) . ($st['warn'] ? ' ' . implode(' ', array_slice($st['warn'], 0, 3)) : '')); redirect('system_budget_bom', ['id' => $bid]); }
            case 'sb_propose': { require_staff(); $bid = (int)($_POST['id'] ?? 0); $st = sb_propose_stage($bid); flash($st['warn'] ? 'warn' : 'good', t('sb.prop_staged', ['n' => $st['rows'], 'm' => $st['matched'], 'a' => $st['ai']]) . ($st['warn'] ? ' ' . implode(' ', array_slice($st['warn'], 0, 3)) : '')); redirect('system_budget_bom', ['id' => $bid]); }
            case 'sb_stage_apply': { require_staff(); $bid = (int)($_POST['id'] ?? 0); $dec = []; $items = []; foreach ((array)($_POST['d'] ?? []) as $rid => $dv) $dec[(int)$rid] = (string)$dv;
                foreach ((array)($_POST['code'] ?? []) as $rid => $cv) { $cv = trim((string)$cv); if ($cv !== '' && function_exists('stk_item_by_code') && ($ci = stk_item_by_code($cv))) $items[(int)$rid] = (int)$ci['id']; }
                $n = sb_stage_apply($bid, $dec, $items); flash($n['left'] ? 'warn' : 'good', t('sb.stage_applied', ['a' => $n['accept'], 'f' => $n['free'], 's' => $n['skip']]) . ($n['left'] ? ' ' . t('sb.stage_left', ['n' => $n['left'], 'm' => SB_MAX_PARTS]) : '')); redirect('system_budget', ['id' => $bid, '_r' => uniqid()], '#parts'); }
            case 'sb_stage_discard': { require_staff(); $bid = (int)($_POST['id'] ?? 0); sb_stage_discard($bid); flash('good', t('sb.stage_discarded')); redirect('system_budget', ['id' => $bid, '_r' => uniqid()], '#parts'); }
            case 'sb_ai_descr': { require_staff(); $bid = (int)($_POST['id'] ?? 0); $_SESSION['sb_ai'][$bid] = sb_ai_description($bid, (string)($_POST['ask'] ?? '')); flash('good', t('sb.ai_drafted')); redirect('system_budget', ['id' => $bid, '_r' => uniqid()], '#descr'); }
            // R97-004 convert to offer + budget feed
            case 'sb_convert': { require_staff(); $bid = (int)($_POST['id'] ?? 0); $oid = sb_convert($bid, ['labour' => (string)($_POST['labour'] ?? 'line'), 'parts' => (string)($_POST['parts'] ?? 'line'), 'commission' => !empty($_POST['commission']), 'budget' => (string)($_POST['budget'] ?? 'replace'), 'assign' => (array)($_POST['as'] ?? [])]); $o = of_load($oid); $nf = 0; try { $nf = sb_files_to_offer($bid, $oid, (array)($_POST['files'] ?? []), (string)($_POST['files_vis'] ?? 'internal')); if ($nf) { of_event($oid, 'file_added', $nf . ' ' . t('of.att_files')); sb_event($bid, 'files_offer', (string)$nf); } } catch (Throwable $e) { error_log('sb_files_to_offer: ' . $e->getMessage()); }   // R97-190
                flash('good', t('sb.cv_ok', ['o' => (string)($o['offer_no'] ?? '')]) . ($nf ? ' ' . t('sb.doc_cv_done', ['n' => $nf]) : '')); redirect('system_budget', ['id' => $bid, '_r' => uniqid()]); }
            case 'sb_feed_rest': { require_staff(); $bid = (int)($_POST['id'] ?? 0); $h = sb_feed_rest($bid, (array)($_POST['as'] ?? [])); flash('good', t('sb.fd_ok', ['h' => sb_h($h)])); redirect('system_budget_feed', ['id' => $bid, '_r' => uniqid()]); }   // R97-007
            case 'sb_import_upload': { require_staff(); $into = (int)($_POST['into'] ?? 0); if ($into) sb_load_editable($into); $tk = sb_imp_stash($_FILES['file'] ?? []); redirect('system_budget_import', ['t' => $tk] + ($into ? ['into' => $into] : [])); }
            case 'sb_import_apply': { require_staff(); require_once __DIR__ . '/app/xlsx.php'; $tk = (string)($_POST['t'] ?? ''); $into = (int)($_POST['into'] ?? 0); $path = sb_imp_path($tk); if (!$path) throw new RuntimeException(t('sb.imp_expired'));
                $X = sb_xlsx_parse($path); $fn = (string)($_SESSION['sb_imp'][$tk] ?? 'budget.xlsx'); $bs = []; foreach ((array)($_POST['bs'] ?? []) as $bk => $sv) if (in_array($bk, SB_BUCKETS, true)) $bs[$bk] = (int)$sv;
                $bid = sb_import_apply($X, $fn, $into, $bs); sb_imp_drop($tk); $b = sb_get($bid); flash('good', t('sb.imp_ok', ['n' => sb_label($b), 'f' => $fn, 'l' => count($X['labour']), 'p' => count($X['parts']), 'x' => count($X['expenses'])])); redirect('system_budget', ['id' => $bid]); }
            case 'cn_apply': { require_staff(); $cid = (int)($_POST['id'] ?? 0); $amt = trim((string)($_POST['amount'] ?? '')); $v = cn_apply($cid, (int)($_POST['invoice_id'] ?? 0), $amt === '' ? null : (function_exists('of_parse_amount') ? of_parse_amount($amt) : (float) str_replace(',', '.', $amt))); flash('good', t('cn.applied_ok', ['v' => pi_money($v, 'EUR')])); redirect('proforma', ['id' => $cid, '_r' => uniqid()], '#credit'); }
            case 'cn_unapply': { require_staff(); $cid = cn_unapply((int)($_POST['app_id'] ?? 0)); $back = (int)($_POST['back'] ?? 0) ?: $cid; flash('good', t('cn.unapplied_ok')); redirect('proforma', ['id' => $back, '_r' => uniqid()], '#credit'); }
            case 'cn_mode': { require_staff(); $cid = (int)($_POST['id'] ?? 0); cn_set_mode($cid, (string)($_POST['credit_mode'] ?? '')); flash('good', t('cn.mode_saved')); redirect('proforma', ['id' => $cid, '_r' => uniqid()], '#credit'); }
            case 'vo_change': { require_staff(); $vid = (int)($_POST['vessel_id'] ?? 0); vo_change($vid, (int)($_POST['company_id'] ?? 0), (string)($_POST['date_from'] ?? ''), trim((string)($_POST['note'] ?? '')) ?: null); flash('good', t('vo.changed')); redirect('vessel', ['id' => $vid, '_r' => uniqid()], '#vo-owners'); }
            case 'vo_delete': { require_staff(); $vid = vo_delete((int)($_POST['id'] ?? 0)); flash('good', t('vo.deleted')); redirect('vessel', ['id' => $vid, '_r' => uniqid()], '#vo-owners'); }
            case 'isc_save': { iss_cat_save(); flash('good', t('isc.saved')); redirect('admin_issue_cats', ['_r' => uniqid()]); }
            case 'isc_delete': { iss_cat_delete((string)($_POST['skey'] ?? '')); flash('good', t('isc.deleted')); redirect('admin_issue_cats', ['_r' => uniqid()]); }
            case 'tdk_delete': { td_kind_delete((string)($_POST['skey'] ?? '')); flash('good', t('tdk.deleted')); redirect('admin_task_kinds', ['_r' => uniqid()]); }
            case 'lic_install': { $L = lic_install((string)($_POST['key'] ?? '')); flash('good', t('lic.installed_ok', ['s' => $L['serial'], 'd' => fmt_date($L['contract_end'])])); redirect('license', ['_r' => uniqid()]); }
            case 'lic_remove': { lic_remove(); flash('good', t('lic.removed')); redirect('license', ['_r' => uniqid()]); }
            case 'td_save': { $tid = td_save_from_post(); flash('good', t('td.saved')); redirect('tasks', ['view' => 'mine', 'hl' => $tid, '_r' => uniqid()]); }
            case 'td_done': case 'td_skip': case 'td_reopen': case 'td_delete': {
                $tid = (int)($_POST['id'] ?? 0);
                if ($action === 'td_delete') { td_delete($tid); flash('good', t('td.deleted')); redirect('tasks', ['_r' => uniqid()]); }
                if ($action === 'td_reopen') td_reopen($tid); else td_done($tid, $action === 'td_skip');
                $keep = []; foreach (['view', 'project', 'sub', 'kind', 'who', 'q'] as $k) if (isset($_GET[$k])) $keep[$k] = $_GET[$k];
                redirect('tasks', $keep + ['_r' => uniqid()]);
            }
            case 'td_seed': { require_cp_admin(); $n = td_seed_reports(array_map('strval', (array)($_POST['which'] ?? [])), (int)($_POST['assignee_id'] ?? 0) ?: null); flash('good', t('td.seeded', ['n' => $n])); redirect('tasks', ['view' => 'planned', '_r' => uniqid()]); }
            case 'kb_ask': { $qid = kb_ask(); flash('good', t('kb.posted_q')); redirect('kb_q', ['id' => $qid, '_r' => uniqid()]); }
            case 'kb_answer': { $qid = (int)($_POST['id'] ?? 0); kb_answer($qid); flash('good', t('kb.posted_a')); redirect('kb_q', ['id' => $qid, '_r' => uniqid()]); }
            case 'kb_accept': { $qid = (int)($_POST['id'] ?? 0); kb_accept($qid, (int)($_POST['answer_id'] ?? 0)); redirect('kb_q', ['id' => $qid, '_r' => uniqid()]); }
            case 'kb_vote': { $aid = (int)($_POST['id'] ?? 0); kb_vote($aid); $qid = (int) scalar('SELECT question_id FROM kb_answers WHERE id = ?', [$aid]); redirect('kb_q', ['id' => $qid, '_r' => uniqid()]); }
            case 'kb_delete_q': { kb_delete_question((int)($_POST['id'] ?? 0)); flash('good', t('kb.deleted_q')); redirect('kb', ['_r' => uniqid()]); }
            case 'cr_create': { $rid = cr_create(); flash('good', t('cr.posted')); redirect('request', ['id' => $rid, '_r' => uniqid()]); }
            case 'cr_comment': { $rid = (int)($_POST['id'] ?? 0); cr_comment($rid); flash('good', t('cr.commented')); redirect('request', ['id' => $rid, '_r' => uniqid()]); }
            case 'cr_vote': { $rid = (int)($_POST['id'] ?? 0); cr_vote($rid); redirect('request', ['id' => $rid, '_r' => uniqid()]); }
            case 'cr_decide': { $rid = (int)($_POST['id'] ?? 0); cr_decide($rid); flash('good', t('cr.saved')); redirect('request', ['id' => $rid, '_r' => uniqid()]); }
            case 'cr_delete': { cr_delete((int)($_POST['id'] ?? 0)); flash('good', t('cr.deleted')); redirect('requests', ['_r' => uniqid()]); }
            case 'cr_dev': { require_mgmt(); cp_setting_set('cr_dev_user_id', (string)(int)($_POST['user_id'] ?? 0)); flash('good', t('cr.saved')); redirect('admin_users', ['_r' => uniqid()]); }
            case 'kb_delete_a': { $qid = kb_delete_answer((int)($_POST['id'] ?? 0)); flash('good', t('kb.deleted_a')); redirect('kb_q', ['id' => $qid, '_r' => uniqid()]); }
            case 'support_status': {                                  // staff: close / re-open a customer's request
                require_staff();
                q('UPDATE support_tickets SET status = ? WHERE id = ?', [($_POST['status'] ?? '') === 'open' ? 'open' : 'closed', (int)($_POST['id'] ?? 0)]);
                redirect('support', ['_r' => uniqid()]);
            }
            case 'support_send':
                $u = require_login();
                if (is_staff() || empty($u['customer_id'])) { flash('bad', t('su.staff_only_customers')); redirect('support'); }
                $subject = trim((string)($_POST['subject'] ?? ''));
                $body    = trim((string)($_POST['body'] ?? ''));
                $vid     = (int)($_POST['vessel_id'] ?? 0) ?: null;
                if ($subject !== '' && $body !== '') {
                    if ($vid) { // vessel must belong to this customer
                        $ok = scalar('SELECT COUNT(*) FROM vessels WHERE id=? AND customer_id=?', [$vid, $u['customer_id']]);
                        if (!$ok) $vid = null;
                    }
                    q('INSERT INTO support_tickets (customer_id, customer_user_id, vessel_id, subject, body)
                       VALUES (?,?,?,?,?)', [$u['customer_id'], $u['id'], $vid, mb_substr($subject,0,200), mb_substr($body,0,4000)]);
                    flash('good', t('su.sent', ['email' => $u['email']]));
                }
                redirect('support');

            case 'nf_read': {                                       // R18-002 notifications
                require_login();
                nf_read([(int)($_POST['id'] ?? 0)]);
                $keep = [];
                foreach (['g', 'show', 'page'] as $k) if (isset($_GET[$k])) $keep[$k] = $_GET[$k];
                redirect($page ?: 'notifications', $keep + ['_r' => uniqid()]);
            }
            case 'nf_read_all': {
                require_login();
                $g = preg_replace('/[^a-z]/', '', (string)($_POST['grp'] ?? ''));
                nf_read_all($g ?: null);
                $keep = [];
                foreach (['id', 'project', 'vessel', 'tab', 'week', 'view', 'g', 'show', 'page'] as $k) if (isset($_GET[$k])) $keep[$k] = $_GET[$k];
                redirect($page ?: 'dashboard', $keep + ['_r' => uniqid()]);
            }
            case 'theme_save': {
                require_login();
                theme_set((string)($_POST['theme'] ?? 'light'));
                $back = preg_replace('/[^a-z0-9_]/', '', (string)($_POST['back'] ?? $page));
                if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch') { http_response_code(204); exit; }   // R97-334: switched by the page script — the page stays as it is
                $keep = [];   // R97-334: every filter of the address is kept (month of Planning, tabs, pages), not a fixed list
                foreach ($_GET as $k => $v) if (is_string($k) && is_scalar($v) && !in_array($k, ['p', '_r'], true) && preg_match('/^[A-Za-z0-9_]{1,24}$/', $k) && strlen((string)$v) <= 120) $keep[$k] = (string)$v;
                redirect($back ?: 'dashboard', $keep + ['_r' => uniqid()]);
            }
            case 'pk_remove': { $pu = require_login(); pk_remove((int)$pu['id'], (int)($_POST['id'] ?? 0)); flash('good', t('pk.removed')); redirect('account', ['_r' => uniqid()], '#passkeys'); }   // R71-001
            case 'pk_admin_remove': { require_cp_admin(); pk_remove(0, (int)($_POST['id'] ?? 0), true); flash('good', t('pk.removed')); redirect('admin_log', ['_r' => uniqid()], '#passkeys'); }
            case 'um_save': { require __DIR__ . '/views/_layout.php'; try { $n_ = um_save_from_post(nav_groups_full()); flash('good', t($n_ ? 'um.saved' : 'um.cleared', ['n' => $n_])); } catch (RuntimeException $e) { flash('bad', $e->getMessage()); } redirect('account', ['_r' => uniqid()], '#mymenu'); }   // R97-355: personal menu (the layout is loaded here for the list of pages, so the answer is always a redirect)
            case 'um_mode': { require __DIR__ . '/views/_layout.php'; try { um_mode_from_post(nav_groups_full()); } catch (RuntimeException $e) { flash('bad', $e->getMessage()); } header('Location: ' . um_back()); exit; }
            case 'um_fav': { require __DIR__ . '/views/_layout.php'; $ajax_ = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch'; try { $fv_ = um_fav_from_post(nav_groups_full()); if ($ajax_) { header('Content-Type: application/json; charset=utf-8'); echo json_encode(['ok' => true, 'favs' => $fv_]); exit; } } catch (RuntimeException $e) { if ($ajax_) { header('Content-Type: application/json; charset=utf-8'); echo json_encode(['ok' => false, 'msg' => $e->getMessage()], JSON_UNESCAPED_UNICODE); exit; } flash('bad', $e->getMessage()); } header('Location: ' . um_back()); exit; }   // R97-416: favourites of the menu
            case 'clocks_save': { clk_save_from_post(); flash('good', t('clk.saved')); redirect('account', ['_r' => uniqid()], '#clocks'); }   // R70-004
            case 'avatar_save': {
                $au = require_login();
                if (!empty($_POST['remove'])) { avatar_remove((int)$au['id']); flash('good', t('av.removed')); }
                else { avatar_store((int)$au['id'], $_FILES['avatar'] ?? []); flash('good', t('av.saved')); }
                redirect('account', ['_r' => uniqid()]);
            }
            case 'sec_dev_forget': {   // R97-256: forget one known device of the own account
                $u = require_login(); $ok = function_exists('sec_device_forget') && sec_device_forget((int)$u['id'], (int)($_POST['id'] ?? 0));
                flash($ok ? 'good' : 'warn', t($ok ? 'sec.dev_forgot' : 'err.notfound')); redirect('account', ['_r' => uniqid()], '#devices');
            }
            case 'account_revoke': {   // R49-001: sign out of every other browser (this one gets a fresh session)
                $u = require_login(); sec_revoke_all((int)$u['id']); login_log((int)$u['id'], (string)$u['email'], 'revoked');
                session_unset(); session_destroy(); header('Location: index.php?p=login'); exit;
            }
            case 'password_change': {   // R97-167: the password of the first sign-in
                $u = require_login(); $np = (string)($_POST['password'] ?? '');
                if ($np !== (string)($_POST['password2'] ?? '')) { flash('bad', t('pwc.err_match')); redirect('password_change'); }
                if (($er = pwc_error($np, $u)) !== null) { flash('bad', $er); redirect('password_change'); }
                pwc_store((int)$u['id'], $np); login_log((int)$u['id'], (string)$u['email'], 'pw_changed');
                flash('good', t('pwc.done')); redirect('dashboard');
            }
            case 'account_save':
                $u = require_login();
                $loc  = locale_valid((string)($_POST['locale'] ?? '')) ? (string)$_POST['locale'] : locale();
                $pass = (string)($_POST['password'] ?? '');
                if ($pass !== '' && strlen($pass) < 10) { flash('bad', t('a.pass_len')); redirect('account'); }
                q('UPDATE customer_users SET locale = ? WHERE id = ?', [$loc, $u['id']]);
                if (isset($_POST['theme'])) theme_set((string)$_POST['theme']);
                if ($pass !== '') { pwc_store((int)$u['id'], $pass); login_log((int)$u['id'], (string)$u['email'], 'pw_changed'); }   // R97-167: also lifts "must change"
                $_SESSION['locale'] = $loc; locale($loc);
                flash('good', t('a.saved'));
                redirect('account');
        }
    } catch (Throwable $ex) {
        if (getenv('CP_DEBUG_TRACE')) @file_put_contents(__DIR__ . '/storage/gate_debug.log', date('c') . ' ' . $ex->getMessage() . ' @ ' . $ex->getFile() . ':' . $ex->getLine() . "\n" . $ex->getTraceAsString() . "\n", FILE_APPEND);
        flash('bad', $ex->getMessage() . (!($ex instanceof RuntimeException) && function_exists('is_cp_admin') && is_cp_admin() ? ' — ' . basename($ex->getFile()) . ':' . $ex->getLine() : ''));   // administrators see where a programming error happened
        $keep = [];                                   // stay on the same record (edit forms, tabs)
        foreach (['id', 'project', 'tab', 'd', 'q', 'access', 'customer', 'grole', 'disc', 'status', 'twofa', 'locale', 'login', 'page', 'vessel', 'view', 'week', 'edit', 'iv', 'kind'] as $k) if (isset($_GET[$k])) $keep[$k] = $_GET[$k];
        $keep['_r'] = uniqid();
        redirect($page ?: 'dashboard', $keep);
    }
}

/* -------------------------------------------------------------- GET */
if ($page === 'relock') sec_relock();                                     // R49-001: browser closed and reopened → drop the session (204)
if ($page === 'ping') presence_ping();                                   // presence heartbeat (R24-002): 204 / 401, never a page
$public = ['login', 'twofa', 'privacy'];   // R72-001: privacy policy is public (store listings link to it)
if (!in_array($page, $public, true) && !current_user()) $page = 'login';
if ($page === 'twofa' && !pending_twofa_user()) $page = 'login';
if (in_array($page, $public, true) && $page !== 'privacy' && current_user()) $page = 'dashboard';
if (pwc_must(current_user())) $page = 'password_change'; elseif ($page === 'password_change') $page = 'dashboard';   // R97-167: nothing else until the account has its own password
if (current_user() && lic_locked() && !in_array($page, LIC_OPEN_PAGES, true)) $page = 'license';     // R22-001: no licence, no portal
if (current_user() && function_exists('fin_blocked') && fin_blocked() && in_array($page, FIN_PAGES, true)) { flash('warn', t('fin.blocked')); redirect('dashboard'); }   // R97-086: the QHSE role has no financial pages

if (current_user() && function_exists('payx_only') && payx_only()) payx_gate((string)$page);   // R97-382: the external accountant is stopped here, before the file, export and data routes below
if ($page === 'file') { require_login(); cp_stream_file((int)($_GET['id'] ?? 0)); }
if ($page === 'brlogo') { require_cp_admin(); br_logo_stream((int)($_GET['id'] ?? 0)); }
if ($page === 'tfile') { require_login(); tk_stream_file((int)($_GET['id'] ?? 0)); }
if ($page === 'permit_file') { require_login(); pmt_stream_file((int)($_GET['id'] ?? 0)); }   // R93-001
if ($page === 'bom_template') { require_staff(); bom_import_template(); }   // R93-006
if ($page === 'avatar') { require_login(); avatar_stream((int)($_GET['id'] ?? 0)); }
if ($page === 'system_budget_audit') { require_staff(); sb_audit_xlsx(); }   // R97-005
if ($page === 'system_budget_export') { require_staff(); if (!sb_can()) { http_response_code(403); exit(t('err.noaccess')); } $xb = sb_get((int)($_GET['id'] ?? 0)); if ($xb && isset($_GET['rev'])) $xb = sb_revision_get($xb, (int)$_GET['rev']); if (!$xb) { http_response_code(404); exit(t('err.notfound')); } sb_export_xlsx($xb); }   // R97-002
if ($page === 'contacts_export') { ex_contacts(ct_filters_from_request($_GET)); }
if ($page === 'web_sales') { require_staff(); redirect(web_sales_home()); }   // R97-027: the menu entry lands on the first tab
if ($page === 'vessels_export') { ex_vessels($_GET); }
if ($page === 'projects_export') { ex_projects($_GET); }
if ($page === 'companies_export') { ex_companies($_GET); }
if ($page === 'users_export') { ex_users($_GET); }
if ($page === 'equipment_export') { eq_export($_GET); }
if ($page === 'fd_import' && !empty($_GET['go']) && !empty($_GET['run'])) { try { fd_import_batch((string)$_GET['run'], !empty($_GET['cv'])); } catch (Throwable $e) { flash('bad', $e->getMessage() . ' — ' . basename($e->getFile()) . ':' . $e->getLine() . ' (fd ' . FD_BUILD . ')'); $_SESSION['fd_jobs'][(string)$_GET['run']]['done'] = true; } }
if ($page === 'issue' && !empty($_GET['no'])) { require_login(); $ii = iss_has() ? one('SELECT id, subproject_id, project_id FROM sp_issues WHERE issue_no = ? AND ' . iss_vis_sql('sp_issues'), [strtoupper(trim((string)$_GET['no']))]) : null; if ($ii) redirect($ii['subproject_id'] ? 'subproject' : 'project', ($ii['subproject_id'] ? ['id' => (int)$ii['subproject_id'], 'tab' => 'issues', 'ist' => ''] : ['id' => (int)$ii['project_id']]), '#iss-' . (int)$ii['id']); flash('bad', t('err.notfound')); redirect('dashboard'); }
if ($page === 'issues_export') { iss_export((int)($_GET['project'] ?? 0), (int)($_GET['sub'] ?? 0) ?: null); }
if ($page === 'eq_contact_search') { eq_contact_search(); }
if ($page === 'deckimg') { wf_deck_stream((int)($_GET['id'] ?? 0)); }
if ($page === 'cost_report') { require_login(); if (!function_exists('bg_can') || !bg_can()) { http_response_code(403); exit(t('err.noaccess')); } $bytes = bg_render_pdf((int)($_GET['project'] ?? 0)); header('Content-Type: application/pdf'); header('Content-Length: ' . strlen($bytes)); header('Content-Disposition: inline; filename="cost-control-' . (int)($_GET['project'] ?? 0) . '.pdf"'); echo $bytes; exit; }
if ($page === 'offer_doc') { require_login(); if (!function_exists('ob_can') || !ob_can()) { http_response_code(403); exit(t('err.noaccess')); } $od = of_load((int)($_GET['id'] ?? 0)); if (!$od) { http_response_code(404); exit('Not found'); } $fmt = ($_GET['fmt'] ?? 'pdf') === 'docx' ? 'docx' : 'pdf'; $bytes = $fmt === 'pdf' ? ob_render_pdf($od) : ob_render_docx($od); header('Content-Type: ' . ($fmt === 'pdf' ? 'application/pdf' : 'application/vnd.openxmlformats-officedocument.wordprocessingml.document')); header('Content-Length: ' . strlen($bytes)); header('Content-Disposition: ' . ($fmt === 'pdf' ? 'inline' : 'attachment') . '; filename="' . rawurlencode($od['offer_no'] . '_' . $od['revision'] . ($od['status'] === 'draft' ? '_draft' : '') . '.' . $fmt) . '"'); echo $bytes; exit; }
if ($page === 'wf_doc') { require_login(); $wfd = wf_get((int)($_GET['id'] ?? 0)); if (!$wfd) { http_response_code(404); exit('Not found'); } $fmt = ($_GET['fmt'] ?? 'pdf') === 'docx' ? 'docx' : 'pdf'; $bytes = $fmt === 'pdf' ? wf_render_pdf($wfd) : wf_render_docx($wfd); header('Content-Type: ' . ($fmt === 'pdf' ? 'application/pdf' : 'application/vnd.openxmlformats-officedocument.wordprocessingml.document')); header('Content-Disposition: ' . ($fmt === 'pdf' ? 'inline' : 'attachment') . '; filename="' . $wfd['doc_no'] . '_preview.' . $fmt . '"'); header('Content-Length: ' . strlen($bytes)); echo $bytes; exit; }
if ($page === 'proforma_pdf') { require_staff(); pi_pdf_download((int)($_GET['id'] ?? 0)); }
if ($page === 'production_sub_pdf') { ps_pdf_download(['status' => (string)($_GET['status'] ?? 'open'), 'supplier' => (string)($_GET['supplier'] ?? ''), 'pm' => (int)($_GET['pm'] ?? 0), 'vessel' => (int)($_GET['vessel'] ?? 0), 'q' => trim((string)($_GET['q'] ?? ''))]); }
if ($page === 'production_pdf') { require_staff(); pd_pdf_download((int)($_GET['id'] ?? 0)); }
if ($page === 'equipment_doc') { eq_doc_download((int)($_GET['id'] ?? 0), (string)($_GET['fmt'] ?? 'pdf')); }
if ($page === 'planning_export') { pl_export((int)($_GET['year'] ?? date('Y'))); }
if ($page === 'hr_export') { require_staff(); hr_export((int)($_GET['year'] ?? date('Y'))); }   // R51-001
if ($page === 'plan_items') {                                                                   // HTML fragment for the planning editor (R26-001)
    require_staff(); $items = pl_open_items((int)($_GET['project'] ?? 0) ?: null, (int)($_GET['sub'] ?? 0) ?: null);
    header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store');
    if (!$items) { echo '<p class="hint">' . tt('pl.no_open_items') . '</p>'; exit; }
    echo '<ul class="pl-items">'; foreach ($items as $it) echo '<li>' . ($it['kind'] === 'isr' ? '🔍' : '📋') . ' <a href="' . $it['url'] . '">' . e($it['ref']) . '</a> <span class="hint">' . e(fmt_date($it['date'])) . '</span> — ' . e(mb_substr($it['text'], 0, 220)) . (!empty($it['risk']) && $it['risk'] !== 'none' ? ' ' . isr_risk_pill($it['risk']) : '') . '</li>'; echo '</ul>'; exit;
}
if ($page === 'customers_export') { ex_customers($_GET); }
if ($page === 'kbfile') { kb_stream_file((int)($_GET['id'] ?? 0)); }
if ($page === 'crfile') { cr_stream_file((int)($_GET['id'] ?? 0)); }
if ($page === 'sbfile') { sb_stream_file((int)($_GET['id'] ?? 0)); }
if ($page === 'rem_state') { require_login(); header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); echo json_encode(function_exists('rem_can') && rem_can() ? rem_state((int) current_user()['id']) : []); exit; }   // R97-310
if ($page === 'wl_state') { require_login(); header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); echo json_encode(function_exists('wl_can') && wl_can() ? wl_state(true) : []); exit; }   // R97-194   // R97-190: supporting document of a system budget
if ($page === 'socphoto') { soc_photo_stream((int)($_GET['id'] ?? 0)); }                                                // R63-001                                                    // R59-001
if ($page === 'nf_open') { require_login(); nf_open((int)($_GET['id'] ?? 0)); }

if (in_array($page, ['offers', 'offer', 'offer_edit', 'admin_offer_statuses'], true) && function_exists('of_visible')) { require_login(); of_require(); }   // R31-006
if (function_exists('hr_only')) hr_gate($page);
if (function_exists('emp_only')) emp_gate($page);
if (function_exists('pa_only')) pa_gate($page);                                                   // R75-005: assistant scope → address book + vessels                                                 // R54-001: employee scope → My leave only
if ($page === 'hr_doc') { require_staff(); hr_doc_stream((int)($_GET['id'] ?? 0)); }
if ($page === 'hr_people_template') { require_staff(); hr_people_template(); }   // R54-002
if ($page === 'hr_pdoc') { require_staff(); hr_pdoc_stream((int)($_GET['id'] ?? 0)); }      // R56-001
if ($page === 'hra_doc') { require_staff(); hra_doc_stream((int)($_GET['id'] ?? 0)); }       // R67-001                                                   // R51-001: HR scope → Planning only
if ($page === 'portal_newsletters') redirect('newsletters', ['kind' => 'portal']);   // R97-457: portal issues are written and followed under Web Sales > Newsletters
flt_apply($page);                                                                               // R29-008: remembered list filters
if ($page === 'vessel' && function_exists('vm_has') && vm_has() && ($mi = scalar('SELECT merged_into FROM vessels WHERE id = ?', [(int)($_GET['id'] ?? 0)]))) redirect('vessel', ['id' => vm_resolve((int)$mi)] + array_diff_key($_GET, ['p' => 1, 'id' => 1]));   // R30-001: a retired duplicate opens its master
$views = ['crm', 'crm_opp', 'crm_account', /* R97-403 */ 'greetings', /* R97-403 */ 'payroll', /* R97-382 */ 'ergani', /* R97-379 */ 'lot_json', /* R97-370 */ 'transport_request', /* R97-411 */ 'drivers', 'my_run', /* R97-358 */ 'hsr_list', 'hsr_doc', /* R97-346 */ 'project_dash', /* R97-344 */ 'acd_list', 'acd_doc', /* R97-341 */ 'sup_notes', /* R97-334 */ 'it_help', /* R97-328 */ 'isms_inc', /* R97-325 */ 'hr_onboarding', /* R97-321 */ 'login','twofa','password_change','privacy','dashboard','vessels','projects','pipeline','report_fin','collections','statement','inventory','inventory_item','stock_reservations','po_delivery_check','inventory_import','assets_import','inv_equipment','inv_equipment_unit','inv_equipment_import','inv_equipment_holders','inv_ppe', /* R97-389 */'admin_app_check','reminders','eq_services','project_tools','suppliers','admin_procurement','requisitions','requisition','prq_items','bom','purchase_orders','purchase_order','delivery_notes','delivery_note','dn_forward','warehouse_stock','warehouse_ready','payables','payable','suppliers_import','documents','reports','cyber','support','account',
          'subproject','drawings','overlay','weekly','monthly','project_ms','report_sp','system_budgets','system_budget','system_budget_import','system_budget_bom','system_budget_convert','system_budget_feed','system_budget_checks','system_budget_proc','system_budgets_proc','companies_yards','sign_onsite',
          'project_new','subproject_new','project_edit','subproject_edit','vessel_new','vessel_edit','vessels_import','marine_intel','newsletters','newsletter','hr_newsletters','news', /* R97-456 */ 'import',
          'admin_health','admin_numbering','admin_offer_classes','proformas','proforma','cashflow','report_cf','eng_requests','admin_engineering','admin_ai','admin_hr','hr_person','hr_messages','rcr_offer_review','hr_dashboard','hr_jds','hr_jd','my_jd','my_equipment','inout','admin_trash','file_remove','wellness','admin_push', 'my_approvals','hr_equipment','eq_prepare','process_flow','my_leave','hr_requests','isms','isms_rec','isms_report','mcs','qhse','qhse_lib','data_doubles','hr_tests','hr_test','hr_test_take','hr_test_result','hra','hra_flow','production','production_order','production_edit','admin_systems','admin_users','admin_roles','admin_log','settings','approvals','approval','timesheets','timesheet','timesheet_edit','manhours','report_ts','admin_disciplines','admin_about','tickets','permits','permit_edit','ticket','ticket_edit','vessel','report_vessel','offers','offer','offer_edit','weekly_vessel','report_weekly','fsr','fsr_edit','fsr_list','fsr_sn','isr','isr_edit','isr_list','jo','jo_edit','jo_list','joborders','contacts','contact','contact_edit','companies','admin_offer_statuses','notifications','admin_customers','manual','kb','kb_q','requests','request','hr_leaves','hr_training','hr_eval','hr_targets','community','license','tasks','task_edit','admin_task_kinds','admin_file_kinds','admin_calendars','admin_branches','planning','equipment','equipment_view','equipment_edit','fd_import','admin_issue_cats','admin_vessel_merge','rs','rs_edit','wf','vessel_decks','admin_email_templates','admin_rate_cards','admin_offer_texts','cost_control','work','myworks','workload','acc_register','acc_reports','acc_report','acc_vessel','dn_invoicing','fsr_ext','kpis','risks','admin_kpis','report_kpi','sales','report_sales','admin_sales', 'fc', 'fc_edit', 'utilization', 'contacts_json', 'organisations', 'rcr_dashboard', 'rcr_vacancy', 'rcr_event', 'rcr_application', 'rcr_sets', 'rcr_cv', 'rcr_settings', 'admin_website', 'web_inbox', 'web_stats', 'invoice_new'];
$view  = in_array($page, $views, true) ? $page : '404'; if ($view === '404' && $page !== '404' && function_exists('sm_flag')) sm_flag('page');   // R97-388
if (in_array($view, ['subproject_new', 'project_edit', 'subproject_edit'], true)) $view = 'project_new';   // one file, four modes
if (in_array($view, ['vessel_new', 'vessel_edit'], true)) $view = 'vessel_form';
if ($view === 'fsr') $view = 'fsr_view';
if ($view === 'isr') $view = 'isr_view';
if ($view === 'fc') $view = 'fc_view';   // R77-001
if ($view === 'jo') $view = 'jo_view';
if ($view === 'timesheet') $view = 'timesheet_view';
if ($view === 'vessel') $view = 'vessel_view';
if ($view === 'rs') $view = 'rs_view';
if ($view === 'wf') $view = 'wf_view';
if ($page === 'joborders') $view = 'jo_list';
if ($page === 'settings') {                                        // ?p=settings[&tab=systems|roles|users|log]
    $view = ['numbering' => 'admin_numbering', 'offer_classes' => 'admin_offer_classes', 'systems' => 'admin_systems', 'roles' => 'admin_roles', 'users' => 'admin_users', 'log' => 'admin_log', 'disciplines' => 'admin_disciplines', 'offer_statuses' => (function_exists('of_visible') && !of_visible() ? 'account' : 'admin_offer_statuses'), 'customers' => 'admin_customers', 'about' => 'admin_about', 'import' => 'import', 'license' => 'license', 'task_kinds' => 'admin_task_kinds', 'file_kinds' => 'admin_file_kinds', 'calendars' => 'admin_calendars', 'branches' => 'admin_branches', 'email_templates' => 'admin_email_templates', 'rate_cards' => 'admin_rate_cards', 'offer_texts' => 'admin_offer_texts', 'kpis' => 'admin_kpis', 'sales' => 'admin_sales', 'website' => 'admin_website'][(string)($_GET['tab'] ?? '')] ?? 'account';
}
require __DIR__ . '/views/' . $view . '.php';
