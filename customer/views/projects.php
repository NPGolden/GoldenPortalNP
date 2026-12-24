<?php
/**
 * Projects — tree view.                                     GAS-CP-R3-001
 * Main projects (code before "Y.") expand to their sub-projects, each with
 * its 7-stage process line. Staff see every customer; customers their own.
 */
require __DIR__ . '/_layout.php';
$u = require_login();

$q     = trim((string)($_GET['q'] ?? ''));
$staff = is_staff();

/* status filter: Active + On hold by default; an explicit submit (f=1)
   with nothing ticked means "all" */
$allSt = pm_statuses();
$st = array_values(array_intersect((array)($_GET['st'] ?? []), $allSt));
if (!$st && empty($_GET['f'])) $st = array_values(array_intersect($allSt, ['active', 'quoted', 'onhold']));
$fCustomer = $staff ? (int)($_GET['customer'] ?? 0) : 0;
$fVessel   = (int)($_GET['vessel'] ?? 0);
$fPm       = trim((string)($_GET['pm'] ?? ''));
$fIss      = function_exists('iss_has') && iss_has() && in_array($_GET['iss'] ?? '', ['any', 'open', 'in_progress', 'overdue', 'high'], true) ? (string)$_GET['iss'] : '';   // R97-162
$openId    = (int)($_GET['open'] ?? 0);
$fBranch   = $staff && br_has() && br_multi() ? (int)($_GET['branch'] ?? 0) : 0;
$per       = per_page();
$pageNo    = max(1, (int)($_GET['page'] ?? 1));

$res   = project_tree_filtered(['status' => $st, 'customer' => $fCustomer, 'vessel' => $fVessel, 'pm' => $fPm, 'branch' => $fBranch, 'q' => $q, 'iss' => $fIss], $per, ($pageNo - 1) * $per);
$tree  = $res['rows']; $total = $res['total'];
$pmtC = ($staff && function_exists('pmt_can_view') && pmt_can_view() && $tree) ? pmt_project_counts(array_column($tree, 'id')) : [];   // R93-001 work permits per project
if ($tree) { $ids_ = array_map('intval', array_column($tree, 'id'));   /* R97-147: per-project figures of the page in batches */
    if (is_cp_admin() && function_exists('pm_project_footprint_prime')) pm_project_footprint_prime($ids_);
    if (function_exists('br_has') && br_has()) foreach ($tree as $p_) $GLOBALS['_brp'][(int)$p_['id']] = (int)($p_['branch_id'] ?? 0);
    if (function_exists('of_project_prime')) of_project_prime($ids_);
    /* R97-365: the offers table and the tasks card of every project of the page — one statement each instead of one per project; the names of the offer files in one more */
    $otBy = null; if (function_exists('of_has') && of_has() && of_visible()) { $otBy = array_fill_keys($ids_, []); foreach (of_list(['projects' => $ids_]) as $o_) if (isset($otBy[(int)$o_['project_id']])) $otBy[(int)$o_['project_id']][] = $o_;
        $otFilesAll = []; $fi_ = array_values(array_unique(array_filter(array_map(fn($o_) => (int)($o_['file_id'] ?? 0), array_merge([], ...array_values($otBy)))))); if ($fi_) foreach (all('SELECT id, original_name FROM sp_files WHERE id IN (' . implode(',', $fi_) . ')') as $f_) $otFilesAll[(int)$f_['id']] = $f_['original_name']; }
    if ($staff && function_exists('td_card_prime')) td_card_prime($ids_);
    /* R97-386: contacts of the vessels, finance totals of the projects — for the whole page at once */
    if ($staff && function_exists('ct_for_vessel_prime')) ct_for_vessel_prime(array_column($tree, 'vessel_id'));
    if ($staff && function_exists('fs_prime')) fs_prime($ids_);
    $sids_ = array_map('intval', array_merge([], ...array_values(array_map(fn($p_) => array_column($p_['subs'] ?? [], 'id'), $tree))));
    if (function_exists('bg_prime')) bg_prime($sids_);
    if ($staff && $sids_ && function_exists('pd_sub_fed')) {   /* R97-287: what the stage line of every sub-project needs, read for the whole page at once */
        if (function_exists('pd_sub_prime')) pd_sub_prime($sids_);
        if (function_exists('proc_sub_pct_prime')) proc_sub_pct_prime($sids_);
        if (function_exists('eng_rows_prime') && function_exists('eng_sub_with')) { $engW_ = eng_sub_with(); eng_rows_prime($engW_ === null ? $sids_ : array_values(array_filter($sids_, fn($i_) => isset($engW_[$i_])))); } } }
$tkOpen = []; if (function_exists('tk_has') && tk_has() && $tree) { [$tkScope, $tkArgs] = tk_scope(); foreach (all("SELECT t.project_id, COUNT(*) n FROM tickets t LEFT JOIN vessels v ON v.id = t.vessel_id WHERE {$tkScope} AND t.project_id IS NOT NULL AND t.status IN ('open','in_progress','waiting_customer') GROUP BY t.project_id", $tkArgs) as $r) $tkOpen[(int)$r['project_id']] = (int)$r['n'];
    if (function_exists('tk_card_prime')) tk_card_prime(array_values(array_filter(array_map('intval', array_column($tree, 'id')), fn($i_) => !empty($tkOpen[$i_])))); }   /* R97-386 */   // R30-003: open tickets per project
