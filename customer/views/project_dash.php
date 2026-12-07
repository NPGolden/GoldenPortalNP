<?php
/** Project dashboard (GAS-CP-R97-344): one main project on one page — a board of sub-projects by subject, delivery and forecast, foreseen delays.  ?p=project_dash&project=N
 *  R97-350: &vessel=N = every project of a vessel on one page (several companies may work on it); &st[]=quoted|active|onhold|completed (several; R97-351), &att=1 and &q= choose the sub-projects shown — completed ones are hidden unless ticked. */
require __DIR__ . '/_layout.php';
$u = require_staff();
$pid = (int)($_GET['project'] ?? 0); $P = $pid ? pjb_project($pid) : null; $list = pjb_projects();
$vid = $pid ? 0 : (int)($_GET['vessel'] ?? 0); $vlist = pjb_vessels(); $VP = $vid ? pjb_vessel_projects($vid) : []; $V = $vid ? (array_values(array_filter($vlist, fn($x) => (int)$x['id'] === $vid))[0] ?? null) : null;
$F = pjb_filter(); $fq = $F['q']; $hidden = pjx_hidden(); $fkeep = $F['keep'] + ($hidden ? ['hide' => $hidden] : []);   // R97-352: columns hidden
if (in_array($_GET['format'] ?? '', ['pdf', 'xlsx'], true) && ($pid || $vid)) { $X_ = pjx_build($pid, $vid, $F); if ($X_) pjx_download($X_, $hidden, (string)$_GET['format']); }   // the dashboard as a file: what the page shows   // R97-351: statuses ticked (several), only rows needing attention, words
if ($vid && (!$V || !$VP)) { http_response_code(404); layout_head(t('err.notfound'), 'projects'); echo '<h1>' . tt('err.notfound') . '</h1>'; layout_foot(); return; }
if ($pid && !$P) { http_response_code(404); layout_head(t('err.notfound'), 'projects'); echo '<h1>' . tt('err.notfound') . '</h1>'; layout_foot(); return; }
layout_head(($P ? $P['project_code'] . ' · ' : ($V ? $V['name'] . ' · ' : '')) . t('pjb.title'), 'projects');
$pick = function () use ($list, $pid, $vlist, $vid) { ?>
<div class="btn-row" style="margin:0;gap:8px;">
<form method="get" action="index.php" class="btn-row" style="margin:0;flex-wrap:nowrap;"><input type="hidden" name="p" value="project_dash">
  <select name="vessel" data-search style="min-width:230px;" aria-label="<?= tt('pjb.pick_vessel') ?>"><option value=""><?= tt('pjb.pick_vessel') ?></option><?php foreach ($vlist as $x): ?><option value="<?= (int)$x['id'] ?>"<?= (int)$x['id'] === $vid ? ' selected' : '' ?>><?= e($x['name'] . ' · ' . t('pjb.v_n', ['n' => (int)$x['n']]) . ((int)$x['nc'] > 1 ? ' · ' . t('pjb.v_nc', ['n' => (int)$x['nc']]) : '')) ?></option><?php endforeach; ?></select>
  <button class="btn btn--sm" type="submit"><?= tt('pjb.open') ?></button></form>
<form method="get" action="index.php" class="btn-row" style="margin:0;flex-wrap:nowrap;"><input type="hidden" name="p" value="project_dash">
  <select name="project" data-search style="min-width:300px;" aria-label="<?= tt('pjb.pick') ?>"><option value=""><?= tt('pjb.pick') ?></option><?php foreach ($list as $x): ?><option value="<?= (int)$x['id'] ?>"<?= (int)$x['id'] === $pid ? ' selected' : '' ?>><?= e($x['project_code'] . ' · ' . $x['name']) ?></option><?php endforeach; ?></select>
  <button class="btn btn--sm" type="submit"><?= tt('pjb.open') ?></button></form>
</div>
<?php };
if (!$P && !$V): ?>
<div class="page-head"><div><h1>▦ <?= tt('pjb.title') ?></h1><p class="lede" style="margin-bottom:0;"><?= tt('pjb.lede') ?> <?= tt('pjb.lede_v') ?></p></div></div>
<div class="card"><?php $pick(); ?><?php if (!$list): ?><p class="hint"><?= tt('pjb.no_projects') ?></p><?php endif; ?></div>
<?php layout_foot(); return; endif;
/* the bar that chooses the sub-projects shown: counts are of the board(s) on the page */
$fbar = function (array $cnt, array $base, bool $budget = true) use ($F, $hidden) { $chip = 'display:inline-flex;align-items:center;gap:6px;cursor:pointer;margin:0;'; ?>
<form method="get" action="index.php" class="btn-row" style="margin:0 0 10px;align-items:center;"><input type="hidden" name="p" value="project_dash"><?php foreach ($base as $k_ => $v_): ?><input type="hidden" name="<?= e($k_) ?>" value="<?= (int)$v_ ?>"><?php endforeach; ?>
  <span class="hint"><?= tt('pjb.f_show') ?></span>
  <?php foreach (PJB_ST as $s_): $on_ = in_array($s_, $F['st'], true); ?><label class="btn btn--sm <?= $on_ ? 'btn--gold' : 'btn--ghost' ?>" style="<?= $chip ?>"><input type="checkbox" name="st[]" value="<?= $s_ ?>"<?= $on_ ? ' checked' : '' ?> style="width:15px;height:15px;margin:0;flex:none;"> <?= tt('pr.' . $s_) ?> <span class="count"><?= (int)$cnt[$s_] ?></span></label><?php endforeach; ?>
  <label class="btn btn--sm <?= $F['att'] ? 'btn--gold' : 'btn--ghost' ?>" style="<?= $chip ?>"><input type="checkbox" name="att" value="1"<?= $F['att'] ? ' checked' : '' ?> style="width:15px;height:15px;margin:0;flex:none;"> <?= tt('pjb.f_att') ?> <span class="count"><?= (int)$cnt['attention'] ?></span></label>
  <input type="search" name="q" value="<?= e($F['q']) ?>" placeholder="<?= tt('pjb.f_q') ?>" style="max-width:220px;" aria-label="<?= tt('pjb.f_q') ?>"><button class="btn btn--sm" type="submit">🔎 <?= tt('pjb.f_apply') ?></button>
  <a class="btn btn--ghost btn--sm" href="<?= url('project_dash', $base + ['st' => PJB_ST] + ($hidden ? ['hide' => $hidden] : [])) ?>"><?= tt('pjb.f_all') ?> <span class="count"><?= (int)$cnt['all'] ?></span></a><?php if (!$F['default'] || $hidden): ?><a class="btn btn--ghost btn--sm" href="<?= url('project_dash', $base) ?>"><?= tt('pjb.f_reset') ?></a><?php endif; ?>
  <div style="flex-basis:100%;display:flex;flex-wrap:wrap;gap:4px 14px;align-items:center;"><input type="hidden" name="cols" value="1"><span class="hint"><?= tt('pjx.cols') ?></span>
    <?php foreach (pjx_cols_all($budget) as $ck_ => $cl_): ?><label style="display:inline-flex;align-items:center;gap:5px;margin:0;font-weight:400;cursor:pointer;"><input type="checkbox" name="col[]" value="<?= $ck_ ?>"<?= in_array($ck_, $hidden, true) ? '' : ' checked' ?> style="width:15px;height:15px;margin:0;flex:none;"> <?= tt($cl_) ?></label><?php endforeach; ?></div>
</form>
<?php };
$cell = function (array $c): string { $in = '<b>' . e($c['main']) . '</b>' . ($c['sub'] !== '' ? '<br>' . e($c['sub']) : ''); return '<td class="pjb-c pjb-' . $c['state'] . '">' . ($c['url'] !== '' ? '<a href="' . e($c['url']) . '">' . $in . '</a>' : $in) . '</td>'; };
$colsOf = fn(array $D) => pjx_cols((bool)$D['budget'], $hidden);
/* one board: the rows asked for, then the row of the whole project (always of all its sub-projects) */
$board = function (array $D, array $T, array $rows, array $base) use ($cell, $colsOf, $hidden) { $cols = $colsOf($D); $hid = count($D['rows']) - count($rows); ?>
  <div class="table-scroll"><table class="pjb-t" data-nosort style="min-width:<?= 190 + count($cols) * 100 ?>px;"><thead><tr><th style="width:190px;"><?= tt('pjb.c_sub') ?></th><?php foreach ($cols as $lbl): ?><th><?= tt($lbl) ?></th><?php endforeach; ?></tr></thead><tbody>
  <?php if (!$D['rows']): ?><tr><td colspan="<?= count($cols) + 1 ?>" class="hint"><?= tt('pjb.no_subs') ?></td></tr><?php elseif (!$rows): ?><tr><td colspan="<?= count($cols) + 1 ?>" class="hint"><?= tt('pjb.f_none') ?></td></tr><?php endif; ?>
  <?php foreach ($rows as $r): $s = $r['sub']; ?><tr><td class="pjb-sub"><?php if ($s): ?><a href="<?= url('subproject', ['id' => (int)$s['id']]) ?>"><b><?= e($s['code']) ?></b></a><br><?= e($s['name']) ?><?php else: ?><b><?= tt('pjb.project_level') ?></b><br><span class="hint"><?= tt('pjb.project_level_h') ?></span><?php endif; ?></td><?php foreach ($cols as $k => $lbl) echo $cell($r['cells'][$k] ?? pjb_cell('na', '—')); ?></tr><?php endforeach; ?>
  <?php if ($D['rows']): ?><tr><td class="pjb-tot"><b><?= tt('pjb.whole') ?></b><?php if ($hid > 0): ?><br><span style="font-weight:400;font-size:11.5px;"><?= e(t('pjb.f_whole_all', ['n' => count($D['rows'])])) ?></span><?php endif; ?></td><?php foreach ($cols as $k => $lbl) echo $cell($T[$k] ?? pjb_cell('na', '—')); ?></tr><?php endif; ?>
  </tbody></table></div>
  <?php if ($hid > 0): ?><p class="hint" style="margin-top:6px;"><?= e(t('pjb.f_hidden', ['n' => $hid])) ?> <a href="<?= url('project_dash', $base + ['st' => PJB_ST] + ($hidden ? ['hide' => $hidden] : [])) ?>"><?= tt('pjb.f_show_all') ?></a></p><?php endif; ?>
<?php };
/* R97-352: the buttons of the files and the e-mail card — the files hold what the page shows */
$files = function (array $base) use ($fkeep) { ?><a class="btn btn--ghost btn--sm" href="<?= url('project_dash', $base + $fkeep + ['format' => 'xlsx']) ?>">⤓ Excel</a><a class="btn btn--ghost btn--sm" href="<?= url('project_dash', $base + $fkeep + ['format' => 'pdf']) ?>" target="_blank" rel="noopener">⤓ PDF</a><?php };
$mail = function (array $base, string $title, int $vesselId, int $customerId, bool $budgetShown, int $projectId = 0) use ($F, $hidden, $fkeep, $pid, $vid) {
    if (!function_exists('em_card_html') || !em_has()) return; $no = 'GAS-PJD-' . date('Ymd');
    $warn = ($budgetShown || !in_array('offer', $hidden, true)) ? t('pjx.mail_warn') : '';
    echo '<div style="margin-top:10px;">' . em_card_html(['kind' => 'pjb', 'text' => ['subject' => t('pjx.mail_subject', ['t' => $title, 'd' => fmt_date(date('Y-m-d'))]), 'body' => t('pjx.mail_body', ['t' => $title, 'd' => fmt_date(date('Y-m-d'))])], 'title' => t('pjx.mail_title'), 'note' => trim(t('pjx.mail_note') . ' ' . $warn),
        'ctx' => ['no' => $no, 'title' => $title, 'vessel' => '', 'customer' => '', 'project' => '', 'doc' => t('pjb.title'), 'project_id' => $projectId], 'company_id' => $customerId, 'people' => array_map(fn($p) => ['on' => false] + $p, em_people($vesselId ?: null, $customerId ?: null)),
        'atts' => [[pjx_att_key($pid, $vid, 'pdf', $F, $hidden), t('pjx.att_pdf')], [pjx_att_key($pid, $vid, 'xlsx', $F, $hidden), t('pjx.att_xlsx')]], 'back' => url('project_dash', $base + $fkeep)]) . '</div>';
};
if ($V): require __DIR__ . '/_project_dash_vessel.php'; layout_foot(); return; endif;
$D = pjb_data($P); $T = pjb_total_cells($D, $pid); $rowsShown = pjb_rows_shown($D['rows'], $F); $sameVessel = $P['vessel_id'] ? (array_values(array_filter($vlist, fn($x) => (int)$x['id'] === (int)$P['vessel_id']))[0] ?? null) : null; $edit = pjb_can_edit($P); $self = url('project_dash', ['project' => $pid]); $today = date('Y-m-d');
$health = $D['slip'] > 0 || $D['bad_rows'] ? 'bad' : ($D['progress'] >= 100 ? 'ok' : 'run');
?>
<?php require __DIR__ . '/_project_dash_css.php'; ?>
<p class="eyebrow"><a href="<?= url('projects') ?>"><?= tt('nav.projects') ?></a> › <a href="<?= url('projects', ['project' => $pid]) ?>"><?= e($P['project_code']) ?></a> › <?= tt('pjb.title') ?></p>
<div class="page-head">
  <div><h1>▦ <?= e(($P['vessel'] ? $P['vessel'] . ' — ' : '') . $P['name']) ?></h1>
    <p class="lede" style="margin-bottom:0;"><?= e(implode(' · ', array_filter([(string)$P['project_code'], (string)($P['customer_name'] ?? ''), $P['pm_name'] ? t('pjb.pm') . ' ' . $P['pm_name'] : '', t('pjb.n_subs', ['n' => count($D['subs'])]), t('soa.as_of', ['d' => fmt_date($today)])]))) ?><?php if ($sameVessel && (int)$sameVessel['n'] > 1): ?> · <a href="<?= url('project_dash', ['vessel' => (int)$P['vessel_id']]) ?>">⚓ <?= e(t('pjb.v_all', ['n' => (int)$sameVessel['n'], 'v' => (string)$P['vessel']])) ?></a><?php endif; ?></p></div>
  <div class="btn-row"><?php $pick(); ?></div>
