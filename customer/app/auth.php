<?php
/** Customer sign-in: email + password, throttled, sessions with idle timeout.
 *  Every query in the portal is scoped to the signed-in customer_id.       */
declare(strict_types=1);

function cp_store_proven(string $dir): bool {
    $p = $dir . '/.probe_' . bin2hex(random_bytes(4));
    if (@file_put_contents($p, 'ok') === false) return false;
    $ok = @file_get_contents($p) === 'ok';
    @unlink($p);
    return $ok;
}

/** R97-265: give the session back while this request waits on another server, and take it again afterwards. Only on a web request with an open
 *  session and before any output — otherwise nothing is done and false is returned, so the caller does not resume. */
function sess_release(): bool {
    if (PHP_SAPI === 'cli' || session_status() !== PHP_SESSION_ACTIVE || headers_sent()) return false;
    session_write_close(); return true;
}
function sess_resume(): void {
    if (session_status() === PHP_SESSION_ACTIVE || headers_sent()) return;
    $keep = $_SESSION ?? [];
    try { session_cache_limiter(''); session_start(); }   // '' = the cache headers of the page stay as they were set
    catch (Throwable $e) { $_SESSION = $keep; error_log('[session] resume: ' . $e->getMessage()); }
    if (session_status() !== PHP_SESSION_ACTIVE) $_SESSION = $keep;
}
function session_boot(): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;

    /* Rolling inactivity window — active people are never logged out. R49-001: 30 min by default, set under Settings › Login history. */
    $idle = 60 * sec_cfg('sec_idle_minutes');

    /* Private session store: immune to the shared host's ~24-minute
     * garbage collection of the common /tmp. */
    $store = dirname(__DIR__) . '/storage/sessions';
    if (!is_dir($store)) @mkdir($store, 0700, true);
    if (is_dir($store) && cp_store_proven($store)) {      // proven by a real write
        session_save_path($store);
        ini_set('session.gc_maxlifetime', (string) ($idle + 3600));
    }

    session_name((string)cfg('app.session_name', 'GASCP'));
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax',
        'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')]);
    $ts = microtime(true); session_start(); $GLOBALS['cp_sess_ms'] = (microtime(true) - $ts) * 1000;   // R97-265: time waited for the session (another request of the same person still running), shown apart in the slow-pages log
    if (!empty($_SESSION['last_seen']) && time() - $_SESSION['last_seen'] > $idle) sec_end_session('expired', 'login.idle');
    /* R49-001: absolute lifetime, device binding and the per-user epoch ("sign out everywhere") are checked on every request. */
    if (!empty($_SESSION['cu_id'])) {
        if (!empty($_SESSION['started']) && time() - (int)$_SESSION['started'] > 3600 * sec_cfg('sec_max_hours')) sec_end_session('expired', 'login.maxage');
        elseif (sec_cfg('sec_bind_ua') && !empty($_SESSION['ua']) && $_SESSION['ua'] !== sec_ua_hash()) sec_end_session('device', 'login.device');
        elseif (sec_cfg('sec_bind_ip') && !empty($_SESSION['ipn']) && $_SESSION['ipn'] !== sec_ip_net()) sec_end_session('device', 'login.device');
    }
    if (($_GET['p'] ?? '') !== 'ping') $_SESSION['last_seen'] = time();        // the presence heartbeat never extends the idle time-out
}
/** Session policy (Settings › Login history), with safe defaults when the settings table is absent. R49-001 */
function sec_cfg(string $k): int {
    static $c = []; if (isset($c[$k])) return $c[$k];
    $def = ['sec_idle_minutes' => (int) cfg('app.idle_minutes', 30), 'sec_max_hours' => 10, 'sec_bind_ua' => 1, 'sec_bind_ip' => 0, 'sec_close_signout' => 1];
    $v = function_exists('cp_setting') ? cp_setting($k) : null; $v = $v === null || $v === '' ? ($def[$k] ?? 0) : (int)$v;
    if ($k === 'sec_idle_minutes') $v = max(5, min(480, $v)); if ($k === 'sec_max_hours') $v = max(1, min(72, $v));
    return $c[$k] = $v;
}
function sec_csp_mode(): string { $v = function_exists('cp_setting') ? (string) cp_setting('sec_csp', 'on') : 'on'; return in_array($v, ['on', 'report', 'off'], true) ? $v : 'on'; }   // R53-001
function sec_ua_hash(): string { return substr(hash('sha256', (string)($_SERVER['HTTP_USER_AGENT'] ?? '')), 0, 32); }
function sec_ip_net(): string { $ip = trim(explode(',', (string)($_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? ''))[0]); return str_contains($ip, ':') ? implode(':', array_slice(explode(':', $ip), 0, 4)) : implode('.', array_slice(explode('.', $ip), 0, 3)); }   // /24 or /64
/** End the current session for a policy reason: log it, mark the person offline, start a clean session with a message. */
function sec_end_session(string $outcome, string $msgKey): void {
    $uid = (int)($_SESSION['cu_id'] ?? 0); ls_end($outcome);   // R97-123
    if ($uid) { try { $em = (string) scalar('SELECT email FROM customer_users WHERE id = ?', [$uid]); login_log($uid, $em, $outcome); } catch (Throwable $e) { try { login_log($uid, '', 'logout'); } catch (Throwable $e2) {} } try { q('UPDATE customer_users SET last_seen_at = NULL WHERE id = ?', [$uid]); } catch (Throwable $e) {} }
    session_unset(); session_destroy(); session_start(); session_regenerate_id(true);
    flash('warn', t($msgKey));
}
/** Mobile devices of a person (R52 tables), newest first; [] when the mobile module is not installed. R53-002 */
function mob_has(): bool { static $h = null; if ($h === null) { try { $h = (bool) scalar("SHOW TABLES LIKE 'mob_devices'"); } catch (Throwable $e) { $h = false; } } return $h; }
function mob_devices(int $uid): array { if (isset($GLOBALS['mob_dev_primed'][$uid])) return $GLOBALS['mob_dev_primed'][$uid]; return mob_has() ? all('SELECT * FROM mob_devices WHERE user_id = ? ORDER BY revoked_at IS NULL DESC, last_seen_at DESC, id DESC', [$uid]) : []; }
/** R97-423: the devices of all the accounts of a list page in one statement (same rows and order as mob_devices() per account). */
function mob_devices_prime(array $uids): void {
    $ids = array_values(array_unique(array_filter(array_map('intval', $uids)))); if (!$ids || !mob_has()) return;
    try { $by = array_fill_keys($ids, []); foreach (all('SELECT * FROM mob_devices WHERE user_id IN (' . implode(',', $ids) . ') ORDER BY revoked_at IS NULL DESC, last_seen_at DESC, id DESC') as $r) $by[(int)$r['user_id']][] = $r; foreach ($by as $i => $rows) $GLOBALS['mob_dev_primed'][$i] = $rows; } catch (Throwable $e) { /* read per account as before */ }
}
function mob_revoke(int $deviceId): void { require_mgmt();   /* R78-001 */ if (!mob_has()) return; q('UPDATE mob_devices SET revoked_at = NOW() WHERE id = ? AND revoked_at IS NULL', [$deviceId]); q('UPDATE mob_refresh_tokens SET revoked_at = NOW() WHERE device_id = ? AND revoked_at IS NULL', [$deviceId]); }
/** ?p=relock — the browser was closed and reopened (window marker lost): the page asks the server to drop the session. R49-001 */
function sec_relock(): void {
    header('Cache-Control: no-store'); if (empty($_SESSION['cu_id']) || !sec_cfg('sec_close_signout')) { http_response_code(204); exit; }
    sec_end_session('closed', 'login.closed'); http_response_code(204); exit;
}
/** Sign this person out of every browser: the sessions carry the epoch they were opened with. */
function sec_revoke_all(int $uid): void { q('UPDATE customer_users SET session_epoch = session_epoch + 1, last_seen_at = NULL WHERE id = ?', [$uid]); try { q('UPDATE mob_refresh_tokens t JOIN mob_devices d ON d.id = t.device_id SET t.revoked_at = NOW() WHERE d.user_id = ? AND t.revoked_at IS NULL', [$uid]); } catch (Throwable $e) {} }   // R52: app refresh tokens too

