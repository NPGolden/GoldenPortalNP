<?php
/** Card of an incident record (ISMS team): send the incident to users / departments, who received it, and the conversation.   GAS-CP-R97-325
 *  Included by isms_rec.php with $r (the record), $id, $self. */
$isdOpen_ = isd_open($r); $isdSent_ = isd_sends($id); $isdMsgs_ = isd_thread($id); $isdStaff_ = isd_staff(); $isdDiscs_ = isd_discs(); $isdN_ = count($isdSent_);
[$isdSentPg_, $isdPager_] = page_list($isdSent_, 'isms_rec', ['id' => $id], 'rpage'); $isdPager_ = (string) preg_replace('~(href="[^"#]*)"~', '$1#isd"', $isdPager_);
?>
<div class="card" id="isd">
  <h2>📨 <?= tt('isd.card_title') ?> <span class="count"><?= $isdN_ ?></span></h2>
  <p class="hint"><?= tt('isd.card_hint') ?></p>
  <?php if ($isdOpen_): ?>
  <form method="post" action="<?= $self ?>#isd" data-lock enctype="multipart/form-data"><?= csrf_field() ?><input type="hidden" name="action" value="isd_send"><input type="hidden" name="id" value="<?= $id ?>">
    <div class="field"><label><?= tt('isd.to_depts') ?></label>
      <details class="msel" data-msel data-empty="<?= tt('isd.pick_depts') ?>" data-one="" data-many="<?= tt('isd.n_depts') ?>"><summary class="msel-sum"><?= tt('isd.pick_depts') ?></summary>
        <div class="msel-pop"><input type="search" class="msel-q" placeholder="<?= tt('pr.search') ?>…" autocomplete="off">
          <div class="msel-list"><?php foreach ($isdDiscs_ as $x): ?><label class="chk msel-i" data-text="<?= e(mb_strtolower($x['name'])) ?>"><input type="checkbox" name="discs[]" value="<?= (int)$x['id'] ?>"> <b><?= e($x['name']) ?></b> <span class="hint"><?= (int)$x['n'] ?></span></label><?php endforeach; ?><?php if (!$isdDiscs_): ?><p class="hint"><?= tt('isd.no_depts') ?></p><?php endif; ?></div>
          <div class="msel-foot"><button type="button" class="linkbtn msel-none"><?= tt('soa.none_sel') ?></button></div></div></details></div>
    <div class="field"><label><?= tt('isd.to_users') ?></label>
      <details class="msel" data-msel data-empty="<?= tt('isd.pick_users') ?>" data-one="" data-many="<?= tt('isd.n_people') ?>"><summary class="msel-sum"><?= tt('isd.pick_users') ?></summary>
        <div class="msel-pop"><input type="search" class="msel-q" placeholder="<?= tt('pr.search') ?>…" autocomplete="off">
          <div class="msel-list"><?php foreach ($isdStaff_ as $x): ?><label class="chk msel-i" data-text="<?= e(mb_strtolower($x['full_name'] . ' ' . (string)$x['discipline'])) ?>"><input type="checkbox" name="users[]" value="<?= (int)$x['id'] ?>"> <b><?= e($x['full_name']) ?></b> <span class="hint"><?= e((string)$x['discipline']) ?></span></label><?php endforeach; ?></div>
          <div class="msel-foot"><button type="button" class="linkbtn msel-none"><?= tt('soa.none_sel') ?></button></div></div></details></div>
    <div class="field"><label><?= tt('isd.note') ?> *</label><textarea name="note" rows="3" maxlength="4000" required placeholder="<?= tt('isd.note_ph') ?>"></textarea></div>
    <?php if (isd_files_has()): ?><div class="field"><label><?= tt('isd.attach') ?></label><input type="file" name="files[]" multiple><span class="hint"><?= e(t('isd.attach_hint', ['n' => ISD_MAX_FILES, 'mb' => (int) round(ISM_MAX_FILE / 1048576)])) ?></span></div><?php endif; ?>
    <div class="btn-row"><button class="btn btn--sm" type="submit">📨 <?= tt('isd.send_btn') ?></button><span class="hint"><?= tt('isd.send_hint') ?></span></div>
  </form>
  <?php else: ?><p class="hint"><?= tt('isd.e_closed') ?></p><?php endif; ?>
  <?php if ($isdSent_): ?>
  <h3 style="margin-top:14px;"><?= tt('isd.sent_to') ?></h3>
  <table class="tbl tbl--wrap"><thead><tr><th><?= tt('hr.person') ?></th><th><?= tt('isd.via') ?></th><th><?= tt('isd.sent_at') ?></th><th><?= tt('isd.read') ?></th></tr></thead><tbody>
    <?php foreach ($isdSentPg_ as $x): ?><tr><td><b><?= e($x['full_name']) ?></b></td><td><?= $x['discipline'] ? e($x['discipline']) : '<span class="hint">' . tt('isd.via_person') . '</span>' ?></td><td class="hint"><?= e(fmt_datetime($x['sent_at'])) ?> · <?= e((string)$x['sent_name']) ?></td><td><?= $x['read_at'] ? pill('green', fmt_datetime($x['read_at'])) : pill('gold', t('isd.unread')) ?></td></tr><?php endforeach; ?>
  </tbody></table><?= $isdPager_ ?>
  <?php endif; ?>
  <?php if ($isdMsgs_): ?><h3 style="margin-top:14px;"><?= tt('isd.thread') ?> <span class="count"><?= count($isdMsgs_) ?></span></h3><?php $isdThread = $isdMsgs_; include __DIR__ . '/_isd_thread.php'; endif; ?>
  <?php if ($isdOpen_ && $isdSent_): ?>
  <form method="post" action="<?= $self ?>#isd" data-lock enctype="multipart/form-data" style="margin-top:10px;"><?= csrf_field() ?><input type="hidden" name="action" value="isd_reply"><input type="hidden" name="id" value="<?= $id ?>">
    <div class="field"><textarea name="body" rows="2" maxlength="4000" required placeholder="<?= tt('isd.reply_team_ph') ?>"></textarea></div>
    <?php if (isd_files_has()): ?><div class="field"><label><?= tt('isd.attach') ?></label><input type="file" name="files[]" multiple><span class="hint"><?= e(t('isd.attach_hint', ['n' => ISD_MAX_FILES, 'mb' => (int) round(ISM_MAX_FILE / 1048576)])) ?></span></div><?php endif; ?>
    <div class="btn-row"><button class="btn btn--sm btn--ghost" type="submit">↩ <?= tt('isd.reply_btn') ?></button></div>
  </form>
  <?php endif; ?>
</div>
