<?php
/** Customer Portal chrome — navy topbar, gold accent, dark sidebar,
 *  as in the approved Figma frame (node 1:2). Mobile: drawer nav.   */

function nav_items(): array {                           // flat list, kept for anything that still asks for it
    $out = [];
    foreach (nav_groups_full() as $g) foreach ($g['items'] as $it) $out[] = [$it[0], $it[1]];
    return $out;
}
/** The grouped menu (R15): Dashboard, then Fleet · Work · Commercial · Library.
 *  Each item = [slug, label, icon]. Import from Excel lives under Settings now. */
/** The menu that is drawn: the full one, or the personal one of the account when it is switched on (R97-355). */
function nav_groups(): array { $g = nav_groups_full(); return function_exists('um_apply') ? um_apply($g) : $g; }
function nav_groups_full(): array {
    static $memo = null; if ($memo !== null) return $memo; $memo = nav_groups_build(); return $memo;
}
function nav_groups_build(): array {
    $staff = function_exists('is_staff') && is_staff();
    $g = [
        ['key' => 'top',        'label' => '',                   'items' => array_values(array_filter([['dashboard', t('nav.dashboard'), '⌂'], $staff ? ['my_approvals', t('apr.title'), '✅'] : null, $staff && function_exists('soc_has') && soc_has() ? ['community', t('soc.title'), '🤝'] : null]))],
        ['key' => 'fleet',      'label' => t('nav.g_fleet'),      'items' => array_values(array_filter([['vessels', t('nav.vessels'), '⚓'], ['projects', t('nav.projects'), '▦'], $staff && function_exists('pjb_has') ? ['project_dash', t('pjb.title'), '◫'] : null, $staff && function_exists('pmt_can_view') && pmt_can_view() ? ['permits', t('pmt.title'), '🪪'] : null, $staff && function_exists('ptl_can_view') && ptl_can_view() ? ['project_tools', t('ptl.title'), '🧰'] : null /* R97-291 */]))],   // R93-001
        ['key' => 'work',       'label' => t('nav.g_work'),       'items' => array_values(array_filter([['tickets', t('nav.tickets'), '🎫'], ['joborders', t('nav.joborders'), '🛠'], $staff && function_exists('sb_can') && sb_can() ? ['system_budgets', t('nav.system_budgets'), '🧮'] : null, ['reports', t('nav.reports'), '📋']]))],   // R90-002 website inbox
        ['key' => 'commercial', 'label' => t('nav.g_commercial'), 'items' => array_values(array_filter([(!function_exists('of_visible') || of_visible()) ? ['offers', t('nav.offers'), '€'] : null, ['approvals', t('nav.approvals'), '✓'], $staff && function_exists('web_sales_home') && ((function_exists('web_inbox_has') && web_inbox_has()) || (function_exists('ws_has') && ws_has()) || mi_has()) ? ['web_sales', t('nav.web_sales'), '🌐'] : null]))],   // R97-027: website inbox, statistics and marine intelligence under one page
        ['key' => 'library',    'label' => t('nav.g_library'),    'items' => array_values(array_filter([['documents', t('nav.docs'), '📁'], function_exists('nl_pu_any') && nl_pu_any() ? ['news', t('nl.pu_news'), '📰'] : null, /* R97-456; R97-457: no own menu line for the writers - Web Sales > Newsletters */ ['support', t('nav.support'), '?']])), 'folded' => true],
    ];
    if (function_exists('eq_has') && eq_has()) $g[1]['items'][] = ['equipment', t('eq.title'), '🔌'];
    if (function_exists('eqs_can') && eqs_can()) $g[1]['items'][] = ['eq_services', t('eqs.title'), '🗓'];   // R97-311
    if ($staff) $g[2]['items'][] = ['timesheets', t('nav.timesheets'), '⏱'];
    if ($staff && function_exists('pl_has') && pl_has()) $g[2]['items'][] = ['planning', t('pl.title'), '🗓'];
    if ($staff && function_exists('io_has') && io_has()) $g[2]['items'][] = ['inout', t('io.title'), '⏱'];
    if ($staff && function_exists('drv_mine_open') && drv_mine_open()) $g[2]['items'][] = ['my_run', t('drv.mine') . ' (' . drv_mine_open() . ')', '🧭'];   // R97-358: shown while transport is given to me
    if ($staff && function_exists('drv_gp_can') && drv_gp_can() && !drv_can()) $g[2]['items'][] = ['transport_request', t('drv.gp_title'), '🙋'];   // R97-411: a person named for general purpose transport
    if ($staff && function_exists('drv_can') && drv_can() && !(function_exists('pr_can') && (pr_can() || (function_exists('prq_can') && prq_can())))) $g[2]['items'][] = ['drivers', t('drv.title'), '🚚'];   // a project manager without the Procurement group   // R97-182
    if ($staff && function_exists('wp_has') && wp_has()) { $g[2]['items'][] = ['myworks', t('wp.my'), '🔧']; if (wp_can_manage(0) || (function_exists('bg_can') && bg_can())) $g[2]['items'][] = ['workload', t('wp.workload'), '📊']; }
    if ($staff && function_exists('ct_has') && ct_has()) $g[3]['items'][] = ['contacts', t('nav.contacts'), '☎'];
    if ($staff && function_exists('grt_can') && grt_has() && grt_can()) $g[3]['items'][] = ['greetings', t('grt.title'), '🎉'];   // R97-400
    if ($staff && function_exists('kpi_can') && kpi_can()) $g[2]['items'][] = ['kpis', t('kpi.title'), '🎯'];
    if ($staff && function_exists('pp_can') && pp_can()) $g[3]['items'][] = ['pipeline', t('pp.title'), '🎯'];   // R75-001
    if ($staff && function_exists('crm_can') && crm_can()) $g[3]['items'][] = ['crm', t('crm.title') . (crm_my_followups() ? ' (' . crm_my_followups() . ')' : ''), '🤝'];   // R97-403
    if ($staff && function_exists('sl_can') && sl_can()) $g[3]['items'][] = ['sales', t('sl.title'), '📈'];
    if ($staff && function_exists('eng_is_management') && eng_has() && (eng_is_management() || eng_is_pm())) $g[2]['items'][] = ['eng_requests', t('eng.requests'), '📐'];   // R47-001 / R48-001
    if (function_exists('kb_has') && kb_has()) $g[4]['items'][] = ['kb', t('kb.title'), '💬'];
    if ($staff && function_exists('td_has') && td_has()) $g[2]['items'][] = ['tasks', t('td.title'), '📅'];
    // R78-003: Accounting is its own group after Commercial — register, proformas, cash flow, collections
    $acc = ['key' => 'accounting', 'label' => t('nav.g_accounting'), 'items' => []];
    if ($staff && function_exists('acc_visible') && acc_visible()) $acc['items'][] = ['acc_reports', t('acc.title'), '🧾'];
    if ($staff && function_exists('pi_can_view') && pi_can_view()) $acc['items'][] = ['proformas', t('pi.title'), '💶'];
    if ($staff && function_exists('cf_can') && cf_can()) $acc['items'][] = ['cashflow', t('cf.title'), '💰'];
    if ($staff && function_exists('col_can') && col_can()) $acc['items'][] = ['collections', t('col.title'), '📥']; if ($staff && function_exists('acd_can') && acd_can()) $acc['items'][] = ['acd_list', t('acd.nav'), '📨'];   /* R97-341 */   // R78-001: accounting · sales · owner · CEO · GM
    if ($staff && function_exists('si_can') && si_can()) $acc['items'][] = ['payables', t('si.title'), '💸'];   // R81-001: accounting · procurement · management
    if ($staff && function_exists('erg_can') && erg_can()) $acc['items'][] = ['ergani', t('erg.nav'), '🪪'];   // R97-379: ERGANI console
    if ($staff && function_exists('pyr_can') && pyr_can()) $acc['items'][] = ['payroll', t('pyr.title'), '🧾'];   // R97-382: payroll — HR, Owner / CEO, the internal accountant
    if ($acc['items']) array_splice($g, 4, 0, [$acc]);
    // R79-001: Procurement group — inventory and suppliers (requisitions, POs, receipts follow in R80)
    if ($staff && function_exists('pr_can') && (pr_can() || (function_exists('prq_can') && prq_can()))) { $prc = ['key' => 'procurement', 'label' => t('nav.g_procurement'), 'items' => []]; if (function_exists('prq_can') && prq_can()) $prc['items'][] = ['requisitions', t('prq.title'), '🧾']; if (!pr_can() && function_exists('po_can') && po_can()) $prc['items'][] = ['purchase_orders', t('po.title'), '🛒'];   /* R97-084: the IT department */ if (pr_can()) { if (function_exists('po_can') && po_can()) $prc['items'][] = ['purchase_orders', t('po.title'), '🛒']; if (function_exists('sbp_can') && sbp_can()) $prc['items'][] = ['system_budgets_proc', t('sbp.nav') . (sbp_waiting() ? ' (' . sbp_waiting() . ')' : ''), '💶'];   /* R97-049 */ $prc['items'][] = ['inventory', t('stk.title'), '📦']; $prc['items'][] = ['suppliers', t('sup.title'), '🏭']; if (function_exists('supn_can') && supn_can()) $prc['items'][] = ['sup_notes', t('supn.nav'), '🔐'];   /* R97-334: Purchasing only */ } if (function_exists('drv_can') && drv_can()) $prc['items'][] = ['drivers', t('drv.title'), '🚚'];   /* R97-358 */ array_splice($g, array_search('library', array_column($g, 'key'), true), 0, [$prc]); }
    // R62-002: HR is its own group in the left column, between Work and Commercial
    $hr = ['key' => 'hr', 'label' => t('nav.g_hr'), 'items' => []];
    if ($staff && function_exists('hr2_has') && hr2_has() && hr_can()) $hr['items'][] = ['hr_dashboard', t('hr.dashboard'), '📊'];
    if ($staff && function_exists('hr2_has') && hr2_has() && hr_person_of_user((int)(current_user()['id'] ?? 0))) $hr['items'][] = ['my_leave', t('hr.my_leave'), '🏖'];   // R54-001
    if ($staff && function_exists('hr2_has') && hr2_has() && (hr_can() || hr_is_manager() || (function_exists('hr_over_can') && hr_over_can()))) $hr['items'][] = ['hr_requests', t('hr.requests'), '📝'];   // R54-001
    if ($staff && function_exists('hr_msg_has') && hr_msg_has() && hr_can()) $hr['items'][] = ['hr_messages', t('hr.msg_pool'), '💬'];   // R97-245
    if ($staff && function_exists('hr_lv_has') && hr_lv_has() && hr_can()) $hr['items'][] = ['hr_leaves', t('hr.leaves'), '🏖'];                      // R61-001
    if ($staff && function_exists('jd_has') && jd_has()) { if (jd_manage() || jd_is_gm() || jd_is_ceo() || (function_exists('hr_is_manager') && hr_is_manager())) $hr['items'][] = ['hr_jds', t('jd.title'), '📄']; if (hr_person_of_user((int)(current_user()['id'] ?? 0))) $hr['items'][] = ['my_jd', t('jd.mine'), '📄']; }   // R97-121
    if ($staff && function_exists('hro_has') && hro_has() && (hro_manage() || hro_my_depts() || hro_my_count())) $hr['items'][] = ['hr_onboarding', t('hro.title') . (hro_my_count() ? ' (' . hro_my_count() . ')' : ''), '✅'];   /* R97-321 */
    if ($staff && function_exists('hre_has') && hre_has()) { if (hre_can()) $hr['items'][] = ['hr_equipment', t('hre.title'), '🧰']; elseif (hre_prep_cats()) $hr['items'][] = ['eq_prepare', t('hre.prep_title'), '🧰']; if (!hre_can() && function_exists('hre_it_member') && hre_it_member()) $hr['items'][] = ['hr_equipment', t('hre.reg_title'), '📋'];   /* R97-289 */ if (hr_person_of_user((int)(current_user()['id'] ?? 0))) $hr['items'][] = ['my_equipment', t('hre.mine'), '🧰']; }   // R97-124
    if ($staff && function_exists('hr_tr_has') && hr_tr_has() && hr_can()) $hr['items'][] = ['hr_training', t('hr.training'), '🎓'];                  // R62-001
    if ($staff && function_exists('hrs_can_view') && hrs_can_view()) $hr['items'][] = ['hr_tests', t('hrs.title'), '🧭'];   // R97-063
    if ($staff && function_exists('rcr_can') && rcr_can()) $hr['items'][] = ['rcr_dashboard', t('rc.title'), '🧲'];   // R89-001
    if ($staff && function_exists('nl_can_dept') && function_exists('hr_can') && (hr_can() || is_cp_admin() || (function_exists('mgmt_can') && mgmt_can())) && nl_dept_has() && nl_can_dept('hr')) $hr['items'][] = ['hr_newsletters', t('nl.hr_title'), '✉'];   // R97-160
    if ($staff && function_exists('hr_targets_has') && hr_targets_has() && (hr_can() || (function_exists('hr_is_manager') && hr_is_manager()))) $hr['items'][] = ['hr_targets', t('hr.targets'), '🎯'];   // R64-001
    if ($staff && function_exists('hra_has') && hra_has() && (hra_can_manage() || hra_can_use())) $hr['items'][] = ['hra', t('hra.title'), '🤖'];   // R67-001
    if ($staff && function_exists('ut_has') && ut_has() && (ut_all() || (function_exists('hr_is_manager') && hr_is_manager()))) $hr['items'][] = ['utilization', t('ut.title'), '📈'];   // R83-001
    if ($staff && function_exists('hr_can') && hr_can()) $hr['items'][] = ['admin_hr', t('hr.settings'), '🗂'];                                        // R61-001: Owner / HR / admin
    // R97-080: IT & Cybersecurity is a group of its own (was an entry of Library): remote support contracts for everybody, the ISMS for its team, the event report for staff
    $it = ['key' => 'it', 'label' => t('nav.g_it'), 'items' => [['cyber', t('rs.title'), '🛡']], 'folded' => true];
    if ($staff && function_exists('ism_can') && ism_can()) $it['items'][] = ['isms', t('ism.nav'), '📚'];
    if ($staff && function_exists('ism_can_marine') && ism_can_marine()) $it['items'][] = ['mcs', t('ism.m_nav'), '🚢'];   // R97-081
    if ($staff && function_exists('ism_has') && ism_has()) $it['items'][] = ['isms_report', t('ism.report_btn'), '🚨'];
    if ($staff && function_exists('itk_has') && itk_has()) $it['items'][] = ['it_help', t('itk.nav') . (itk_open_count() ? ' (' . itk_open_count() . ')' : ''), '🖥'];   // R97-328: IT tickets of the personnel
    if ($staff && function_exists('isd_has') && isd_has() && ($isdN_ = isd_my_unread()) + (int) scalar('SELECT COUNT(*) FROM ism_inc_sends WHERE user_id = ?', [(int)(current_user()['id'] ?? 0)]) > 0) $it['items'][] = ['isms_inc', t('isd.nav') . ($isdN_ ? ' (' . $isdN_ . ')' : ''), '📨'];   // R97-325: only for people an incident was sent to
    array_splice($g, array_search('library', array_column($g, 'key'), true), 0, [$it]);
    if ($staff && function_exists('qh_can') && function_exists('ism_has_ext') && ism_has_ext()) { $qg = ['key' => 'qhse', 'label' => t('nav.g_qhse'), 'items' => [], 'folded' => true]; if (qh_can()) $qg['items'][] = ['qhse', t('qh.nav'), '✅']; $qg['items'][] = ['qhse_lib', t('qh.lib_nav'), '📗']; if (function_exists('xs_has') && xs_has() && (qh_can() || (function_exists('xs_quality') && xs_quality()))) $qg['items'][] = ['project_ms', t('ms.nav'), '🦺']; if (function_exists('hsr_can') && hsr_can()) $qg['items'][] = ['hsr_list', t('hsr.nav'), '📣']; if (function_exists('hr_tr_qm') && hr_tr_qm() && hr_tr_has() && !hr_can()) $qg['items'][] = ['hr_training', t('hr.training'), '🎓'];   /* R97-433: the Quality Manager plans and records the trainings */   /* R97-346 */   /* R97-120 */   /* R97-087: the approved documents, for all staff */ array_splice($g, array_search('library', array_column($g, 'key'), true), 0, [$qg]); }   // R97-086
    if ($hr['items']) array_splice($g, array_search('library', array_column($g, 'key'), true), 0, [$hr]);   // R75-004: HR group after Commercial (and Accounting), before Library
    if ($staff && function_exists('hr_only') && hr_only()) $g = [['key' => 'top', 'label' => '', 'items' => [['hr_dashboard', t('hr.dashboard'), '📊'], ['my_approvals', t('apr.title'), '✅'], ['community', t('soc.title'), '🤝'], ['planning', t('pl.title'), '🗓'], ['inout', t('io.title'), '⏱'], ['hr_requests', t('hr.requests'), '📝'], ['hr_messages', t('hr.msg_pool'), '💬'], ['hr_leaves', t('hr.leaves'), '🏖'], ['hr_training', t('hr.training'), '🎓'], ['hr_jds', t('jd.title'), '📄'], ['hr_equipment', t('hre.title'), '🧰'], ['rcr_dashboard', t('rc.title'), '🧲'], ['hr_newsletters', t('nl.hr_title'), '✉'], ['hr_targets', t('hr.targets'), '🎯'], ['hr_tests', t('hrs.title'), '🧭'], ['permits', t('pmt.title'), '🪪'], ['hra', t('hra.title'), '🤖'], ['admin_hr', t('hr.settings'), '🗂'], ['support', t('nav.support'), '?']]]];   // R51-001 / R55-005 / R61-001: HR sees the board and its settings only
    if ($staff && function_exists('pa_only') && pa_only()) $g = [['key' => 'top', 'label' => '', 'items' => array_values(array_filter([['vessels', t('nav.vessels'), '⚓'], ['contacts', t('nav.contacts'), '☎'], function_exists('crm_can') && crm_can() ? ['crm', t('crm.title') . (crm_my_followups() ? ' (' . crm_my_followups() . ')' : ''), '🤝'] : null, /* R97-409 */ function_exists('co_has') && co_has() ? ['companies', t('co.title'), '🏢'] : null, ['admin_customers', t('cu.title'), '🏛'], function_exists('org_can') && org_can() ? ['organisations', t('org.title'), '🧩'] : null, ['import', t('nav.import'), '⤒'], function_exists('hr2_has') && hr2_has() && hr_person_of_user((int)(current_user()['id'] ?? 0)) ? ['my_leave', t('hr.my_leave'), '🏖'] : null, function_exists('jd_has') && jd_has() && hr_person_of_user((int)(current_user()['id'] ?? 0)) ? ['my_jd', t('jd.mine'), '📄'] : null, function_exists('hre_has') && hre_has() && hr_person_of_user((int)(current_user()['id'] ?? 0)) ? ['my_equipment', t('hre.mine'), '🧰'] : null, ['support', t('nav.support'), '?'], function_exists('soc_has') && soc_has() ? ['community', t('soc.title'), '🤝'] : null]))]];   // R75-005
    if ($staff && function_exists('emp_only') && emp_only()) $g = [['key' => 'top', 'label' => '', 'items' => [['planning', t('hr.my_program'), '🗓'], ['inout', t('io.title'), '⏱'], ['my_approvals', t('apr.title'), '✅'], ['my_leave', t('hr.my_leave'), '🏖'], ['my_jd', t('jd.mine'), '📄'], ['my_equipment', t('hre.mine'), '🧰'], ['hra', t('hra.title'), '🤖'], ['community', t('soc.title'), '🤝']]]];   // R54-001 / R56-002 / R67-001: employee scope
    if ($staff && function_exists('payx_only') && payx_only()) $g = [['key' => 'top', 'label' => '', 'items' => [['payroll', t('pyr.title'), '🧾'], ['manual', t('nav.manual_payroll'), '?']]]];   // R97-382: the external accountant — payroll and its handbook
    if ($staff && function_exists('hr_only') && hr_only() && function_exists('pyr_can') && pyr_can() && isset($g[0]['items'])) $g[0]['items'][] = ['payroll', t('pyr.title'), '🧾'];   // R97-382: the HR role prepares and locks the payroll periods
    if (function_exists('nl_pu_any') && nl_pu_any() && isset($g[0]['items']) && !array_filter($g, fn($x) => in_array('news', array_column($x['items'] ?? [], 0), true))) $g[0]['items'][] = ['news', t('nl.pu_news'), '📰'];   // R97-456: also in the short menus
    if ($staff && function_exists('drv_gp_can') && drv_gp_can() && !drv_can() && isset($g[0]['items']) && !in_array('transport_request', array_merge(...array_map(fn($x) => array_column($x['items'] ?? [], 0), $g)), true)) $g[0]['items'][] = ['transport_request', t('drv.gp_title'), '🙋'];   // R97-411: also in the short menus of the limited roles
    if ($staff && function_exists('drv_mine_open') && drv_mine_open() && ((function_exists('emp_only') && emp_only()) || (function_exists('hr_only') && hr_only()) || (function_exists('pa_only') && pa_only())) && !in_array('my_run', array_column($g[0]['items'], 0), true)) $g[0]['items'][] = ['my_run', t('drv.mine') . ' (' . drv_mine_open() . ')', '🧭'];   // R97-358
    if ($staff && function_exists('hro_has') && hro_has() && ((function_exists('hr_only') && hr_only()) || (((function_exists('emp_only') && emp_only()) || (function_exists('pa_only') && pa_only())) && (hro_my_depts() || hro_my_count())))) $g[0]['items'][] = ['hr_onboarding', t('hro.title') . (hro_my_count() ? ' (' . hro_my_count() . ')' : ''), '✅'];   /* R97-321 */
    if ($staff && function_exists('isd_has') && isd_has() && ((function_exists('hr_only') && hr_only()) || (function_exists('emp_only') && emp_only()) || (function_exists('pa_only') && pa_only())) && (int) scalar('SELECT COUNT(*) FROM ism_inc_sends WHERE user_id = ?', [(int)(current_user()['id'] ?? 0)]) > 0) $g[0]['items'][] = ['isms_inc', t('isd.nav') . (isd_my_unread() ? ' (' . isd_my_unread() . ')' : ''), '📨'];   /* R97-325: the restricted roles have their own menu */
    if ($staff && function_exists('itk_has') && itk_has() && isset($g[0]['items']) && ((function_exists('hr_only') && hr_only()) || (function_exists('emp_only') && emp_only()) || (function_exists('pa_only') && pa_only()))) {   /* R97-328: IT tickets for every restricted role; the IT department gets its own pages */
        $g[0]['items'][] = ['it_help', t('itk.nav') . (itk_open_count() ? ' (' . itk_open_count() . ')' : ''), '🖥'];
        if (function_exists('it_only') && it_only()) { if (function_exists('ism_can') && ism_can()) $g[0]['items'][] = ['isms', t('ism.nav'), '📚']; if (function_exists('ism_can_marine') && ism_can_marine()) $g[0]['items'][] = ['mcs', t('ism.m_nav'), '🚢']; if (function_exists('hre_reg_can') && hre_reg_can()) $g[0]['items'][] = ['hr_equipment', t('hre.title'), '🧰']; if (function_exists('eqp_can_view') && eqp_can_view()) $g[0]['items'][] = ['inv_equipment', t('eqp.title'), '🏷']; if (function_exists('hre_prep_cats') && hre_prep_cats()) $g[0]['items'][] = ['eq_prepare', t('hre.prep_title'), '🎁']; if (function_exists('ism_has') && ism_has()) $g[0]['items'][] = ['isms_report', t('ism.report_btn'), '🚨']; }
    }
    if ($staff && function_exists('pa_only') && pa_only() && isset($g[0]['items'])) $g[0]['items'][] = ['my_approvals', t('apr.title'), '✅'];   // R97-161
    if ($staff && function_exists('ism_has_ext') && ism_has_ext() && ((function_exists('hr_only') && hr_only()) || (function_exists('pa_only') && pa_only()) || (function_exists('emp_only') && emp_only())) && isset($g[0]['items'])) $g[0]['items'][] = ['qhse_lib', t('qh.lib_title'), '📗'];   // R97-087: the approved QHSE documents, also for the restricted accounts
    return $g;
}
/** Badge counts per slug (what is waiting for this user). */
function nav_badges(): array {
    $u = current_user(); if (!$u || !function_exists('cache_remember')) return nav_badges_compute();
    return cache_remember('badges:' . (int)$u['id'], 45, 'nav_badges_compute');   // R69-002: the menu counters cost a dozen queries per page
}
function nav_badges_compute(): array {
    $b = [];
    if (!is_staff() && function_exists('oa_pending')) $b['approvals'] = count(oa_pending());
    if (is_staff() && function_exists('ts_to_approve')) $b['timesheets'] = count(ts_to_approve());
    if (is_staff() && function_exists('apr_waiting_count')) { $n = apr_waiting_count(); if ($n) $b['my_approvals'] = $n; }   // R97-161
    if (is_staff() && function_exists('io_pending_count')) { $n = io_pending_count(); if ($n) $b['inout'] = $n; }   // R97-182
    if (function_exists('tk_attention')) $b['tickets'] = count(tk_attention());
    if (function_exists('td_badge')) $b['tasks'] = td_badge();
    if (!is_staff() && function_exists('of_pending')) $b['offers'] = count(of_pending());
    if (is_staff() && function_exists('hr2_has') && hr2_has()) { $n = 0; if (hr_can()) $n = (int) scalar("SELECT COUNT(*) FROM hr_requests WHERE status = 'pending_hr'"); if (hr_is_manager()) $n += count(array_filter(hr_requests_for('manager'), fn($r) => hr_req_mine($r))); if ($n) $b['hr_requests'] = $n; if (function_exists('hr_msg_has') && hr_msg_has()) { $m = hr_messages_unread(); if (hr_can()) { $m = max($m, function_exists('hr_messages_waiting') ? hr_messages_waiting() : 0); if (function_exists('td_hr_col') && td_hr_col()) { try { $m += (int) scalar("SELECT COUNT(*) FROM tasks WHERE hr_only = 1 AND status = 'open' AND due_at < DATE_ADD(CURDATE(), INTERVAL 1 DAY)"); } catch (Throwable $e) {} } if ($m) $b['hr_messages'] = $m; } elseif ($m) $b['my_leave'] = $m; } }   // R54-001 / R56-002
    if (is_staff() && function_exists('hra_can_manage') && hra_can_manage() && ($n = hra_pending_count())) $b['hra'] = $n;   // R67-001
    if (is_staff() && function_exists('eng_is_management') && eng_has() && (eng_is_management() || eng_is_pm())) $b['eng_requests'] = count(array_filter(eng_requests(['status' => 'pending']), fn($q) => eng_can_decide(['project_id' => (int)$q['project_id'], 'pm_user_id' => null], (string)$q['stage'])));   // R47-001 / R48-001
    if (is_staff() && function_exists('si_my_pending') && function_exists('si_can') && si_can()) $b['payables'] = count(si_my_pending());   // R97-155: payment requests waiting for my decision
    return array_filter($b);
}

