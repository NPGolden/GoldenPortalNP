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
      <div class="field"><label><?= tt('itk.priority') ?></label><select name="priority" data-nosearch><?php foreach (tk_priorities() as $k => $lab): ?><option value="<?= $k ?>"<?= $t['priority'] === $k ? ' selected' : '' ?>><?= e($lab) ?></option><?php endforeach; ?></select></div>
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
<?php elseif (($_GET['view'] ?? '') === 'stats' && itk_stats_can()): /* R97-394: response time of the IT department */
$sd = (int)($_GET['days'] ?? 30); if (!in_array($sd, [7, 30, 90, 365], true)) $sd = 30; $S = itk_stats($sd, 0); $S0 = itk_stats($sd, $sd); $sla = itk_sla(); $pl = tk_priorities();
$tr = function (?float $now, ?float $prev, bool $lowGood = true): string { if ($now === null || $prev === null || abs($now - $prev) < 0.5) return ''; $up = $now > $prev; $good = $lowGood ? !$up : $up; return ' <span style="color:var(--' . ($good ? 'green' : 'red') . ');font-size:12px;">' . ($up ? '▲' : '▼') . '</span>'; };
$pc = fn(?int $v) => $v === null ? '—' : pill($v >= 90 ? 'green' : ($v >= 70 ? 'gold' : 'bad'), $v . ' %'); ?>
<div class="page-head"><div><h1>📊 <?= tt('itk.st_title') ?></h1><p class="lede"><?= tt('itk.st_lede', ['cal' => itk_cal()]) ?></p></div><div class="btn-row"><a class="btn btn--ghost" href="<?= url('it_help') ?>">‹ <?= tt('itk.nav') ?></a></div></div>
<div class="card">
  <form method="get" action="index.php" class="btn-row" style="margin-bottom:10px;"><input type="hidden" name="p" value="it_help"><input type="hidden" name="view" value="stats"><label><?= tt('itk.st_period') ?> <select name="days" data-nosearch data-autosubmit><?php foreach ([7, 30, 90, 365] as $d_): ?><option value="<?= $d_ ?>"<?= $sd === $d_ ? ' selected' : '' ?>><?= e(t('itk.st_days', ['n' => $d_])) ?></option><?php endforeach; ?></select></label><button class="btn btn--ghost btn--sm" type="submit"><?= tt('btn.apply') ?></button></form>
  <div class="kpi kpi--4"><span class="stat"><b><?= (int)$S['n'] ?></b><span class="s"><?= tt('itk.st_opened') ?></span></span><span class="stat<?= $S['open'] ? ' gold' : '' ?>"><b><?= (int)$S['open'] ?></b><span class="s"><?= tt('itk.st_open_now') ?></span></span><span class="stat<?= $S['urgent_open'] ? ' red' : '' ?>"><b><?= (int)$S['urgent_open'] ?></b><span class="s"><?= tt('itk.st_urgent') ?></span></span><span class="stat<?= $S['late_open'] ? ' red' : ($S['waiting'] ? ' gold' : '') ?>"><b><?= (int)$S['waiting'] ?></b><span class="s"><?= tt('itk.st_waiting') ?><?= $S['late_open'] ? ' · ' . e(t('itk.st_late', ['n' => $S['late_open']])) : '' ?></span></span></div>
  <div class="kpi kpi--4" style="margin-top:10px;"><span class="stat"><b><?= e(itk_dur($S['resp_avg'])) ?><?= $tr($S['resp_avg'], $S0['resp_avg']) ?></b><span class="s"><?= tt('itk.st_resp_avg') ?> (<?= (int)$S['resp_n'] ?>)</span></span><span class="stat"><b><?= $S['resp_ok'] === null ? '—' : (int)$S['resp_ok'] . ' %' ?><?= $tr($S['resp_ok'], $S0['resp_ok'], false) ?></b><span class="s"><?= tt('itk.st_resp_ok') ?></span></span><span class="stat"><b><?= e(itk_dur($S['res_avg'])) ?><?= $tr($S['res_avg'], $S0['res_avg']) ?></b><span class="s"><?= tt('itk.st_res_avg') ?> (<?= (int)$S['res_n'] ?>)</span></span><span class="stat"><b><?= $S['res_ok'] === null ? '—' : (int)$S['res_ok'] . ' %' ?><?= $tr($S['res_ok'], $S0['res_ok'], false) ?></b><span class="s"><?= tt('itk.st_res_ok') ?></span></span></div>
  <p class="hint" style="margin-top:8px;"><?= tt('itk.st_trend') ?></p>
