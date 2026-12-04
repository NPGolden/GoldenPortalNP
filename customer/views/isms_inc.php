<?php
/** IT & Cybersecurity — incidents sent to me: the list, and one incident with its conversation where I answer.   GAS-CP-R97-325
 *  ?p=isms_inc[&id=][&st=open|closed|all][&q=] */
require __DIR__ . '/_layout.php';
$u = require_staff(); $on = function_exists('isd_has') && isd_has(); $id = (int)($_GET['id'] ?? 0);
if ($on && !empty($_GET['file'])) { isd_file_send((int)$_GET['file']); exit; }   // R97-326: a file of the conversation
if ($on && $id && function_exists('ism_can') && ism_can() && !isd_is_recipient($id)) redirect('isms_rec', ['id' => $id], '#isd');   // the ISMS team works on the record itself
$r = $on && $id ? isd_rec($id) : null; if ($r && !isd_is_recipient($id)) $r = null;
if ($id && !$r) { http_response_code(404); layout_head(t('isd.nav'), 'isms_inc'); echo '<h1>' . tt('err.notfound') . '</h1><p><a href="' . url('isms_inc') . '">' . tt('isd.nav') . '</a></p>'; layout_foot(); return; }
layout_head($r ? $r['code'] . ' · ' . t('isd.nav') : t('isd.nav'), 'isms_inc');
if (!$on): ?><div class="card"><div class="empty"><?= tt('err.noaccess') ?></div></div><?php layout_foot(); return; endif;
if ($r): isd_mark_read($id); $d = ism_data($r); $msgs = isd_thread($id); $self = url('isms_inc', ['id' => $id]); ?>
<p class="eyebrow"><a href="<?= url('isms_inc') ?>"><?= tt('isd.nav') ?></a></p>
<div class="page-head"><div><h1>🚨 <span class="mono"><?= e($r['code']) ?></span> <?= e($r['title']) ?></h1><p class="lede" style="margin-bottom:0;"><?= ism_status_pill('incident', (string)$r['status']) ?><?= !empty($d['severity']) ? ' ' . pill(['low' => 'green', 'medium' => 'gold', 'high' => 'bad', 'critical' => 'bad'][$d['severity']] ?? 'mute', t('ism.o_' . $d['severity'])) : '' ?></p></div></div>
<div class="cols" style="grid-template-columns: 1fr 1.2fr;">
<div class="card">
  <h2><?= tt('isd.facts') ?></h2>
  <table class="tbl tbl--wrap"><tbody>
    <?php foreach ([['ism.f_occurred_on', !empty($d['occurred_on']) ? fmt_date((string)$d['occurred_on']) . (!empty($d['occurred_time']) ? ' ' . $d['occurred_time'] : '') : ''], ['ism.f_category', ism_fval(ism_reg('incident')['f']['category'], $d['category'] ?? '')], ['ism.f_affected', (string)($d['affected'] ?? '')], ['ism.owner', (string)($r['owner_name'] ?? '')]] as [$k_, $v_]): if ($v_ === '') continue; ?><tr><td class="hint" style="width:34%;"><?= tt($k_) ?></td><td><?= e($v_) ?></td></tr><?php endforeach; ?>
  </tbody></table>
  <?php foreach (['description' => 'ism.f_description', 'containment' => 'ism.f_containment'] as $k_ => $lab_): if (trim((string)($d[$k_] ?? '')) === '') continue; ?><h3 style="margin-top:12px;"><?= tt($lab_) ?></h3><div style="white-space:pre-wrap;"><?= e((string)$d[$k_]) ?></div><?php endforeach; ?>
  <p class="hint" style="margin-top:12px;"><?= tt('isd.facts_hint') ?></p>