function current_user(): ?array {
    if (empty($_SESSION['cu_id'])) return null;
    static $u = false;
    if ($u === false) {
        // LEFT JOIN: staff/admin accounts belong to no customer.
        $u = one('SELECT cu.*, c.name AS customer_name FROM customer_users cu
                  LEFT JOIN customers c ON c.id = cu.customer_id
                  WHERE cu.id = ? AND cu.is_active = 1 AND (c.id IS NULL OR c.is_active = 1)', [$_SESSION['cu_id']]);
        if ($u && array_key_exists('session_epoch', $u) && isset($_SESSION['epoch']) && (int)$_SESSION['epoch'] !== (int)$u['session_epoch']) { $u = null; sec_end_session('revoked', 'login.revoked'); return null; }   // R49-001: signed out everywhere
        if ($u) { presence_touch($u); ls_touch(); }
    }
    return $u ?: null;
}

/* ---------------------------------------------------------- HR scope (R51-001) */
const HR_PAGES = ['news', /* R97-456: newsletters for the people of the portal */ 'transport_request', /* R97-411: for a named person; the page refuses everybody else */ 'greetings', /* R97-398 */ 'payroll', /* R97-382 */ 'my_run', /* R97-358 */ 'it_help', /* R97-328 */ 'isms_inc', /* R97-325 */ 'hr_onboarding', /* R97-321 */ 'rcr_offer_review', /* R97-247 */ 'hr_messages', /* R97-245 */ 'wellness', 'wl_state', 'reminders', 'rem_state', 'admin_trash', 'inout', 'process_flow', 'my_equipment', 'hr_equipment', 'hr_jds', 'hr_jd', 'my_jd', 'isms_report', 'qhse_lib', 'hr_tests', 'hr_test', 'hr_test_take', 'hr_test_result', 'permits', 'permit_edit', 'permit_file', 'community', 'socphoto', 'hr_leaves', 'hr_training', 'hr_eval', 'hr_targets', 'planning', 'planning_export', 'admin_hr', 'hr_export', 'plan_items', 'hr_requests', 'my_leave', 'hr_doc', 'account', 'manual', 'notifications', 'nf_open', 'kb', 'kb_q', 'kbfile', 'avatar', 'logout', 'login', 'twofa', 'ping', 'relock', '404', 'hr_people_template', 'hr_person', 'hr_pdoc', 'hr_dashboard', 'hra', 'hra_flow', 'hra_doc', 'support', 'requests', 'request', 'rcr_dashboard', 'rcr_vacancy', 'rcr_event', 'rcr_application', 'rcr_sets', 'rcr_cv', 'rcr_settings'];   // R89-001 recruiting   // R76-005: Support = portal requests
const HR_ACTIONS = ['drv_gp_new', 'drv_gp_cancel', /* R97-411 */ 'grt_send', 'grt_tpl_save', 'grt_no_greet', 'grt_redo', 'grt_bulk', /* R97-398, R97-459 */ 'itk_sla_save', /* R97-394: listed for the page check — the function itself accepts only the IT department or an administrator */ 'pyr_open', 'pyr_delete', 'pyr_lock', 'pyr_return', 'pyr_record', 'pyr_list_save', 'pyr_list_paste', 'pyr_osyk_upload', 'pyr_osyk_import', /* R97-382: payroll, stage 1 — prepared and locked by HR */ 'drv_mark', /* R97-358 */ 'itk_new', 'itk_comment', 'itk_update', /* R97-328 */ 'isd_reply', /* R97-325 */ 'hro_start', 'hro_tick', 'hro_line_add', 'hro_run_op', 'hro_refresh', 'hro_sizes', 'hro_tpl_save', 'hro_tpl_delete', /* R97-321 */ 'io_ot_settle', /* R97-319 */ 'hr_ent_auto_bulk', /* R97-318 */ 'hre_report_close', /* R97-300: answered only by IT / warehouse / administrators — checked in eqr_can_handle() */ 'wl_info_save', 'wl_q_ask', 'wl_q_answer', 'wl_place_add', 'wl_place_del', /* R97-293 */ 'hre_line_refuse', /* R97-290 */ 'hre_issue_all', /* R97-287 */ 'io_month_notes', 'rcr_app_note', /* R97-266 */ 'hr_task_add', 'hr_task_done', 'hr_task_reopen', 'hr_task_delete', /* R97-249 */ 'rcr_offer_ask', 'rcr_offer_decide', /* R97-247 */ 'dl_send', 'dl_cancel', /* R97-246: acceptance link of the employment offer only — see dl_handle_action */ 'hr_req_correct', 'hr_req_to_annual' /* R97-444 */, 'hr_msg_done', /* R97-245 */ 'rcr_app_delete', 'rcr_cv_delete', 'rcr_pool_delete', /* R97-209 */ 'rcr_manual_add', 'rcr_assign', /* R97-244: interview and offer buttons of the application page */ 'rcr_interview_update', 'rcr_interview_send', 'rcr_offer_save', 'rcr_offer_send', 'rcr_offer_outcome', 'hr_gone_close', 'nf_read', 'nf_read_all', 'kb_vote', 'kb_accept', 'cr_decide', 'pk_remove', 'clocks_save', /* R97-205: buttons of pages this role opens — each action checks its own rights; tools/check-scopes.php finds new gaps */ 'wl_save', 'wl_set', 'rem_add', 'rem_done', 'rem_snooze', 'rem_delete', 'wl_mood', 'ft_restore', 'ft_purge', 'ft_empty', 'ft_delete', 'ft_delete_all', 'io_consent', 'io_home_ack' /* R97-393 */, 'io_punch', 'io_decide', 'io_decide_all', 'io_ot_decide', 'io_ot_pd_agree', 'io_site_save', 'io_settings_save', 'io_home_set', 'io_home_clear' /* R97-392 */, 'hre_kit_save', 'hre_kit_del', 'hre_kit_apply', 'hre_import', 'hre_add', 'hre_del', 'hre_issue', 'hre_paper', 'hre_cancel', 'hre_receive', 'hre_handover', 'hre_accept', 'hre_accept_lines', 'hre_report_new', 'dn_test_back' /* R97-300 */, 'ptl_ack', /* R97-292 */ 'hre_dispute', 'hry_tick', 'hry_mail', 'jd_save', 'jd_ai', 'jd_ai_clear', 'jd_submit', 'jd_approve_all', 'jd_approve', 'jd_reject', 'jd_revise', 'jd_retire', 'jd_delete', 'jd_assign', 'jd_person', 'jd_seed', 'jd_ack', 'jd_vacancy', 'ism_report', 'hrs_import', 'hrs_people', 'hrs_start', 'hrs_back', 'hrs_end', 'hrs_rater', 'hrs_remind', 'hrs_close', 'hrs_delete', 'hrs_answer', 'pmt_save', 'pmt_delete', 'em_draft', 'em_send', 'em_odraft', 'rcr_keep', 'rcr_vacancy_ai', 'rcr_vacancy_ai_clear', 'rcr_eval_save', 'rcr_eval_delete', 'rcr_interview_save', 'rcr_interview_status', 'rcr_eval_criteria_save', 'rcr_vacancy_save', 'rcr_event_save', 'rcr_event_reg_save', 'rcr_app_decide', 'rcr_set_save', 'rcr_settings_save', 'rcr_retention_now', 'pl_assign', 'pl_clear', 'pl_delete', 'pl_update', 'pl_import', 'hr_type_save', 'hr_ent_save', 'hr_ent_copy', 'hr_req_new', 'hr_req_cancel', 'hr_req_decide', 'hr_person_save', 'hr_import_upload', 'hr_import_apply', 'hr_people_upload', 'hr_people_apply', 'hr_leave_upload', 'hr_leave_apply', 'hr_emp_event', 'hr_msg_send', 'hr_rules_save', 'hr_carry_transfer',  'hr_person_types_save', 'hr_off_save', 'hr_period_join', 'hr_period_save', 'hr_period_apply', 'hr_period_recount', 'soc_wish', 'soc_kudos', 'soc_post', 'soc_post_edit', 'soc_post_delete', 'soc_post_delete', 'soc_react', 'soc_comment', 'soc_vote', 'soc_winner', 'soc_onboard_start', 'soc_onboard_tick', 'hr_tr_save', 'hr_tr_delete', 'hr_tr_add', 'hr_trm_save', 'hr_tr_apply', 'hr_ev_save', 'hr_ev_ack', 'hr_tg_save', 'hr_tg_delete', 'hr_tg_progress', 'hr_eval_policy_save', 'hra_start', 'hra_consent', 'hra_step', 'hra_doc', 'hra_doc_del', 'hra_assist', 'hra_submit', 'hra_withdraw', 'hra_return', 'hra_field', 'hra_apply', 'hra_reject', 'hra_tpl_save', 'hr_ev_ai', 'hr_ev_ai_clear', 'hr_tg_ai', 'hr_period_undo', 'hr_period_delete', 'hr_leaves_ask', 'hr_ent_override', 'hr_ent_rollover', 'hr_import_batch_delete', 'hr_emp_delete', 'hr_doc_upload', 'hr_doc_delete', 'account_save', 'account_revoke', 'sec_dev_forget', 'twofa_begin', 'twofa_confirm', 'twofa_off', 'theme_save', 'um_save', 'um_mode', 'um_fav', /* R97-416 */ 'avatar_save', 'avatar_remove', 'logout', 'nf_seen', 'nf_seen_all', 'kb_ask', 'kb_answer', 'flt_reset', 'cr_create', 'cr_comment', 'cr_vote', 'hr_req_reason', 'hr_req_doc'];
/** A staff account whose Golden A/S role is scoped "Planning only" (HR): sees the Planning board and its own account, nothing else. Administrators are never HR-only. */
/** R97-323: staff role names that hold what the CEO holds — the CEO and the COO (Chief Operating Officer). One list for PHP tests; the SQL tests name both roles. */
const CP_CEO_ROLES = ['ceo', 'coo'];
/** R61-001: the Owner scope — full portal plus every HR page and record, without administrator rights. */
function hr_owner(): bool {
    static $v = null; if ($v !== null) return $v; $u = current_user();
    if (!$u || !is_staff() || empty($u['staff_role_id'])) return $v = false;
    try { $r = one('SELECT scope, name FROM staff_roles WHERE id = ?', [(int)$u['staff_role_id']]); return $v = $r && ((string)$r['scope'] === 'owner' || in_array(strtolower(trim((string)$r['name'])), CP_CEO_ROLES, true)); } catch (Throwable $e) { return $v = false; }   // R97-323: the COO role counts as the CEO · R77-005: the CEO role counts as Owner for HR
}
/** R97-254: the General Manager works in HR like the HR role, except personal data, employee documents and confidential notes (hr_personal_can) and managing assessments (hrs_can). */
/** R97-377: the staff role of the signed-in account — scope and name, read once per request (five checks asked for it one by one). */
function staff_role_info(): array {
    static $c = []; $u = current_user(); $id = (int)($u['staff_role_id'] ?? 0); if (!$id) return ['scope' => '', 'name' => ''];
    if (!isset($c[$id])) { try { $r = one('SELECT * FROM staff_roles WHERE id = ?', [$id]) ?: []; } catch (Throwable $e) { $r = []; } $c[$id] = ['scope' => (string)($r['scope'] ?? ''), 'name' => (string)($r['name'] ?? '')]; }
    return $c[$id];
}
function hr_gm(): bool {
    static $v = null; if ($v !== null) return $v; $u = current_user();
    if (!$u || !is_staff() || empty($u['staff_role_id'])) return $v = false;
    try { return $v = strcasecmp(trim(staff_role_info()['name']), 'General Manager') === 0; } catch (Throwable $e) { return $v = false; }
}
function hr_only(): bool {
    static $v = null; if ($v !== null) return $v; $u = current_user();
    if (!$u || !is_staff() || is_cp_admin() || empty($u['staff_role_id'])) return $v = false;
    try { return $v = staff_role_info()['scope'] === 'hr'; } catch (Throwable $e) { return $v = false; }
}
/* ---------------------------------------------------------- R75-005: Personal Assistant scope */
const PA_PAGES = ['news', /* R97-456: newsletters for the people of the portal */ 'transport_request', /* R97-411 */ 'crm', 'crm_account', 'crm_opp', /* R97-409 */ 'greetings', /* R97-398 */ 'my_run', /* R97-358 */ 'it_help', /* R97-328 */ 'isms_inc', /* R97-325 */ 'hr_onboarding', /* R97-321: his own lines */ 'wellness', 'reminders', 'inout', 'process_flow', 'my_equipment', 'my_jd', 'isms_report', 'qhse_lib', 'hr_test_take', 'hr_test_result', 'vessels', 'vessel', 'vessel_view', 'vessel_new', 'vessel_edit', 'contacts', 'contact', 'contact_edit', 'companies', 'admin_customers', 'import', 'vessel_duplicates', 'admin_vessel_merge', 'organisations', 'contacts_json', 'my_leave', 'hr_doc', 'hr_pdoc', 'support', 'file', 'community', 'socphoto', 'account', 'manual', 'notifications', 'nf_open', 'kb', 'kb_q', 'kbfile', 'avatar', 'logout', 'login', 'twofa', 'ping', 'privacy', 'pk', 'clocks'];
const PA_ACTIONS = ['drv_gp_new', 'drv_gp_cancel', /* R97-411 */ 'crm_account_save', 'crm_act_delete', 'crm_act_done', 'crm_act_save', 'crm_cmp_delete', 'crm_cmp_save', 'crm_cpl_new', 'crm_ev_delete', 'crm_ev_met', 'crm_ev_save', 'crm_gdpr_erase', 'crm_gdpr_export', 'crm_hist_add', 'crm_hist_delete', 'crm_idea_dismiss', 'crm_offer_loss', 'crm_opp_action', 'crm_opp_close', 'crm_opp_convert', 'crm_opp_delete', 'crm_opp_done', 'crm_opp_inquiry', 'crm_opp_reopen', 'crm_opp_save', 'crm_opp_stage', 'crm_sat_delete', 'crm_sat_new', 'crm_sat_renew', 'crm_sat_reviewed', 'crm_satq_delete', 'crm_satq_save', 'crm_set_more', 'crm_settings', 'crm_targets_save', 'crm_term_delete', 'crm_term_save', 'ct_lock', /* R97-409 */ 'grt_send', 'grt_tpl_save', 'grt_no_greet', 'grt_redo', 'grt_bulk', /* R97-398, R97-459 */ 'itk_new', 'itk_comment', 'itk_update', /* R97-328 */ 'isd_reply', /* R97-325 */ 'hro_tick', /* R97-321 */ 'hre_report_new', 'dn_test_back', /* R97-300 */ 'wl_save', 'wl_set', 'rem_add', 'rem_done', 'rem_snooze', 'rem_delete', 'wl_q_ask', /* R97-293 */ 'wl_mood', 'io_consent', 'io_home_ack' /* R97-393 */, 'io_punch', 'hre_accept', 'hre_dispute', 'hre_handover', 'jd_ack', 'ism_report', 'hrs_answer', 'ct_save', 'ct_delete', 'ct_note', 'ct_note_delete', 'ct_vessel_link', 'ct_vessel_unlink', 'ct_bulk', 'co_save', 'co_delete', 'cu_customer_save', 'cu_customer_delete', 'vessel_save', 'vessel_delete', 'vm_merge', 'vm_related_set', 'vm_related_remove', 'org_link', 'org_link_all', 'org_create_co', 'org_merge', 'org_derive_people', 'org_erp_move', 'ct_import', 'co_import', 'cu_import', 'vessel_import',
                    'hr_req_new', 'hr_req_cancel', 'hr_req_reason', 'hr_req_doc', 'hr_period_join', 'hr_tr_apply', 'hr_ev_ack', 'hr_tg_progress', 'support_send', 'support_status',   // R87-002: her own leaves (My leave) and Support
                    'account_save', 'avatar_save', 'theme_save', 'drv_mark', /* R97-358 */ 'um_save', 'um_mode', 'um_fav', /* R97-416 */ 'clocks_save', 'twofa_enable', 'twofa_disable', 'twofa_setup', 'pk_remove', 'logout', 'nf_read', 'nf_read_all', 'kb_ask', 'soc_wish', 'soc_kudos', 'soc_post', 'soc_post_edit', 'soc_post_delete', 'soc_react', 'soc_comment', 'soc_vote', 'soc_delete', 'soc_photo',
                    'hr_msg_send', 'hr_req_correct', 'soc_onboard_tick', 'twofa_begin', 'twofa_confirm', 'twofa_off', 'account_revoke', 'sec_dev_forget', 'avatar_remove', 'nf_seen', 'nf_seen_all', 'kb_answer', 'flt_reset'];   // R97-267: her own message to HR from the web, and the own-account actions under their real names (authenticator, known devices, sign out elsewhere, notifications)
/** A staff account whose role is scoped "Personal assistant": organisations, contacts, customers, vessels, her own leaves (My leave) and Support (R87-002) — nothing else, no money, no personal data of others. Administrators are never scoped. */
/** R97-328: the IT department — a staff role with scope "it". Such an account has the pages of an employee plus IT & Cybersecurity,
 *  the IT register of equipment and the IT tickets; nothing of Sales, Commercial, Projects or HR. An administrator is never limited. */
function it_only(): bool {
    static $v = null; if ($v !== null) return $v; $u = current_user();
    if (!$u || !is_staff() || is_cp_admin() || empty($u['staff_role_id'])) return $v = false;
    try { return $v = staff_role_info()['scope'] === 'it'; } catch (Throwable $e) { return $v = false; }
}
const IT_PAGES = ['news', /* R97-456: newsletters for the people of the portal */ 'transport_request', /* R97-411 */ 'isms', 'isms_rec', 'mcs', 'hr_equipment', 'eq_prepare', 'inv_equipment', 'inv_equipment_unit'];   // R97-330: + the register of the company equipment, to give units to people   // on top of EMP_PAGES; every page keeps its own rule (ISMS team, IT register)
const IT_ACTIONS = ['drv_gp_new', 'drv_gp_cancel', /* R97-411 */ 'itk_sla_save', /* R97-394 */ 'ism_save', 'ism_delete', 'ism_file_add', 'ism_file_del', 'ism_import', 'ism_eq_add', 'ism_tr_attend', 'ism_tr_create', 'ism_tr_link', 'isd_send', 'hre_add', 'hre_del', 'eqp_give', 'eqp_give_many', 'eqp_save', 'eqp_take_back'];   // on top of EMP_ACTIONS
function pa_only(): bool {
    static $v = null; if ($v !== null) return $v; $u = current_user();
    if (!$u || !is_staff() || is_cp_admin() || empty($u['staff_role_id'])) return $v = false;
    try { return $v = staff_role_info()['scope'] === 'assistant'; } catch (Throwable $e) { return $v = false; }
}
function pa_gate(string $page): void { if (pa_only() && !in_array($page, PA_PAGES, true)) { flash('warn', t('pa.only')); redirect('contacts'); } }
/** May manage the address book: companies, customer companies, contact deletion / bulk / imports — administrators, the Owner and the Personal Assistant. */
function ct_manage(): bool { return is_staff() && (is_cp_admin() || pa_only() || (function_exists('hr_owner') && hr_owner())); }
function require_ct_manage(): array { $u = require_login(); if (!ct_manage()) { http_response_code(403); exit(t('err.noaccess')); } return $u; }
function hr_gate(string $page): void { if (hr_only() && !in_array($page, HR_PAGES, true)) { flash('warn', t('hr.only')); redirect(function_exists('hr2_has') && hr2_has() ? 'hr_dashboard' : 'planning'); } }

/* ---------------------------------------------------------- presence */

/** Stamp last_seen_at at most once a minute per person. "Online" means signed in and connected: the open
 *  portal page sends a heartbeat every minute (?p=ping), so a person stays online as long as the portal is
 *  open in a browser and drops out ~PRESENCE_MINUTES after closing it; signing out or the idle time-out
 *  clears the stamp at once (R24-002). Silent before the R6 migration. */
function presence_touch(array $u): void {
    if (!array_key_exists('last_seen_at', $u) || !empty($GLOBALS['cp_no_presence'])) return;   // R97-058: the public acceptance page reads as the sender without marking them online
    if ($u['last_seen_at'] && tz_age((string)$u['last_seen_at']) < 120) return;   // R97-044: zone-safe · R97-079: written at most every two minutes (online = seen in the last PRESENCE_MINUTES)
    try { q('UPDATE customer_users SET last_seen_at = NOW() WHERE id = ?', [$u['id']]); $GLOBALS['cp_presence_done'] = true; } catch (Throwable $e) {}
}
const PRESENCE_MINUTES = 5;   // R69-002: heartbeat every 2 min (was 1 min / 3 min)
/** Heartbeat endpoint (?p=ping): refresh the stamp without touching the idle timer; 204 when signed in, 401 otherwise. */
function presence_ping(): void {
    $u = current_user();
    if (!$u) { http_response_code(401); exit; }
    if (empty($GLOBALS['cp_presence_done']) && !(!empty($u['last_seen_at']) && tz_age((string)$u['last_seen_at']) < 60)) { try { q('UPDATE customer_users SET last_seen_at = NOW() WHERE id = ?', [(int)$u['id']]); } catch (Throwable $e) {} }   // R97-377: not when this request already stamped it, nor within the same minute (several tabs)
    header('Cache-Control: no-store'); http_response_code(204); exit;
}
/** Signing out = offline immediately. */
function presence_leave(int $uid): void { try { q('UPDATE customer_users SET last_seen_at = NULL WHERE id = ?', [$uid]); } catch (Throwable $e) {} }
/** People seen in the last PRESENCE_MINUTES, most recent first. */
function online_users(): array {
    if (function_exists('cache_remember')) return cache_remember('online', 20, 'online_users_compute');   // R69-002
    return online_users_compute();
}
function online_users_compute(): array {
    try {
        return all('SELECT cu.id, cu.full_name, cu.role, cu.last_seen_at, c.name AS customer_name
                    FROM customer_users cu LEFT JOIN customers c ON c.id = cu.customer_id
                    WHERE cu.last_seen_at >= NOW() - INTERVAL ' . PRESENCE_MINUTES . ' MINUTE
                    ORDER BY cu.last_seen_at DESC');
    } catch (Throwable $e) { return []; }
}

function require_login(): array {
    $u = current_user();
    if (!$u) redirect('login');
    if (!empty($u['is_demo']) && !defined('API_ROOT')) { $_SESSION = []; flash('bad', t('demo.web')); redirect('login'); }   // R97-169: also a session opened before the account was marked, or by passkey
    if (pwc_must($u) && (string)($_GET['p'] ?? '') !== 'password_change' && !in_array((string)($_POST['action'] ?? ''), ['password_change', 'logout'], true)) redirect('password_change');   // R97-167: also for downloads and other direct addresses
    return $u;
}

/** Record a sign-in event (success, failed, locked, disabled, logout) in
 *  login_log. Never breaks a sign-in: a missing table (migration not yet
 *  run) is silently ignored.                                 GAS-CP-R5-001 */
/* ------------------------------------------------------------------ R97-123: sessions — how long the portal is used
 * One row per sign-in: started, last activity (a page opened or a form sent — the background heartbeat does not count), ended and why.
 * The duration of a session is start → last activity; a session that was never signed out ends at its last activity. */
function ls_has(): bool { static $h = null; if ($h === null) { try { $h = (bool) scalar("SHOW TABLES LIKE 'login_sessions'"); } catch (Throwable $e) { $h = false; } } return $h; }
function ls_device(): string { $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? ''); $os = preg_match('/iPhone|iPad/', $ua) ? 'iOS' : (str_contains($ua, 'Android') ? 'Android' : (str_contains($ua, 'Windows') ? 'Windows' : (str_contains($ua, 'Mac OS') ? 'macOS' : (str_contains($ua, 'Linux') ? 'Linux' : ''))));
    $br = str_contains($ua, 'Edg/') ? 'Edge' : (str_contains($ua, 'Firefox/') ? 'Firefox' : (str_contains($ua, 'Chrome/') ? 'Chrome' : (str_contains($ua, 'Safari/') ? 'Safari' : ''))); return mb_substr(trim($br . ' ' . $os), 0, 40); }
function ls_start(int $uid): void {
    if (!ls_has()) return;
    try { ls_end('replaced'); $ip = trim(explode(',', (string)($_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? ''))[0]);
        q('INSERT INTO login_sessions (user_id, started_at, last_at, ip, device) VALUES (?, NOW(), NOW(), ?, ?)', [$uid, mb_substr($ip, 0, 45) ?: null, ls_device() ?: null]);
        $_SESSION['ls_id'] = (int) db()->lastInsertId(); $_SESSION['ls_t'] = time(); } catch (Throwable $e) {}
}
/** Activity: written at most once a minute per session; never for the heartbeat or the background calls. */
function ls_touch(): void {
    if (empty($_SESSION['ls_id']) || in_array((string)($_GET['p'] ?? ''), ['ping', 'bg', 'csp_report', 'relock'], true) || time() - (int)($_SESSION['ls_t'] ?? 0) < 60) return;
    if (session_status() !== PHP_SESSION_ACTIVE || !ls_has()) return; $_SESSION['ls_t'] = time();
    try { q('UPDATE login_sessions SET last_at = NOW() WHERE id = ? AND ended_at IS NULL', [(int)$_SESSION['ls_id']]); } catch (Throwable $e) {}
}
/** Close the session row. A time-out ends the session at its last activity, not at the moment the time-out is noticed. */
function ls_end(string $reason): void {
    if (empty($_SESSION['ls_id']) || !ls_has()) return; $id = (int)$_SESSION['ls_id']; unset($_SESSION['ls_id'], $_SESSION['ls_t']);
    try { q('UPDATE login_sessions SET ' . (in_array($reason, ['logout', 'replaced'], true) ? 'last_at = NOW(), ended_at = NOW()' : 'ended_at = last_at') . ', end_reason = ? WHERE id = ? AND ended_at IS NULL', [mb_substr($reason, 0, 12), $id]); } catch (Throwable $e) {}
}
function ls_dur(int $sec): string { $sec = max(0, $sec); $h = intdiv($sec, 3600); $m = intdiv($sec % 3600, 60); return $h ? $h . ' h ' . str_pad((string)$m, 2, '0', STR_PAD_LEFT) : ($m ? $m . ' min' : '< 1 min'); }
/** Usage per person over the last $days: sessions, total and average time, days with a sign-in, last sign-in. Staff and administrators only. */
function ls_usage(int $days = 30): array {
    if (!ls_has()) return []; $days = max(1, min(366, $days));
    return all("SELECT cu.id, cu.full_name, cu.role, cu.is_active, COUNT(s.id) AS n, COALESCE(SUM(TIMESTAMPDIFF(SECOND, s.started_at, s.last_at)), 0) AS secs, COUNT(DISTINCT DATE(s.started_at)) AS days_n, MAX(s.started_at) AS last_start
                  FROM customer_users cu LEFT JOIN login_sessions s ON s.user_id = cu.id AND s.started_at >= DATE_SUB(NOW(), INTERVAL $days DAY)
                 WHERE cu.role IN ('staff','admin') AND (cu.is_active = 1 OR s.id IS NOT NULL) GROUP BY cu.id, cu.full_name, cu.role, cu.is_active ORDER BY secs DESC, cu.full_name");
}
function ls_recent(?int $uid = null, int $limit = 60): array {
    if (!ls_has()) return [];
    return all('SELECT s.*, cu.full_name, TIMESTAMPDIFF(SECOND, s.started_at, s.last_at) AS secs FROM login_sessions s JOIN customer_users cu ON cu.id = s.user_id' . ($uid ? ' WHERE s.user_id = ' . (int)$uid : '') . ' ORDER BY s.started_at DESC LIMIT ' . max(1, min(500, $limit)));
}
/** R97-254: per person — sign-ins from the mobile apps in the last $days and, per app, when it was last used (from the enrolled devices). [uid => ['n' => int, 'apps' => [app => datetime]]] */
function ll_apps_usage(int $days = 30): array {
    $o = []; $days = max(1, min(366, $days));
    try { if (ll_src_has()) foreach (all("SELECT user_id, COUNT(*) n FROM login_log WHERE source IS NOT NULL AND outcome IN ('success','passkey') AND user_id IS NOT NULL AND created_at >= DATE_SUB(NOW(), INTERVAL $days DAY) GROUP BY user_id") as $r) $o[(int)$r['user_id']] = ['n' => (int)$r['n'], 'apps' => []];
        foreach (all('SELECT user_id, app_id, MAX(COALESCE(last_seen_at, enrolled_at)) AS seen FROM mob_devices WHERE revoked_at IS NULL GROUP BY user_id, app_id ORDER BY seen DESC') as $r) { $o[(int)$r['user_id']] ??= ['n' => 0, 'apps' => []]; $o[(int)$r['user_id']]['apps'][(string)$r['app_id']] = (string)$r['seen']; } } catch (Throwable $e) {}
    return $o;
}
function ll_src_has(): bool { static $h = null; if ($h === null) { try { $h = (bool) scalar("SHOW COLUMNS FROM login_log LIKE 'source'"); } catch (Throwable $e) { $h = false; } } return $h; }
/** [app id, app version, platform] when the request comes through the app API, else null. The platform is what the app says at sign-in, else read from the user agent. */
function ll_source(): ?array {
    if (!function_exists('api_app') || !defined('API_APPS')) return null; $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
    $ver = (string)($_SERVER['HTTP_X_APP_VERSION'] ?? ''); $ver = preg_match('/^[0-9][0-9A-Za-z.\-]{0,15}$/', $ver) ? $ver : null;
    $pl = $GLOBALS['ll_platform'] ?? null; if (!in_array($pl, ['ios', 'android', 'web'], true)) $pl = preg_match('/iPhone|iPad|iOS/', $ua) ? 'ios' : (str_contains($ua, 'Android') ? 'android' : 'web');
    return [api_app(), $ver, $pl];
}
function login_log(?int $userId, string $email, string $outcome): void {
    try {
        $ip = (string)($_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? '');
        $ip = trim(explode(',', $ip)[0]);                 // first hop when proxied (Sucuri)
        $src = ll_source();   // R97-254: which app, its version and the platform — null for the web portal
        if ($src && ll_src_has()) q('INSERT INTO login_log (user_id, email, outcome, ip, user_agent, source, app_version, platform) VALUES (?,?,?,?,?,?,?,?)',
          [$userId, mb_substr(strtolower(trim($email)), 0, 190), $outcome, mb_substr($ip, 0, 45) ?: null, mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255) ?: null, $src[0], $src[1], $src[2]]);
        else q('INSERT INTO login_log (user_id, email, outcome, ip, user_agent) VALUES (?,?,?,?,?)',
          [$userId, mb_substr(strtolower(trim($email)), 0, 190), $outcome, mb_substr($ip, 0, 45) ?: null,
           mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255) ?: null]);
    } catch (Throwable $e) { /* logging must never block access */ }
}