$keep  = array_filter(['q' => $q, 'st' => $st, 'customer' => $fCustomer, 'vessel' => $fVessel, 'pm' => $fPm, 'branch' => $fBranch, 'iss' => $fIss, 'per' => $per, 'f' => 1]);
$issBy = $tree && function_exists('iss_open_by_project') ? iss_open_by_project(array_column($tree, 'id')) : [];   // R97-162: open issues of the page, one query

/* option lists, scoped like the data */
[$scope, $sargs] = scope_sql('p');
$customers = $staff ? all('SELECT id, name FROM customers WHERE is_active = 1 ORDER BY name') : [];
$vesselOpts = all("SELECT DISTINCT v.id, v.name FROM vessels v JOIN projects p ON p.vessel_id = v.id WHERE {$scope} ORDER BY v.name", $sargs);
$pmOpts     = all("SELECT DISTINCT p.project_manager AS pm FROM projects p WHERE {$scope} AND p.project_manager IS NOT NULL AND p.project_manager <> '' ORDER BY 1", $sargs);

$statusPill = function (string $s): string {
    return pill(pm_status_tone($s), t('pr.' . $s));
};
$sel = fn($a, $b) => (string)$a === (string)$b ? ' selected' : '';

$nSub = $res['subs_total'];

$engAl = $staff && function_exists('eng_alerts') && eng_has() ? eng_alerts() : [];   // R47-001
layout_head(t('pr.title'), 'projects');
?>
<div class="page-head">
  <div>
    <h1><?= tt('pr.title') ?></h1>
    <p class="lede" style="margin-bottom:0;"><?= e(t('pr.tree_lede', ['n' => $total, 'm' => $nSub])) ?></p>
  </div>
  <div class="btn-row">
    <?php if (mgmt_can() || is_cp_admin()): $ddN = cache_get('dd_n'); if ($ddN === null || $ddN === false) { try { $ddN = count(sp_doubles()) + (int) scalar("SELECT COUNT(*) FROM (SELECT 1 FROM projects WHERE project_code IS NOT NULL AND project_code <> '' GROUP BY project_code HAVING COUNT(*) > 1) x"); } catch (Throwable $e) { $ddN = 0; } cache_set('dd_n', $ddN, 600); } if ($ddN): /* R97-073 */ ?><a class="btn btn--ghost" href="<?= url('data_doubles') ?>" title="<?= tt('dd.lede') ?>" style="color:#b3261e;">👥 <?= e(t('dd.btn', ['n' => (int)$ddN])) ?></a><?php endif; endif; ?>
    <?php if (is_cp_admin()): ?><a class="btn btn--ghost" href="<?= url('projects_export', $keep) ?>">⤓ <?= tt('ct.export') ?></a><?php endif; ?>
    <?php if ($staff): ?>
      <a class="btn btn--ghost" href="<?= url('import') ?>"><?= tt('nav.import') ?></a>
      <a class="btn btn--gold" href="<?= url('project_new') ?>"><?= tt('pr.new') ?></a>
    <?php endif; ?>
    <?= vg_toggle('projects') ?>
  </div>
</div>