</div>
<div style="display:flex;flex-wrap:wrap;gap:12px;margin-bottom:12px;align-items:stretch;">
  <div class="pjb-k pjb-<?= $health ?>" style="border:0;display:flex;align-items:center;gap:10px;flex:1 1 260px;"><span style="font-size:26px;font-weight:800;"><?= $health === 'bad' ? '!' : ($health === 'ok' ? '✓' : '…') ?></span><span><b style="font-size:15px;"><?= tt('pjb.h_' . $health) ?></b><br><?= e($health === 'bad' ? t('pjb.h_bad_sub', ['n' => $D['bad_rows'], 'm' => count($D['rows'])]) : t('pjb.h_run_sub', ['n' => $D['progress']])) ?></span></div>
  <div class="pjb-k" style="border-top:3px solid #1F3A5F;flex:1 1 180px;"><small><?= tt('pjb.k_delivery') ?></small><b><?= $D['delivery'] ? e(fmt_date($D['delivery'])) : '—' ?></b><?php if (!$P['deadline'] && $D['delivery']): ?><br><span class="hint"><?= tt('pjb.k_delivery_sub') ?></span><?php endif; ?></div>
  <div class="pjb-k" style="border-top:3px solid <?= $D['slip'] > 0 ? '#B3261E' : '#2E7D32' ?>;flex:1 1 220px;"><small><?= tt('pjb.k_forecast') ?></small><b style="color:<?= $D['slip'] > 0 ? 'var(--red,#B3261E)' : 'inherit' ?>;"><?= $D['forecast'] ? e(fmt_date($D['forecast'])) : '—' ?><?= $D['slip'] > 0 ? ' <span style="font-size:12px;">' . e(t('pjb.plus_days', ['n' => $D['slip']])) . '</span>' : '' ?></b><br><span class="hint"><?= $D['manual'] ? e(t('pjb.k_manual', ['n' => (string)$D['manual']['set_name'], 'd' => fmt_date(substr((string)$D['manual']['set_at'], 0, 10))])) : tt('pjb.k_auto') ?></span></div>
  <div class="pjb-k" style="border-top:3px solid #1F3A5F;flex:1 1 130px;"><small><?= tt('pjb.k_progress') ?></small><b><?= (int)$D['progress'] ?> %</b></div>