/** Tell every administrator that an account was locked after too many wrong passwords
 *  (bell notification, group Library; one open entry per account — a repeat lock refreshes it).
 *  Never blocks the sign-in flow.                                         GAS-CP-R36-001
 *  R97-386: the recipients ticked under Settings › Login history hear about it as well — bell and, when switched on, e-mail — and
 *  $again tells that the attempts go on against an account that is already locked. */
function sec_notify_locked(array $u, bool $again = false, int $n = 0): void {
    try {
        $admins = array_map('intval', array_column(all("SELECT id FROM customer_users WHERE role = 'admin' AND is_active = 1"), 'id'));
        $people = sec_lock_people(); $chosen = array_values(array_intersect(sec_lock_chosen(), array_keys($people)));
        if (!$admins && !$chosen) return;
        $ip = trim(explode(',', (string)($_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? ''))[0]);
        $who = (string)$u['full_name'] . ' <' . (string)$u['email'] . '>';
        $title = t($again ? 'nf.sec_lockagain_t' : 'nf.sec_locked_t', ['u' => $who]);
        $body  = $again ? t('nf.sec_lockagain_b', ['n' => $n, 'ip' => $ip !== '' ? $ip : '—']) : t('nf.sec_locked_b', ['n' => 5, 'm' => 15, 'ip' => $ip !== '' ? $ip : '—']);
        $ref   = ($again ? 'sec:lockagain:' : 'sec:locked:') . (int)$u['id'];
        if (function_exists('nf_push') && function_exists('nf_has') && nf_has()) {
            if ($admins) nf_push($admins, 'sec:locked', $ref, $title, $body, url('admin_users', ['q' => (string)$u['email']]), null, null);
            foreach (array_diff($chosen, $admins) as $uid) nf_push([(int)$uid], 'sec:locked', $ref, $title, $body, url('dashboard'), null, null);   // not an administrator: the notice without a link to the accounts
        }
        if ($chosen && sec_lock_mail_on() && function_exists('cp_mail')) foreach ($chosen as $uid) { try { cp_mail((string)$people[$uid]['email'], '[' . t('nf.k_sec_locked') . '] ' . $title, $title . "\n" . $body . "\n\n" . date('d/m/Y H:i') . "\n" . t('sec.lock_mail_foot')); } catch (Throwable $e) { error_log('[sec-lock] ' . $e->getMessage()); } }
    } catch (Throwable $e) { /* notifying must never block access */ }
}
/* R97-386: recipients of the lock notices. Settings (cp_settings): sec_lock_to = ids of active internal accounts (administrators and staff), sec_lock_mail 1|0 (default 1).
 * Administrators always get the bell; the ticked accounts get the bell and the e-mail. Only accounts of the portal — the notice names a person and an address. */
