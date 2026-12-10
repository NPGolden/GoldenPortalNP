<?php
/** Suppliers – Notes — confidential notes of Purchasing per supplier.   GAS-CP-R97-334
 *  ?p=sup_notes                 the list: search, filters by field, pages
 *  ?p=sup_notes&id= | &new=1    one record: fields, note, last change, history of changes
 *  ?p=sup_notes&import=1        import from Excel   ·   &format=template  the empty workbook
 *  Only accounts with the Purchasing right open this page. */
require __DIR__ . '/_layout.php';
$u = require_staff();
if (!function_exists('supn_can') || !supn_can()) { http_response_code(403); layout_head(t('supn.nav'), 'sup_notes'); echo '<div class="card"><div class="empty">' . tt('err.noaccess') . '</div></div>'; layout_foot(); return; }
if (function_exists('su_touch') && !su_touch('supn')) { layout_head(t('supn.nav'), 'sup_notes'); su_gate('supn'); layout_foot(); return; }   // R97-383: nothing of the notes without the authenticator code
if (($_GET['format'] ?? '') === 'template') { supn_template(); exit; }
$id = (int)($_GET['id'] ?? 0); $new = !empty($_GET['new']); $imp = !empty($_GET['import']);
$r = $id ? supn_load($id) : null;
if ($id && !$r) { http_response_code(404); layout_head(t('supn.nav'), 'sup_notes'); echo '<h1>' . tt('err.notfound') . '</h1><p><a href="' . url('sup_notes') . '">' . tt('supn.nav') . '</a></p>'; layout_foot(); return; }
layout_head($r ? $r['name'] . ' · ' . t('supn.nav') : t('supn.nav'), 'sup_notes');
if (function_exists('su_bar')) echo su_bar('supn');
$stamp = fn(array $x) => $x['updated_at'] ? e(fmt_datetime((string)$x['updated_at'])) . ' · ' . e((string)$x['updated_name']) : '—';

if ($r || $new): $v = $r ?? ['id' => 0, 'code' => '', 'name' => '', 'vat_no' => '', 'address' => '', 'postal_code' => '', 'notes' => '', 'company_id' => null]; ?>
<p class="eyebrow"><a href="<?= url('sup_notes') ?>"><?= tt('supn.nav') ?></a></p>
<div class="page-head"><div><h1>🔐 <?= $r ? e((string)$r['name']) : tt('supn.add') ?></h1><?php if ($r): ?><p class="lede" style="margin-bottom:0;"><?= tt('supn.updated') ?>: <?= $stamp($r) ?></p><?php endif; ?></div></div>
<div class="cols" style="grid-template-columns: 1.6fr 1fr;">
<div class="card">
  <form method="post" action="<?= url('sup_notes', $r ? ['id' => $id] : ['new' => 1]) ?>" data-lock autocomplete="off"><?= csrf_field() ?><input type="hidden" name="action" value="supn_save"><input type="hidden" name="id" value="<?= (int)$v['id'] ?>">
    <?php $sups = supn_suppliers((int)$v['id']); $selCo = (int)($v['company_id'] ?? 0); ?>
    <div class="field"><label for="supn_co"><?= tt('supn.name') ?> *</label>
      <select id="supn_co" name="company_id"<?= $r ? '' : ' required' ?>><option value=""><?= tt($r ? 'supn.pick_keep' : 'supn.pick_ph') ?></option><?php foreach ($sups as $sp): ?><option value="<?= (int)$sp['id'] ?>"<?= (int)$sp['id'] === $selCo ? ' selected' : '' ?>><?= e(trim((string)$sp['erp_code'] . ' · ' . (string)$sp['name'], ' ·')) ?></option><?php endforeach; ?></select>
      <p class="hint"><?= tt($r ? 'supn.pick_hint_edit' : 'supn.pick_hint') ?> <a href="<?= url('suppliers') ?>"><?= tt('sup.title') ?></a></p></div>
    <?php if ($r): ?>
    <div class="grid grid-2">
      <div class="field"><label><?= tt('supn.code') ?></label><input type="text" name="code" maxlength="40" value="<?= e((string)$v['code']) ?>" autocomplete="off"></div>
      <div class="field"><label><?= tt('supn.name_typed') ?> *</label><input type="text" name="name" maxlength="200" required value="<?= e((string)$v['name']) ?>" autocomplete="off"></div>
      <div class="field"><label><?= tt('supn.vat') ?></label><input type="text" name="vat_no" maxlength="40" value="<?= e((string)$v['vat_no']) ?>" autocomplete="off"></div>
      <div class="field"><label><?= tt('supn.pc') ?></label><input type="text" name="postal_code" maxlength="20" value="<?= e((string)$v['postal_code']) ?>" autocomplete="off"></div>
    </div>
    <div class="field"><label><?= tt('supn.address') ?></label><input type="text" name="address" maxlength="200" value="<?= e((string)$v['address']) ?>" autocomplete="off"></div>
    <?php endif; ?>
    <div class="field"><label><?= tt('supn.notes') ?></label><textarea name="notes" rows="14" data-plain maxlength="<?= SUPN_MAX ?>" autocomplete="off" spellcheck="false" style="font-family: ui-monospace, Consolas, monospace;"><?= e((string)$v['notes']) ?></textarea><p class="hint"><?= tt('supn.notes_hint') ?></p></div>
    <div class="btn-row"><button class="btn btn--gold" type="submit">💾 <?= tt('btn.save') ?></button><a class="btn btn--ghost" href="<?= url('sup_notes') ?>"><?= tt('btn.cancel') ?></a></div>
  </form>