</div>
<div class="card">
  <div class="page-head" style="margin-bottom:4px;"><h2 style="margin:0;"><?= tt('pjb.board') ?></h2>
    <span class="hint pjb-lg"><i class="pjb-ok" style="border:1px solid #2E7D32"></i><?= tt('pjb.l_ok') ?> &nbsp; <i class="pjb-run" style="border:1px solid #C9A227"></i><?= tt('pjb.l_run') ?> &nbsp; <i class="pjb-bad" style="border:1px solid #B3261E"></i><?= tt('pjb.l_bad') ?> &nbsp; <i class="pjb-na" style="border:1px solid #9aa7b8"></i><?= tt('pjb.l_na') ?></span></div>
  <?php $fbar(pjb_row_counts($D['rows']), ['project' => $pid], (bool)$D['budget']); $board($D, $T, $rowsShown, ['project' => $pid]); ?>
  <div class="btn-row" style="margin-top:8px;"><?php $files(['project' => $pid]); ?><span class="hint"><?= tt('pjx.files_hint') ?></span></div>
  <?php $mail(['project' => $pid], trim(($P['vessel'] ? $P['vessel'] . ' — ' : '') . $P['name']), (int)$P['vessel_id'], (int)$P['customer_id'], $D['budget'] && !in_array('parts', $hidden, true), $pid); ?>
  <p class="hint" style="margin-top:8px;"><?= tt('pjb.board_hint') ?><?= $D['budget'] ? '' : ' ' . tt('pjb.no_budget_view') ?></p>