function sec_lock_people(): array { $o = []; try { foreach (all("SELECT id, full_name, email, role FROM customer_users WHERE role IN ('admin', 'staff') AND is_active = 1 ORDER BY full_name") as $r) $o[(int)$r['id']] = $r; } catch (Throwable $e) {} return $o; }
function sec_lock_chosen(): array { return function_exists('cp_setting') ? array_values(array_unique(array_filter(array_map('intval', explode(',', (string) cp_setting('sec_lock_to', '')))))) : []; }
function sec_lock_mail_on(): bool { return function_exists('cp_setting') && (string) cp_setting('sec_lock_mail', '1') === '1'; }
function sec_lock_save_from_post(): void {
    require_cp_admin();
    cp_setting_set('sec_lock_to', implode(',', array_values(array_intersect(array_keys(sec_lock_people()), array_map('intval', (array)($_POST['sec_lock_to'] ?? []))))));
    cp_setting_set('sec_lock_mail', !empty($_POST['sec_lock_mail']) ? '1' : '0');
}
const SEC_LOCK_AGAIN_AT = 3;
/** Called after an attempt on an account that is already locked was written to the sign-in history: at the third «locked» line of the account within 24 hours
 *  the recipients are told once that the attempts go on. One statement, only on such a refused attempt. */