/** Settings is one page with tabs (gear icon in the top bar): the account for
 *  everybody; vessel systems, Golden A/S roles, portal accounts and the login
 *  history for administrators. Each tab keeps its own ?p= address.     R9 */
function settings_tab_groups(): array {
    $admin = function_exists('is_cp_admin') && is_cp_admin(); $staff = function_exists('is_staff') && is_staff(); $mgmt = function_exists('mgmt_can') && mgmt_can();
    $G = [[t('stg.me'), [['account', t('nav.account')]]]];
    if ($mgmt && !$admin) $G[] = [t('stg.org'), [['admin_users', t('nav.users')]]];   // R78-001: the Owner / CEO / General Manager manage the portal accounts even without administrator rights
    if ($admin) {
        $org = [['admin_roles', t('nav.roles')], ['admin_disciplines', t('nav.disciplines')]]; if ($mgmt) array_unshift($org, ['admin_users', t('nav.users')]);   // R78-001: accounts — management only
        if (function_exists('pr_admin') && pr_admin()) $org[] = ['admin_procurement', t('stk.settings')];   // R79-001
        if (function_exists('wc_has') && wc_has()) $org[] = ['admin_calendars', t('wc.title')];
        if (function_exists('br_has') && br_has()) $org[] = ['admin_branches', t('br.title')];
        if (function_exists('eng_has') && eng_has()) $org[] = ['admin_engineering', t('eng.settings')];   // R47-002
        if (function_exists('ai_has') && ai_has()) $org[] = ['admin_ai', t('ai.settings')];   // R50-001
        if (function_exists('hr_has') && hr_has() && hr_can()) $org[] = ['admin_hr', t('hr.settings')];   // R51-001 · R77-005: HR / Owner only
        $G[] = [t('stg.org'), $org];
        $fleet = [['admin_customers', t('nav.customers')]];
        if (function_exists('vm_has') && vm_has()) $fleet[] = ['admin_vessel_merge', t('vm.title')];
        $fleet[] = ['admin_systems', t('nav.systems')];
        $G[] = [t('stg.fleet'), $fleet];
        $lists = [];
        if (function_exists('of_has') && of_has() && of_visible()) $lists[] = ['admin_offer_statuses', t('nav.offer_statuses')];
        if (function_exists('td_has') && td_has()) $lists[] = ['admin_task_kinds', t('tdk.title')];
        if (function_exists('iss_cat_table') && iss_cat_table()) $lists[] = ['admin_issue_cats', t('isc.title')];
        if (function_exists('fk_table') && fk_table()) $lists[] = ['admin_file_kinds', t('fkc.title')];
        if (function_exists('et_has') && et_has()) $lists[] = ['admin_email_templates', t('et.title')];
        if (function_exists('rl_has') && rl_has() && of_visible()) $lists[] = ['admin_rate_cards', t('rl.title')];
        if (function_exists('ob_has') && ob_has() && of_visible()) $lists[] = ['admin_offer_texts', t('ob.texts_title')];
        if (function_exists('kpi_has') && kpi_has()) $lists[] = ['admin_kpis', t('kpi.settings')];
        if (function_exists('num_has') && num_has()) $lists[] = ['admin_numbering', t('num.title')];
        if (function_exists('pi_has') && pi_has()) $lists[] = ['admin_offer_classes', t('oc.settings')];
        if (function_exists('sl_has') && sl_has() && of_visible()) $lists[] = ['admin_sales', t('sl.settings')];
        if ($lists) $G[] = [t('stg.lists'), $lists];
    }
    $data = [];
    if ($staff) $data[] = ['import', t('nav.import')];
    if ($admin && function_exists('fd_has') && fd_has()) $data[] = ['fd_import', t('fd.tab')];
    if ($data) $G[] = [t('stg.data'), $data];
    if ($admin) $G[] = [t('stg.system'), array_merge([['admin_log', t('nav.loginlog')]], function_exists('web_has') && web_has() ? [['admin_website', t('web.title')]] : [], [['admin_about', t('nav.about')], ['admin_health', t('ph.title')]], function_exists('ft_has') && ft_has() ? [['admin_trash', t('ft.title')]] : [], function_exists('pn_has') && pn_has() ? [['admin_push', t('pn.title')]] : [], [['license', t('lic.title')]])];   // R90-001
    return $G;
}
function settings_tabs_list(): array {
    $tabs = [];
    foreach (settings_tab_groups() as [$label, $items]) foreach ($items as $it) $tabs[] = $it;
    return $tabs;
}
function is_settings_page(string $slug): bool {
    return in_array($slug, array_column(settings_tabs_list(), 0), true);
}
/** The settings page head + tab strip; the active tab's view prints its own content below. */
function settings_tabs(string $active): void { ?>
<p class="eyebrow"><?= tt('nav.settings') ?></p>
<h1 class="settings-title"><span class="gear-ico" aria-hidden="true"><?= gear_svg() ?></span><?= tt('nav.settings') ?></h1>
<nav class="settings-groups" aria-label="<?= tt('nav.settings') ?>">
  <?php foreach (settings_tab_groups() as [$glabel, $items]): $on = in_array($active, array_column($items, 0), true); ?>
  <div class="stg<?= $on ? ' is-on' : '' ?>"><span class="stg-label"><?= e($glabel) ?></span><div class="tabs settings-tabs">
    <?php foreach ($items as [$slug, $label]): ?><a class="tab<?= $active === $slug ? ' is-on' : '' ?>" href="<?= url($slug) ?>"<?= $active === $slug ? ' aria-current="page"' : '' ?>><?= e($label) ?></a><?php endforeach; ?>
  </div></div>
  <?php endforeach; ?>
</nav>
<?php }
/** Sign-out icon in the top bar (GAS-CP-R36-001). */
function signout_svg(): string {
    return '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">'
         . '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>';
}
function gear_svg(): string {
    return '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">'
         . '<circle cx="12" cy="12" r="3.2"/>'
         . '<path d="M19.4 15a1.7 1.7 0 0 0 .34 1.87l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.7 1.7 0 0 0-1.87-.34 1.7 1.7 0 0 0-1 1.55V21a2 2 0 1 1-4 0v-.09a1.7 1.7 0 0 0-1.1-1.55 1.7 1.7 0 0 0-1.87.34l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06A1.7 1.7 0 0 0 4.6 15a1.7 1.7 0 0 0-1.55-1H3a2 2 0 1 1 0-4h.09A1.7 1.7 0 0 0 4.6 9a1.7 1.7 0 0 0-.34-1.87l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06A1.7 1.7 0 0 0 9 4.6a1.7 1.7 0 0 0 1-1.55V3a2 2 0 1 1 4 0v.09a1.7 1.7 0 0 0 1 1.55 1.7 1.7 0 0 0 1.87-.34l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06A1.7 1.7 0 0 0 19.4 9a1.7 1.7 0 0 0 1.55 1H21a2 2 0 1 1 0 4h-.09a1.7 1.7 0 0 0-1.51 1z"/></svg>';
}