<div class="card card--tight">
  <form method="get" action="index.php" class="fltbar" style="grid-template-columns: 1.4fr auto <?= $staff ? '1fr ' : '' ?>1fr 1fr <?= $fBranch || ($staff && br_has() && br_multi()) ? 'auto ' : '' ?><?= function_exists('iss_has') && iss_has() ? 'auto ' : '' ?>auto auto;">
    <input type="hidden" name="p" value="projects"><input type="hidden" name="f" value="1">
    <div class="field">
      <label for="q"><?= tt('pr.search') ?></label>
      <input id="q" name="q" type="text" value="<?= e($q) ?>" placeholder="<?= tt('pr.search_ph') ?>">
    </div>
    <div class="field">
      <label><?= tt('th.status') ?></label>
      <div class="chips">
        <?php foreach ($allSt as $k): ?>
          <label><input type="checkbox" name="st[]" value="<?= $k ?>"<?= in_array($k, $st, true) ? ' checked' : '' ?>><span><?= e(t('pr.' . $k)) ?></span></label>
        <?php endforeach; ?>
      </div>
    </div>
    <?php if ($staff): ?>
    <div class="field">
      <label for="customer"><?= tt('rp.customer') ?></label>
      <select id="customer" name="customer"><option value=""><?= tt('flt.any') ?></option>
        <?php foreach ($customers as $c): ?><option value="<?= $c['id'] ?>"<?= $sel($c['id'], $fCustomer) ?>><?= e($c['name']) ?></option><?php endforeach; ?>
      </select>
    </div>
    <?php endif; ?>
    <div class="field">
      <label for="vessel"><?= tt('th.vessel') ?></label>
      <select id="vessel" name="vessel"><option value=""><?= tt('flt.any') ?></option>
        <?php foreach ($vesselOpts as $v): ?><option value="<?= $v['id'] ?>"<?= $sel($v['id'], $fVessel) ?>><?= e($v['name']) ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="field">
      <label for="pm"><?= tt('pr.pm') ?></label>
      <select id="pm" name="pm"><option value=""><?= tt('flt.any') ?></option>
        <?php foreach ($pmOpts as $o): ?><option value="<?= e($o['pm']) ?>"<?= $sel($o['pm'], $fPm) ?>><?= e($o['pm']) ?></option><?php endforeach; ?>
      </select>
    </div>
    <?php if ($staff && br_has() && br_multi()): ?>
    <div class="field">
      <label for="branch"><?= tt('br.one') ?></label>
      <select id="branch" name="branch"><option value=""><?= tt('flt.any') ?></option><?= br_options($fBranch ?: null) ?></select>
    </div>
    <?php endif; ?>
    <?php if (function_exists('iss_has') && iss_has()): ?>
    <div class="field">
      <label for="iss"><?= tt('iss.title') ?></label>
      <select id="iss" name="iss"><option value=""><?= tt('flt.any') ?></option><?php foreach (['any' => 'pr.f_iss_any', 'open' => 'pr.f_iss_open', 'in_progress' => 'pr.f_iss_prog', 'overdue' => 'pr.f_iss_overdue', 'high' => 'pr.f_iss_high'] as $ik => $il): ?><option value="<?= $ik ?>"<?= $sel($ik, $fIss) ?>><?= tt($il) ?></option><?php endforeach; ?></select>
    </div>
    <?php endif; ?>
    <div class="field">
      <label for="per"><?= tt('pg.per') ?></label>
      <select id="per" name="per"><?php foreach ([25, 50, 100] as $n): ?><option value="<?= $n ?>"<?= $sel($n, $per) ?>><?= $n ?></option><?php endforeach; ?></select>
    </div>
    <div class="fltbar-actions">
      <button class="btn" type="submit"><?= tt('btn.apply') ?></button>
      <a class="btn btn--ghost" href="<?= url('projects', ['reset' => 1, 'reset' => 1]) ?>"><?= tt('btn.clear') ?></a>
    </div>
  </form>
</div>

<?php if (!$tree): ?>
  <div class="card"><div class="empty"><p><?= $total === 0 && ($q !== '' || $fCustomer || $fVessel || $fPm !== '' || $st !== array_values(array_intersect($allSt, ['active', 'quoted', 'onhold']))) ? tt('flt.none') : tt('pr.empty') ?></p></div></div>