</div>
<div>
  <?php if ($r): ?>
  <div class="card">
    <h2><?= tt('supn.record') ?></h2>
    <p><?= tt('supn.updated') ?>: <b><?= $stamp($r) ?></b></p>
    <p class="hint"><?= tt('supn.created') ?>: <?= e(fmt_datetime((string)$r['created_at'])) ?> · <?= e((string)$r['created_name']) ?></p>
    <?php if ($r['company_id'] && ($reg = supn_register_of((int)$r['company_id']))): ?><p><?= tt('supn.linked') ?>: <a href="<?= url('suppliers', ['id' => (int)$reg['id']]) ?>"><b><?= e((string)$reg['name']) ?></b></a></p><?php else: ?><p class="hint"><?= tt('supn.not_linked') ?></p><?php endif; ?>
    <h3><?= tt('supn.history') ?></h3>
    <?php foreach (supn_log_of($id) as $l): ?><div class="hint"><?= e(fmt_datetime((string)$l['created_at'])) ?> · <?= e(t('supn.k_' . (in_array($l['kind'], ['add', 'edit', 'import'], true) ? $l['kind'] : 'edit'))) ?> · <?= e((string)$l['user_name']) ?></div><?php endforeach; ?>
    <p class="hint" style="margin-top:8px;"><?= tt('supn.history_hint') ?></p>
  </div>
  <div class="card">
    <form method="post" action="<?= url('sup_notes') ?>"><?= csrf_field() ?><input type="hidden" name="action" value="supn_delete"><input type="hidden" name="id" value="<?= $id ?>">
      <button class="btn btn--ghost btn--sm" type="submit" data-confirm="<?= e(t('supn.delete_q', ['n' => (string)$r['name']])) ?>" data-confirm-title="<?= tt('dlg.title') ?>">🗑 <?= tt('supn.delete') ?></button></form>
  </div>
  <?php endif; ?>
  <div class="card"><h2>🔒 <?= tt('supn.who_title') ?></h2><p class="hint" style="margin:0;"><?= tt('supn.who') ?></p></div>
</div>
</div>
<?php layout_foot(); return; endif;

