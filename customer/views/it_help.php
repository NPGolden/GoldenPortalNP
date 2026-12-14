<?php
/** IT support — tickets of the personnel for IT matters.   GAS-CP-R97-328
 *  ?p=it_help                      my tickets and the form  (IT department, PMs, management, administrators: all IT tickets)
 *  ?p=it_help&id=                  one ticket: conversation, files, status
 *  ?p=it_help&file=                a file of a ticket
 *  filters: view=open|closed|all, mine=1, assigned=<id>|none, cat=, q= */
require __DIR__ . '/_layout.php';
$u = require_staff(); $on = function_exists('itk_has') && itk_has();
if ($on && !empty($_GET['file'])) { itk_file_send((int)$_GET['file']); exit; }
$id = (int)($_GET['id'] ?? 0); $t = $on && $id ? itk_load($id) : null;
if ($id && !$t) { http_response_code(404); layout_head(t('itk.nav'), 'it_help'); echo '<h1>' . tt('err.notfound') . '</h1><p><a href="' . url('it_help') . '">' . tt('itk.nav') . '</a></p>'; layout_foot(); return; }
layout_head($t ? $t['ticket_no'] . ' · ' . t('itk.nav') : t('itk.nav'), 'it_help');
if (!$on): ?><div class="card"><div class="empty"><?= tt('err.noaccess') ?></div></div><?php layout_foot(); return; endif;
$agent = itk_agent(); $all = itk_sees_all(); $cats = itk_categories();
$stPill = fn(string $s) => pill(['open' => 'gold', 'in_progress' => 'blue', 'waiting_customer' => 'bad', 'resolved' => 'green', 'closed' => 'mute'][$s] ?? 'mute', t('itk.st_' . $s));
$fileRow = fn(array $f) => '<div>📎 <a href="' . url('it_help', ['file' => (int)$f['id']]) . '"><b>' . e((string)$f['original_name']) . '</b></a> <span class="hint">' . number_format((int)$f['size_bytes'] / 1024, 0, ',', '.') . ' KB</span></div>';
if ($t): $self = url('it_help', ['id' => $id]); $mine = (int)$t['created_by'] === (int)$u['id']; $open = $t['status'] !== 'closed';
  $byC = []; $top = []; foreach ($t['files'] as $f) { if ($f['comment_id']) $byC[(int)$f['comment_id']][] = $f; else $top[] = $f; } ?>