<?php else: ?>
<?= process_legend() ?>
<?php $vg = vg_on('projects'); if ($vg) $tree = vg_sort($tree, 'vessel'); $vgCounts = []; foreach ($tree as $p) { $vgCounts[(string)($p['vessel'] ?? '')] = ($vgCounts[(string)($p['vessel'] ?? '')] ?? 0) + 1; } $vgLast = null; ?>
<div class="ptree vg-root">
  <?php foreach ($tree as $i => $p): $pinv = project_inv_summary($p['subs']); $pof = of_has() ? of_project_summary((int)$p['id']) : null; $ofBySub = []; if ($pof) foreach ($pof['rows'] as $o) $ofBySub[(int)($o['subproject_id'] ?? 0)][] = $o;   /* R77-021: one offers query per project */ $vgV = (string)($p['vessel'] ?? '');
    if ($vg && $vgV !== $vgLast) { $vgLast = $vgV; echo '<div class="vg-hdr vg-h" data-vg-h="' . e(vg_slug($vgV)) . '"><button type="button" class="vg-btn"><span class="vg-tw">' . vg_icon('chev') . '</span> ' . ($vgV !== '' ? e($vgV) : tt('vg.no_vessel')) . ' <span class="hint">' . $vgCounts[$vgV] . '</span></button></div>'; } ?>
    <details id="pr<?= (int)$p['id'] ?>" <?= ($openId ? $openId === (int)$p['id'] : ($i === 0 || $q !== '')) ? 'open' : '' ?><?= $vg ? ' data-vg="' . e(vg_slug($vgV)) . '"' : '' ?>>
      <summary>
        <span class="tw">▶</span>
        <span>
          <span class="pcode"><?= e($p['project_code'] ?: ($p['erp_code'] ?: '—')) ?></span><?php if ($staff && br_has() && br_multi()): ?> <?= br_pill(br_of((int)$p['id'])) ?><?php endif; ?>
          <span class="pname"><?= e($p['name']) ?></span>
        </span>
        <span class="pmeta">
          <?php if ($p['vessel']): ?><?= e($p['vessel']) ?><?php elseif ($staff): $vGuess = pr_vessel_guess($p); ?><span class="bg-neg" title="<?= tt('pr.novessel_hint') ?>">⚓ <?= tt('pr.novessel') ?></span>
            <?php if ($vGuess): ?> <form method="post" action="<?= url('projects') ?>" class="inline" style="display:inline;"><?= csrf_field() ?><input type="hidden" name="action" value="project_vessel"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><input type="hidden" name="vessel_id" value="<?= (int)$vGuess['id'] ?>"><button class="linkbtn" type="submit" style="font:inherit;color:var(--gold-text);"><?= e(t('pr.link_vessel', ['v' => $vGuess['name']])) ?></button></form><?php else: ?> <a href="<?= url('project_edit', ['id' => $p['id']]) ?>" style="font-size:12px;"><?= tt('pr.set_vessel') ?></a><?php endif; ?>
          <?php else: ?><?= tt('pr.novessel') ?><?php endif; ?>
          <?php if (is_staff()): ?> · <?= e($p['customer_name'] ?? '') ?><?php endif; ?>
          <?php if ($p['project_manager']): ?><br>PM: <?= e($p['project_manager']) ?><?php endif; ?>
        </span>
        <span class="psum">
          <?php if ($p['subs']): ?><span><?= process_line(project_stage_avg($p['subs']), true) ?></span>
          <?php if (is_staff() && function_exists('fs_pills') && fin_visible() && ($fsp = fs_pills((int)$p['id']))): ?><span class="pfs"><?= $fsp ?></span><?php endif; ?>
          <?php if (inv_has() && $staff): /* R97-454: staff only */ ?><span class="pinv" title="<?= tt('inv.title') ?>"><b class="f"><?= $pinv['full'] ?></b> <?= tt('inv.short_full') ?> · <b class="p"><?= $pinv['partial'] ?></b> <?= tt('inv.short_partial0') ?> · <b class="n"><?= $pinv['none'] ?></b> <?= tt('inv.short_none') ?></span><?php endif; ?>
          <?php if ($pof && $pof['n'] && of_visible()): ?><span class="pinv pof" title="<?= tt('of.title') ?>"><?= tt('of.title') ?>: <b class="p"><?= $pof['sent'] ?></b> <?= tt('of.st_sent') ?> <?= $pof['sent'] ? '(' . e(of_money($pof['sent_amount'])) . ($pof['oldest_sent'] > 14 ? ' · ' . $pof['oldest_sent'] . ' ' . tt('tk.d') : '') . ')' : '' ?> · <b class="f"><?= $pof['approved'] ?></b> <?= tt('of.st_approved') ?> <?= $pof['approved'] ? '(' . e(of_money($pof['approved_amount'])) . ')' : '' ?></span><?php endif; ?>
          <?php endif; ?>
        </span>
        <span title="<?= !empty($p['activated_at']) && $p['status'] === 'active' ? e(t('pr.active_since', ['d' => fmt_date($p['activated_at'])])) : ($p['status'] === 'quoted' ? tt('pr.quoted_hint') : '') ?>"><?= $statusPill($p['status']) ?></span>
        <span class="pmeta"><?= e(t('pr.nsubs', ['n' => count($p['subs'])])) ?><?php if (!empty($pmtC[(int)$p['id']])): ?> · <?= pmt_project_pill((int)$p['id'], $pmtC[(int)$p['id']]) ?><?php endif; ?><?php if (!empty($tkOpen[(int)$p['id']])): ?> · <a class="pill pill--gold" href="<?= url('tickets', ['view' => 'open', 'project' => $p['id'], 'status' => 'open_all']) ?>" title="<?= tt('tk.open_in_project') ?>">🎫 <?= (int)$tkOpen[(int)$p['id']] ?></a><?php endif; ?></span>
      </summary>
      <div class="subs">
        <?php if ($pof && $pof['n'] && of_visible()): ?><details class="ot-tree fold" data-fold="offers-<?= (int)$p['id'] ?>"><summary class="fold-sum"><span class="fold-tw">▸</span> <?= tt('of.title') ?> <span class="count"><?= (int)$pof['n'] ?></span></summary><?php $otRows = $otBy !== null && isset($otBy[(int)$p['id']]) ? $otBy[(int)$p['id']] : of_list(['project' => (int)$p['id']]); $otShowSub = true; $otNewUrl = url('offer_edit', ['project' => $p['id']]); require __DIR__ . '/_offers_table.php'; ?></details><?php elseif (of_has() && is_staff() && of_visible()): ?><p class="hint ot-none"><?= tt('of.none_here') ?> <a href="<?= url('offer_edit', ['project' => $p['id']]) ?>">+ <?= tt('of.new') ?></a></p><?php endif; ?>
        <?php if (!empty($issBy[(int)$p['id']])): $iR = $issBy[(int)$p['id']]; $iO = count(array_filter($iR, fn($x) => $x['status'] === 'open')); $iD = count(array_filter($iR, 'iss_overdue')); $iSub0 = (int)($p['subs'][0]['id'] ?? 0); /* R97-162 */ ?>
        <details class="ot-tree fold"<?= $fIss ? ' open' : '' ?> data-fold="issues-<?= (int)$p['id'] ?>"><summary class="fold-sum"><span class="fold-tw">▸</span> <?= tt('iss.title') ?> <span class="count"><?= count($iR) ?></span> <span class="hint" style="font-weight:400;"><?= e(t('pr.iss_sum', ['o' => $iO, 'p' => count($iR) - $iO])) ?><?= $iD ? ' · <b style="color:#b3261e;">' . $iD . ' ' . tt('iss.overdue') . '</b>' : '' ?></span></summary>
          <div class="table-scroll"><table class="tbl"><thead><tr><th><?= tt('iss.no') ?></th><th><?= tt('pr.iss_issue') ?></th><th><?= tt('pr.iss_sub') ?></th><?php if (iss_has_cat()): ?><th><?= tt('iss.category') ?></th><?php endif; ?><th><?= tt('iss.side') ?></th><th><?= tt('pr.iss_assignee') ?></th><th><?= tt('iss.due') ?></th><th><?= tt('th.status') ?></th></tr></thead><tbody>
          <?php foreach (array_slice($iR, 0, 15) as $ii): $iSid = (int)($ii['subproject_id'] ?: $iSub0); $iUrl = $iSid ? url('subproject', ['id' => $iSid, 'tab' => 'issues', 'ist' => '']) . '#iss-' . (int)$ii['id'] : ''; ?><tr>
            <td class="mono" style="white-space:nowrap;"><?= $iUrl ? '<a href="' . e($iUrl) . '">' . e($ii['issue_no'] ?? '#' . $ii['id']) . '</a>' : e($ii['issue_no'] ?? '#' . $ii['id']) ?></td>
            <td><?= e($ii['title']) ?> <?= iss_priority_pill((string)$ii['priority']) ?></td><td class="hint"><?= e(trim(($ii['sub_code'] ?? '') . ' ' . ($ii['sub_name'] ?? '')) ?: '—') ?></td>
            <?php if (iss_has_cat()): ?><td><?= !empty($ii['category']) ? iss_cat_pill((string)$ii['category']) : '—' ?></td><?php endif; ?>
            <td><?= e(iss_sides()[$ii['owner_side']] ?? '') ?></td><td><?= e((string)($ii['assignee'] ?? '') ?: '—') ?></td>
            <td style="white-space:nowrap;<?= iss_overdue($ii) ? 'color:#b3261e;font-weight:700;' : '' ?>"><?= $ii['due_on'] ? e(fmt_date($ii['due_on'])) : '—' ?></td><td><?= iss_status_pill((string)$ii['status']) ?></td>
          </tr><?php endforeach; ?></tbody></table></div>
          <?php if (count($iR) > 15): ?><p class="hint"><?= e(t('pr.iss_more', ['n' => count($iR) - 15])) ?></p><?php endif; ?>
        </details><?php endif; ?>
        <?php if (function_exists('td_card_html') && ($tdc = td_card_html(['project' => (int)$p['id']], url('task_edit', ['project' => $p['id']]), true, 6)) !== ''): ?><div class="ot-tree td-tree"><?= $tdc ?></div><?php endif; ?>
        <?php if (function_exists('tk_card_html') && !empty($tkOpen[(int)$p['id']]) && ($tkc = tk_card_html((int)$p['id'], url('ticket_edit', ['project' => $p['id']]), 6)) !== ''): ?><div class="ot-tree tk-tree"><?= $tkc ?></div><?php endif; ?>
        <?php if ($staff && function_exists('pmt_card_html') && !empty($pmtC[(int)$p['id']]) && ($pmc = pmt_card_html((int)$p['id'], pmt_can_edit((int)$p['id']) ? url('permit_edit', ['project' => $p['id']]) : null, 6)) !== ''): ?><div class="ot-tree tk-tree"><?= $pmc ?></div><?php endif; ?>
        <?php if (!$p['subs'] && !empty($p['subs_hidden'])): ?>
          <p class="hint" style="padding:8px 0;"><?= e(t('pr.completed_hidden', ['n' => (int)$p['subs_hidden']])) ?> · <a href="<?= url('projects', array_filter($_GET + ['p' => null, 'sc' => 1])) ?>"><?= tt('pr.show_completed') ?></a></p>
        <?php elseif (!$p['subs']): ?>
          <p class="hint" style="padding:8px 0;"><?= tt('pr.nosubs') ?>
            <?php if (is_staff()): ?> <a href="<?= url('subproject_new', ['project' => $p['id']]) ?>"><?= tt('pr.addsub') ?></a>
            · <a href="<?= url('project_edit', ['id' => $p['id']]) ?>"><?= tt('pr.edit') ?></a><?php endif; ?>
          </p>
        <?php else: ?>
          <details class="fold subs-fold" open data-fold="subs-<?= (int)$p['id'] ?>"><summary class="fold-sum"><span class="fold-tw">▸</span> <?= tt('pr.subprojects') ?> <span class="count"><?= count($p['subs']) ?></span><?php if (!empty($p['subs_hidden'])): ?> <a class="hint" style="font-weight:400;margin-left:8px;" href="<?= url('projects', array_filter($_GET + ['p' => null, 'sc' => 1])) ?>#p<?= (int)$p['id'] ?>"><?= e(t('pr.completed_hidden', ['n' => (int)$p['subs_hidden']])) ?> ›</a><?php elseif (!empty($_GET['sc'])): ?> <a class="hint" style="font-weight:400;margin-left:8px;" href="<?= url('projects', array_filter(array_diff_key($_GET, ['p' => 1, 'sc' => 1]))) ?>"><?= tt('pr.hide_completed') ?></a><?php endif; ?></summary>
          <?php foreach ($p['subs'] as $s): ?>
            <a class="sub" href="<?= url('subproject', ['id' => $s['id']]) ?>">
              <span class="scode"><?= e($s['code'] ?: '—') ?></span>
              <span><span class="sname"><?= e($s['name']) ?><?php if ($staff && isset($engAl[(int)$s['id']])): ?> <?= eng_state_pill($engAl[(int)$s['id']]) ?><?php endif; ?></span>
                    <span class="ssys"><?= e($s['system_name'] ?: '') ?></span></span>
              <span><?= process_line($staff && function_exists('pd_sub_fed') ? $s + ['_fed' => pd_sub_fed((int)$s['id'])] : $s, true) ?></span>
              <span><?= overall_pill($s) ?></span>
              <span><?= inv_has() ? inv_pill($s, true) : '' ?><?= !empty($ofBySub[(int)$s['id']]) && of_visible() ? ' ' . of_sub_pills($ofBySub[(int)$s['id']]) : '' ?><?= function_exists('bg_pill') ? ' ' . bg_pill($s) : '' ?></span>
            </a>
          <?php endforeach; ?>
          </details>
        <?php endif; ?>
          <?php if (is_staff() && ($p['subs'] || !empty($p['subs_hidden']))): ?>
            <p style="margin:10px 0 0;"><a class="btn btn--ghost btn--sm" href="<?= url('project_edit', ['id' => $p['id']]) ?>">✎ <?= tt('pr.edit') ?></a>
               <a class="btn btn--ghost btn--sm" href="<?= url('subproject_new', ['project' => $p['id']]) ?>">+ <?= tt('pr.addsub') ?></a>
               <a class="btn btn--ghost btn--sm" href="<?= url('drawings', ['project' => $p['id']]) ?>"><?= tt('dr.title') ?></a>
               <a class="btn btn--ghost btn--sm" href="<?= url('overlay', ['project' => $p['id']]) ?>"><?= tt('ga.title') ?></a>
               <a class="btn btn--ghost btn--sm" href="<?= url('weekly', ['project' => $p['id']]) ?>"><?= tt('wk.title') ?></a><?php if (function_exists('bg_can') && bg_can()): ?> <a class="btn btn--ghost btn--sm" href="<?= url('cost_control', ['project' => $p['id']]) ?>">€ <?= tt('bg.board_title') ?></a><?php endif; ?><?php if (function_exists('rk_has') && rk_has() && $staff): ?> <a class="btn btn--ghost btn--sm" href="<?= url('risks', ['project' => $p['id']]) ?>">⚠ <?= tt('rk.title') ?></a><?php endif; ?><?php if (function_exists('fr_can') && fr_can()): ?> <a class="btn btn--ghost btn--sm" href="<?= url('report_fin', ['project' => $p['id']]) ?>">💶 <?= tt('fr.title') ?></a><?php endif; ?><?php if (function_exists('cf_can') && cf_can()): ?> <a class="btn btn--ghost btn--sm" href="<?= url('cashflow', ['project' => $p['id']]) ?>">💰 <?= tt('cf.title') ?></a><?php endif; ?>
               <?php if (of_visible()): ?><a class="btn btn--ghost btn--sm" href="<?= url('offers', ['project' => $p['id']]) ?>"><?= tt('of.title') ?></a><?php endif; ?>
               <a class="btn btn--ghost btn--sm" href="<?= url('tickets', ['view' => 'open', 'project' => $p['id'], 'status' => 'open_all']) ?>"><?= tt('nav.tickets') ?></a>
               <?php if (function_exists('pmt_can_view') && pmt_can_view()): ?><a class="btn btn--ghost btn--sm" href="<?= url('permits', ['project' => $p['id']]) ?>">🪪 <?= tt('pmt.title') ?></a><?php endif; ?>
               <?php if (function_exists('wf_has') && wf_has()): ?><a class="btn btn--ghost btn--sm" href="<?= url('wf', ['project' => $p['id']]) ?>">🗓 <?= tt('wf.title') ?></a><?php endif; ?>
               <?php if ($staff && function_exists('pjb_has')): ?><a class="btn btn--gold btn--sm" href="<?= url('project_dash', ['project' => $p['id']]) ?>">▦ <?= tt('pjb.title') ?></a><?php endif; ?><a class="btn btn--ghost btn--sm" href="<?= url('monthly', ['project' => $p['id']]) ?>"><?= tt('mo.title') ?></a><?php if ($staff && function_exists('xs_has') && xs_has()): ?><a class="btn btn--ghost btn--sm" href="<?= url('project_ms', ['project' => $p['id']]) ?>">🏁 <?= tt('ms.title') ?></a><?php endif; ?>
               <a class="btn btn--ghost btn--sm" href="<?= url('jo_list', ['project' => $p['id']]) ?>"><?= tt('jo.plural') ?></a>
               <a class="btn btn--ghost btn--sm" href="<?= url('fsr_list', ['project' => $p['id']]) ?>"><?= tt('fsr.plural') ?></a>
               <a class="btn btn--ghost btn--sm" href="<?= url('isr_list', ['project' => $p['id']]) ?>"><?= tt('isr.plural') ?></a>
               <a class="btn btn--ghost btn--sm" href="<?= url('timesheets', ['view' => 'all', 'project' => $p['id']]) ?>"><?= tt('nav.timesheets') ?></a>
               <a class="btn btn--ghost btn--sm" href="<?= url('manhours', ['project' => $p['id']]) ?>"><?= tt('mh.title') ?></a>
               <?php if (is_cp_admin()): $fp = pm_project_footprint((int)$p['id']); $label = $p['project_code'] ?: $p['name']; ?>
               <form method="post" action="<?= url('projects') ?>" style="display:inline;" data-lock
                     data-confirm="<?= e(t('pr.delete_confirm', ['code' => $label] + $fp)) ?>"
                     data-confirm-title="<?= tt('dlg.title') ?>" data-confirm-ok="<?= tt('btn.delete') ?>" data-confirm-cancel="<?= tt('btn.cancel') ?>" data-confirm-danger>
                 <?= csrf_field() ?><input type="hidden" name="action" value="project_delete"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                 <button class="btn btn--ghost btn--sm btn--danger-ghost" type="submit">🗑 <?= tt('btn.delete') ?></button>
               </form>
               <?php endif; ?></p>
          <?php elseif (!is_staff() && ($p['subs'] || !empty($p['subs_hidden']))): ?>
            <p style="margin:10px 0 0;">
               <a class="btn btn--ghost btn--sm" href="<?= url('drawings', ['project' => $p['id']]) ?>"><?= tt('dr.title') ?></a>
               <a class="btn btn--ghost btn--sm" href="<?= url('overlay', ['project' => $p['id']]) ?>"><?= tt('ga.title') ?></a>
               <a class="btn btn--ghost btn--sm" href="<?= url('weekly', ['project' => $p['id']]) ?>"><?= tt('wk.title') ?></a><?php if (function_exists('bg_can') && bg_can()): ?> <a class="btn btn--ghost btn--sm" href="<?= url('cost_control', ['project' => $p['id']]) ?>">€ <?= tt('bg.board_title') ?></a><?php endif; ?><?php if (function_exists('rk_has') && rk_has() && $staff): ?> <a class="btn btn--ghost btn--sm" href="<?= url('risks', ['project' => $p['id']]) ?>">⚠ <?= tt('rk.title') ?></a><?php endif; ?><?php if (function_exists('fr_can') && fr_can()): ?> <a class="btn btn--ghost btn--sm" href="<?= url('report_fin', ['project' => $p['id']]) ?>">💶 <?= tt('fr.title') ?></a><?php endif; ?><?php if (function_exists('cf_can') && cf_can()): ?> <a class="btn btn--ghost btn--sm" href="<?= url('cashflow', ['project' => $p['id']]) ?>">💰 <?= tt('cf.title') ?></a><?php endif; ?>
               <?php if ($staff && function_exists('pjb_has')): ?><a class="btn btn--gold btn--sm" href="<?= url('project_dash', ['project' => $p['id']]) ?>">▦ <?= tt('pjb.title') ?></a><?php endif; ?><a class="btn btn--ghost btn--sm" href="<?= url('monthly', ['project' => $p['id']]) ?>"><?= tt('mo.title') ?></a><?php if ($staff && function_exists('xs_has') && xs_has()): ?><a class="btn btn--ghost btn--sm" href="<?= url('project_ms', ['project' => $p['id']]) ?>">🏁 <?= tt('ms.title') ?></a><?php endif; ?>
               <a class="btn btn--ghost btn--sm" href="<?= url('jo_list', ['project' => $p['id']]) ?>"><?= tt('jo.plural') ?></a>
               <a class="btn btn--ghost btn--sm" href="<?= url('fsr_list', ['project' => $p['id']]) ?>"><?= tt('fsr.plural') ?></a>
               <a class="btn btn--ghost btn--sm" href="<?= url('isr_list', ['project' => $p['id']]) ?>"><?= tt('isr.plural') ?></a></p>
          <?php endif; ?>
        <?php if (is_staff() && !empty($p['vessel_id']) && function_exists('ct_has') && ct_has()): ?>
        <details class="cv-details"><summary><?= tt('ct.title') ?> — <?= e($p['vessel']) ?> <?= pill('navy', t('tk.internal')) ?></summary>
          <?php $cvVesselId = (int)$p['vessel_id']; $cvCompact = true; require __DIR__ . '/_contacts_vessel.php'; ?>
        </details>
        <?php endif; ?>
      </div>
    </details>
  <?php endforeach; ?>
