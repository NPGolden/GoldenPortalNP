<?php
/**
 * Notifications — what changed that each user has not seen yet.        GAS-CP-R18-002
 *
 * Nothing in the portal writes notifications directly: a sweep (at most
 * once a minute, on any page load) reads the event tables the modules
 * already keep (ticket_events, jo_events, fsr_events, ts_events,
 * offer_events, oa_comments, …) past a per-source cursor and turns every
 * new row into one notification per person who should see it. The
 * person who caused the change never gets one. One unread entry per
 * object per person: a second event on the same ticket replaces the
 * earlier unread entry instead of adding to the pile.
 *
 * Groups follow the menu: fleet · work · commercial · library.
 *
 *   nf_has()                 tables present (after migrate_cp_r18_notifications.sql)
 *   nf_sweep()               derive new notifications (throttled, locked)
 *   nf_counts()              ['fleet' => n, …, 'total' => n] unread for the signed-in user
 *   nf_list($grp, $unread, $limit)   rows for the page / the bell
 *   nf_read($ids) / nf_read_all($grp)
 *   nf_label($row)           the event label in the user's language
 *   nf_bell_html($active)    top-bar bell with counter and drop-down
 */
declare(strict_types=1);

function nf_has(): bool {
    static $has = null;
    if ($has === null) { try { $has = (bool) scalar("SHOW TABLES LIKE 'notifications'"); } catch (Throwable $e) { $has = false; } }
    return $has;
}
function nf_groups(): array {
    return ['fleet' => t('nav.g_fleet'), 'work' => t('nav.g_work'), 'commercial' => t('nav.g_commercial'), 'hr' => t('nav.g_hr'), 'library' => t('nav.g_library')];   // R92-005: HR group
}
const NF_GROUP_OF = ['rc' => 'hr', 'wkp' => 'work', 'tk' => 'work', 'wf' => 'work', 'jo' => 'work', 'fsr' => 'work', 'isr' => 'work', 'ts' => 'work', 'of' => 'commercial', 'oa' => 'commercial', 'ctn' => 'commercial',
                     'cls' => 'fleet', 'drw' => 'fleet', 'spn' => 'fleet', 'spc' => 'fleet', 'doc' => 'library', 'td' => 'work', 'lic' => 'library', 'mt' => 'work', 'bg' => 'fleet', 'wp' => 'work', 'sec' => 'library', 'acc' => 'commercial', 'pd' => 'work', 'pi' => 'commercial', 'eng' => 'work', 'hrq' => 'hr', 'hrm' => 'hr', 'crq' => 'library', 'soc' => 'work', 'hrt' => 'hr', 'hrev' => 'hr', 'hra' => 'hr', 'hrs' => 'hr', 'ism' => 'work'];

/* ------------------------------------------------------------ sweep */

/** Run the sweep if the last one is older than $every seconds. Safe to call on every page. */
/** R97-044: is a sweep due? One small query — the page asks this instead of running the sweep while the user waits. */
function nf_sweep_due(int $every = 60): bool {
    if (!nf_has()) return false;
    try { $run = one('SELECT run_at FROM nf_cursor WHERE source = ?', ['_meta']); return !($run && $run['run_at'] && tz_age((string)$run['run_at']) < $every); } catch (Throwable $e) { return false; }
}
/** R97-044: can this server send the page to the browser first and keep working afterwards? (PHP-FPM / LiteSpeed) */
function nf_can_detach(): bool { return function_exists('fastcgi_finish_request') || function_exists('litespeed_finish_request'); }
/** R97-044: the sweep, run after the page has reached the browser (shutdown function) or from the background call ?p=bg.
 *  The session is released first, so the user's next click is not held back while feeds are read or e-mails are sent. */