</div>
<div class="card"><h2>Table 1 — <?= tt('itk.st_by_pri') ?></h2>
  <div class="table-scroll"><table class="tbl tbl--compact"><thead><tr><th><?= tt('itk.priority') ?></th><th class="num"><?= tt('itk.st_opened') ?></th><th class="num"><?= tt('itk.st_open_now') ?></th><th class="num"><?= tt('itk.st_t_resp') ?></th><th class="num"><?= tt('itk.st_resp_avg') ?></th><th><?= tt('itk.st_resp_ok') ?></th><th class="num"><?= tt('itk.st_t_res') ?></th><th class="num"><?= tt('itk.st_res_avg') ?></th><th><?= tt('itk.st_res_ok') ?></th></tr></thead><tbody>
  <?php foreach (array_keys(ITK_SLA_DEF) as $k): $x = $S['by_pri'][$k] ?? null; ?><tr><td><?= tk_priority_pill($k) ?: e($pl[$k] ?? $k) ?></td><td class="num"><?= $x ? (int)$x['n'] : 0 ?></td><td class="num"><?= $x ? (int)$x['open'] : 0 ?></td><td class="num hint"><?= e(itk_dur($sla[$k][0] * 60)) ?></td><td class="num"><?= e(itk_dur($x['resp_avg'] ?? null)) ?></td><td><?= $pc($x['resp_ok'] ?? null) ?></td><td class="num hint"><?= e(itk_dur($sla[$k][1] * 60)) ?></td><td class="num"><?= e(itk_dur($x['res_avg'] ?? null)) ?></td><td><?= $pc($x['res_ok'] ?? null) ?></td></tr><?php endforeach; ?>
  </tbody></table></div></div>
<div class="card"><h2>Table 2 — <?= tt('itk.st_by_agent') ?></h2>
  <?php if (!$S['by_agent']): ?><p class="hint"><?= tt('itk.st_none') ?></p><?php else: ?><div class="table-scroll"><table class="tbl tbl--compact"><thead><tr><th><?= tt('io.th_person') ?></th><th class="num"><?= tt('itk.st_a_first') ?></th><th class="num"><?= tt('itk.st_resp_avg') ?></th><th><?= tt('itk.st_resp_ok') ?></th><th class="num"><?= tt('itk.st_a_res') ?></th><th class="num"><?= tt('itk.st_res_avg') ?></th></tr></thead><tbody>
  <?php foreach ($S['by_agent'] as $x): ?><tr><td><?= e($x['name']) ?></td><td class="num"><?= (int)$x['resp_n'] ?></td><td class="num"><?= e(itk_dur($x['resp_avg'])) ?></td><td><?= $pc($x['resp_ok']) ?></td><td class="num"><?= (int)$x['res_n'] ?></td><td class="num"><?= e(itk_dur($x['res_avg'])) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></div>