</div>
<?= pager_html('projects', $pageNo, $total, $per, $keep) ?>
<?php endif; ?>
<?php if ($staff && is_cp_admin()): $gen = all("SELECT p.id, p.project_code, p.name, p.created_at, p.vessel_id, v.name AS vessel FROM projects p LEFT JOIN vessels v ON v.id = p.vessel_id WHERE p.project_code LIKE 'GEN-%' ORDER BY p.created_at DESC"); if ($gen): if (function_exists('pm_project_refs_prime')) pm_project_refs_prime(array_column($gen, 'id'));   /* R97-265 */ ?>
<div class="card" id="gen-projects">
  <h2>🗂 <?= tt('pr.gen_title') ?> <span class="hint" style="display:inline;margin-left:6px;"><?= count($gen) ?></span></h2>
  <p class="hint"><?= tt('pr.gen_hint') ?></p>
  <div class="table-scroll"><table class="tbl"><thead><tr><th><?= tt('th.code') ?></th><th><?= tt('nav.vessels') ?></th><th><?= tt('th.date') ?></th><th><?= tt('pr.gen_refs') ?></th><th></th></tr></thead><tbody>
  <?php foreach ($gen as $g): $refs = pm_project_refs((int)$g['id']); $label = []; foreach ($refs as $k => $n) $label[] = $n . ' ' . t('pr.ref_' . $k); ?>
    <tr><td><a href="<?= url('projects', ['q' => $g['project_code']]) ?>"><b><?= e($g['project_code']) ?></b></a><br><span class="hint"><?= e($g['name']) ?></span></td><td><?= e((string)$g['vessel']) ?></td><td class="hint"><?= e(fmt_date(substr((string)$g['created_at'], 0, 10))) ?></td>
      <td><?= $label ? e(implode(' · ', $label)) : '<span class="hint">' . tt('pr.gen_empty') . '</span>' ?>
        <?php if ($refs): $rows = pm_project_ref_rows((int)$g['id']); ?><details style="margin-top:4px;"><summary class="hint" style="cursor:pointer;"><?= tt('pr.gen_show') ?></summary><ul class="hint" style="margin:4px 0 0 16px;padding:0;">
          <?php foreach ($rows as $x): ?><li><a href="<?= $x['href'] ?>"><?= e($x['label']) ?></a> <span><?= e(t('pr.ref_' . ['file' => 'files', 'offer' => 'offers', 'fsr' => 'fsr', 'isr' => 'isr', 'acc' => 'acc', 'ticket' => 'tickets'][$x['t']])) ?><?= $x['sub'] !== '' ? ' · ' . e($x['sub']) : '' ?></span></li><?php endforeach; ?></ul>
          <?php $tg = all("SELECT id, project_code, name FROM projects WHERE vessel_id = ? AND id <> ? AND project_code NOT LIKE 'GEN-%' AND status <> 'completed' ORDER BY project_code DESC", [(int)$g['vessel_id'], (int)$g['id']]); if ($tg): ?>
          <form method="post" action="<?= url('projects') ?>" class="inline" style="margin-top:6px;display:flex;gap:6px;align-items:center;flex-wrap:wrap;" data-lock data-confirm="<?= e(t('pr.gen_move_confirm', ['code' => $g['project_code']])) ?>" data-confirm-title="<?= tt('dlg.title') ?>" data-confirm-ok="<?= tt('pr.gen_move') ?>"><?= csrf_field() ?><input type="hidden" name="action" value="gen_move"><input type="hidden" name="id" value="<?= (int)$g['id'] ?>">
            <select name="to" required style="max-width:320px;"><option value=""><?= tt('doc.pick_project') ?></option><?php foreach ($tg as $x): ?><option value="<?= (int)$x['id'] ?>"><?= e(trim(($x['project_code'] ?: '') . ' ' . $x['name'])) ?></option><?php endforeach; ?></select><button class="btn btn--ghost btn--sm" type="submit">⇢ <?= tt('pr.gen_move') ?></button></form>
          <?php else: ?><p class="hint" style="margin:6px 0 0;"><?= tt('pr.gen_move_none') ?> <a href="<?= url('project_new', ['vessel' => (int)$g['vessel_id']]) ?>"><?= tt('pr.new') ?></a></p><?php endif; ?></details><?php endif; ?></td>
      <td class="row-actions"><?php if (!$refs): ?><form method="post" action="<?= url('projects') ?>" class="inline" data-lock data-confirm="<?= e(t('pr.gen_delete_confirm', ['code' => $g['project_code']])) ?>" data-confirm-title="<?= tt('dlg.title') ?>" data-confirm-ok="<?= tt('btn.delete') ?>" data-confirm-danger><?= csrf_field() ?><input type="hidden" name="action" value="project_delete"><input type="hidden" name="id" value="<?= (int)$g['id'] ?>"><button class="btn btn--ghost btn--sm btn--danger-ghost" type="submit">🗑 <?= tt('btn.delete') ?></button></form><?php else: ?><span class="hint"><?= tt('pr.gen_keep') ?></span><?php endif; ?></td></tr>
  <?php endforeach; ?>
  </tbody></table></div>
</div>
<?php endif; endif; ?>
<?php layout_foot(); ?>