function nf_sweep_detached(): void {
    try {
        if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
        if (function_exists('fastcgi_finish_request')) fastcgi_finish_request(); elseif (function_exists('litespeed_finish_request')) litespeed_finish_request();
        $GLOBALS['nf_mode'] = (function_exists('fastcgi_finish_request') || function_exists('litespeed_finish_request')) ? 'after the page' : 'background call';
        ignore_user_abort(true); @set_time_limit(120);
        nf_sweep();
        if (function_exists('pn_tick_due') && pn_tick_due()) pn_tick();   // R97-196: without the clock job the pushes ride on the page views
    } catch (Throwable $e) { error_log('[nf] ' . $e->getMessage()); }
}
function nf_sweep(int $every = 60, bool $force = false): int {
    if (!nf_has()) return 0;
    try {
        $run = one('SELECT run_at FROM nf_cursor WHERE source = ?', ['_meta']);
        if (!$force && $run && $run['run_at'] && tz_age((string)$run['run_at']) < $every) return 0;   // R97-044: zone-safe — before, the stored UTC time was read as local time and the sweep ran on every page
        if (!scalar("SELECT GET_LOCK('nf_sweep', 0)")) return 0;
        $n = 0; $tS = microtime(true); $GLOBALS['cp_jobs'] = [];
        try {
            q('INSERT INTO nf_cursor (source, last_id, run_at) VALUES (?, 0, NOW()) ON DUPLICATE KEY UPDATE run_at = NOW()', ['_meta']);   // R97-046: stamped at the start too — a long sweep is not asked for again by the next page
            if (function_exists('perf_release_note')) { try { perf_release_note(); } catch (Throwable $e) {} }
            // R97-046: every job is timed and its result kept (Settings › System health › Background jobs)
            $n += nf_job('notifications', function () { $c = 0;
                foreach (['ticket_events', 'ticket_comments', 'jo_events', 'fsr_events', 'isr_events', 'ts_events', 'offer_events', 'oa_comments', 'owner_approvals',
                          'class_submittals', 'drawing_requests', 'sp_notes', 'sp_comments', 'documents', 'contact_notes'] as $src) {
                    $fn = 'nf_src_' . $src;
                    try { if (function_exists($fn)) $c += nf_run_source($src, $fn); } catch (Throwable $e) { /* a module not installed on this portal: skip its source */ }
                } return $c; });
            $n += nf_job('task_reminders', fn() => function_exists('td_remind') ? td_remind() : 0);                 // R22-002
            $n += nf_job('permit_expiry', fn() => function_exists('pmt_remind') ? pmt_remind() : 0);                // R93-001
            nf_job('licence', function () { if (function_exists('lic_notify')) lic_notify(); });                     // R22-001
            $n += nf_job('hr_assistant', function () { if (!function_exists('hra_remind')) return 0; $c = hra_remind(); hra_purge(); return $c; });   // R67-001
            nf_job('recruiting_retention', function () { if (function_exists('rcr_has') && rcr_has() && (string) cp_setting('rc_retention_last', '') < date('Y-m-d')) { cp_setting_set('rc_retention_last', date('Y-m-d')); rcr_retention_run(); } });   // R91-002: once a day
            nf_job('website_statistics', function () { if (function_exists('ws_sweep')) ws_sweep(); });              // R95-001 (15 min)
            nf_job('contacts_once', function () { if (function_exists('ct_autocat') && function_exists('cp_setting') && cp_setting('ct_autocat_done', '') !== '1') { cp_setting_set('ct_autocat_done', '1'); cp_setting_set('ct_autocat_n', (string) ct_autocat()); } if (function_exists('ct_subscribe_all') && function_exists('cp_setting') && cp_setting('ct_suball_done', '') !== '1') { cp_setting_set('ct_suball_done', '1'); cp_setting_set('ct_suball_n', (string) ct_subscribe_all()); } });   // R97-040 / R97-042: one-time jobs
            nf_job('doc-links', fn() => function_exists('dl_sweep') ? dl_sweep() : 0);                                // R97-058: reminders for acceptance links
            nf_job('hr-assessments', fn() => function_exists('hrs_sweep') ? hrs_sweep() : 0);                       // R97-063: campaigns start, remind and close on their dates
            nf_job('hr-leavers', function () { if (!function_exists('hr_leavers_reconcile') || (string) cp_setting('hr_lv_day', '') === date('Y-m-d')) return 0; cp_setting_set('hr_lv_day', date('Y-m-d')); return count(hr_leavers_reconcile()); });   // R97-123: once a day — a card that says employed after the employment ended is put right
            $n += nf_job('hr-equipment', function () { if (!function_exists('hre_sweep') || (string) cp_setting('hre_day', '') === date('Y-m-d')) return 0; cp_setting_set('hre_day', date('Y-m-d')); return hre_sweep(); });   // R97-124: lists not accepted after 3 days
            $n += nf_job('hr-year', fn() => function_exists('hry_sweep') ? hry_sweep() : 0);                       // R97-122: steps of the HR year that are due or late, weekly e-mail
            nf_job('qh-suppliers', function () { if (!function_exists('qh_supplier_sweep') || (string) cp_setting('qh_sup_day', '') === date('Y-m-d')) return 0; cp_setting_set('qh_sup_day', date('Y-m-d')); return qh_supplier_sweep(); });   // R97-125: a new supplier gets its initial evaluation
            nf_job('wellness', fn() => function_exists('wl2_sweep') ? wl2_sweep() : 0);   // R97-293: rest, travel, weather, leave nudge, mood follow-up
            nf_job('project-tools', fn() => function_exists('ptl_sweep') ? ptl_sweep() : 0);   // R97-291: tools not taken back at the end of the day, tools left on a finished project
            nf_job('eqp-cal', function () { if (!function_exists('eqp_cal_sweep') || (string) cp_setting('eqp_cal_day', '') === date('Y-m-d')) return 0; cp_setting_set('eqp_cal_day', date('Y-m-d')); return eqp_cal_sweep(); });   // R97-290: the holder of an instrument hears when its calibration is due
            nf_job('hr-onboarding', fn() => function_exists('hro_sweep') ? hro_sweep() : 0);   // R97-321: checklist lines read again; lines past their date told once
            nf_job('eq-services', fn() => function_exists('eqs_sweep') ? eqs_sweep() : 0);   // R97-311: annual services that come due or are late, agreements that end
            nf_job('isms', fn() => function_exists('ism_sweep') ? ism_sweep() : 0);                                  // R97-080: due and review dates of the ISMS registers
            $n += nf_job('kpi-snapshot', fn() => function_exists('kpi_snapshot_monthly') ? kpi_snapshot_monthly(true) : 0);   // R97-469: the snapshot of the month — here, no longer while the first dashboard of the month is drawn
            nf_job('kpi-cockpit', fn() => function_exists('kpi_cockpit_refresh') ? kpi_cockpit_refresh() : 0);       // R97-056: dashboard KPI block renewed here, not while a page is drawn
            nf_job('sub-order', function () { if (function_exists('sp_reorder_all') && (string) cp_setting('sp_order_v1', '') === '') { cp_setting_set('sp_order_v1', date('Y-m-d H:i')); sp_reorder_all(); } });   // R97-053: once
            nf_job('kyma-mark', function () { if (function_exists('kym_auto_on') && kym_auto_on() && time() - (int) cp_setting('kym_auto_at', '0') >= 3600) { cp_setting_set('kym_auto_at', (string) time()); kym_auto_mark(); } });   // R97-054: once an hour
            nf_job('org-roles', function () { if (function_exists('co_tidy_other') && time() - (int) cp_setting('co_tidy_at', '0') >= 3600) { cp_setting_set('co_tidy_at', (string) time()); co_tidy_other(); } });   // R97-052: once an hour
            nf_job('newsletters', function () { if (function_exists('nl_sweep')) nl_sweep(); });                     // R97-039: one small batch per sweep
            nf_job('news_feeds', function () { if (function_exists('mi_sweep')) mi_sweep(); });                      // R97-027: one feed per sweep
            $n += nf_job('ts-daily', fn() => function_exists('tsd_sweep') ? tsd_sweep() : 0);   // R97-439: who has no submitted timesheet for his working days — once a day, at the hour set
            $n += nf_job('community', fn() => function_exists('soc_tick') ? soc_tick(true) : 0);   // R97-449: morning celebrations and the Monday digest — here from 07:00, no longer while the first dashboard of the day is drawn
            nf_job('nf-scope', 'nf_scope_daily');   // R97-328: once a day
            nf_job('health_report', function () { if (function_exists('dh_maybe')) dh_maybe(); });                   // R97-045
            if (function_exists('perf_jobs_save')) perf_jobs_save((microtime(true) - $tS) * 1000, (string)($GLOBALS['nf_mode'] ?? 'page'));
            q('INSERT INTO nf_cursor (source, last_id, run_at) VALUES (?, 0, NOW()) ON DUPLICATE KEY UPDATE run_at = NOW()', ['_meta']);
            if (random_int(1, 40) === 1) nf_prune();                         // seen entries older than 90 days, now and then
        } finally { scalar("SELECT RELEASE_LOCK('nf_sweep')"); }
        return $n;
    } catch (Throwable $e) { return 0; }
}
/** Fetch rows past the cursor (first run on a source starts from "now"). */
function nf_run_source(string $src, callable $fn, int $batch = 400): int {
    $cur = one('SELECT last_id FROM nf_cursor WHERE source = ?', [$src]);
    if (!$cur) { q('INSERT IGNORE INTO nf_cursor (source, last_id) SELECT ?, COALESCE(MAX(id), 0) FROM ' . $src, [$src]); return 0; }
    $rows = all("SELECT * FROM {$src} WHERE id > ? ORDER BY id LIMIT {$batch}", [(int)$cur['last_id']]);
    if (!$rows) return 0;
    $n = $fn($rows);
    q('UPDATE nf_cursor SET last_id = ? WHERE source = ?', [(int) end($rows)['id'], $src]);
    return $n;
}

/* --------------------------------------------------------- recipients */