function layout_head(string $title, string $active = ''): void {
    $u = current_user();
    if ($active === 'kb_q') $active = 'kb';
    if ($active === 'request' || $active === 'requests') $active = 'support';
    if ($active === 'task_edit') $active = 'tasks';
    // R18-002 notifications sweep (throttled). R97-044: no longer run while the page is built — it reads news feeds, pulls website statistics and sends
    // newsletters, which made one page a minute wait for other servers. Now: after the page is sent (PHP-FPM / LiteSpeed) or by a background call of the browser.
    if (function_exists('perf_mark')) perf_mark('head');               // R97-046: the page has its data, the HTML starts
    $GLOBALS['nf_bg'] = false;
    if ($u && function_exists('nf_sweep_due') && nf_sweep_due()) { if (nf_can_detach()) register_shutdown_function('nf_sweep_detached'); else $GLOBALS['nf_bg'] = true; }
    ?><!doctype html>
<html lang="<?= e(locale()) ?>" data-theme="<?= e(theme_current()) ?>" data-flt-restored="<?= e(t('flt.restored')) ?>" data-flt-hidden="<?= e(t('flt.hidden')) ?>" data-ss-search="<?= e(t('ss.search')) ?>" data-ss-none="<?= e(t('ss.none')) ?>" data-rt-labels="<?= e(json_encode(['b' => t('rt.bold'), 'i' => t('rt.italic'), 'u' => t('rt.underline'), 'ul' => t('rt.ul'), 'ol' => t('rt.ol'), 'hint' => t('rt.hint')], JSON_UNESCAPED_UNICODE)) ?>"<?= function_exists('mt_users_json') && ($mtJ = mt_users_json()) !== '' ? ' data-mt-users="' . e($mtJ) . '" data-mt-hint="' . e(t('mt.hint')) . '"' : '' ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#0A1B2E">
<title><?= e($title) ?> — <?= e(function_exists('lic_brand') ? lic_brand() : t('app.name')) ?></title>
<script nonce="<?= csp_nonce() ?>">try{if(JSON.parse(localStorage.getItem('gas.rail')||'{}').compact)document.documentElement.classList.add('rail-compact');}catch(e){}</script>
<link rel="icon" href="../assets/favicon.png" type="image/png">
<link rel="apple-touch-icon" href="../assets/favicon.png">
<link rel="stylesheet" href="../assets/portal.css?v=<?= @filemtime(__DIR__ . '/../../assets/portal.css') ?: 1 ?>">
</head>
<body<?php if (function_exists('current_user') && current_user()) echo ' data-idle="' . (60 * (int) sec_cfg('sec_idle_minutes')) . '"';   /* R97-119 */ ?><?php if (function_exists('up_limits')) { $UL = up_limits(); echo ' data-up-file="' . min($UL['file'], PHP_INT_MAX) . '" data-up-total="' . $UL['total'] . '" data-up-files="' . $UL['files'] . '" data-up-msg="' . e(t('up.too_many', ['n' => '{n}', 'max' => $UL['files']]) . '|' . t('up.too_big', ['size' => '{size}', 'max' => up_mb($UL['total'])]) . '|' . t('up.file_big', ['name' => '{name}', 'max' => up_mb($UL['file'])])) . '"'; } ?><?= function_exists('flt_restored') && flt_restored() ? ' data-flt="1"' : '' ?><?php if (!empty($_SESSION['cu_id']) && !empty($_SESSION['wkey']) && function_exists('sec_cfg') && sec_cfg('sec_close_signout')): ?> data-wchk="<?= e((string)$_SESSION['wkey']) ?>"<?= !empty($_SESSION['wkey_new']) ? ' data-wnew="1"' : '' ?><?php $_SESSION['wkey_new'] = false; endif; ?><?= !empty($GLOBALS['nf_bg']) ? ' data-bg="1"' : '' ?><?= function_exists('season_attr') ? season_attr() : '' /* R97-408 */ ?>>
<a class="skip" href="#main"><?= tt('nav.skip') ?></a>

<header class="topbar">
  <button class="navtoggle" id="navtoggle" aria-label="<?= tt('nav.menu') ?>" aria-expanded="false">≡</button>
  <a class="brand" href="<?= url('dashboard') ?>" aria-label="Golden Automation Systems">
    <img class="brand-logo" src="../assets/golden-logo-white.png?v=<?= @filemtime(__DIR__ . '/../../assets/golden-logo-white.png') ?: 1 ?>" alt="Golden Automation Systems">
    <span class="brand-name"><?= e(function_exists('lic_brand') ? lic_brand() : t('app.name')) ?></span>
  </a>
  <div class="spacer"></div>
  <?php if (function_exists('is_staff') && is_staff()): $on = online_users(); ?>
    <details class="online-dd"><summary class="online" title="<?= tt('nav.online_who') ?>"><i></i><?= e(t('nav.online', ['n' => count($on)])) ?> ▾</summary>
      <div class="online-pop"><?php $od = function_exists('online_detail') ? online_detail() : $on; foreach ($od as $o): ?><div class="online-row"><?= avatar_html((int)$o['id'], (string)$o['full_name'], 20, 'ava--inline') ?> <span><b><?= e($o['full_name']) ?></b><?= $o['customer_name'] ? ' <span class="hint">· ' . e($o['customer_name']) . '</span>' : '' ?><br><span class="hint"><?= isset($o['uptime']) && $o['uptime'] !== null ? tt('nav.online_for') . ' ' . e(fmt_uptime((int)$o['uptime'])) : '' ?></span></span></div><?php endforeach; ?><a class="hint" href="<?= url('account') ?>#online" style="display:block;margin-top:6px;"><?= tt('nav.online_more') ?> ›</a></div>
    </details>
  <?php endif; ?>
  <a class="who" href="<?= url('account') ?>" title="<?= tt('nav.myaccount') ?>">
    <?= avatar_html((int)($u['id'] ?? 0), (string)($u['full_name'] ?? ''), 32, 'avatar') ?>
    <span class="name"><?= tt('nav.myaccount') ?></span>
  </a>
  <?= function_exists('rem_head_html') ? rem_head_html() : '' /* R97-310 */ ?>
  <?= function_exists('wl_head_html') ? wl_head_html() : '' ?>
  <?= function_exists('nf_bell_html') ? nf_bell_html($active) : '' ?>
  <?= theme_toggle_html($active) ?>
  <a class="gear<?= is_settings_page($active) ? ' is-here' : '' ?>" href="<?= url('account') ?>" title="<?= tt('nav.settings') ?>" aria-label="<?= tt('nav.settings') ?>"><?= gear_svg() ?></a>
  <?= lang_selector(true) ?>
  <form method="post" action="<?= url($active ?: 'dashboard') ?>" class="signout-f"><?= csrf_field() ?><input type="hidden" name="action" value="logout">
    <button class="gear signout" type="submit" title="<?= tt('nav.signout') ?>" aria-label="<?= tt('nav.signout') ?>"><?= signout_svg() ?></button></form>
</header>
<?php /* R21-003 world clock strip — 24 h, ticking in the browser; home zone framed.  R22-003: click a zone for sunrise / sunset and today's weather (Open-Meteo, fetched by the browser) */
$clocks = function_exists('clk_strip') ? clk_strip() : [['UTC', 'UTC', 'UTC', null, null], ['GR', 'Europe/Athens', 'Athens', 37.98, 23.73]];   // R70-004: UTC + the user's own zones
$wxL = []; foreach (['clear', 'partly', 'cloudy', 'fog', 'drizzle', 'rain', 'snow', 'showers', 'storm', 'sunrise', 'sunset', 'daylight', 'now', 'today', 'rain_p', 'wind', 'loading', 'error', 'source', 'close'] as $k) $wxL[$k] = t('wx.' . $k); ?>
<div class="clockstrip" data-home="Europe/Athens" aria-label="<?= tt('clk.title') ?>" data-wx='<?= e(json_encode($wxL, JSON_UNESCAPED_UNICODE)) ?>'>
  <?php foreach ($clocks as $i => [$code, $tz, $city, $lat, $lon]): $isHome = $tz === 'Europe/Athens'; ?><<?= $lat !== null ? 'button type="button"' : 'span' ?> class="clk<?= $isHome ? ' is-home' : '' ?>" data-tz="<?= e($tz) ?>"<?= $lat !== null ? ' data-lat="' . $lat . '" data-lon="' . $lon . '" data-city="' . e($city) . '" aria-haspopup="dialog"' : '' ?> title="<?= e($city) ?> · <?= e($tz) ?><?= $lat !== null ? ' · ' . tt('wx.click') : '' ?>"><b><?= e($code) ?></b><span class="t">--:--</span><?= $lat !== null && !in_array($code, ['GR', 'AE', 'GB', 'IT', 'NL', 'DE'], true) ? '<i class="c">' . e($city) . '</i>' : '' ?><i class="d"></i><?= $isHome ? '<i class="w" hidden></i><i class="v" aria-hidden="true">▾</i>' : '' ?></<?= $lat !== null ? 'button' : 'span' ?>><?= $i === 0 ? '<span class="sep"></span>' : '' ?><?php endforeach; ?>
  <span class="spacer"></span><span class="clk-date" data-tz="Europe/Athens"></span>
</div>
<div class="clkpop" id="clkpop" hidden role="dialog" aria-label="<?= tt('wx.title') ?>"></div>
<?= function_exists('lic_banner_html') ? lic_banner_html($active) : '' ?>

<div class="shell">
  <aside class="rail" id="rail">
    <?php $badges = nav_badges(); $groupSlugs = []; $nfc = function_exists('nf_counts') ? nf_counts() : []; ?>
    <?php if (function_exists('um_has') && um_has()): $umFull = nav_groups_full(); $umOn = um_on($umFull); $umN = count(um_items($umFull)); $umBack = 'index.php' . (($qs_ = (string)($_SERVER['QUERY_STRING'] ?? '')) !== '' ? '?' . $qs_ : '?p=dashboard');   /* R97-355: full menu / my menu */ ?>
      <form method="post" action="<?= url($active !== '' ? $active : 'dashboard') ?>" class="um-switch" style="display:flex;gap:4px;margin:0 0 8px;"><?= csrf_field() ?><input type="hidden" name="action" value="um_mode"><input type="hidden" name="back" value="<?= e($umBack) ?>">
        <button type="submit" name="mode" value="full" class="um-b<?= $umOn ? '' : ' is-on' ?>" title="<?= tt('um.full') ?>" aria-pressed="<?= $umOn ? 'false' : 'true' ?>"><span class="ic" aria-hidden="true">☰</span><span class="t"><?= tt('um.full') ?></span></button>
        <?php if ($umN): ?><button type="submit" name="mode" value="mine" class="um-b<?= $umOn ? ' is-on' : '' ?>" title="<?= tt('um.mine') ?>" aria-pressed="<?= $umOn ? 'true' : 'false' ?>"><span class="ic" aria-hidden="true">★</span><span class="t"><?= tt('um.mine') ?></span></button>
        <?php else: ?><a class="um-b" href="<?= url('account') ?>#mymenu" title="<?= tt('um.set_up') ?>"><span class="ic" aria-hidden="true">★</span><span class="t"><?= tt('um.mine') ?></span></a><?php endif; ?>
        <?php if ($umOn): ?><a class="um-b um-e" href="<?= url('account') ?>#mymenu" title="<?= tt('um.edit') ?>" aria-label="<?= tt('um.edit') ?>">✎</a><?php endif; ?>
      </form>
    <?php endif; ?>
    <?php $navG = nav_groups(); $favSet = []; $favOn = false;
      if (function_exists('um_fav_has') && um_fav_has()) { $favFull = nav_groups_full(); if (count(um_pages($favFull)) >= 8) { $favOn = true; $fg_ = um_fav_group($favFull); $favSet = array_flip(array_column($fg_['items'], 0)); array_splice($navG, ($navG && $navG[0]['label'] === '') ? 1 : 0, 0, [$fg_]); } }   /* R97-416: favourites under the first lines */ ?>
    <?php if ($favOn): ?><form id="fav-f" method="post" action="<?= url($active !== '' ? $active : 'dashboard') ?>" hidden data-add="<?= tt('um.fav_add') ?>" data-del="<?= tt('um.fav_del') ?>"><?= csrf_field() ?><input type="hidden" name="action" value="um_fav"></form><?php endif; ?>
    <?php foreach ($navG as $g): $isFav = !empty($g['fav']); $sum = 0; foreach ($g['items'] as $it) $sum += $badges[$it[0]] ?? 0; $hasHere = in_array($active, array_column($g['items'], 0), true); $unseen = (int)($nfc[$g['key']] ?? 0); ?>
      <?php if ($g['label'] !== ''): ?>
        <button type="button" class="rail-group<?= !empty($g['folded']) && !$hasHere ? ' is-folded' : '' ?>" data-group="<?= e($g['key']) ?>" aria-expanded="<?= !empty($g['folded']) && !$hasHere ? 'false' : 'true' ?>">
          <span class="t"><?= $isFav ? '★ ' : '' ?><?= e($g['label']) ?></span><?= $unseen ? '<span class="nfdot" role="img" title="' . e(t('nf.unseen_n', ['n' => $unseen])) . '" aria-label="' . e(t('nf.unseen_n', ['n' => $unseen])) . '"></span>' : '' ?><?= $sum && !$isFav ? '<span class="badge badge--group">' . $sum . '</span>' : '' ?><span class="tw" aria-hidden="true">▾</span>
        </button>
      <?php endif; ?>
      <div class="rail-items" data-group="<?= e($g['key']) ?>"<?= $isFav ? ' id="fav-items"' : '' ?>>
      <?php if ($isFav): ?><p class="fav-empty"<?= $g['items'] ? ' hidden' : '' ?>><?= tt('um.fav_empty') ?></p><p class="fav-msg" role="status" hidden></p><?php endif; ?>
      <?php foreach ($g['items'] as [$slug, $label, $icon]): $n = $badges[$slug] ?? 0; $pin = isset($favSet[$slug]); ?>
        <a class="rail-link<?= $active === $slug ? ' is-here' : '' ?>" href="<?= url($slug) ?>" data-slug="<?= e($slug) ?>"<?= $isFav ? ' draggable="true"' : '' ?> title="<?= e($label) ?><?= $n ? ' · ' . $n : '' ?>"><span class="ic" aria-hidden="true"><?= $icon ?></span><span class="t"><?= e($label) ?></span><?= $n ? '<span class="badge">' . $n . '</span><span class="dot" aria-hidden="true"></span>' : '' ?><?php if ($favOn): ?><span class="fav-s<?= $pin ? ' is-fav' : '' ?>" data-fav="<?= e($slug) ?>" role="button" aria-pressed="<?= $pin ? 'true' : 'false' ?>" title="<?= tt($pin ? 'um.fav_del' : 'um.fav_add') ?>" aria-label="<?= tt($pin ? 'um.fav_del' : 'um.fav_add') ?>"></span><?php endif; ?></a>
      <?php endforeach; ?>
      </div>
    <?php endforeach; ?>
    <button type="button" class="rail-collapse" id="railcollapse" title="<?= tt('nav.collapse') ?>" aria-label="<?= tt('nav.collapse') ?>"><span class="t">‹ <?= tt('nav.collapse') ?></span><span class="x">›</span></button>
    <div class="rail-foot">
      <p class="who"><span class="t"><?= e($u['full_name'] ?? '') ?></span><span class="x"><?= avatar_html((int)($u['id'] ?? 0), (string)($u['full_name'] ?? ''), 36) ?></span></p>
      <p class="what"><?= e($u['customer_name'] ?? '') ?></p>
      <form method="post" action="<?= url($active ?: 'dashboard') ?>">
        <?= csrf_field() ?><input type="hidden" name="action" value="logout">
        <button class="btn btn--ghost btn--sm" type="submit" style="color:#DDE4EA;border-color:var(--navy-3);">
          <?= tt('nav.signout') ?></button>
      </form>
    </div>
  </aside>
  <div class="scrim"></div>

  <main id="main" class="sheet">
    <?php foreach (flash_pull() as $f): ?>
      <div class="flash flash--<?= e($f['type']) ?>"><?= e($f['message']) ?></div>
    <?php endforeach; ?>
<?php }