<p class="eyebrow"><a href="<?= url('it_help') ?>"><?= tt('itk.nav') ?></a></p>
<div class="page-head"><div><h1>🖥 <span class="mono"><?= e($t['ticket_no']) ?></span> <?= e($t['title']) ?></h1><p class="lede" style="margin-bottom:0;"><?= $stPill((string)$t['status']) ?> <?= tk_priority_pill((string)$t['priority']) ?> <?= pill('navy', $cats[itk_cat_of($t)]) ?></p></div></div>
<div class="cols" style="grid-template-columns: 1.5fr 1fr;">
<div>
  <div class="card">
    <p class="hint" style="margin-top:0;"><?= e(t('itk.by_line', ['u' => (string)$t['created_name'], 'd' => fmt_datetime((string)$t['created_at'])])) ?></p>
    <div style="white-space:pre-wrap;"><?= e(itk_desc($t)) ?></div>
    <?php foreach ($top as $f) echo $fileRow($f); ?>
    <?php if ($t['resolution']): ?><h3 style="margin-top:14px;"><?= tt('itk.resolution') ?></h3><div style="white-space:pre-wrap;"><?= e((string)$t['resolution']) ?></div><p class="hint"><?= e((string)$t['resolved_name']) ?><?= $t['resolved_at'] ? ' · ' . e(fmt_datetime((string)$t['resolved_at'])) : '' ?></p><?php endif; ?>
  </div>
  <div class="card" id="thread">
    <h2>💬 <?= tt('isd.thread') ?> <span class="count"><?= count($t['comments']) ?></span></h2>
    <?php if (!$t['comments']): ?><p class="hint"><?= tt('isd.thread_none') ?></p><?php endif; ?>
    <?php foreach ($t['comments'] as $c): $int = $c['visibility'] === 'internal'; ?><div style="border-left:3px solid <?= $int ? 'var(--gold, #C9A227)' : ((int)$c['user_id'] === (int)$u['id'] ? 'var(--green, #2E7D32)' : 'var(--navy, #1F3A5F)') ?>; padding:6px 10px; margin:8px 0;"><div class="hint"><b><?= e((string)$c['author']) ?></b> · <?= e(fmt_datetime((string)$c['created_at'])) ?><?= $int ? ' · ' . pill('gold', t('itk.internal')) : '' ?></div><div style="white-space:pre-wrap;"><?= e((string)$c['body']) ?></div><?php foreach ($byC[(int)$c['id']] ?? [] as $f) echo $fileRow($f); ?></div><?php endforeach; ?>
    <?php if ($open): ?>
    <form method="post" action="<?= $self ?>#thread" data-lock enctype="multipart/form-data" style="margin-top:10px;"><?= csrf_field() ?><input type="hidden" name="action" value="itk_comment"><input type="hidden" name="id" value="<?= $id ?>">
      <div class="field"><label><?= tt($agent ? 'itk.answer_agent' : 'isd.reply_lbl') ?></label><textarea name="body" rows="3" maxlength="8000" required></textarea></div>
      <div class="field"><label><?= tt('isd.attach') ?></label><input type="file" name="files[]" multiple><span class="hint"><?= tt('itk.attach_hint') ?></span></div>
      <div class="btn-row"><button class="btn" type="submit">↩ <?= tt('isd.reply_btn') ?></button><?php if ($agent): ?><label class="chk" style="margin:0;"><input type="checkbox" name="internal" value="1"> <?= tt('itk.internal_tick') ?></label><?php endif; ?></div>
    </form>
    <?php else: ?><p class="hint"><?= tt('itk.e_closed') ?></p><?php endif; ?>
  </div>
</div>
<div>
  <div class="card">
    <h2><?= tt('th.status') ?></h2>
    <table class="tbl tbl--wrap"><tbody>
      <tr><td class="hint"><?= tt('itk.assigned') ?></td><td><?= $t['assignee'] ? e((string)$t['assignee']) : '<span class="hint">' . tt('itk.unassigned') . '</span>' ?></td></tr>
      <tr><td class="hint"><?= tt('itk.opened') ?></td><td><?= e(fmt_datetime((string)$t['created_at'])) ?></td></tr>
      <?php if ($t['closed_at']): ?><tr><td class="hint"><?= tt('itk.st_closed') ?></td><td><?= e(fmt_datetime((string)$t['closed_at'])) ?></td></tr><?php endif; ?>
    </tbody></table>
    <?php if ($agent): ?>
    <form method="post" action="<?= $self ?>" data-lock style="margin-top:10px;"><?= csrf_field() ?><input type="hidden" name="action" value="itk_update"><input type="hidden" name="id" value="<?= $id ?>">
      <div class="field"><label><?= tt('th.status') ?></label><select name="status" data-nosearch><?php foreach (tk_statuses() as $s): ?><option value="<?= $s ?>"<?= $t['status'] === $s ? ' selected' : '' ?>><?= tt('itk.st_' . $s) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label><?= tt('itk.assigned') ?></label><select name="assigned_to"><option value="0"><?= tt('itk.unassigned') ?></option><?php $tm_ = itk_team(); if (!in_array((int)$u['id'], array_map('intval', array_column($tm_, 'id')), true)) $tm_[] = ['id' => (int)$u['id'], 'full_name' => (string)$u['full_name']]; foreach ($tm_ as $x): ?><option value="<?= (int)$x['id'] ?>"<?= (int)$t['assigned_to'] === (int)$x['id'] ? ' selected' : '' ?>><?= e($x['full_name']) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label><?= tt('itk.note') ?></label><textarea name="note" rows="2" maxlength="4000" placeholder="<?= tt('itk.note_ph') ?>"></textarea></div>
      <div class="btn-row"><button class="btn btn--sm" type="submit"><?= tt('btn.save') ?></button></div>
    </form>
    <?php elseif ($mine && in_array($t['status'], ['resolved', 'closed'], true)): ?>
    <div class="btn-row" style="margin-top:10px;">
      <?php if ($t['status'] === 'resolved'): ?><form method="post" action="<?= $self ?>" class="inline" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="itk_update"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="status" value="closed"><button class="btn btn--sm" type="submit">✓ <?= tt('itk.confirm_close') ?></button></form><?php endif; ?>
      <form method="post" action="<?= $self ?>" class="inline" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="itk_update"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="status" value="open"><button class="btn btn--ghost btn--sm" type="submit">↺ <?= tt('itk.reopen') ?></button></form>
    </div>
    <?php endif; ?>
  </div>
  <details class="card card--details"><summary><h2>🕘 <?= tt('ism.history') ?></h2></summary>
    <ul class="hint" style="margin:0;padding-left:18px;"><?php foreach (array_reverse($t['events']) as $ev): ?><li><?= e(fmt_datetime((string)$ev['created_at'])) ?> · <b><?= e(str_replace('_', ' ', preg_replace('/^status_/', '', (string)$ev['event']))) ?></b> · <?= e((string)$ev['user_name']) ?><?= $ev['note'] && $all ? ' — ' . e(mb_substr((string)$ev['note'], 0, 200)) : '' ?></li><?php endforeach; ?></ul>
  </details>