function sec_locked_again(array $u): void {
    try { $n = (int) scalar("SELECT COUNT(*) FROM login_log WHERE user_id = ? AND outcome = 'locked' AND created_at > NOW() - INTERVAL 24 HOUR", [(int)$u['id']]); if ($n === SEC_LOCK_AGAIN_AT) sec_notify_locked($u, true, $n); } catch (Throwable $e) { /* never blocks */ }
}

/* ------------------------------------------------------------------ R97-167: password of the first sign-in
 * An account that carries must_change_pw = 1 (a new account, or one whose password was given by an administrator) is asked for its own
 * password right after signing in and sees nothing else until it has one. The columns arrive with migrate_cp_r97_167_must_change_pw.sql. */
function pwc_has(): bool { static $h = null; if ($h === null) { try { $h = (bool) scalar("SHOW COLUMNS FROM customer_users LIKE 'must_change_pw'"); } catch (Throwable $e) { $h = false; } } return $h; }
function pwc_must(?array $u): bool { return $u !== null && !empty($u['must_change_pw']); }
/** Why a new password is not accepted (null = fine): 10 characters, a letter and a digit, not the e-mail name, not the current one. */
function pwc_error(string $new, array $u): ?string {
    if (strlen($new) < 10 || strlen($new) > 200) return t('a.pass_len');
    if (!preg_match('/\p{L}/u', $new) || !preg_match('/\d/', $new)) return t('pwc.err_mix');
    $local = strtolower((string) strstr((string)($u['email'] ?? ''), '@', true)); if (strlen($local) >= 4 && str_contains(strtolower($new), $local)) return t('pwc.err_name');
    if (!empty($u['password_hash']) && password_verify($new, (string)$u['password_hash'])) return t('pwc.err_same');
    return null;
}
/** Store the user's own new password and lift the obligation. */
function pwc_store(int $uid, string $new): void {
    q('UPDATE customer_users SET password_hash = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $uid]);
    if (pwc_has()) q('UPDATE customer_users SET must_change_pw = 0, pw_changed_at = NOW() WHERE id = ?', [$uid]);
}
/** Set by an administrator, per account. */
function pwc_flag(int $uid, bool $on): void { if (pwc_has()) q('UPDATE customer_users SET must_change_pw = ? WHERE id = ?', [(int)$on, $uid]); }
/* ------------------------------------------------------------------ R97-255: account lock from the apps, General Manager role, new devices */
/** A wrong password counts toward the lock wherever it is typed (portal or app): five in a row lock the account for 15 minutes. Returns true when this one locked it. */
function sec_wrong_password(array $u): bool {
    $fails = (int)($u['failed_logins'] ?? 0) + 1; $lock = $fails >= 5 ? date('Y-m-d H:i:s', time() + 15 * 60) : null;
    q('UPDATE customer_users SET failed_logins = ?, locked_until = ? WHERE id = ?', [$fails, $lock, (int)$u['id']]);
    if ($lock) sec_notify_locked($u); return (bool)$lock;
}
function sec_role_is_gm(?int $roleId): bool { if (!$roleId) return false; try { return strcasecmp(trim((string) scalar('SELECT name FROM staff_roles WHERE id = ?', [$roleId])), 'General Manager') === 0; } catch (Throwable $e) { return false; } }
/** The authenticator is obligatory: by the switch on the account, or by the General Manager role. */
/** R97-256: roles for which the authenticator is obligatory — CEO, Managing Director, General Manager and every role with the owner scope. */
function sec_role_must_2fa(?int $roleId): bool { if (!$roleId) return false; try { $r = one('SELECT name, scope FROM staff_roles WHERE id = ?', [$roleId]); return $r && ((string)($r['scope'] ?? '') === 'owner' || in_array(strtolower(trim((string)$r['name'])), ['ceo', 'coo', 'managing director', 'general manager'], true)); } catch (Throwable $e) { return false; } }
/** Obligatory by position: an administrator, or one of the roles above — whatever the switch on the account says. */
function sec_twofa_by_position(array $u): bool { return ($u['role'] ?? '') === 'admin' || (($u['role'] ?? '') !== 'customer' && sec_role_must_2fa((int)($u['staff_role_id'] ?? 0) ?: null)); }
function sec_twofa_must(array $u): bool { return !empty($u['twofa_required']) || sec_twofa_by_position($u); }
/** After an account is saved: the General Manager role switches the authenticator on for good, and the CEO hears when the role is newly given. */
function sec_gm_sync(int $uid, ?int $oldRole, ?int $newRole): void {
    try { $x = one('SELECT role, staff_role_id FROM customer_users WHERE id = ?', [$uid]); if ($x && sec_twofa_by_position($x)) { try { q('UPDATE customer_users SET twofa_required = 1 WHERE id = ?', [$uid]); } catch (Throwable $e) {} }   // R97-256: administrators, CEO, Managing Director too
        if (!sec_role_is_gm($newRole)) return;
        if (!sec_role_is_gm($oldRole)) sec_notify_gm([$uid]); } catch (Throwable $e) {}
}
function sec_notify_gm(array $uids): void {
    try { if (!$uids || !function_exists('nf_push') || !function_exists('nf_has') || !nf_has() || !function_exists('hr_owner_ids')) return; $to = hr_owner_ids(); if (!$to) return; $me = current_user();
        foreach ($uids as $uid) { $x = one('SELECT full_name, email, totp_enabled FROM customer_users WHERE id = ?', [(int)$uid]); if (!$x) continue;
            nf_push($to, 'sec:gm_role', 'sec:gm_role:' . (int)$uid, t('nf.sec_gm_t', ['u' => (string)$x['full_name']]), t('nf.sec_gm_b', ['by' => (string)($me['full_name'] ?? '—'), 'a' => t(!empty($x['totp_enabled']) ? 'nf.sec_gm_a1' : 'nf.sec_gm_a0')]), url('admin_users', ['q' => (string)$x['email']]), null, null); }
    } catch (Throwable $e) {}
}
/** R97-256: the devices of an account for My Account — newest first; 'here' marks the browser in use. */
function sec_devices(int $uid): array {
    if (!sec_dev_has()) return []; $here = sha1('web|' . ls_device()); $o = [];
    $names = ['engineer' => 'Service app', 'pm' => 'Golden PM', 'hr' => 'Golden HR', 'employee' => 'Employee app', 'customer' => 'Customer app']; $pl = ['ios' => 'iPhone / iPad', 'android' => 'Android', 'web' => 'browser'];
    foreach (all('SELECT * FROM login_devices WHERE user_id = ? ORDER BY last_at DESC LIMIT 60', [$uid]) as $r) { $l = (string)$r['label'];
        if (preg_match('#^(engineer|pm|hr|employee|customer) / (ios|android|web)$#', $l, $m)) $l = $names[$m[1]] . ' — ' . $pl[$m[2]];
        $o[] = ['id' => (int)$r['id'], 'label' => $l, 'app' => str_contains($l, ' — '), 'first_at' => (string)$r['first_at'], 'last_at' => (string)$r['last_at'], 'here' => hash_equals($here, (string)$r['fp'])]; }
    return $o;
}
/** Forget one device of the own account: the next sign-in from it is announced again. It does not sign that device out — «Sign out everywhere» does. */
function sec_device_forget(int $uid, int $id): bool { if (!sec_dev_has() || $id < 1) return false; return q('DELETE FROM login_devices WHERE id = ? AND user_id = ?', [$id, $uid])->rowCount() > 0; }
function sec_dev_has(): bool { static $h = null; if ($h === null) { try { $h = (bool) scalar("SHOW TABLES LIKE 'login_devices'"); } catch (Throwable $e) { $h = false; } } return $h; }
/** A sign-in from a browser or phone this account has not used before: the person is told. The very first device of an account is written down silently. */
function sec_device_seen(int $uid, string $key, string $label): void {
    try { if (!sec_dev_has() || $uid < 1 || $key === '') return; $fp = sha1($key); $label = mb_substr(trim($label), 0, 80) ?: '—';
        if (scalar('SELECT id FROM login_devices WHERE user_id = ? AND fp = ?', [$uid, $fp])) { q('UPDATE login_devices SET last_at = NOW() WHERE user_id = ? AND fp = ?', [$uid, $fp]); return; }
        $known = (int) scalar('SELECT COUNT(*) FROM login_devices WHERE user_id = ?', [$uid]);
        q('INSERT IGNORE INTO login_devices (user_id, fp, label, first_at, last_at) VALUES (?,?,?,NOW(),NOW())', [$uid, $fp, $label]);
        if (!$known || !function_exists('nf_push') || !function_exists('nf_has') || !nf_has()) return;
        $ip = trim(explode(',', (string)($_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? ''))[0]);
        nf_push([$uid], 'sec:new_device', 'sec:new_device:' . $uid . ':' . substr($fp, 0, 12), t('nf.sec_dev_t', ['d' => $label]), t('nf.sec_dev_b', ['ip' => $ip !== '' ? $ip : '—']), url('account'), null, null);
    } catch (Throwable $e) { /* never blocks a sign-in */ }
}
/** R97-295: wrong passwords and wrong codes are counted per address as well as per account. An account locks after five wrong passwords, but one address trying
 *  one password on many accounts — or names that do not exist, or no name at all — stayed under every account's count. From SEC_ADDR_FAILS refused attempts in
 *  SEC_ADDR_MINUTES minutes the address waits; sessions already open are not touched. Attempts on a locked account are not counted (a colleague who keeps trying
 *  does not stop the office). One statement per sign-in attempt, on the time index; no page is slower. */
const SEC_ADDR_FAILS = 20; const SEC_ADDR_MINUTES = 15;
function sec_addr_blocked(): bool {
    try { $ip = mb_substr(trim(explode(',', (string)($_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? ''))[0]), 0, 45); if ($ip === '') return false;   // the address as login_log() writes it
        return (int) scalar("SELECT COUNT(*) FROM login_log WHERE created_at > NOW() - INTERVAL " . SEC_ADDR_MINUTES . " MINUTE AND ip = ? AND outcome IN ('failed','twofa_failed')", [$ip]) >= SEC_ADDR_FAILS;
    } catch (Throwable $e) { return false; }   // never blocks a sign-in by its own fault
}
function attempt_login(string $email, string $pass): array {
    $email = strtolower(trim($email));
    if (sec_addr_blocked()) return ['ok' => false, 'error' => t('login.addr_wait', ['mins' => SEC_ADDR_MINUTES])];   // R97-295: before the account is read — nothing is learned about it
    $u = one('SELECT cu.*, c.is_active AS c_active FROM customer_users cu
              LEFT JOIN customers c ON c.id = cu.customer_id WHERE cu.email = ?', [$email]);
    // Staff/admin have no customer; a customer account needs an active customer.
    if (!$u || ($u['customer_id'] !== null && !$u['c_active'])) { login_log($u['id'] ?? null, $email, 'failed'); return ['ok' => false, 'error' => t('login.bad')]; }
    if (!$u['is_active'])       { login_log((int)$u['id'], $email, 'disabled'); return ['ok' => false, 'error' => t('login.disabled')]; }
    if (!empty($u['is_demo']) && !defined('API_ROOT')) { login_log((int)$u['id'], $email, 'disabled'); return ['ok' => false, 'error' => t('demo.web')]; }   // R97-169: a demonstration account opens the apps' demonstration only, never the portal

    if ($u['locked_until'] && strtotime($u['locked_until']) > time()) {
        $mins = (int)ceil((strtotime($u['locked_until']) - time()) / 60);
        login_log((int)$u['id'], $email, 'locked'); sec_locked_again($u);   // R97-386
        return ['ok' => false, 'error' => t('login.locked', ['mins' => $mins])];
    }
    if (!password_verify($pass, $u['password_hash'])) {
        $fails = (int)$u['failed_logins'] + 1;
        $lock  = $fails >= 5 ? date('Y-m-d H:i:s', time() + 15 * 60) : null;
        q('UPDATE customer_users SET failed_logins = ?, locked_until = ? WHERE id = ?', [$fails, $lock, $u['id']]);
        login_log((int)$u['id'], $email, $lock ? 'locked' : 'failed');
        if ($lock) sec_notify_locked($u);                                            // GAS-CP-R36-001: the administrators hear about it
        return ['ok' => false, 'error' => $lock ? t('login.lockednow') : t('login.bad')];
    }
    q('UPDATE customer_users SET failed_logins = 0, locked_until = NULL WHERE id = ?', [$u['id']]);

    /* Second factor: everyone whose account requires it (the default) or who
     * has enrolled an authenticator. Before the R6 migration the columns do
     * not exist and sign-in completes in one step. */
    $needs2fa = !empty($u['totp_enabled']) || sec_twofa_must($u);   // R97-255: the General Manager role too
    if ($needs2fa) {
        session_regenerate_id(true);
        $_SESSION['pending_uid'] = (int)$u['id'];
        $_SESSION['pending_at']  = time();
        $_SESSION['twofa_tries'] = 0;
        $_SESSION['enrol_secret'] = empty($u['totp_enabled']) ? totp_secret() : null;   // first time: enrol
        return ['ok' => true, 'twofa' => true];
    }
    finish_login((int)$u['id']);
    return ['ok' => true, 'twofa' => false];
}

/** Complete a sign-in (after the password, or after the second factor). */
function finish_login(int $userId): void {
    $u = one('SELECT * FROM customer_users WHERE id = ?', [$userId]);
    if (!$u) return;
    session_regenerate_id(true);
    unset($_SESSION['pending_uid'], $_SESSION['pending_at'], $_SESSION['twofa_tries'], $_SESSION['enrol_secret']);
    $_SESSION['cu_id'] = $userId;
    $_SESSION['started'] = time(); $_SESSION['ua'] = sec_ua_hash(); $_SESSION['ipn'] = sec_ip_net(); $_SESSION['epoch'] = (int)($u['session_epoch'] ?? 0);   // R49-001
    $_SESSION['wkey'] = bin2hex(random_bytes(12)); $_SESSION['wkey_new'] = true;                                                                 // window marker, handed to the first page
    try { q('UPDATE customer_users SET last_login_at = NOW(), last_seen_at = NOW() WHERE id = ?', [$userId]); }
    catch (Throwable $e) { q('UPDATE customer_users SET last_login_at = NOW() WHERE id = ?', [$userId]); }   // before R6
    if (locale_valid($u['locale'] ?? null)) { $_SESSION['locale'] = $u['locale']; locale($u['locale']); }
    login_log($userId, (string)$u['email'], 'success');
    ls_start($userId);   // R97-123
    sec_device_seen($userId, 'web|' . ls_device(), ls_device());   // R97-255
}

/** The account waiting for its second factor, or null (10-minute window). */
function pending_twofa_user(): ?array {
    $uid = (int)($_SESSION['pending_uid'] ?? 0);
    if (!$uid || time() - (int)($_SESSION['pending_at'] ?? 0) > 600) return null;
    return one('SELECT * FROM customer_users WHERE id = ? AND is_active = 1', [$uid]);
}

/** Step 2 — verify the six-digit code; enrol the authenticator on first use. */
function attempt_twofa(string $code): array {
    $u = pending_twofa_user();
    if (!$u) return ['ok' => false, 'error' => t('login.expired'), 'restart' => true];
    $secret = $_SESSION['enrol_secret'] ?? null;
    $enrolling = (bool)$secret;
    if (!$enrolling) $secret = (string)$u['totp_secret'];
    if ($secret !== '' && totp_verify($secret, $code)) {
        if ($enrolling) {
            q('UPDATE customer_users SET totp_secret = ?, totp_enabled = 1 WHERE id = ?', [$secret, $u['id']]);
            login_log((int)$u['id'], (string)$u['email'], 'twofa_enrolled');
        }
        finish_login((int)$u['id']);
        return ['ok' => true];
    }
    $_SESSION['twofa_tries'] = (int)($_SESSION['twofa_tries'] ?? 0) + 1;
    login_log((int)$u['id'], (string)$u['email'], 'twofa_failed');
    if ($_SESSION['twofa_tries'] >= 5) {
        unset($_SESSION['pending_uid'], $_SESSION['enrol_secret']);
        return ['ok' => false, 'error' => t('twofa.too_many'), 'restart' => true];
    }
    return ['ok' => false, 'error' => t('twofa.bad'), 'restart' => false];
}
