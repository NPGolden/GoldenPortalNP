<?php
/** Project dashboard of a vessel (GAS-CP-R97-350): every project on the vessel that this account may see, whoever the customer is — one board per project,
 *  the delivered sub-projects and the completed projects hidden unless asked for. Included by project_dash.php with $V, $VP, $vid, $F, $fq, $pick, $fbar, $board. */
$today = date('Y-m-d'); $ALL = []; $cnt = array_fill_keys(PJB_ST, 0) + ['attention' => 0, 'all' => 0]; $wDone = in_array('completed', $F['st'], true); $customers = []; $late = 0; $fcMax = null; $dlMax = null; $pcts = []; $delays = [];
foreach ($VP as $P_) { $D_ = pjb_data($P_); $done_ = pjb_project_done($P_, $D_); $c_ = pjb_row_counts($D_['rows']); foreach ($cnt as $k_ => $v_) $cnt[$k_] += $c_[$k_];
    if ((string)($P_['customer_name'] ?? '') !== '') $customers[(int)$P_['customer_id']] = (string)$P_['customer_name'];
    if (!$done_) { if ($D_['slip'] > 0 || $D_['bad_rows']) $late++; if ($D_['forecast'] && ($fcMax === null || $D_['forecast'] > $fcMax)) $fcMax = $D_['forecast']; if ($D_['delivery'] && ($dlMax === null || $D_['delivery'] > $dlMax)) $dlMax = $D_['delivery']; $pcts[] = (int)$D_['progress']; foreach ($D_['delays'] as $d_) $delays[] = $d_ + ['prj' => (string)$P_['project_code']]; }
    $ALL[] = ['P' => $P_, 'D' => $D_, 'done' => $done_, 'rows' => pjb_rows_shown($D_['rows'], $F)]; }
usort($delays, fn($a, $b) => [$b['days'], $a['prj']] <=> [$a['days'], $b['prj']]);
/* a project is listed when it has rows to show; a completed project only with «completed» or «all»; with words typed, only the projects where they are found */
$shown = array_values(array_filter($ALL, fn($x) => ($x['rows'] || ($fq === '' && !$x['D']['rows'] && !$F['att'] && in_array('active', $F['st'], true))) && (!$x['done'] || $wDone)));
$nDone = count(array_filter($ALL, fn($x) => $x['done'])); $health = $late ? 'bad' : (count($ALL) === $nDone ? 'ok' : 'run'); $base = ['vessel' => $vid];
require __DIR__ . '/_project_dash_css.php';
?>
<p class="eyebrow"><a href="<?= url('projects') ?>"><?= tt('nav.projects') ?></a> › <a href="<?= url('project_dash') ?>"><?= tt('pjb.title') ?></a> › <?= e($V['name']) ?></p>
<div class="page-head">
  <div><h1>⚓ <?= e($V['name']) ?></h1>
    <p class="lede" style="margin-bottom:0;"><?= e(implode(' · ', array_filter([t('pjb.v_n', ['n' => count($ALL)]), $customers ? t('pjb.v_companies') . ' ' . implode(', ', $customers) : '', t('soa.as_of', ['d' => fmt_date($today)])]))) ?></p></div>
  <div class="btn-row"><?php $pick(); ?></div>
</div>
<div style="display:flex;flex-wrap:wrap;gap:12px;margin-bottom:12px;align-items:stretch;">
  <div class="pjb-k pjb-<?= $health ?>" style="border:0;display:flex;align-items:center;gap:10px;flex:1 1 260px;"><span style="font-size:26px;font-weight:800;"><?= $health === 'bad' ? '!' : ($health === 'ok' ? '✓' : '…') ?></span><span><b style="font-size:15px;"><?= tt('pjb.h_' . $health) ?></b><br><?= e($health === 'bad' ? t('pjb.v_bad_sub', ['n' => $late, 'm' => count($ALL) - $nDone]) : t('pjb.v_run_sub', ['n' => count($ALL) - $nDone, 'd' => $nDone])) ?></span></div>
  <div class="pjb-k" style="border-top:3px solid #1F3A5F;flex:1 1 150px;"><small><?= tt('pjb.v_k_projects') ?></small><b><?= count($ALL) - $nDone ?></b><?= $nDone ? '<br><span class="hint">' . e(t('pjb.v_k_done', ['n' => $nDone])) . '</span>' : '' ?></div>
  <div class="pjb-k" style="border-top:3px solid #1F3A5F;flex:1 1 180px;"><small><?= tt('pjb.v_k_delivery') ?></small><b><?= $dlMax ? e(fmt_date($dlMax)) : '—' ?></b></div>
  <div class="pjb-k" style="border-top:3px solid <?= $fcMax && $dlMax && $fcMax > $dlMax ? '#B3261E' : '#2E7D32' ?>;flex:1 1 200px;"><small><?= tt('pjb.v_k_forecast') ?></small><b style="color:<?= $fcMax && $dlMax && $fcMax > $dlMax ? 'var(--red,#B3261E)' : 'inherit' ?>;"><?= $fcMax ? e(fmt_date($fcMax)) : '—' ?><?= $fcMax && $dlMax && $fcMax > $dlMax ? ' <span style="font-size:12px;">' . e(t('pjb.plus_days', ['n' => pjb_days($dlMax, $fcMax)])) . '</span>' : '' ?></b></div>
  <div class="pjb-k" style="border-top:3px solid #1F3A5F;flex:1 1 130px;"><small><?= tt('pjb.k_progress') ?></small><b><?= $pcts ? (int) round(array_sum($pcts) / count($pcts)) : 100 ?> %</b></div>