function layout_foot(): void { ?>
    <p class="buildtag"><?= e(CP_NAME) ?> · v<?= e(CP_VERSION) ?> · <?= e(CP_BUILD) ?><?php if (function_exists('lic') && ($LL = lic())): ?> · <?= e(t('lic.licensed_to', ['n' => $LL['licensee'] ?? ''])) ?> · S/N <?= e($LL['serial']) ?><?php endif; ?><?php if (function_exists('is_cp_admin') && is_cp_admin()): ?> · <a href="<?= url('admin_about') ?>"><?= tt('nav.about') ?></a><?php if (function_exists('db_stats')): $ds = db_stats(); ?> · <span class="hint" title="<?= e(t('perf.meter_tip')) ?>"><?= (int)$ds['queries'] ?> q · <?= (int)$ds['page_ms'] ?> ms</span><?php endif; ?><?php endif; ?></p>
    <?php if (function_exists('db_meter_finish')) { db_meter_finish((string)($_GET['p'] ?? 'dashboard')); if (function_exists('hk_tick')) hk_tick(); } ?>
  </main>
</div>
<script nonce="<?= csp_nonce() ?>" src="../assets/portal.js?v=<?= @filemtime(__DIR__ . '/../../assets/portal.js') ?: 1 ?>"></script>
<?php if (is_staff() && function_exists('scn_lookup') && function_exists('stk_has') && stk_has()): /* R97-462: camera scan beside the part, serial-number and lot fields, on phones and tablets */ ?><script nonce="<?= csp_nonce() ?>">window.GASSCAN={url:'index.php?p=scan',csrf:<?= json_encode(csrf_token()) ?>,page:<?= json_encode((string)($_GET['p'] ?? '')) ?>};</script><script nonce="<?= csp_nonce() ?>" defer src="../assets/scan.js?v=<?= @filemtime(__DIR__ . '/../../assets/scan.js') ?: 1 ?>"></script><?php endif; ?>
<?= function_exists('wl_foot_html') ? wl_foot_html() : '' /* R97-194 */ ?>
<?= function_exists('rem_foot_html') ? rem_foot_html() : '' /* R97-310 */ ?>
<?php if (function_exists('ai_can') && ai_can((string)($_GET['p'] ?? ''))): ?><script nonce="<?= csp_nonce() ?>">window.GASAI={page:<?= json_encode((string)($_GET['p'] ?? '')) ?>,csrf:<?= json_encode((string)($_SESSION['csrf'] ?? '')) ?>,t:<?= json_encode(['title' => t('ai.title'), 'fill' => t('ai.fill'), 'write' => t('ai.write'), 'translate' => t('ai.translate'), 'ask' => t('ai.ask'), 'ph_fill' => t('ai.ph_fill'), 'ph_write' => t('ai.ph_write'), 'ph_ask' => t('ai.ph_ask'), 'photo' => t('ai.photo'), 'go' => t('ai.go'), 'apply' => t('ai.apply'), 'apply_all' => t('ai.apply_all'), 'proposals' => t('ai.proposals'), 'none' => t('ai.none'), 'busy' => t('ai.busy'), 'improve' => t('ai.improve'), 'to_en' => t('ai.to_en'), 'field' => t('ai.field'), 'close' => t('btn.cancel'), 'review' => t('ai.review'), 'copy' => t('ai.copy'), 'replace' => t('ai.replace'), 'non_en' => t('ai.non_en')], JSON_UNESCAPED_UNICODE) ?>};</script><script nonce="<?= csp_nonce() ?>" src="../assets/ai.js?v=<?= @filemtime(__DIR__ . '/../../assets/ai.js') ?: 1 ?>"></script><?php endif; ?>
</body>
</html>
<?php }
