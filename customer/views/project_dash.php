<?php
/** Project dashboard (GAS-CP-R97-344): one main project on one page — a board of sub-projects by subject, delivery and forecast, foreseen delays.  ?p=project_dash&project=N */
require __DIR__ . '/_layout.php';
$u = require_staff();
$pid = (int)($_GET['project'] ?? 0); $P = $pid ? pjb_project($pid) : null; $list = pjb_projects();
if ($pid && !$P) { http_response_code(404); layout_head(t('err.notfound'), 'projects'); echo '<h1>' . tt('err.notfound') . '</h1>'; layout_foot(); return; }
layout_head(($P ? $P['project_code'] . ' · ' : '') . t('pjb.title'), 'projects');
$pick = function () use ($list, $pid) { ?>
<form method="get" action="index.php" class="btn-row" style="margin:0;flex-wrap:nowrap;"><input type="hidden" name="p" value="project_dash">
  <select name="project" data-search style="min-width:320px;" aria-label="<?= tt('pjb.pick') ?>"><option value=""><?= tt('pjb.pick') ?></option><?php foreach ($list as $x): ?><option value="<?= (int)$x['id'] ?>"<?= (int)$x['id'] === $pid ? ' selected' : '' ?>><?= e($x['project_code'] . ' · ' . $x['name']) ?></option><?php endforeach; ?></select>
  <button class="btn btn--sm" type="submit"><?= tt('pjb.open') ?></button></form>
<?php };
if (!$P): ?>
<div class="page-head"><div><h1>▦ <?= tt('pjb.title') ?></h1><p class="lede" style="margin-bottom:0;"><?= tt('pjb.lede') ?></p></div></div>
<div class="card"><?php $pick(); ?><?php if (!$list): ?><p class="hint"><?= tt('pjb.no_projects') ?></p><?php endif; ?></div>
<?php layout_foot(); return; endif;
$D = pjb_data($P); $T = pjb_total_cells($D, $pid); $edit = pjb_can_edit($P); $self = url('project_dash', ['project' => $pid]); $today = date('Y-m-d');
$cols = ['status' => 'pjb.c_status', 'offer' => 'pjb.c_offer', 'pr' => 'pjb.c_pr', 'rfq' => 'pjb.c_rfq', 'po' => 'pjb.c_po', 'pd' => 'pjb.c_pd', 'iss' => 'pjb.c_iss'] + ($D['budget'] ? ['parts' => 'pjb.c_parts', 'labour' => 'pjb.c_labour'] : []) + ['delivery' => 'pjb.c_delivery'];
$cell = function (array $c): string { $in = '<b>' . e($c['main']) . '</b>' . ($c['sub'] !== '' ? '<br>' . e($c['sub']) : ''); return '<td class="pjb-c pjb-' . $c['state'] . '">' . ($c['url'] !== '' ? '<a href="' . e($c['url']) . '">' . $in . '</a>' : $in) . '</td>'; };
$health = $D['slip'] > 0 || $D['bad_rows'] ? 'bad' : ($D['progress'] >= 100 ? 'ok' : 'run');
?>
<style>
.pjb-t{width:100%;border-collapse:separate;border-spacing:3px;min-width:<?= $D['budget'] ? 1180 : 980 ?>px}
.pjb-t th{font-size:11px;text-transform:uppercase;letter-spacing:.4px;color:var(--mute,#5b6676);text-align:left;font-weight:700;padding:4px 8px}
.pjb-t td{padding:8px 9px;font-size:12.5px;vertical-align:middle;border-radius:6px;line-height:1.35}
.pjb-t td b{font-size:13px}
.pjb-c a{display:block;color:inherit;text-decoration:none;margin:-8px -9px;padding:8px 9px;border-radius:6px}
.pjb-c a:hover,.pjb-c a:focus{outline:2px solid #1F3A5F;outline-offset:-2px}
.pjb-ok{background:#e6f2e7;color:#17521b}.pjb-run{background:#fdf3d6;color:#5c4700}.pjb-bad{background:#fbe2df;color:#8f1d17;font-weight:600}.pjb-na{background:#eef0f3;color:#5b6676}
.pjb-sub{background:var(--card,#fff)}.pjb-tot{background:#1F3A5F;color:#fff}
.pjb-k{background:var(--card,#fff);border:1px solid var(--line,#d9dee5);border-radius:10px;padding:10px 14px}
.pjb-k small{display:block;font-size:11px;font-weight:700;letter-spacing:.4px;color:var(--mute,#5b6676);text-transform:uppercase}.pjb-k b{font-size:20px}
.pjb-lg i{display:inline-block;width:12px;height:12px;border-radius:3px;vertical-align:-1px;margin-right:4px}
:root[data-theme="dark"] .pjb-ok{background:#1d3a20;color:#bfe6c2}:root[data-theme="dark"] .pjb-run{background:#43380f;color:#f1dc93}:root[data-theme="dark"] .pjb-bad{background:#4a1c18;color:#f6c3bd}:root[data-theme="dark"] .pjb-na{background:#2a3038;color:#a9b3c0}
</style>
<p class="eyebrow"><a href="<?= url('projects') ?>"><?= tt('nav.projects') ?></a> › <a href="<?= url('projects', ['project' => $pid]) ?>"><?= e($P['project_code']) ?></a> › <?= tt('pjb.title') ?></p>
<div class="page-head">
  <div><h1>▦ <?= e(($P['vessel'] ? $P['vessel'] . ' — ' : '') . $P['name']) ?></h1>
    <p class="lede" style="margin-bottom:0;"><?= e(implode(' · ', array_filter([(string)$P['project_code'], (string)($P['customer_name'] ?? ''), $P['pm_name'] ? t('pjb.pm') . ' ' . $P['pm_name'] : '', t('pjb.n_subs', ['n' => count($D['subs'])]), t('soa.as_of', ['d' => fmt_date($today)])]))) ?></p></div>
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
  <div class="table-scroll"><table class="pjb-t" data-nosort><thead><tr><th style="width:190px;"><?= tt('pjb.c_sub') ?></th><?php foreach ($cols as $lbl): ?><th><?= tt($lbl) ?></th><?php endforeach; ?></tr></thead><tbody>
  <?php if (!$D['rows']): ?><tr><td colspan="<?= count($cols) + 1 ?>" class="hint"><?= tt('pjb.no_subs') ?></td></tr><?php endif; ?>
  <?php foreach ($D['rows'] as $r): $s = $r['sub']; ?><tr><td class="pjb-sub"><?php if ($s): ?><a href="<?= url('subproject', ['id' => (int)$s['id']]) ?>"><b><?= e($s['code']) ?></b></a><br><?= e($s['name']) ?><?php else: ?><b><?= tt('pjb.project_level') ?></b><br><span class="hint"><?= tt('pjb.project_level_h') ?></span><?php endif; ?></td><?php foreach ($cols as $k => $lbl) echo $cell($r['cells'][$k] ?? pjb_cell('na', '—')); ?></tr><?php endforeach; ?>
  <?php if ($D['rows']): ?><tr><td class="pjb-tot"><b><?= tt('pjb.whole') ?></b></td><?php foreach ($cols as $k => $lbl) echo $cell($T[$k] ?? pjb_cell('na', '—')); ?></tr><?php endif; ?>
  </tbody></table></div>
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