$f = []; foreach (['q', 'code', 'name', 'vat', 'pc', 'notes', 'state'] as $k) $f[$k] = mb_substr(trim((string)($_GET[$k] ?? '')), 0, 120); $f['by'] = (int)($_GET['by'] ?? 0);
if (!in_array($f['state'], ['with', 'without'], true)) $f['state'] = '';
$all = supn_all(); $people = []; foreach ($all as $x) if ($x['updated_by']) $people[(int)$x['updated_by']] = (string)$x['updated_name']; asort($people);
$rows = supn_filter($all, $f); $nAll = count($all); $nWith = count(array_filter($all, fn($x) => $x['has_notes']));
$keep = array_filter($f, fn($x) => $x !== '' && $x !== 0); $more = (bool) array_diff_key($keep, ['q' => 1]);
[$pageRows, $pager] = page_list($rows, 'sup_notes', $keep);
/** The part of the note around the words searched for. */
$hit = function (string $notes) use ($f): string { $needle = supn_norm($f['notes'] !== '' ? $f['notes'] : $f['q']); if ($needle === '') return ''; $p = mb_strpos(supn_norm($notes), $needle); if ($p === false) return ''; $a = max(0, $p - 40); return ($a ? '… ' : '') . trim(preg_replace('/\s+/u', ' ', mb_substr($notes, $a, 140))) . ' …'; };
?>
<div class="page-head"><div><h1>🔐 <?= tt('supn.nav') ?></h1><p class="lede" style="margin-bottom:0;"><?= tt('supn.lede') ?></p></div>
  <div class="btn-row"><a class="btn btn--gold" href="<?= url('sup_notes', ['new' => 1]) ?>">+ <?= tt('supn.add') ?></a><a class="btn btn--ghost" href="<?= url('sup_notes', ['import' => 1]) ?>#imp">⤒ <?= tt('supn.imp_btn') ?></a></div></div>
<?php if ($imp): ?>
<div class="card" id="imp">
  <h2>⤒ <?= tt('supn.imp_title') ?></h2>
  <p class="hint"><?= tt('supn.imp_hint') ?></p>
  <form method="post" action="<?= url('sup_notes', ['import' => 1]) ?>#imp" enctype="multipart/form-data" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="supn_import">
    <div class="btn-row"><a class="btn btn--ghost btn--sm" href="<?= url('sup_notes', ['format' => 'template']) ?>">⤓ <?= tt('supn.imp_template') ?></a><input type="file" name="file" accept=".xlsx" required>
      <select name="mode" data-nosearch style="width:auto;"><option value="keep"><?= tt('supn.imp_keep') ?></option><option value="replace"><?= tt('supn.imp_replace') ?></option></select>
      <label class="chk" style="margin:0;"><input type="checkbox" name="dry" value="1" checked> <?= tt('supn.imp_dry_tick') ?></label>
      <button class="btn" type="submit"><?= tt('supn.imp_go') ?></button></div>
  </form>