function nf_admins(): array {
    static $a = null;
    if ($a === null) $a = array_map('intval', array_column(all("SELECT id FROM customer_users WHERE role = 'admin' AND is_active = 1"), 'id'));
    return $a;
}
/** Staff who follow a project: its PM and every administrator. */
function nf_project_staff(int $pid): array {
    static $c = [];
    if (!isset($c[$pid])) {
        $pm = $pid ? (int) scalar('SELECT pm_user_id FROM projects WHERE id = ?', [$pid]) : 0;
        $c[$pid] = array_values(array_unique(array_filter(array_merge(nf_admins(), [$pm]))));
    }
    return $c[$pid];
}
/** Active customer users of one customer. */
function nf_customer_users(int $cid): array {
    static $c = [];
    if (!$cid) return [];
    if (!isset($c[$cid])) $c[$cid] = array_map('intval', array_column(all("SELECT id FROM customer_users WHERE role = 'customer' AND is_active = 1 AND customer_id = ?", [$cid]), 'id'));
    return $c[$cid];
}
function nf_project(int $pid): ?array {
    static $c = [];
    if (!array_key_exists($pid, $c)) $c[$pid] = $pid ? one('SELECT p.id, p.customer_id, p.pm_user_id, p.name, p.erp_code, p.project_code FROM projects p WHERE p.id = ?', [$pid]) : null;
    return $c[$pid];
}
function nf_subproject(int $sid): ?array {
    static $c = [];
    if (!array_key_exists($sid, $c)) $c[$sid] = $sid ? one('SELECT s.id, s.name, s.code, s.project_id, p.customer_id, p.project_code FROM subprojects s JOIN projects p ON p.id = s.project_id WHERE s.id = ?', [$sid]) : null;
    return $c[$sid];
}
/** Everybody around a project: staff always, the owner's users when the change is visible to them. */
function nf_people(int $pid, bool $external, array $extra = []): array {
    $p = nf_project($pid);
    $ids = array_merge(nf_project_staff($pid), $extra);
    if ($external && $p) $ids = array_merge($ids, nf_customer_users((int)$p['customer_id']));
    return array_values(array_unique(array_filter(array_map('intval', $ids))));
}
function nf_user_name(?int $uid): ?string {
    static $c = [];
    if (!$uid) return null;
    if (!array_key_exists($uid, $c)) $c[$uid] = scalar('SELECT full_name FROM customer_users WHERE id = ?', [$uid]) ?: null;
    return $c[$uid];
}

/* -------------------------------------------------------------- push */

/** One notification per recipient, never to the actor; replaces an unread one on the same object. */
/** A portal link without the language of the person who built it (lang= / setlang=). */
function nf_url_clean(string $url): string { $u = $url; for ($i = 0; $i < 4; $i++) $u = (string) preg_replace('/([?&])(?:set)?lang=[^&#]*(?:&|(?=#)|$)/', '$1', $u); return (string) preg_replace('/[?&](?=#|$)/', '', $u); }
/** R97-294: was this person already told about this (read or not) in the last $days days? For reminders that are due "once". */
function nf_told(int $uid, string $refKey, int $days = 60): bool { try { return (bool) scalar('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND ref_key = ? AND created_at > NOW() - INTERVAL ' . max(1, min(365, $days)) . ' DAY', [$uid, mb_substr($refKey, 0, 60)]); } catch (Throwable $e) { return false; } }
/** R97-294: the people of $uids not yet told about $refKey. */
function nf_untold(array $uids, string $refKey, int $days = 60): array { return array_values(array_filter(array_map('intval', $uids), fn($u) => $u > 0 && !nf_told($u, $refKey, $days))); }
/* ---- R97-328: a notification reaches only a person who may open what it points to ---- */
function nf_user_scope(int $uid): array { static $c = []; if (!isset($c[$uid])) { try { $r = one("SELECT cu.role, COALESCE(r.scope, '') AS scope FROM customer_users cu LEFT JOIN staff_roles r ON r.id = cu.staff_role_id WHERE cu.id = ?", [$uid]); } catch (Throwable $e) { $r = null; } $c[$uid] = $r ?: ['role' => '', 'scope' => '']; } return $c[$uid]; }
function nf_page_of(string $url): string { return preg_match('/[?&]p=([a-z0-9_]+)/', $url, $m) ? $m[1] : ''; }
/** Work notices that a person with a limited role receives because the work is his own and he opens it in the apps
 *  (a delivery note to receive, tools handed out, a service report, a ticket or task assigned, a timesheet). */
const NF_APP_PAGES = ['delivery_note', 'project_tools', 'fsr', 'fsr_sn', 'isr', 'jo', 'ticket', 'timesheet', 'work', 'wf', 'tasks', 'request', 'permit_edit', 'inv_equipment_unit', 'equipment_view'];
/** The rule, by the scope of the staff role of the receiver (customers and administrators are not limited by a role):
 *  - IT department: only pages of its own scope (employee pages, IT & Cybersecurity, IT register, IT tickets);
 *  - employee scope: the pages of its own scope and the work notices above; HR (planning) and assistant scopes: the pages of their own scope;
 *  - full and owner scopes: everything their role opens (offers keep their own rule, of_users()). */
function nf_may_open(int $uid, string $kind, string $url): bool {
    $p = nf_user_scope($uid); if ($p['role'] !== 'staff') return true;
    $page = nf_page_of($url); if ($page === '' || $page === 'dashboard') return true;   // the start page: general notices (a celebration of the day), nothing of a department
    switch ($p['scope']) {
        case 'it':        return in_array($page, EMP_PAGES, true) || in_array($page, IT_PAGES, true);
        case 'employee':  return in_array($page, EMP_PAGES, true) || in_array($page, NF_APP_PAGES, true);
        case 'hr':        return in_array($page, HR_PAGES, true);
        case 'assistant': return in_array($page, PA_PAGES, true);
        case 'payx':      return defined('PAYX_PAGES') && in_array($page, PAYX_PAGES, true);   // R97-382: the external accountant
        default:          return true;
    }
}
/* ---- R97-354: notices of a department reach the accounts that hold its module ----
 * A notice sent to several people at once about offers, proformas, accounting, purchasing, stock, production or budgets is kept from a
 * staff account that holds none of the modules of that subject. Never kept back: a notice addressed to one person (his own leave, his
 * shift, his task, an answer to his request), every HR, planning, security, reminder and community notice, the technical work notices
 * (tickets, service reports, timesheets, drawings), and everything for administrators and the management. */