</div>
<div class="card" id="delays">
  <h2 style="color:var(--red,#B3261E);"><?= tt('pjb.delays') ?> <span class="hint" style="font-weight:400;">(<?= count($D['delays']) + count($D['notes']) ?>)</span></h2>
  <?php if (!$D['delays'] && !$D['notes']): ?><p class="hint"><?= tt('pjb.delays_none') ?></p><?php endif; ?>
  <?php if ($D['delays']): ?><table class="tbl tbl--wrap"><thead><tr><th><?= tt('pjb.c_sub') ?></th><th class="num"><?= tt('pjb.c_days') ?></th><th><?= tt('pjb.c_cause') ?></th><th></th></tr></thead><tbody>
  <?php foreach (array_slice($D['delays'], 0, 60) as $d): ?><tr><td><b><?= e($d['sub']) ?></b></td><td class="num" style="color:var(--red,#B3261E);font-weight:600;"><?= $d['days'] > 0 ? '+' . (int)$d['days'] : tt('pjb.at_risk') ?></td><td><?= e($d['text']) ?></td><td><a class="btn btn--ghost btn--sm" href="<?= e($d['url']) ?>"><?= tt('pjb.open') ?></a></td></tr><?php endforeach; ?>
  </tbody></table><?php endif; ?>
  <?php if ($D['notes']): ?><h3 style="margin:14px 0 4px;"><?= tt('pjb.notes') ?></h3><table class="tbl tbl--wrap"><tbody>
  <?php foreach ($D['notes'] as $n): ?><tr><td style="width:120px;"><b><?= e($n['sub_code'] ?: t('pjb.whole')) ?></b></td><td class="num" style="width:70px;"><?= $n['days'] !== null ? '+' . (int)$n['days'] : '' ?></td><td><?= e($n['body']) ?><br><small class="hint"><?= e((string)$n['created_name']) ?> · <?= e(fmt_date(substr((string)$n['created_at'], 0, 10))) ?></small></td>
    <td style="width:90px;"><?php if ($edit): ?><form method="post" action="<?= $self ?>#delays" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="pjb_delay"><input type="hidden" name="project_id" value="<?= $pid ?>"><input type="hidden" name="close_id" value="<?= (int)$n['id'] ?>"><button class="btn btn--ghost btn--sm" type="submit">✓ <?= tt('pjb.note_close') ?></button></form><?php endif; ?></td></tr><?php endforeach; ?>
  </tbody></table><?php endif; ?>
  <p class="hint" style="margin-top:8px;"><?= tt('pjb.delays_hint') ?></p>
