<?php
/** HR › Leaves › Monthly status — the leaves of the month per person, of every type, with or without supporting document; Excel.   GAS-CP-R97-314
 *  ?p=hr_leaves&view=month[&ym=&disc=&doc=&pending=1&all=1&export=xlsx]   (included by hr_leaves.php after its access check) */
$ym = hr_lvm_ok((string)($_GET['ym'] ?? date('Y-m'))); $disc = (int)($_GET['disc'] ?? 0); $docF = in_array($_GET['doc'] ?? '', ['yes', 'no', 'missing'], true) ? (string)$_GET['doc'] : '';
$pend = !empty($_GET['pending']); $allP = !empty($_GET['all']); $jur = in_array($_GET['jur'] ?? '', defined('HR_JURISDICTIONS') ? HR_JURISDICTIONS : [], true) ? (string)$_GET['jur'] : ''; $afm = !empty($_GET['afm']);
$rep = hr_lvm_report($ym, $disc, $pend, $docF, $jur); $keepM = array_filter(['view' => 'month', 'ym' => $ym, 'disc' => $disc, 'doc' => $docF, 'jur' => $jur, 'pending' => $pend ? 1 : 0, 'all' => $allP ? 1 : 0, 'afm' => $afm ? 1 : 0]);
if (($_GET['export'] ?? '') === 'xlsx') { require_once __DIR__ . '/../app/xlsxw.php'; while (ob_get_level()) ob_end_clean(); xlsx_download('GAS-HR-leave-status-' . $ym . '.xlsx', hr_lvm_sheets($ym, $rep, $allP, $afm)); }
$discs = all('SELECT id, name FROM disciplines WHERE is_active = 1 ORDER BY sort_order, name'); $fh = fn($v) => (float)$v == 0.0 ? '' : rtrim(rtrim(number_format((float)$v, 2, '.', ''), '0'), '.');
$codes = array_keys($rep['codes']); $show = $allP ? $rep['people'] : array_values(array_filter($rep['people'], fn($p) => $p['n'])); $T = $rep['tot'];
$pm = date('Y-m', strtotime($ym . '-01 -1 month')); $nm = date('Y-m', strtotime($ym . '-01 +1 month'));
$DOC = fn(array $x) => $x['doc'] === 'yes' ? ($x['req'] ? '<a href="' . url('hr_doc', ['id' => $x['req']]) . '" target="_blank" rel="noopener" title="' . e($x['doc_name']) . '">📎 ' . tt('hr.lvm_doc_yes') . '</a>' : pill('green', t('hr.lvm_doc_yes'))) : ($x['doc'] === 'missing' ? pill('bad', t('hr.lvm_doc_missing')) . ($x['doc_due'] ? ' <span class="hint" style="display:inline;">' . e(t('hr.doc_due_by') . ' ' . fmt_date($x['doc_due'])) . '</span>' : '') : '<span class="hint" style="display:inline;">' . tt('hr.lvm_doc_none') . '</span>');
$STP = fn(string $s) => pill($s === 'approved' ? 'green' : ($s === 'board' ? 'navy' : 'gold'), hr_lvm_status_label($s));
layout_head(t('hr.lvm_title'), 'hr_leaves');
?>
<div class="page-head"><div><h1>🏖 <?= tt('hr.lvm_title') ?> · <?= e(fmt_month($ym)) ?></h1><p class="lede" style="margin-bottom:0;"><?= tt('hr.lvm_lede') ?></p></div>
  <a class="btn btn--gold" href="<?= url('hr_leaves', $keepM + ['export' => 'xlsx']) ?>">⤓ <?= tt('hr.lvm_export') ?></a></div>
<div class="tabs"><a href="<?= url('hr_leaves') ?>"><?= tt('hr.lvm_tab_period') ?></a><a class="on" href="<?= url('hr_leaves', ['view' => 'month']) ?>"><?= tt('hr.lvm_title') ?></a></div>