const NF_NEED = [
    'of' => ['sales', 'accounting', 'pm'], 'pi' => ['sales', 'accounting', 'pm'], 'ctn' => ['sales', 'accounting', 'pm'], 'col' => ['sales', 'accounting'],
    'oa' => ['pm', 'sales', 'works'], 'acc' => ['accounting', 'sales', 'pm'],
    'bg' => ['pm', 'sales', 'accounting', 'procurement'], 'sb' => ['pm', 'sales', 'accounting', 'procurement'], 'kpi' => ['pm', 'sales', 'accounting'],
    'work:si_mgmt' => ['accounting'], 'work:si_request' => ['accounting'], 'work:stock' => ['procurement', 'warehouse'], 'work:prq_rsv' => ['procurement', 'warehouse'], 'work:po_dcheck' => ['procurement', 'warehouse', 'accounting'],
    'stk' => ['procurement', 'warehouse'], 'pd' => ['production', 'pm', 'procurement', 'accounting'],
];
/** The modules of an account: ['all' => bool (administrator, management, customer — not limited), 'mods' => ['sales' => 1, …]]. */
function nf_user_mods(int $uid): array {
    static $c = []; if (isset($c[$uid])) return $c[$uid];
    try { $r = one("SELECT cu.*, LOWER(TRIM(COALESCE(r.name, ''))) AS role_name, COALESCE(r.scope, '') AS role_scope FROM customer_users cu LEFT JOIN staff_roles r ON r.id = cu.staff_role_id WHERE cu.id = ?", [$uid]); } catch (Throwable $e) { $r = null; }
    if (!$r || $r['role'] !== 'staff') return $c[$uid] = ['all' => true, 'mods' => []];
    if (!empty($r['can_management']) || $r['role_scope'] === 'owner' || in_array($r['role_name'], ['ceo', 'coo', 'general manager', 'managing director'], true)) return $c[$uid] = ['all' => true, 'mods' => []];
    $m = []; foreach (['sales' => ['can_sales'], 'accounting' => ['is_accounting', 'can_accounting', 'can_cashflow'], 'procurement' => ['can_procurement'], 'warehouse' => ['can_warehouse'], 'production' => ['is_production'], 'works' => ['can_works']] as $k => $cols) foreach ($cols as $col) if (!empty($r[$col])) $m[$k] = 1;
    try { if (str_contains($r['role_name'], 'project') || scalar("SELECT COUNT(*) FROM projects WHERE pm_user_id = ?", [$uid])) $m['pm'] = 1; } catch (Throwable $e) {}
    return $c[$uid] = ['all' => false, 'mods' => $m];
}
/** Is the document behind the notice his own — the offer or proforma he made or must follow up, the production order he made or manages? Read from the reference of the notice. */
function nf_own_doc(int $uid, string $refKey): bool {
    if (!preg_match('/^(of|pi|pd):(\d+)(:|$)/', $refKey, $m)) return false; $id = (int)$m[2];
    try {
        if ($m[1] === 'of') return (bool) scalar('SELECT COUNT(*) FROM offers WHERE id = ? AND (created_by = ? OR decided_by = ? OR next_action_user_id = ?)', [$id, $uid, $uid, $uid]);
        if ($m[1] === 'pi') return (bool) scalar('SELECT COUNT(*) FROM proformas WHERE id = ? AND created_by = ?', [$id, $uid]);
        return (bool) scalar('SELECT COUNT(*) FROM production_orders WHERE id = ? AND (created_by = ? OR manager_user_id = ?)', [$id, $uid, $uid]);
    } catch (Throwable $e) { return true; }   // when it cannot be read, the notice is delivered
}
/** R97-390 — a person of the IT department who keeps a general staff role. Of the notices sent to several people he receives those of his own pages and of IT;
 *  a requisition or a purchase order only when it is his own or belongs to a sub-project open for IT purchases. Administrators and the management are not limited;
 *  a notice addressed to him alone always arrives. (An account whose role has the scope "it" is already limited by nf_may_open.) */
function nf_it_member(int $uid): bool { static $c = []; if (!isset($c[$uid])) $c[$uid] = function_exists('it_dept_ids') && in_array($uid, it_dept_ids(), true) && !nf_user_mods($uid)['all']; return $c[$uid]; }
function nf_it_ok(int $uid, string $url): bool {
    $page = nf_page_of($url); if ($page === '' || $page === 'dashboard' || in_array($page, EMP_PAGES, true) || in_array($page, IT_PAGES, true)) return true;
    $id = preg_match('/[?&]id=(\d+)/', $url, $m) ? (int)$m[1] : 0; if (!$id) return false;
    try {
        if ($page === 'requisition') return (bool) scalar('SELECT 1 FROM pr_requests r LEFT JOIN subprojects s ON s.id = r.subproject_id WHERE r.id = ? AND (r.requester_id = ? OR s.it_purchase = 1)', [$id, $uid]);
        if ($page === 'purchase_order') return (bool) scalar('SELECT 1 FROM po_orders o LEFT JOIN subprojects s ON s.id = o.subproject_id WHERE o.id = ? AND (o.created_by = ? OR s.it_purchase = 1)', [$id, $uid]);
    } catch (Throwable $e) {}
    return false;
}
/** May this notice, sent to several people, reach this account? */
function nf_module_ok(int $uid, string $kind, string $refKey = ''): bool {
    $need = NF_NEED[$kind] ?? NF_NEED[explode(':', $kind, 2)[0]] ?? null; if ($need === null) return true;
    $u = nf_user_mods($uid); if ($u['all']) return true; foreach ($need as $k) if (isset($u['mods'][$k])) return true;
    return $refKey !== '' && nf_own_doc($uid, $refKey);
}
function nf_scope_daily(): int { if (!function_exists('cp_setting') || cp_setting('nf_scope_day', '') === date('Y-m-d')) return 0; cp_setting_set('nf_scope_day', date('Y-m-d')); $n = nf_purge_forbidden(); if (cp_setting('nf_fix_354', '') !== '1') { cp_setting_set('nf_fix_354', '1'); $n += nf_purge_pipeline(); } return $n; }
/** R97-354, once: the unread pipeline notices (overdue follow-up of an offer, weekly list of subscriptions) that were sent to accounts only because their staff role
 *  has full scope are taken back. Kept: those of the owner of the offer, of administrators, of the management and of the Sales module. Returns the number removed. */