</div>
<?php if ($edit): ?>
<div class="grid-2" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(340px,1fr));gap:12px;">
<div class="card" id="forecast">
  <h2><?= tt('pjb.f_title') ?></h2><p class="hint"><?= e(t('pjb.f_hint', ['d' => $D['auto'] ? fmt_date($D['auto']) : '—'])) ?></p>
  <form method="post" action="<?= $self ?>" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="pjb_forecast"><input type="hidden" name="project_id" value="<?= $pid ?>">
    <div class="form-grid"><div class="field"><label><?= tt('pjb.k_forecast') ?></label><input type="date" name="forecast_date" value="<?= e((string)($D['manual']['forecast_date'] ?? '')) ?>"></div>
    <div class="field" style="grid-column:span 2;"><label><?= tt('pjb.f_reason') ?></label><input name="note" maxlength="300" value="<?= e((string)($D['manual']['note'] ?? '')) ?>"></div></div>
    <div class="btn-row"><button class="btn btn--gold btn--sm" type="submit">💾 <?= tt('pjb.f_save') ?></button><?php if ($D['manual']): ?><button class="btn btn--ghost btn--sm" type="submit" name="auto" value="1"><?= tt('pjb.f_auto') ?></button><?php endif; ?></div>
  </form>
</div>
<div class="card" id="note">
  <h2><?= tt('pjb.n_title') ?></h2><p class="hint"><?= tt('pjb.n_hint') ?></p>
  <form method="post" action="<?= $self ?>#delays" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="pjb_delay"><input type="hidden" name="project_id" value="<?= $pid ?>">
    <div class="form-grid"><div class="field"><label><?= tt('pjb.c_sub') ?></label><select name="subproject_id" data-nosearch><option value="0"><?= tt('pjb.whole') ?></option><?php foreach ($D['subs'] as $s): ?><option value="<?= (int)$s['id'] ?>"><?= e($s['code'] . ' · ' . mb_strimwidth((string)$s['name'], 0, 50, '…')) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label><?= tt('pjb.c_days') ?></label><input type="number" name="days" min="0" max="999" style="width:7em;"></div>
    <div class="field" style="grid-column:1 / -1;"><label><?= tt('pjb.c_cause') ?> *</label><input name="body" maxlength="400" required></div></div>
    <div class="btn-row"><button class="btn btn--sm" type="submit">+ <?= tt('pjb.n_add') ?></button></div>
  </form>
</div>
</div>
<?php elseif ($D['manual']): ?><p class="hint"><?= tt('pjb.f_reason') ?>: <?= e((string)$D['manual']['note']) ?></p><?php endif; ?>
<?php layout_foot();