<form method="get" action="index.php" class="fltbar" style="grid-template-columns: auto 1fr auto 1fr auto auto; align-items:end; margin-bottom:14px;">
  <input type="hidden" name="p" value="hr_leaves"><input type="hidden" name="view" value="month">
  <div class="field"><label><?= tt('hr.lvm_month') ?></label><input type="month" name="ym" value="<?= e($ym) ?>"></div>
  <div class="field"><label><?= tt('disc.one') ?></label><select name="disc" data-nosearch><option value="0"><?= tt('hr.whole_company') ?></option><?php foreach ($discs as $d): ?><option value="<?= (int)$d['id'] ?>"<?= $disc === (int)$d['id'] ? ' selected' : '' ?>><?= e($d['name']) ?></option><?php endforeach; ?></select></div>
  <div class="field"><label><?= tt('hr.document') ?></label><select name="doc" data-nosearch><option value=""><?= tt('hr.lvm_f_all') ?></option><option value="yes"<?= $docF === 'yes' ? ' selected' : '' ?>><?= tt('hr.lvm_f_yes') ?></option><option value="no"<?= $docF === 'no' ? ' selected' : '' ?>><?= tt('hr.lvm_f_no') ?></option><option value="missing"<?= $docF === 'missing' ? ' selected' : '' ?>><?= tt('hr.lvm_f_missing') ?></option></select></div>
  <?php if (defined('HR_JURISDICTIONS') && count(HR_JURISDICTIONS) > 1): ?><div class="field"><label><?= tt('hr.lvm_country') ?></label><select name="jur" data-nosearch><option value=""><?= tt('hr.lvm_f_allc') ?></option><?php foreach (HR_JURISDICTIONS as $j): ?><option value="<?= e($j) ?>"<?= $jur === $j ? ' selected' : '' ?>><?= tt('hr.jur_' . $j) ?></option><?php endforeach; ?></select></div><?php endif; ?>
  <div class="fltbar-actions"><button class="btn" type="submit"><?= tt('btn.apply') ?></button></div>
  <div class="fltbar-actions"><a class="btn btn--ghost btn--sm" href="<?= url('hr_leaves', ['ym' => $pm] + $keepM) ?>">‹</a> <a class="btn btn--ghost btn--sm" href="<?= url('hr_leaves', ['ym' => date('Y-m')] + $keepM) ?>"><?= tt('hr.this_month') ?></a> <a class="btn btn--ghost btn--sm" href="<?= url('hr_leaves', ['ym' => $nm] + $keepM) ?>">›</a></div>
  <div style="grid-column:1 / -1; display:flex; gap:18px; flex-wrap:wrap;">
  <label class="chk"><input type="checkbox" name="pending" value="1"<?= $pend ? ' checked' : '' ?>> <?= tt('hr.lvm_pending') ?></label>
  <label class="chk"><input type="checkbox" name="all" value="1"<?= $allP ? ' checked' : '' ?>> <?= tt('io.mr_all') ?></label>
  <label class="chk"><input type="checkbox" name="afm" value="1"<?= $afm ? ' checked' : '' ?>> <?= tt('hr.lvm_afm_tick') ?></label>
  </div>
</form>

<div class="kpi kpi--4" style="margin-bottom:14px;">
  <span class="stat"><b><?= count(array_filter($rep['people'], fn($p) => $p['n'])) ?></b><span class="s"><?= tt('hr.lvm_k_people') ?></span></span>
  <span class="stat gold"><b><?= e($fh($T['days']) ?: '0') ?></b><span class="s"><?= tt('hr.lvm_k_days') ?><?= $T['hours'] ? ' · ' . e($fh($T['hours'])) . ' h' : '' ?><?= !empty($T['remote']) ? ' · 🏠 ' . e(t('hr.lvm_k_remote', ['n' => $fh($T['remote'])])) : '' ?></span></span>
  <span class="stat green"><b><?= (int)$T['yes'] ?></b><span class="s"><?= tt('hr.lvm_k_yes') ?></span></span>
  <span class="stat<?= $T['missing'] ? ' red' : '' ?>"><b><?= (int)$T['none'] + (int)$T['missing'] ?></b><span class="s"><?= tt('hr.lvm_k_no') ?><?= $T['missing'] ? ' · ' . e(t('hr.lvm_k_missing', ['n' => (int)$T['missing']])) : '' ?></span></span>