function nf_purge_pipeline(): int {
    if (!nf_has() || !function_exists('pp_managers')) return 0; $keep = pp_managers(); $del = [];
    try { $rows = all("SELECT n.id, n.user_id, n.ref_key FROM notifications n JOIN customer_users cu ON cu.id = n.user_id WHERE cu.role = 'staff' AND n.read_at IS NULL AND (n.ref_key LIKE 'ofu:%' OR n.ref_key LIKE 'rsw:%') ORDER BY n.id DESC LIMIT 20000"); } catch (Throwable $e) { return 0; }
    foreach ($rows as $r) { $uid = (int)$r['user_id']; if (in_array($uid, $keep, true)) continue;
        if (str_starts_with((string)$r['ref_key'], 'ofu:')) { $oid = (int)(explode(':', (string)$r['ref_key'])[1] ?? 0); try { $o = $oid ? one('SELECT next_action_user_id, created_by FROM offers WHERE id = ?', [$oid]) : null; } catch (Throwable $e) { $o = null; } if ($o && ((int)$o['next_action_user_id'] === $uid || (!(int)$o['next_action_user_id'] && (int)$o['created_by'] === $uid))) continue; }
        $del[] = (int)$r['id']; }
    $n = 0; foreach (array_chunk($del, 500) as $ch) { q('DELETE FROM notifications WHERE id IN (' . implode(',', $ch) . ')'); $n += count($ch); } return $n;
}
/** Stored notifications follow the rule too: run daily and whenever the scope of a role changes. Returns the number removed. */
function nf_purge_forbidden(int $limit = 20000): int {
    if (!nf_has()) return 0; $n = 0; $del = [];
    try { $rows = all("SELECT n.id, n.user_id, n.kind, n.url FROM notifications n JOIN customer_users cu ON cu.id = n.user_id JOIN staff_roles r ON r.id = cu.staff_role_id WHERE cu.role = 'staff' AND r.scope IN ('it','employee','hr','assistant','payx') ORDER BY n.id DESC LIMIT " . (int)$limit); } catch (Throwable $e) { return 0; }
    foreach ($rows as $r) if (!nf_may_open((int)$r['user_id'], (string)$r['kind'], (string)$r['url'])) $del[] = (int)$r['id'];
    foreach (array_chunk($del, 500) as $ch) { q('DELETE FROM notifications WHERE id IN (' . implode(',', $ch) . ')'); $n += count($ch); }
    return $n;
}
function nf_push(array $userIds, string $kind, string $refKey, string $title, ?string $body, string $url, ?int $actorId, ?string $actorName, ?string $at = null): int {
    $grp = NF_GROUP_OF[explode(':', $kind, 2)[0]] ?? 'work';
    $title = mb_substr(trim($title), 0, 200); $body = $body !== null ? (mb_substr(trim(preg_replace('/\s+/u', ' ', $body)), 0, 400) ?: null) : null;
    $atNow = $at === null || $at === ''; $at = $at ?: date('Y-m-d H:i:s'); $n = 0;
    $url = nf_url_clean($url);   // R97-243: the link is read by other people — it must not carry the language of the sender
    $many = count(array_unique(array_filter(array_map('intval', $userIds)))) > 1;   // R97-354: a notice for one person is his own; a notice for several follows the modules
    foreach ($userIds as $uid) {
        $uid = (int)$uid;
        if (!$uid || ($actorId && $uid === (int)$actorId)) continue;
        if (!nf_may_open($uid, $kind, $url)) continue;   // R97-328
        if ($many && !nf_module_ok($uid, $kind, $refKey)) continue;   // R97-354
        if ($many && nf_it_member($uid) && !nf_it_ok($uid, $url)) continue;   // R97-390: the IT department is not told the news of other departments
        $ex = one('SELECT id, created_at, title, body FROM notifications WHERE user_id = ? AND read_at IS NULL AND ref_key = ? LIMIT 1', [$uid, $refKey]);
        if ($ex && !$actorId && $atNow && (string)$ex['title'] === $title && (string)($ex['body'] ?? '') === (string)($body ?? '')) continue;   // R97-294: a reminder of the portal itself, repeated word for word while the first is still unread, is not news — no new date, no second push to the phone
        if ($ex) { if (strtotime((string)$ex['created_at']) <= strtotime($at)) q('UPDATE notifications SET grp = ?, kind = ?, title = ?, body = ?, url = ?, actor_id = ?, actor_name = ?, created_at = ? WHERE id = ?', [$grp, $kind, $title, $body, $url, $actorId ?: null, $actorName, $at, $ex['id']]); }   // the newest event wins, whichever source is swept first
        else q('INSERT INTO notifications (user_id, grp, kind, ref_key, title, body, url, actor_id, actor_name, created_at) VALUES (?,?,?,?,?,?,?,?,?,?)', [$uid, $grp, $kind, $refKey, $title, $body, $url, $actorId ?: null, $actorName, $at]);
        if (function_exists('pn_from_nf')) pn_from_nf($uid, $kind, $refKey, $title, $body, $at);   // R97-196: the same news to the phone
        $n++;
    }
    return $n;
}

/* ----------------------------------------------------------- sources */

const NF_TK_SKIP  = ['edited', 'urgent_remind' /* R97-394: the reminder is itself the notice */];
const NF_JO_SKIP  = ['saved'];
const NF_FSR_SKIP = ['saved', 'created'];
const NF_TS_SKIP  = ['saved', 'created'];
const NF_OF_SKIP  = ['edited'];

