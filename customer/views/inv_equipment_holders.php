<?php
/** Procurement › Inventory › Company Tools › Who holds what (GAS-CP-R97-299): the check-out list (.csv or .xlsx). Lines without a return date hand the tool to the person, who confirms it. Upload → preview → hand out; the file is not kept. */
require __DIR__ . '/_layout.php';
$u = require_staff(); if (!function_exists('eqp_holders_can') || !eqp_holders_can()) { http_response_code(403); layout_head(t('eqp.hold_title'), 'inventory'); echo '<h1>' . tt('err.noaccess') . '</h1>'; layout_foot(); return; }
if (isset($_GET['discard'])) unset($_SESSION['eqp_holders']);
$prev = $_SESSION['eqp_holders'] ?? null; $res = $_SESSION['eqp_holders_result'] ?? null; unset($_SESSION['eqp_holders_result']);
layout_head(t('eqp.hold_title'), 'inventory');
?>
<p class="eyebrow"><a href="<?= url('inventory') ?>"><?= tt('stk.title') ?></a> › <a href="<?= url('inv_equipment') ?>"><?= tt('eqp.title') ?></a></p>
<div class="page-head"><div><h1>👤 <?= tt('eqp.hold_title') ?></h1><p class="lede" style="margin-bottom:0;"><?= tt('eqp.hold_lede') ?></p></div></div>
<?php if ($res): ?><div class="flash <?= $res['given'] ? 'flash--good' : 'flash--warn' ?>"><?= e(t('eqp.hold_done', ['n' => (int)$res['given'], 'p' => (int)$res['people']])) ?><?= $res['failed'] ? ' ' . e(t('eqp.hold_failed', ['n' => (int)$res['failed']])) : '' ?> <a href="<?= url('inv_equipment', ['state' => 'person']) ?>"><?= tt('eqp.title') ?></a></div><?php endif; ?>
<div class="cols">
<div>
  <div class="card">
    <h2>1 · <?= tt('stk.imp_upload') ?></h2>
    <form method="post" action="<?= url('inv_equipment_holders') ?>" enctype="multipart/form-data" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="eqp_holders_parse">
      <div class="grid grid-2"><div class="field"><label><?= tt('eqp.imp_file') ?></label><input type="file" name="file" accept=".xlsx,.csv" required></div>
        <div class="field"><label><?= tt('eqp.imp_order') ?></label><select name="order" data-nosearch><option value="auto"><?= tt('eqp.imp_o_auto') ?></option><option value="dmy"><?= tt('eqp.imp_o_dmy') ?></option><option value="mdy"><?= tt('eqp.imp_o_mdy') ?></option></select></div></div>
      <p class="hint"><?= tt('eqp.hold_cols_hint') ?></p>
      <div class="btn-row"><button class="btn btn--gold" type="submit"><?= tt('stk.imp_preview') ?></button></div>
    </form>
  </div>
  <?php if ($prev): $n = $prev['n']; $names = array_keys($prev['names']); $ppl = hr_people(true); ?>
  <form method="post" action="<?= url('inv_equipment_holders') ?>" data-lock data-confirm="<?= e(t('eqp.hold_confirm', ['n' => (int)$n['ok'] + (int)$n['noperson'], 'p' => (int)$n['people']])) ?>" data-confirm-title="<?= tt('dlg.title') ?>" data-confirm-ok="<?= tt('eqp.hold_btn') ?>"><?= csrf_field() ?><input type="hidden" name="action" value="eqp_holders_apply">
  <div class="card">
    <h2>2 · <?= tt('stk.imp_check') ?></h2>
    <div class="kpi kpi--4" style="margin-bottom:10px;"><div class="stat green"><b><?= (int)$n['ok'] ?></b><?= tt('eqp.hold_k_ok') ?></div><div class="stat"><b><?= (int)$n['people'] ?></b><?= tt('eqp.hold_k_people') ?></div><div class="stat<?= $n['noperson'] ? ' gold' : '' ?>"><b><?= (int)$n['noperson'] ?></b><?= tt('eqp.hold_k_noperson') ?></div><div class="stat<?= $n['skip'] ? ' red' : '' ?>"><b><?= (int)$n['skip'] ?></b><?= tt('sn.imp_k_skip') ?></div></div>
    <p class="hint"><?= e(t('eqp.hold_sum', ['o' => (int)$n['open'], 'old' => (int)$n['old'], 'a' => (int)$n['already']])) ?> · <?= tt('eqp.imp_order') ?>: <b><?= tt('eqp.imp_o_' . $prev['order']) ?></b></p>
    <?php if ($names): ?>
    <h3 style="margin:10px 0 4px;"><?= tt('eqp.hold_names_h') ?> <span class="count"><?= count($names) ?></span></h3><p class="hint"><?= tt('eqp.hold_names_hint') ?></p>
    <div class="table-scroll" style="max-height:300px;"><table class="tbl tbl--compact" data-nosort><thead><tr><th><?= tt('eqp.hold_c_name') ?></th><th class="num"><?= tt('eqp.hold_k_ok') ?></th><th><?= tt('eqp.give_to') ?></th></tr></thead><tbody>
      <?php foreach ($names as $i => $nm): ?><tr><td><?= e($nm) ?></td><td class="num"><?= (int)$prev['names'][$nm] ?></td><td><select name="pick[<?= (int)$i ?>]"><option value="0"><?= tt('eqp.hold_leave') ?></option><?php foreach ($ppl as $p_): ?><option value="<?= (int)$p_['id'] ?>"><?= e($p_['name_en']) ?></option><?php endforeach; ?></select></td></tr><?php endforeach; ?>
    </tbody></table></div>
    <?php endif; ?>
    <div class="table-scroll" style="max-height:460px;margin-top:10px;"><table class="tbl tbl--compact"><thead><tr><th>#</th><th></th><th><?= tt('eqp.c_no') ?></th><th><?= tt('stk.desc') ?></th><th><?= tt('eqp.hold_c_name') ?></th><th><?= tt('eqp.hold_c_out') ?></th></tr></thead><tbody>
      <?php $rank = ['skip' => 0, 'noperson' => 1, 'ok' => 2, 'already' => 3]; $ordered = $prev['rows']; usort($ordered, fn($a, $b) => [$rank[$a['state']], $a['user'], $a['code']] <=> [$rank[$b['state']], $b['user'], $b['code']]);
      foreach (array_slice($ordered, 0, 400) as $r): ?><tr><td class="hint"><?= (int)$r['line'] ?></td>
        <td><?= pill(['skip' => 'bad', 'noperson' => 'warn', 'ok' => 'green', 'already' => 'mute'][$r['state']], t('eqp.hold_p_' . $r['state'])) ?><?php if ($r['skip']): ?><div class="hint"><?= e($r['skip']) ?></div><?php endif; ?></td>
        <td class="mono" style="white-space:nowrap;"><?= e($r['code']) ?></td><td><?= e($r['desc']) ?><?= $r['note'] !== '' ? '<br><span class="hint">' . e($r['note']) . '</span>' : '' ?></td><td><?= e($r['user']) ?></td><td class="hint" style="white-space:nowrap;"><?= $r['out'] !== '' ? e(fmt_date($r['out'])) : '—' ?></td></tr><?php endforeach; ?>
      <?php if (count($ordered) > 400): ?><tr><td colspan="6" class="hint"><?= e(t('stk.imp_more', ['n' => count($ordered) - 400])) ?></td></tr><?php endif; ?></tbody></table></div>
  </div>
  <?php if ($n['ok'] || $n['noperson']): ?>
  <div class="card">
    <h2>3 · <?= tt('eqp.hold_btn') ?></h2>
    <p class="hint"><?= tt('eqp.hold_apply_hint') ?></p>
    <div class="btn-row"><button class="btn btn--gold" type="submit">👤 <?= tt('eqp.hold_btn') ?></button><a class="btn btn--ghost" href="<?= url('inv_equipment_holders', ['discard' => 1]) ?>"><?= tt('btn.cancel') ?></a></div>
  </div>
  <?php else: ?><div class="btn-row"><a class="btn btn--ghost" href="<?= url('inv_equipment_holders', ['discard' => 1]) ?>"><?= tt('btn.cancel') ?></a></div><?php endif; ?>
  </form>
  <?php endif; ?>
</div>
<div><div class="card"><h2>ℹ <?= tt('stk.imp_how') ?></h2><ol class="hint" style="padding-left:18px;"><li><?= tt('eqp.hold_n1') ?></li><li><?= tt('eqp.hold_n2') ?></li><li><?= tt('eqp.hold_n3') ?></li><li><?= tt('eqp.hold_n4') ?></li><li><?= tt('eqp.hold_n5') ?></li></ol></div></div>
</div>
<?php layout_foot(); ?>