</div>
</div>
<?php else:
$f = ['view' => in_array($_GET['view'] ?? '', ['open', 'closed', 'all'], true) ? (string)$_GET['view'] : 'open', 'mine' => $all && !empty($_GET['mine']) ? 1 : 0, 'assigned' => $all ? (($_GET['assigned'] ?? '') === 'none' ? 'none' : (int)($_GET['assigned'] ?? 0)) : 0, 'cat' => isset($cats[$_GET['cat'] ?? '']) ? (string)$_GET['cat'] : '', 'q' => mb_substr(trim((string)($_GET['q'] ?? '')), 0, 80)];
$rows = itk_list($f); $n = count($rows); [$rows, $pager] = page_list($rows, 'it_help', $f); ?>
<div class="page-head"><div><h1>🖥 <?= tt('itk.nav') ?></h1><p class="lede"><?= tt($all ? 'itk.lede_all' : 'itk.lede') ?></p><?php if ($agent || is_cp_admin()): $itT = itk_team(); /* R97-390 */ ?><p class="hint" style="margin:0;">👥 <?= e(t('itk.team', ['l' => $itT ? implode(', ', array_column($itT, 'full_name')) : '—'])) ?> <?= tt('itk.team_how') ?></p><?php endif; ?></div>
  <div class="btn-row"><a class="btn" href="#new">＋ <?= tt('itk.new_btn') ?></a></div></div>