function nf_ticket(int $id): ?array {
    static $c = [];
    if (!array_key_exists($id, $c)) $c[$id] = one('SELECT t.id, t.ticket_no, t.title, t.customer_id, t.vessel_id, t.project_id, t.created_by, t.assigned_to, ' . (function_exists('itk_has') && itk_has() ? 't.dept' : "'' AS dept") . ', v.customer_id AS v_customer FROM tickets t LEFT JOIN vessels v ON v.id = t.vessel_id WHERE t.id = ?', [$id]);
    return $c[$id];
}
function nf_ticket_people(array $t, bool $external): array {
    if (($t['dept'] ?? '') === 'it') { $team = function_exists('itk_team_ids') ? itk_team_ids() : []; return array_values(array_unique(array_filter(array_merge($team ?: nf_admins(), [(int)$t['assigned_to']], $external ? [(int)$t['created_by']] : []))));  }   // R97-328: an IT ticket — the IT department (the administrators while no account has the IT role), the assignee and the person who opened it; never customers
    $extra = [(int)$t['assigned_to'], (int)$t['created_by']];
    if ($t['project_id']) return nf_people((int)$t['project_id'], $external, $extra);
    $ids = array_merge(nf_admins(), $extra);
    if ($external) $ids = array_merge($ids, nf_customer_users((int)($t['customer_id'] ?: $t['v_customer'])));
    return array_values(array_unique(array_filter($ids)));
}
function nf_src_ticket_events(array $rows): int {
    $n = 0;
    foreach ($rows as $r) {
        if (in_array($r['event'], NF_TK_SKIP, true)) continue;
        $t = nf_ticket((int)$r['ticket_id']); if (!$t) continue;
        $n += nf_push(nf_ticket_people($t, true), 'tk:' . $r['event'], 'tk:' . $t['id'], $t['ticket_no'] . ' · ' . $t['title'], $r['note'], ($t['dept'] ?? '') === 'it' ? url('it_help', ['id' => $t['id']]) : url('ticket', ['id' => $t['id']]), (int)$r['user_id'] ?: null, $r['user_name'], $r['created_at']);
    }
    return $n;
}
function nf_src_ticket_comments(array $rows): int {
    $n = 0;
    foreach ($rows as $r) {
        if ($r['deleted_at']) continue;
        $t = nf_ticket((int)$r['ticket_id']); if (!$t) continue;
        $n += nf_push(nf_ticket_people($t, $r['visibility'] === 'external'), 'tk:comment', 'tk:' . $t['id'], $t['ticket_no'] . ' · ' . $t['title'], $r['body'], ($t['dept'] ?? '') === 'it' ? url('it_help', ['id' => $t['id']]) . '#thread' : url('ticket', ['id' => $t['id']]) . '#comments', (int)$r['user_id'] ?: null, $r['author'], $r['created_at']);
    }
    return $n;
}
function nf_src_jo_events(array $rows): int {
    $n = 0;
    foreach ($rows as $r) {
        if (in_array($r['event'], NF_JO_SKIP, true)) continue;
        $j = one('SELECT id, jo_no, title, project_id, requested_by, approved_by, status FROM job_orders WHERE id = ?', [(int)$r['job_order_id']]); if (!$j) continue;
        $external = $j['status'] !== 'draft';
        $n += nf_push(nf_people((int)$j['project_id'], $external, [(int)$j['requested_by'], (int)$j['approved_by']]), 'jo:' . $r['event'], 'jo:' . $j['id'], $j['jo_no'] . ' · ' . $j['title'], $r['note'], url('jo', ['id' => $j['id']]), (int)$r['user_id'] ?: null, $r['user_name'], $r['created_at']);
    }
    return $n;
}
function nf_src_fsr_events(array $rows): int {
    $n = 0;
    foreach ($rows as $r) {
        if (in_array($r['event'], NF_FSR_SKIP, true)) continue;
        $f = one('SELECT id, report_no, vessel_name, project_id, created_by, submitted_by, status FROM fsr_reports WHERE id = ?', [(int)$r['report_id']]); if (!$f) continue;
        $n += nf_push(nf_people((int)$f['project_id'], $f['status'] !== 'draft', [(int)$f['created_by'], (int)$f['submitted_by']]), 'fsr:' . $r['event'], 'fsr:' . $f['id'], $f['report_no'] . ($f['vessel_name'] ? ' · ' . $f['vessel_name'] : ''), $r['note'], url('fsr', ['id' => $f['id']]), (int)$r['user_id'] ?: null, $r['user_name'], $r['created_at']);
    }
    return $n;
}
/** Inspection reports (R23-003): submitted / issued / reopened; the owner only hears of issued ones. */
function nf_src_isr_events(array $rows): int {
    $n = 0;
    foreach ($rows as $r) {
        if (in_array($r['event'], NF_FSR_SKIP, true)) continue;
        $f = one('SELECT id, report_no, vessel_name, project_id, created_by, submitted_by, status FROM isr_reports WHERE id = ?', [(int)$r['report_id']]); if (!$f) continue;
        $n += nf_push(nf_people((int)$f['project_id'], $r['event'] === 'issued', [(int)$f['created_by'], (int)$f['submitted_by']]), 'isr:' . $r['event'], 'isr:' . $f['id'], $f['report_no'] . ($f['vessel_name'] ? ' · ' . $f['vessel_name'] : ''), $r['note'], url('isr', ['id' => $f['id']]), (int)$r['user_id'] ?: null, $r['user_name'], ($r['created_at'] ?? $r['at'] ?? null));
    }
    return $n;
}
function nf_src_ts_events(array $rows): int {
    $n = 0;
    foreach ($rows as $r) {
        if (in_array($r['event'], NF_TS_SKIP, true)) continue;
        $s = one('SELECT id, ts_no, user_id, user_name, approver_id, approved_by, project_id FROM timesheets WHERE id = ?', [(int)$r['timesheet_id']]); if (!$s) continue;
        $ids = array_merge(nf_admins(), [(int)$s['user_id'], (int)$s['approver_id'], (int)$s['approved_by']]);     // staff only — never the owner
        $n += nf_push(array_unique(array_filter($ids)), 'ts:' . $r['event'], 'ts:' . $s['id'], $s['ts_no'] . ' · ' . $s['user_name'], $r['note'], url('timesheet', ['id' => $s['id']]), (int)$r['user_id'] ?: null, $r['user_name'], $r['created_at']);
    }
    return $n;
}
function nf_src_offer_events(array $rows): int {
    $n = 0;
    foreach ($rows as $r) {
        if (in_array($r['event'], NF_OF_SKIP, true)) continue;
        $o = one('SELECT id, offer_no, revision, title, project_id, created_by, decided_by FROM offers WHERE id = ?', [(int)$r['offer_id']]); if (!$o) continue;
        $n += nf_push(of_users(nf_people((int)$o['project_id'], true, [(int)$o['created_by'], (int)$o['decided_by']])), 'of:' . $r['event'], 'of:' . $o['id'], $o['offer_no'] . ' ' . $o['revision'] . ' · ' . $o['title'], $r['note'], url('offer', ['id' => $o['id']]), (int)$r['user_id'] ?: null, $r['user_name'], $r['created_at']);
    }
    return $n;
}
function nf_approval(int $id): ?array {
    static $c = [];
    if (!array_key_exists($id, $c)) $c[$id] = one('SELECT id, doc_no, revision, title, project_id, subproject_id, status, decided_by FROM owner_approvals WHERE id = ?', [$id]);
    return $c[$id];
}
function nf_src_oa_comments(array $rows): int {
    $n = 0;
    foreach ($rows as $r) {
        if ($r['deleted_at']) continue;
        $a = nf_approval((int)$r['approval_id']); if (!$a) continue;
        $n += nf_push(nf_people((int)$a['project_id'], true, [(int)$a['decided_by']]), 'oa:' . $r['kind'], 'oa:' . $a['id'], $a['doc_no'] . ' ' . $a['revision'] . ' · ' . $a['title'], $r['body'], url('approval', ['id' => $a['id']]), (int)$r['user_id'] ?: null, $r['author'], $r['created_at']);
    }
    return $n;
}
function nf_src_owner_approvals(array $rows): int {
    $n = 0;
    foreach ($rows as $a) {
        $external = $a['status'] !== 'draft';
        $n += nf_push(nf_people((int)$a['project_id'], $external), 'oa:new', 'oa:' . $a['id'], $a['doc_no'] . ' ' . $a['revision'] . ' · ' . $a['title'], null, url('approval', ['id' => $a['id']]), null, null, $a['submitted_at'] ? $a['submitted_at'] . ' 00:00:00' : null);
    }
    return $n;
}
/** Rows that arrive in bulk (imports, drawing lists) are folded into one entry per sub-project per sweep. */
function nf_fold(array $rows, string $kind, string $tab, string $oneTitleCol, string $manyKey): int {
    $by = [];
    foreach ($rows as $r) $by[(int)($r['subproject_id'] ?: 0) . '|' . (int)$r['project_id']][] = $r;
    $n = 0;
    foreach ($by as $k => $grp) {
        [$sid, $pid] = array_map('intval', explode('|', $k));
        $sp = nf_subproject($sid);
        $where = $sp ? trim(($sp['project_code'] ?: '') . ' ' . ($sp['code'] ?: '') . ' · ' . $sp['name'], ' ·') : ((nf_project($pid)['name'] ?? '') ?: '—');
        $url = $sp ? url('subproject', ['id' => $sid, 'tab' => $tab]) : url('projects', ['project' => $pid]);
        $title = count($grp) === 1 ? $where : $where;
        $body = count($grp) === 1 ? (string)$grp[0][$oneTitleCol] : t($manyKey, ['n' => count($grp)]);
        $n += nf_push(nf_people($pid, true), $kind, $kind . ':' . $sid . ':' . $pid, $title, $body, $url, null, null, end($grp)['created_at'] ?? end($grp)['updated_at'] ?? null);
    }
    return $n;
}
function nf_src_class_submittals(array $rows): int { return nf_fold($rows, 'cls:new', 'class', 'title', 'nf.n_class'); }
function nf_src_drawing_requests(array $rows): int { return nf_fold($rows, 'drw:new', 'drawings', 'title', 'nf.n_drawings'); }
function nf_src_sp_notes(array $rows): int {
    $n = 0;
    foreach ($rows as $r) {
        $sp = nf_subproject((int)$r['subproject_id']); if (!$sp) continue;
        $n += nf_push(nf_people((int)$sp['project_id'], $r['visibility'] === 'external', [(int)$r['author_id']]), 'spn:new', 'spn:' . $sp['id'], trim(($sp['project_code'] ?: '') . ' ' . ($sp['code'] ?: '') . ' · ' . $sp['name'], ' ·'), $r['body'], url('subproject', ['id' => $sp['id'], 'tab' => 'weekly']), (int)$r['author_id'] ?: null, nf_user_name((int)$r['author_id']), $r['created_at']);
    }
    return $n;
}
function nf_src_sp_comments(array $rows): int {
    $n = 0;
    foreach ($rows as $r) {
        if ($r['deleted_at']) continue;
        $sp = nf_subproject((int)$r['subproject_id']); if (!$sp) continue;
        $n += nf_push(nf_people((int)$sp['project_id'], $r['visibility'] === 'external', [(int)$r['author_id']]), 'spc:new', 'spc:' . $sp['id'], trim(($sp['project_code'] ?: '') . ' ' . ($sp['code'] ?: '') . ' · ' . $sp['name'], ' ·'), $r['body'], url('subproject', ['id' => $sp['id'], 'tab' => 'comments']), (int)$r['author_id'] ?: null, nf_user_name((int)$r['author_id']), $r['created_at']);
    }
    return $n;
}
function nf_src_documents(array $rows): int {
    $n = 0;
    foreach ($rows as $d) {
        $ids = array_merge(nf_admins(), nf_customer_users((int)$d['customer_id']), $d['project_id'] ? nf_project_staff((int)$d['project_id']) : []);
        $n += nf_push(array_unique(array_filter($ids)), 'doc:new', 'doc:' . $d['id'], (string)$d['title'], t('d.cat.' . $d['category']), url('documents'), null, null, $d['created_at']);
    }
    return $n;
}
function nf_src_contact_notes(array $rows): int {
    if (!function_exists('ct_has') || !ct_has()) return 0;
    $n = 0;
    foreach ($rows as $r) {
        $c = one('SELECT id, full_name FROM contacts WHERE id = ?' . (function_exists('ct_lock_has') && ct_lock_has() ? ' AND is_locked = 0' : ''), [(int)$r['contact_id']]); if (!$c) continue;   // R97-409: a note on a private contact is not announced
        $n += nf_push(nf_admins(), 'ctn:new', 'ctn:' . $c['id'], (string)$c['full_name'], $r['body'], url('contact', ['id' => $c['id']]), (int)$r['author_id'] ?: null, nf_user_name((int)$r['author_id']), $r['created_at']);
    }
    return $n;
}