</div>
<?php endif; ?>
<div class="card">
  <form method="get" action="index.php" class="fltbar" style="grid-template-columns: 2fr 1fr auto auto; margin-bottom:8px;"><input type="hidden" name="p" value="sup_notes">
    <div class="field"><label for="q"><?= tt('supn.q') ?></label><input id="q" type="search" name="q" value="<?= e($f['q']) ?>" placeholder="<?= tt('supn.q_ph') ?>" autocomplete="off"></div>
    <div class="field"><label for="state"><?= tt('supn.notes') ?></label><select id="state" name="state" data-nosearch><option value=""><?= tt('flt.any') ?></option><option value="with"<?= $f['state'] === 'with' ? ' selected' : '' ?>><?= tt('supn.st_with') ?></option><option value="without"<?= $f['state'] === 'without' ? ' selected' : '' ?>><?= tt('supn.st_without') ?></option></select></div>
    <div class="field"><label>&nbsp;</label><button class="btn" type="submit">🔎 <?= tt('pr.search') ?></button></div>
    <div class="field"><label>&nbsp;</label><a class="btn btn--ghost" href="<?= url('sup_notes') ?>"><?= tt('btn.clear') ?></a></div>
    <details style="grid-column: 1 / -1;"<?= $more ? ' open' : '' ?>><summary class="hint" style="cursor:pointer;"><?= tt('supn.by_field') ?></summary>
      <div class="grid grid-3" style="margin-top:8px;">
        <div class="field"><label><?= tt('supn.code') ?></label><input type="text" name="code" value="<?= e($f['code']) ?>" autocomplete="off"></div>
        <div class="field"><label><?= tt('supn.name') ?></label><input type="text" name="name" value="<?= e($f['name']) ?>" autocomplete="off"></div>
        <div class="field"><label><?= tt('supn.vat') ?></label><input type="text" name="vat" value="<?= e($f['vat']) ?>" autocomplete="off"></div>
        <div class="field"><label><?= tt('supn.pc') ?></label><input type="text" name="pc" value="<?= e($f['pc']) ?>" autocomplete="off"></div>
        <div class="field"><label><?= tt('supn.in_notes') ?></label><input type="text" name="notes" value="<?= e($f['notes']) ?>" autocomplete="off"></div>
        <div class="field"><label><?= tt('supn.by') ?></label><select name="by" data-nosearch><option value=""><?= tt('flt.any') ?></option><?php foreach ($people as $pid => $pn): ?><option value="<?= $pid ?>"<?= $f['by'] === $pid ? ' selected' : '' ?>><?= e($pn) ?></option><?php endforeach; ?></select></div>
      </div>
    </details>
  </form>
  <p class="hint"><?= e(t('supn.count', ['n' => count($rows), 'a' => $nAll, 'w' => $nWith])) ?></p>
  <?php if (!$rows): ?><div class="empty"><?= tt($nAll ? 'supn.none_found' : 'supn.none') ?></div><?php else: ?>
  <div class="table-scroll"><table>
    <thead><tr><th><?= tt('supn.code') ?></th><th><?= tt('supn.name') ?></th><th><?= tt('supn.vat') ?></th><th><?= tt('supn.address') ?></th><th><?= tt('supn.pc') ?></th><th><?= tt('supn.notes') ?></th><th><?= tt('supn.updated') ?></th><th></th></tr></thead>
    <tbody><?php foreach ($pageRows as $x): $h = $hit((string)$x['notes']); ?>
      <tr>
        <td class="mono"><?= e((string)$x['code']) ?></td>
        <td><a href="<?= url('sup_notes', ['id' => (int)$x['id']]) ?>"><b><?= e((string)$x['name']) ?></b></a></td>
        <td class="mono"><?= e((string)$x['vat_no']) ?></td>
        <td><?= e((string)$x['address']) ?></td>
        <td class="mono"><?= e((string)$x['postal_code']) ?></td>
        <td style="min-width:260px;"><?php if ($x['has_notes']): ?><details><summary class="hint" style="cursor:pointer;"><?= $h !== '' ? e($h) : tt('supn.show') ?></summary><div style="white-space:pre-wrap; font-family: ui-monospace, Consolas, monospace; font-size:13px; margin-top:6px;"><?= e((string)$x['notes']) ?></div></details><?php else: ?><span class="hint">—</span><?php endif; ?></td>
        <td class="hint" style="white-space:nowrap;"><?= $x['updated_at'] ? e(fmt_datetime((string)$x['updated_at'])) . '<br>' . e((string)$x['updated_name']) : '—' ?></td>
        <td class="row-actions"><a class="btn btn--ghost btn--sm" href="<?= url('sup_notes', ['id' => (int)$x['id']]) ?>">✎</a></td>
      </tr>
    <?php endforeach; ?></tbody>
  </table></div>
  <?= $pager ?>
  <?php endif; ?>
</div>
<div class="card"><h2>🔒 <?= tt('supn.who_title') ?></h2><p class="hint" style="margin:0;"><?= tt('supn.who') ?></p></div>
<?php layout_foot();