<div class="card">
  <form method="get" action="index.php" class="fltbar" style="grid-template-columns: 1.4fr 1fr 1fr <?= $all ? '1fr 1fr ' : '' ?>auto; margin-bottom:10px;"><input type="hidden" name="p" value="it_help">
    <input type="search" name="q" value="<?= e($f['q']) ?>" placeholder="<?= tt('itk.search') ?>">
    <select name="view" data-nosearch><?php foreach (['open', 'closed', 'all'] as $s): ?><option value="<?= $s ?>"<?= $f['view'] === $s ? ' selected' : '' ?>><?= tt('isd.f_' . $s) ?></option><?php endforeach; ?></select>
    <select name="cat" data-nosearch><option value=""><?= tt('hre.all_cats') ?></option><?php foreach ($cats as $k => $lab): ?><option value="<?= $k ?>"<?= $f['cat'] === $k ? ' selected' : '' ?>><?= e($lab) ?></option><?php endforeach; ?></select>
    <?php if ($all): ?><select name="assigned"><option value=""><?= tt('itk.any_assignee') ?></option><option value="none"<?= $f['assigned'] === 'none' ? ' selected' : '' ?>><?= tt('itk.unassigned') ?></option><?php foreach (itk_team() as $x): ?><option value="<?= (int)$x['id'] ?>"<?= $f['assigned'] === (int)$x['id'] ? ' selected' : '' ?>><?= e($x['full_name']) ?></option><?php endforeach; ?></select>
    <select name="mine" data-nosearch><option value=""><?= tt('itk.of_all') ?></option><option value="1"<?= $f['mine'] ? ' selected' : '' ?>><?= tt('itk.of_mine') ?></option></select><?php endif; ?>
    <button class="btn btn--ghost btn--sm" type="submit"><?= tt('btn.filter') ?></button>
  </form>
  <h2><?= tt($all ? 'itk.list_all' : 'itk.list_mine') ?> <span class="count"><?= $n ?></span></h2>
  <?php if (!$rows): ?><div class="empty"><?= tt('itk.none') ?></div><?php else: ?>
  <div class="table-scroll"><table class="tbl tbl--wrap"><thead><tr><th><?= tt('ism.code') ?></th><th><?= tt('ism.title_f') ?></th><th><?= tt('hre.category') ?></th><?php if ($all): ?><th><?= tt('itk.opened_by') ?></th><?php endif; ?><th><?= tt('itk.assigned') ?></th><th><?= tt('th.status') ?></th><th><?= tt('itk.opened') ?></th><th class="num">💬</th></tr></thead><tbody>
  <?php foreach ($rows as $x): ?><tr><td><a href="<?= url('it_help', ['id' => (int)$x['id']]) ?>"><b class="mono"><?= e($x['ticket_no']) ?></b></a></td><td><a href="<?= url('it_help', ['id' => (int)$x['id']]) ?>"><?= e($x['title']) ?></a> <?= tk_priority_pill((string)$x['priority']) ?></td><td><?= e($cats[itk_cat_of($x)]) ?></td><?php if ($all): ?><td><?= e((string)$x['created_name']) ?></td><?php endif; ?><td><?= $x['assignee'] ? e((string)$x['assignee']) : '<span class="hint">—</span>' ?></td><td><?= $stPill((string)$x['status']) ?></td><td class="hint"><?= e(fmt_date(substr((string)$x['created_at'], 0, 10))) ?></td><td class="num"><?= (int)$x['n_comments'] ?></td></tr><?php endforeach; ?>
  </tbody></table></div><?= $pager ?><?php endif; ?>
</div>
<div class="card" id="new" style="max-width:860px;">
  <h2>＋ <?= tt('itk.new_title') ?></h2><p class="hint"><?= tt('itk.new_hint') ?></p>
  <form method="post" action="<?= url('it_help') ?>" data-lock enctype="multipart/form-data"><?= csrf_field() ?><input type="hidden" name="action" value="itk_new">
    <div class="field"><label><?= tt('itk.f_title') ?> *</label><input name="title" maxlength="160" required placeholder="<?= tt('itk.f_title_ph') ?>"></div>
    <div class="grid grid-2"><div class="field"><label><?= tt('hre.category') ?></label><select name="category" data-nosearch><?php foreach ($cats as $k => $lab): ?><option value="<?= $k ?>"><?= e($lab) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label><?= tt('itk.priority') ?></label><select name="priority" data-nosearch><?php foreach (tk_priorities() as $k => $lab): ?><option value="<?= $k ?>"<?= $k === 'normal' ? ' selected' : '' ?>><?= e($lab) ?></option><?php endforeach; ?></select></div></div>
    <div class="field"><label><?= tt('itk.f_desc') ?> *</label><textarea name="description" rows="5" maxlength="7900" required placeholder="<?= tt('itk.f_desc_ph') ?>"></textarea></div>
    <div class="field"><label><?= tt('isd.attach') ?></label><input type="file" name="files[]" multiple><span class="hint"><?= tt('itk.attach_hint') ?></span></div>
    <div class="btn-row"><button class="btn" type="submit"><?= tt('itk.send') ?></button><span class="hint"><?= tt('itk.security_hint') ?></span></div>
  </form>
</div>
<?php endif; layout_foot(); ?>