/* ------------------------------------------------------------- read */

function nf_counts(): array {
    $z = ['fleet' => 0, 'work' => 0, 'commercial' => 0, 'hr' => 0, 'library' => 0, 'total' => 0];
    $u = current_user(); if (!$u || !nf_has()) return $z;
    foreach (all('SELECT grp, COUNT(*) n FROM notifications WHERE user_id = ? AND read_at IS NULL GROUP BY grp', [(int)$u['id']]) as $r) { $z[$r['grp']] = (int)$r['n']; $z['total'] += (int)$r['n']; }
    return $z;
}
function nf_list(?string $grp = null, bool $unreadOnly = false, int $limit = 50, int $offset = 0): array {
    $u = current_user(); if (!$u || !nf_has()) return [];
    $w = ['user_id = ?']; $b = [(int)$u['id']];
    if ($grp && isset(nf_groups()[$grp])) { $w[] = 'grp = ?'; $b[] = $grp; }
    if ($unreadOnly) $w[] = 'read_at IS NULL';
    return all('SELECT * FROM notifications WHERE ' . implode(' AND ', $w) . " ORDER BY (read_at IS NULL) DESC, created_at DESC, id DESC LIMIT {$limit} OFFSET {$offset}", $b);
}
function nf_count_all(?string $grp = null, bool $unreadOnly = false): int {
    $u = current_user(); if (!$u || !nf_has()) return 0;
    $w = ['user_id = ?']; $b = [(int)$u['id']];
    if ($grp && isset(nf_groups()[$grp])) { $w[] = 'grp = ?'; $b[] = $grp; }
    if ($unreadOnly) $w[] = 'read_at IS NULL';
    return (int) scalar('SELECT COUNT(*) FROM notifications WHERE ' . implode(' AND ', $w), $b);
}
function nf_read(array $ids): void {
    $u = current_user(); if (!$u || !nf_has() || !$ids) return;
    $ids = array_values(array_filter(array_map('intval', $ids)));
    if ($ids) q('UPDATE notifications SET read_at = NOW() WHERE user_id = ? AND read_at IS NULL AND id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', array_merge([(int)$u['id']], $ids));
}
/** Close an open entry for everybody by its ref key (e.g. an administrator unlocked the account).   GAS-CP-R36-001 */
function nf_mark_ref_read(string $refKey): void {
    if (!nf_has()) return;
    q('UPDATE notifications SET read_at = NOW() WHERE read_at IS NULL AND ref_key = ?', [$refKey]);
}
function nf_read_all(?string $grp = null): void {
    $u = current_user(); if (!$u || !nf_has()) return;
    if ($grp && isset(nf_groups()[$grp])) q('UPDATE notifications SET read_at = NOW() WHERE user_id = ? AND read_at IS NULL AND grp = ?', [(int)$u['id'], $grp]);
    else q('UPDATE notifications SET read_at = NOW() WHERE user_id = ? AND read_at IS NULL', [(int)$u['id']]);
}
/** Open one entry: mark it read and go where it points (?p=nf_open&id=). */
function nf_open(int $id): void {
    $u = current_user(); if (!$u) redirect('dashboard');
    $r = nf_has() ? one('SELECT * FROM notifications WHERE id = ? AND user_id = ?', [$id, (int)$u['id']]) : null;
    if (!$r) redirect('notifications');
    nf_read([$id]);
    $url = (string)$r['url'];
    if (!preg_match('#^index\.php\?p=[a-z_]+#', $url)) $url = url('notifications');
    header('Location: ' . $url, true, 303); exit;
}
/** Older read entries are of no use after a while. */
function nf_prune(int $days = 90): void { if (nf_has()) q('DELETE FROM notifications WHERE read_at IS NOT NULL AND read_at < DATE_SUB(NOW(), INTERVAL ? DAY)', [$days]); }

