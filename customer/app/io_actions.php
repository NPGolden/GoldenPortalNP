<?php
/** In / Out POST actions (GAS-CP-R97-182) — called from index.php before pm_handle_action; every branch redirects. */
declare(strict_types=1);
function io_handle_action(string $action): bool {
    if (!str_starts_with($action, 'io_')) return false;
    if (!function_exists('io_has') || !io_has() || !is_staff()) throw new RuntimeException(t('err.noaccess'));
    $back = fn(string $tab, array $x = []) => redirect('inout', ['tab' => $tab, '_r' => uniqid()] + $x);
    switch ($action) {
        case 'io_consent': if (empty($_POST['agree'])) throw new RuntimeException(t('io.c_tick')); io_consent_accept((int)current_user()['id'], 'portal'); flash('good', t('io.c_done')); $back('my');   // R97-183
        case 'io_punch': io_punch_portal((string)($_POST['kind'] ?? 'in')); flash('good', t(($_POST['kind'] ?? '') === 'out' ? 'io.done_out' : 'io.done_in')); $back('my');
        case 'io_decide': io_decide((int)$_POST['id'], (string)($_POST['status'] ?? ''), (string)($_POST['note'] ?? '')); flash('good', t('sys.saved')); $back('exc');
        case 'io_decide_all': { $n = 0; foreach ((array)($_POST['ids'] ?? []) as $id) { io_decide((int)$id, (string)($_POST['status'] ?? ''), (string)($_POST['note'] ?? '')); $n++; } flash('good', t('io.decided_n', ['n' => $n])); $back('exc'); }
        case 'io_ot_settle': { $n = io_ot_settle_from_post(); flash('good', t(!empty($_POST['undo']) ? 'io.otr_undone' : (!empty($_POST['way']) ? 'io.otr_way_done' : 'io.otr_done'), ['n' => $n])); $back('otreg', array_filter(['from' => $_POST['from'] ?? '', 'to' => $_POST['to'] ?? '', 'state' => $_POST['state'] ?? '', 'user' => (int)($_POST['user'] ?? 0)])); }   // R97-319
        case 'io_ot_pd_agree': io_ot_pd_agree((int)($_POST['uid'] ?? 0), (string)($_POST['day'] ?? ''), (string)($_POST['note'] ?? '')); flash('good', t('pjd.io_agreed')); $back('ot', array_filter(['from' => $_POST['from'] ?? '', 'to' => $_POST['to'] ?? '']));   // R97-337
        case 'io_ot_decide': io_ot_decide((int)$_POST['uid'], (string)$_POST['day'], (string)($_POST['status'] ?? ''), (string)($_POST['note'] ?? ''), (string)($_POST['settle'] ?? ''), (function () { $pk = trim((string)($_POST['project_pick'] ?? '')); if ($pk === '') return (int)($_POST['project_id'] ?? 0); $code = trim(explode(' — ', $pk)[0]); $id = (int) scalar('SELECT id FROM projects WHERE project_code = ? LIMIT 1', [$code]); if (!$id) throw new RuntimeException(t('io.ot_e_project')); return $id; })(), (int)($_POST['subproject_id'] ?? 0)); flash('good', t('sys.saved')); $back('ot', array_filter(['from' => $_POST['from'] ?? '', 'to' => $_POST['to'] ?? '']));
        case 'io_month_notes': { $ym = io_month_ok((string)($_POST['ym'] ?? '')); $n = io_month_notes_save($ym, (array)($_POST['note'] ?? [])); flash('good', t('io.mr_saved', ['n' => $n])); $back('month', ['ym' => $ym, 'all' => !empty($_POST['all']) ? 1 : null]); }   // R97-266
        case 'io_home_ack': if (empty($_POST['agree'])) throw new RuntimeException(t('io.c_tick')); io_home_ack_accept((int)current_user()['id'], 'portal'); flash('good', t('io.home_ack_done')); $back('my');   // R97-393
        case 'io_home_set': $hs_ = io_home_set((int)($_POST['id'] ?? 0)); flash($hs_ === 'asked' ? 'warn' : 'good', t($hs_ === 'asked' ? 'io.home_asked' : 'io.home_ok')); $back('list', array_filter(['from' => $_POST['from'] ?? '', 'to' => $_POST['to'] ?? '', 'user' => (int)($_POST['user'] ?? 0), 'rw' => 1]));   // R97-392
        case 'io_home_clear': io_home_clear((int)($_POST['uid'] ?? 0)); flash('good', t('sys.saved')); $back('sites');   // R97-392
        case 'io_site_save': io_site_save($_POST); flash('good', t('sys.saved')); $back('sites');
        case 'io_settings_save': io_settings_save($_POST); flash('good', t('sys.saved')); $back('sites');
    }
    return false;
}