<?php $slaCan = itk_sla_can(); /* R97-397 */ ?><div class="card" style="max-width:760px;"><h2>🎯 <?= tt('itk.sla_title') ?></h2><p class="hint"><?= tt('itk.sla_hint') ?> <?= tt($slaCan ? 'itk.sla_who_me' : 'itk.sla_who') ?></p>
  <?php if ($slaCan): ?><form method="post" action="<?= url('it_help', ['view' => 'stats']) ?>" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="itk_sla_save"><?php endif; ?>
  <table class="tbl tbl--compact" data-nosort><thead><tr><th><?= tt('itk.priority') ?></th><th><?= tt('itk.st_t_resp') ?> (h)</th><th><?= tt('itk.st_t_res') ?> (h)</th></tr></thead><tbody><?php foreach (array_keys(ITK_SLA_DEF) as $k): ?><tr><td><?= e($pl[$k] ?? $k) ?></td><?php if ($slaCan): ?><td><input type="number" name="resp_<?= $k ?>" step="0.25" min="0.25" max="999" value="<?= e((string)$sla[$k][0]) ?>" style="max-width:110px;"></td><td><input type="number" name="res_<?= $k ?>" step="0.25" min="0.25" max="9999" value="<?= e((string)$sla[$k][1]) ?>" style="max-width:110px;"></td><?php else: ?><td><?= e((string)$sla[$k][0]) ?></td><td><?= e((string)$sla[$k][1]) ?></td><?php endif; ?></tr><?php endforeach; ?></tbody></table>
  <?php if ($slaCan): ?><div class="btn-row" style="margin-top:10px;"><button class="btn btn--sm" type="submit"><?= tt('btn.save') ?></button></div></form><?php endif; ?></div>
<?php else:
$f = ['view' => in_array($_GET['view'] ?? '', ['open', 'closed', 'all'], true) ? (string)$_GET['view'] : 'open', 'mine' => $all && !empty($_GET['mine']) ? 1 : 0, 'assigned' => $all ? (($_GET['assigned'] ?? '') === 'none' ? 'none' : (int)($_GET['assigned'] ?? 0)) : 0, 'cat' => isset($cats[$_GET['cat'] ?? '']) ? (string)$_GET['cat'] : '', 'q' => mb_substr(trim((string)($_GET['q'] ?? '')), 0, 80)];
$rows = itk_list($f); $n = count($rows); [$rows, $pager] = page_list($rows, 'it_help', $f); ?>
<div class="page-head"><div><h1>🖥 <?= tt('itk.nav') ?></h1><p class="lede"><?= tt($all ? 'itk.lede_all' : 'itk.lede') ?></p><?php if ($agent || is_cp_admin()): $itT = itk_team(); /* R97-390 */ ?><p class="hint" style="margin:0;">👥 <?= e(t('itk.team', ['l' => $itT ? implode(', ', array_column($itT, 'full_name')) : '—'])) ?> <?= tt('itk.team_how') ?></p><?php endif; ?></div>
  <div class="btn-row"><?php if (itk_stats_can()): ?><a class="btn btn--ghost" href="<?= url('it_help', ['view' => 'stats']) ?>">📊 <?= tt('itk.st_title') ?></a><?php endif; ?><a class="btn" href="#new">＋ <?= tt('itk.new_btn') ?></a></div></div>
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
      <?php if ($agent): ?><div class="field"><label><?= tt('itk.priority') ?></label><select name="priority" data-nosearch><?php foreach (tk_priorities() as $k => $lab): ?><option value="<?= $k ?>"<?= $k === 'normal' ? ' selected' : '' ?>><?= e($lab) ?></option><?php endforeach; ?></select></div><?php else: ?><div class="field"><label><?= tt('itk.priority') ?></label><p class="hint" style="margin:8px 0 0;"><?= tt('itk.priority_by_it') ?></p></div><?php endif; ?></div>
    <div class="field"><label><?= tt('itk.f_desc') ?> *</label><textarea name="description" rows="5" maxlength="7900" required placeholder="<?= tt('itk.f_desc_ph') ?>"></textarea></div>
    <div class="field"><label><?= tt('isd.attach') ?></label><input type="file" name="files[]" multiple><span class="hint"><?= tt('itk.attach_hint') ?></span></div>
    <div class="btn-row"><button class="btn" type="submit"><?= tt('itk.send') ?></button><span class="hint"><?= tt('itk.security_hint') ?></span></div>
  </form>
</div>
<?php endif; layout_foot(); ?>