</div>
<div class="card" id="isd">
  <h2>💬 <?= tt('isd.thread') ?> <span class="count"><?= count($msgs) ?></span></h2>
  <?php if (!$msgs): ?><p class="hint"><?= tt('isd.thread_none') ?></p><?php else: $isdThread = $msgs; include __DIR__ . '/_isd_thread.php'; endif; ?>
  <?php if (isd_open($r)): ?>
  <form method="post" action="<?= $self ?>#isd" data-lock enctype="multipart/form-data" style="margin-top:10px;"><?= csrf_field() ?><input type="hidden" name="action" value="isd_reply"><input type="hidden" name="id" value="<?= $id ?>">
    <div class="field"><label><?= tt('isd.reply_lbl') ?></label><textarea name="body" rows="4" maxlength="4000" required placeholder="<?= tt('isd.reply_ph') ?>"></textarea></div>
    <?php if (isd_files_has()): ?><div class="field"><label><?= tt('isd.attach') ?></label><input type="file" name="files[]" multiple><span class="hint"><?= e(t('isd.attach_hint', ['n' => ISD_MAX_FILES, 'mb' => (int) round(ISM_MAX_FILE / 1048576)])) ?></span></div><?php endif; ?>
    <div class="btn-row"><button class="btn" type="submit">↩ <?= tt('isd.reply_btn') ?></button><span class="hint"><?= tt('isd.reply_hint') ?></span></div>
  </form>
  <?php else: ?><p class="hint"><?= tt('isd.e_closed') ?></p><?php endif; ?>
</div>
</div>
<?php else:
$f = ['st' => in_array($_GET['st'] ?? '', ['open', 'closed', 'all'], true) ? (string)$_GET['st'] : 'open', 'q' => mb_substr(trim((string)($_GET['q'] ?? '')), 0, 80)];
$rows = isd_mine($f); $n = count($rows); [$rows, $pager] = page_list($rows, 'isms_inc', $f); ?>
<div class="page-head"><div><h1>📨 <?= tt('isd.nav') ?></h1><p class="lede"><?= tt('isd.lede') ?></p></div></div>
<div class="card">
  <form method="get" action="index.php" class="fltbar" style="grid-template-columns: 1.6fr 1fr auto; margin-bottom:10px;"><input type="hidden" name="p" value="isms_inc">
    <input type="search" name="q" value="<?= e($f['q']) ?>" placeholder="<?= tt('isd.search') ?>">
    <select name="st" data-nosearch><?php foreach (['open', 'closed', 'all'] as $s): ?><option value="<?= $s ?>"<?= $f['st'] === $s ? ' selected' : '' ?>><?= tt('isd.f_' . $s) ?></option><?php endforeach; ?></select>
    <button class="btn btn--ghost btn--sm" type="submit"><?= tt('btn.filter') ?></button>
  </form>
  <h2><?= tt('isd.list_title') ?> <span class="count"><?= $n ?></span></h2>
  <?php if (!$rows): ?><div class="empty"><?= tt('isd.none') ?></div><?php else: ?>
  <div class="table-scroll"><table class="tbl tbl--wrap"><thead><tr><th><?= tt('ism.code') ?></th><th><?= tt('ism.title_f') ?></th><th><?= tt('th.status') ?></th><th><?= tt('isd.sent_at') ?></th><th class="num"><?= tt('isd.msgs') ?></th><th></th></tr></thead><tbody>
  <?php foreach ($rows as $x): ?><tr><td><a href="<?= url('isms_inc', ['id' => (int)$x['id']]) ?>"><b class="mono"><?= e($x['code']) ?></b></a></td><td><a href="<?= url('isms_inc', ['id' => (int)$x['id']]) ?>"><?= e($x['title']) ?></a></td><td><?= ism_status_pill('incident', (string)$x['status']) ?></td><td class="hint"><?= e(fmt_datetime($x['sent_at'])) ?> · <?= e((string)$x['sent_name']) ?></td><td class="num"><?= (int)$x['msgs'] ?></td><td><?= !$x['read_at'] && $x['status'] !== 'closed' ? pill('gold', t('isd.unread')) : '' ?></td></tr><?php endforeach; ?>
  </tbody></table></div><?= $pager ?><?php endif; ?>
</div>
<?php endif; layout_foot(); ?>