/* ------------------------------------------------------------ labels */

/** Event label in the user's language, from the keys the modules already have. */
function nf_label(array $r): string {
    [$src, $ev] = array_pad(explode(':', (string)$r['kind'], 2), 2, '');
    $tk = ['status_open' => 'tk.ev_reopened', 'status_in_progress' => 'tk.ev_started', 'status_waiting_customer' => 'tk.ev_waiting', 'status_resolved' => 'tk.ev_resolved', 'status_closed' => 'tk.ev_closed'];
    $try = [];
    switch ($src) {
        case 'tk':  $try = [$tk[$ev] ?? ('tk.ev_' . $ev), 'nf.k_comment']; if ($ev === 'comment') $try = ['nf.k_comment']; break;
        case 'jo':  $try = ['jo.ev_' . $ev]; break;
        case 'fsr': $try = ['fsr.ev_' . $ev]; break;
        case 'isr': $try = ['isr.ev_' . $ev]; break;
        case 'ts':  $try = ['ts.ev_' . $ev]; break;
        case 'of':  if (str_starts_with($ev, 'status_') && function_exists('of_status_label')) return t('nf.k_of_status', ['s' => of_status_label(substr($ev, 7))]);
                    $try = ['of.ev_' . $ev, 'of.st_' . $ev]; break;
        case 'oa':  $try = ['nf.k_oa_' . $ev]; break;
        default:    $try = ['nf.k_' . $src . '_' . $ev];
    }
    foreach ($try as $k) { $s = t($k); if ($s !== $k) return $s; }
    return t('nf.k_changed');
}
function nf_source_label(string $kind): string {
    $src = explode(':', $kind, 2)[0];
    $map = ['tk' => 'nav.tickets', 'jo' => 'nav.joborders', 'fsr' => 'nav.reports', 'isr' => 'isr.plural', 'ts' => 'nav.timesheets', 'of' => 'nav.offers', 'oa' => 'nav.approvals', 'ctn' => 'nav.contacts',
            'cls' => 'tab.class', 'drw' => 'tab.drawings', 'spn' => 'tab.weekly', 'spc' => 'tab.comments', 'doc' => 'nav.docs', 'td' => 'td.title', 'lic' => 'lic.title', 'mt' => 'mt.src', 'bg' => 'bg.tab', 'wp' => 'wp.title', 'sec' => 'au.title', 'acc' => 'acc.title', 'pd' => 'pd.title', 'pi' => 'pi.title', 'eng' => 'eng.title', 'hrq' => 'hr.requests', 'hrm' => 'hr.msg_title', 'crq' => 'cr.title', 'soc' => 'soc.title', 'hrt' => 'hr.training', 'hrev' => 'hr.evaluations', 'hra' => 'hra.title'];
    $k = $map[$src] ?? ''; $s = $k ? t($k) : ''; return $s !== $k ? $s : '';
}
/** Amounts in offer notes stay hidden from roles without financial visibility. */
function nf_body(array $r): string {
    $b = (string)($r['body'] ?? '');
    if ($b !== '' && str_starts_with((string)$r['kind'], 'of:') && function_exists('fin_visible') && !fin_visible())      // any figure in an offer note is an amount
        $b = preg_replace(['/\p{Sc}\s?\d[\d\s.,\']*|\d[\d\s.,\']*\s?(k?€|\p{Sc}|EUR|USD|GBP)\b/u', '/\d[\d.,\s\']*\d/u'], fin_masked(), $b);
    return $b;
}
function nf_ago(string $at): string {
    $d = time() - strtotime($at);
    if ($d < 60) return t('nf.ago_now');
    if ($d < 3600) return t('nf.ago_m', ['n' => intdiv($d, 60)]);
    if ($d < 86400) return t('nf.ago_h', ['n' => intdiv($d, 3600)]);
    if ($d < 7 * 86400) return t('nf.ago_d', ['n' => intdiv($d, 86400)]);
    return fmt_date($at);
}
function nf_grp_pill(string $grp): string {
    $tone = ['fleet' => 'navy', 'work' => 'gold', 'commercial' => 'green', 'hr' => 'blue', 'library' => 'mute'][$grp] ?? 'mute';
    return '<span class="pill pill--' . $tone . ' nf-grp nf-grp--' . e($grp) . '">' . e(nf_groups()[$grp] ?? $grp) . '</span>';
}

/* -------------------------------------------------------------- bell */

function nf_bell_html(string $active): string {
    if (!nf_has()) return '';
    $c = nf_counts(); $n = $c['total'];
    $h = '<details class="nfdd"><summary class="nfbell' . ($n ? ' has-new' : '') . ($active === 'notifications' ? ' is-here' : '') . '" title="' . tt('nf.title') . '" aria-label="' . e(t('nf.bell_aria', ['n' => $n])) . '">'
       . '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.7 21a2 2 0 0 1-3.4 0"/></svg>'
       . ($n ? '<span class="nfcount">' . ($n > 99 ? '99+' : $n) . '</span>' : '') . '</summary>';
    $h .= '<div class="nfpanel"><div class="nfpanel-head"><b>' . tt('nf.title') . '</b>';
    if ($n) $h .= '<form method="post" action="' . url($active ?: 'dashboard') . '" class="nfinline">' . csrf_field() . '<input type="hidden" name="action" value="nf_read_all"><button type="submit" class="linkbtn">' . tt('nf.mark_all') . '</button></form>';
    $h .= '</div>';
    $rows = nf_list(null, true, 8);
    if (!$rows) $h .= '<div class="nfempty">' . tt('nf.none_unread') . '</div>';
    else {
        $h .= '<ul class="nflist">';
        foreach ($rows as $r) $h .= '<li><a href="' . url('nf_open', ['id' => $r['id']]) . '"><span class="nf-l1">' . nf_grp_pill($r['grp']) . '<b>' . e(nf_label($r)) . '</b><time>' . e(nf_ago($r['created_at'])) . '</time></span><span class="nf-l2">' . e($r['title']) . '</span>' . ($r['actor_name'] ? '<span class="nf-l3">' . e($r['actor_name']) . '</span>' : '') . '</a></li>';
        $h .= '</ul>';
        if ($n > 8) $h .= '<div class="nfmore">' . e(t('nf.n_more', ['n' => $n - 8])) . '</div>';
    }
    $h .= '<a class="nfall" href="' . url('notifications') . '">' . tt('nf.open_all') . ' ›</a></div></details>';
    return $h;
}