</div>
<div class="card">
  <div class="page-head" style="margin-bottom:4px;"><h2 style="margin:0;"><?= tt('pjb.v_board') ?></h2>
    <span class="hint pjb-lg"><i class="pjb-ok" style="border:1px solid #2E7D32"></i><?= tt('pjb.l_ok') ?> &nbsp; <i class="pjb-run" style="border:1px solid #C9A227"></i><?= tt('pjb.l_run') ?> &nbsp; <i class="pjb-bad" style="border:1px solid #B3261E"></i><?= tt('pjb.l_bad') ?> &nbsp; <i class="pjb-na" style="border:1px solid #9aa7b8"></i><?= tt('pjb.l_na') ?></span></div>
  <?php $bud_ = (bool) array_filter($ALL, fn($x) => $x['D']['budget']); $fbar($cnt, $base, $bud_); ?>
  <div class="btn-row" style="margin:0 0 6px;"><?php $files($base); ?><span class="hint"><?= tt('pjx.files_hint') ?></span></div>
  <p class="hint" style="margin:0;"><?= tt('pjb.v_hint') ?><?php if ($nDone && !$wDone): ?> <?= e(t('pjb.v_done_hidden', ['n' => $nDone])) ?> <a href="<?= url('project_dash', $base + ['st' => PJB_ST]) ?>"><?= tt('pjb.f_show_all') ?></a><?php endif; ?></p>
</div>
<?php if (!$shown): ?><div class="card"><div class="empty"><?= tt('pjb.f_none') ?></div></div><?php endif; ?>
<?php foreach ($shown as $x): $P_ = $x['P']; $D_ = $x['D']; $bad_ = $D_['slip'] > 0 || $D_['bad_rows']; ?>
<div class="card" id="prj-<?= (int)$P_['id'] ?>" style="border-left:4px solid <?= $x['done'] ? '#2E7D32' : ($bad_ ? '#B3261E' : '#C9A227') ?>;">
  <div class="card-head"><div><h2 style="margin:0;"><span class="mono" style="color:var(--gold-text);"><?= e((string)$P_['project_code']) ?></span> <?= e((string)$P_['name']) ?> <?= pill($x['done'] ? 'green' : ($bad_ ? 'bad' : 'gold'), t($x['done'] ? 'pjb.h_ok' : ($bad_ ? 'pjb.h_bad' : 'pjb.l_run'))) ?></h2>
      <p class="hint" style="margin:2px 0 0;"><?= e(implode(' · ', array_filter([(string)($P_['customer_name'] ?? ''), $P_['pm_name'] ? t('pjb.pm') . ' ' . $P_['pm_name'] : '', t('pjb.k_delivery') . ' ' . ($D_['delivery'] ? fmt_date($D_['delivery']) : '—'), t('pjb.k_forecast') . ' ' . ($D_['forecast'] ? fmt_date($D_['forecast']) : '—') . ($D_['slip'] > 0 ? ' (' . t('pjb.plus_days', ['n' => $D_['slip']]) . ')' : ''), t('pjb.k_progress') . ' ' . (int)$D_['progress'] . ' %']))) ?></p></div>
    <div class="btn-row"><a class="btn btn--gold btn--sm" href="<?= url('project_dash', ['project' => (int)$P_['id']] + $fkeep) ?>">▦ <?= tt('pjb.v_open_prj') ?></a></div></div>
  <?php $board($D_, pjb_total_cells($D_, (int)$P_['id']), $x['rows'], ['project' => (int)$P_['id']]); ?>
</div>
<?php endforeach; ?>
<?php $mail($base, (string)$V['name'], $vid, count($customers) === 1 ? (int)array_key_first($customers) : 0, $bud_ && !in_array('parts', $hidden, true)); ?>
<div class="card" id="delays">
  <h2 style="color:var(--red,#B3261E);"><?= tt('pjb.delays') ?> <span class="hint" style="font-weight:400;">(<?= count($delays) ?>)</span></h2>
  <?php if (!$delays): ?><p class="hint"><?= tt('pjb.delays_none') ?></p><?php else: ?>
  <table class="tbl tbl--wrap"><thead><tr><th><?= tt('hsr.f_project') ?></th><th><?= tt('pjb.c_sub') ?></th><th class="num"><?= tt('pjb.c_days') ?></th><th><?= tt('pjb.c_cause') ?></th><th></th></tr></thead><tbody>
  <?php foreach (array_slice($delays, 0, 80) as $d): ?><tr><td class="mono"><?= e($d['prj']) ?></td><td><b><?= e($d['sub']) ?></b></td><td class="num" style="color:var(--red,#B3261E);font-weight:600;"><?= $d['days'] > 0 ? '+' . (int)$d['days'] : tt('pjb.at_risk') ?></td><td><?= e($d['text']) ?></td><td><a class="btn btn--ghost btn--sm" href="<?= e($d['url']) ?>"><?= tt('pjb.open') ?></a></td></tr><?php endforeach; ?>
  </tbody></table><?php endif; ?>
  <p class="hint" style="margin-top:8px;"><?= tt('pjb.v_delays_hint') ?></p>
</div>