</div>

<div class="card">
  <div class="card-head"><h2>Table 1 — <?= tt('hr.lvm_t_people') ?></h2><span class="hint"><?= tt('hr.lvm_t_people_hint') ?></span></div>
  <?php if (!$show): ?><div class="empty"><?= tt('hr.lvm_none') ?></div><?php else: ?>
  <div class="table-scroll tbl-freeze"><table class="tbl tbl--compact"><thead><tr><th><?= tt('io.th_person') ?></th><th><?= tt('disc.one') ?></th><?php foreach ($codes as $c): ?><th class="num" title="<?= e($rep['codes'][$c]['name']) ?>"><?= e($c) ?><?= $rep['codes'][$c]['unit'] === 'hour' ? ' (h)' : '' ?></th><?php endforeach; ?><th class="num"><?= tt('hr.lvm_days') ?></th><th class="num"><?= tt('hr.hours') ?></th><th class="num"><?= tt('hr.lvm_entries') ?></th><th class="num"><?= tt('hr.lvm_doc_yes') ?></th><th class="num"><?= tt('hr.lvm_doc_none') ?></th><th class="num"><?= tt('hr.lvm_doc_missing') ?></th></tr></thead><tbody>
  <?php foreach ($show as $p): ?><tr><td><a href="<?= url('hr_person', ['id' => $p['pid']]) ?>"><?= e($p['name']) ?></a></td><td class="hint"><?= e($p['disc']) ?></td><?php foreach ($codes as $c): ?><td class="num"><?= e($fh($p['by'][$c] ?? 0)) ?></td><?php endforeach; ?><td class="num"><b><?= e($fh($p['days'])) ?></b></td><td class="num"><?= e($fh($p['hours'])) ?></td><td class="num"><?= $p['n'] ?: '' ?></td><td class="num"><?= $p['yes'] ?: '' ?></td><td class="num"><?= $p['none'] ?: '' ?></td><td class="num"><?= $p['missing'] ? pill('bad', (string)$p['missing']) : '' ?></td></tr><?php endforeach; ?>
  </tbody></table></div><?php endif; ?>
</div>

<div class="card">
  <div class="card-head"><h2>Table 2 — <?= tt('hr.lvm_t_entries') ?></h2><span class="hint"><?= tt('hr.lvm_t_entries_hint') ?> <?= tt('hr.lvm_ergani_hint') ?></span></div>
  <?php if (!$rep['entries']): ?><div class="empty"><?= tt('hr.lvm_none') ?></div><?php else: ?>
  <div class="table-scroll"><table class="tbl tbl--compact"><thead><tr><th><?= tt('io.th_person') ?></th><th><?= tt('hr.type') ?></th><th><?= tt('pl.from') ?></th><th><?= tt('pl.to') ?></th><th class="num"><?= tt('hr.lvm_days') ?></th><th class="num"><?= tt('hr.hours') ?></th><th><?= tt('th.status') ?></th><th><?= tt('hr.reason') ?></th><th><?= tt('hr.document') ?></th></tr></thead><tbody>
  <?php foreach ($rep['entries'] as $x): ?><tr><td><a href="<?= url('hr_person', ['id' => $x['pid']]) ?>"><?= e($x['name']) ?></a><br><span class="hint"><?= e($x['disc']) ?></span></td><td><b><?= e($x['code']) ?></b> <?= e($x['type']) ?></td><td style="white-space:nowrap;"><?= e(fmt_date($x['from'])) ?></td><td style="white-space:nowrap;"><?= e(fmt_date($x['to'])) ?></td><td class="num"><?= e($fh($x['days'])) ?></td><td class="num" style="white-space:nowrap;"><?= e($fh($x['hours'])) ?><?= $x['tf'] !== '' ? '<br><span class="hint">' . e($x['tf'] . '–' . $x['tt']) . '</span>' : '' ?></td><td><?= $STP($x['status']) ?></td><td><?= e($x['reason']) ?></td><td><?= $DOC($x) ?></td></tr><?php endforeach; ?>
  </tbody></table></div><?php endif; ?>
</div>
<?php layout_foot();
