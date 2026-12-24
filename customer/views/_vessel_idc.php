<?php
/** Confirmation of the identification of a vessel — card for staff on the vessel page (GAS-CP-R97-451). Expects $v (vessel row), $id. */
if (function_exists('vid_can') && vid_can()):
    $vs_ = vid_state($v); $vst_ = $vs_['state']; $vdoc_ = $vs_['doc']; $vwait_ = $vst_ === 'awaiting' ? $vdoc_ : ($vst_ === 'manual' ? (one("SELECT id, doc_no, created_name, created_at FROM vid_docs WHERE vessel_id = ? AND status = 'awaiting' ORDER BY id DESC LIMIT 1", [(int)$id]) ?: null) : null);   /* after a confirmation by hand the vessel may still be asked: that document waits beside it */ $vvals_ = vid_values($v); $vempty_ = implode('', $vvals_) === ''; $vmiss_ = array_keys(array_filter($vvals_, fn($x) => $x === ''));
    $vpeople_ = vid_recipients($v); $vmail_ = function_exists('dl_has') && dl_has() && function_exists('cp_mail_configured') && cp_mail_configured(); $vself_ = url('vessel', ['id' => $id]);
    $vlab_ = ['imo' => t('v.imo'), 'class_society' => t('v.class'), 'flag' => t('v.flag'), 'year_built' => t('v.year_built'), 'yard' => t('v.shipyard')]; $vadm_ = is_cp_admin() || (function_exists('mgmt_can') && mgmt_can()); ?>
<div class="card" id="v-idc">
  <div class="card-head"><h2>🪪 <?= tt('vid.title') ?> <?= vid_pill($vst_) ?></h2><span class="hint"><?= tt('vid.hint') ?></span></div>
  <p style="margin:0 0 8px;"><?php if ($vst_ === 'confirmed' || $vst_ === 'manual'): ?>✓ <?= e(t('vid.l_' . $vst_, ['by' => (string)$vs_['by'], 'd' => fmt_datetime((string)$vs_['at'])])) ?><?php if ($vst_ === 'manual' && $vwait_): ?><br>✉ <?= e(t('vid.l_awaiting', ['no' => (string)$vwait_['doc_no'], 'by' => (string)$vwait_['created_name'], 'd' => fmt_datetime((string)$vwait_['created_at'])])) ?><?php endif; ?>
    <?php elseif ($vst_ === 'awaiting'): ?>✉ <?= e(t('vid.l_awaiting', ['no' => (string)$vdoc_['doc_no'], 'by' => (string)$vdoc_['created_name'], 'd' => fmt_datetime((string)$vdoc_['created_at'])])) ?>
    <?php elseif ($vst_ === 'disputed'): ?>⚠ <?= e(t('vid.l_disputed', ['by' => trim((string)$vdoc_['decided_name'] . ' · ' . (string)$vdoc_['decided_email']), 'd' => fmt_datetime((string)$vdoc_['decided_at'])])) ?><br><b><?= nl2br(e((string)$vdoc_['remark'])) ?></b>
    <?php elseif ($vst_ === 'changed'): ?>⚠ <?= e(t('vid.l_changed', ['by' => (string)$vs_['by'], 'd' => fmt_datetime((string)$vs_['at'])])) ?>
    <?php else: ?><?= tt('vid.l_none') ?><?php endif; ?></p>
  <?php $vans_ = function_exists('vid_use_has') && vid_use_has() ? one("SELECT doc_no, ans_use, reg_doc_id, decided_at FROM vid_docs WHERE vessel_id = ? AND status IN ('accepted','disputed') AND (ans_use IS NOT NULL OR reg_doc_id IS NOT NULL) ORDER BY id DESC LIMIT 1", [(int)$id]) : null; if ($vans_): /* R97-453 */ ?><p class="hint" style="margin:0 0 8px;"><?php if ($vans_['ans_use']): ?><?= e(t('vid.l_use', ['u' => vm_use_label((string)$vans_['ans_use'])])) ?> <?php endif; ?><?php if ($vans_['reg_doc_id']): ?>📎 <a href="<?= url('vessel', ['id' => $id, 'tab' => 'documents']) ?>"><?= tt('vid.l_reg') ?></a><?php endif; ?> <span class="mono"><?= e((string)$vans_['doc_no']) ?></span></p><?php endif; ?>
  <?php if ($vmiss_ && !$vempty_): ?><p class="hint" style="margin:0 0 8px;"><?= e(t('vid.missing', ['f' => implode(', ', array_map(fn($k) => $vlab_[$k], $vmiss_))])) ?> <a href="<?= url('vessel_edit', ['id' => $id]) ?>"><?= tt('vid.complete') ?> ›</a></p><?php endif; ?>
  <?php if ($vempty_): ?><p class="flash flash--bad" style="margin:0;"><?= tt('vid.e_empty') ?> <a href="<?= url('vessel_edit', ['id' => $id]) ?>"><?= tt('vid.complete') ?> ›</a></p>
  <?php else: ?>
  <div class="vid-acts">
    <?php if ($vst_ !== 'confirmed'): /* after a confirmation by hand the vessel may still be asked */ ?>
    <details class="vid-d"<?= $vst_ === 'awaiting' || $vst_ === 'manual' ? '' : ' open' ?>><summary class="btn btn--sm<?= $vst_ === 'awaiting' || $vst_ === 'manual' ? ' btn--ghost' : ' btn--gold' ?>">✉ <?= tt($vwait_ ? 'vid.send_more' : 'vid.send_title') ?></summary>
      <form method="post" action="<?= $vself_ ?>#v-idc" data-lock class="vid-f"><?= csrf_field() ?><input type="hidden" name="action" value="vid_send"><input type="hidden" name="id" value="<?= (int)$id ?>">
        <p class="hint" style="margin:0 0 8px;"><?= tt('vid.send_hint') ?></p>
        <?php if (!$vmail_): ?><p class="flash flash--bad"><?= tt('dl.no_mail') ?></p><?php endif; ?>
        <?php if (!$vpeople_): ?><p class="hint"><?= tt('acd.no_people') ?></p><?php endif; ?>
        <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(360px,1fr));gap:6px 20px;margin-bottom:12px;">
          <?php foreach ($vpeople_ as $p): ?><label style="display:flex;gap:8px;align-items:center;margin:0;cursor:pointer;"><input type="checkbox" name="to[]" value="<?= e($p['email']) ?>" style="flex:none;width:auto;"><span><b><?= e($p['name']) ?></b> <span class="hint"><?= e($p['email']) ?><?= $p['role'] !== '' ? ' · ' . e($p['role']) : '' ?></span></span></label><?php endforeach; ?>
        </div>
        <div class="form-grid"><div class="field"><label for="vid_email"><?= tt('acd.other_email') ?></label><input id="vid_email" name="email" type="email" maxlength="190" autocomplete="off"></div><div class="field"><label for="vid_name"><?= tt('dl.f_name') ?></label><input id="vid_name" name="name" maxlength="120"></div>
          <div class="field"><label for="vid_lang"><?= tt('vid.f_lang') ?></label><select id="vid_lang" name="lang" data-nosearch><?php foreach (['en' => 'English', 'el' => 'Ελληνικά', 'it' => 'Italiano'] as $lk => $ln): ?><option value="<?= $lk ?>"<?= $lk === (in_array(locale(), ['en', 'el', 'it'], true) ? locale() : 'en') ? ' selected' : '' ?>><?= $ln ?></option><?php endforeach; ?></select></div>
          <?php if (function_exists('dl_cc_has') && dl_cc_has()): ?><div class="field"><label for="vid_cc"><?= tt('dl.f_cc') ?></label><input id="vid_cc" name="cc" maxlength="1000" autocomplete="off" placeholder="<?= tt('dl.cc_ph') ?>"></div><?php endif; ?></div>
        <div class="btn-row"><button class="btn btn--gold" type="submit" data-confirm="<?= tt('dl.send_q') ?>"<?= $vmail_ ? '' : ' disabled' ?>>✉ <?= tt('dl.send') ?></button><span class="hint"><?= tt('dl.send_hint2') ?></span></div>
      </form></details>
    <?php if ($vst_ !== 'manual'): ?><details class="vid-d"><summary class="btn btn--sm btn--ghost">✓ <?= tt('vid.manual_title') ?></summary>
      <form method="post" action="<?= $vself_ ?>#v-idc" data-lock class="vid-f" data-confirm="<?= tt('vid.manual_q') ?>" data-confirm-title="<?= tt('dlg.title') ?>"><?= csrf_field() ?><input type="hidden" name="action" value="vid_manual"><input type="hidden" name="id" value="<?= (int)$id ?>">
        <p class="hint" style="margin:0 0 8px;"><?= tt('vid.manual_hint') ?></p>
        <div class="field"><label for="vid_note"><?= tt('vid.manual_note') ?> *</label><input id="vid_note" name="note" maxlength="160" required minlength="5" placeholder="<?= tt('vid.manual_ph') ?>"></div>
        <div class="btn-row"><button class="btn btn--gold btn--sm" type="submit">✓ <?= tt('vid.manual_btn') ?></button></div>
      </form></details><?php endif; ?>
    <?php endif; ?>
    <?php if ($vwait_): ?>
    <details class="vid-d"><summary class="btn btn--sm btn--ghost">↩ <?= tt('vid.withdraw_title') ?></summary>
      <form method="post" action="<?= $vself_ ?>#v-idc" data-lock class="vid-f"><?= csrf_field() ?><input type="hidden" name="action" value="vid_withdraw"><input type="hidden" name="id" value="<?= (int)$id ?>">
        <div class="field"><label><?= tt('th.remarks') ?></label><input name="note" maxlength="300"></div><div class="btn-row"><button class="btn btn--sm" type="submit">↩ <?= tt('vid.withdraw_btn') ?></button></div>
      </form></details>
    <?php endif; ?>
    <?php if (($vst_ === 'confirmed' || $vst_ === 'manual') && $vadm_): ?>
    <details class="vid-d"><summary class="btn btn--sm btn--ghost">✕ <?= tt('vid.clear_title') ?></summary>
      <form method="post" action="<?= $vself_ ?>#v-idc" data-lock class="vid-f"><?= csrf_field() ?><input type="hidden" name="action" value="vid_clear"><input type="hidden" name="id" value="<?= (int)$id ?>">
        <div class="field"><label><?= tt('vid.clear_note') ?> *</label><input name="note" maxlength="300" required></div><div class="btn-row"><button class="btn btn--sm" type="submit">✕ <?= tt('vid.clear_btn') ?></button></div>
      </form></details>
    <?php endif; ?>
  </div>
  <?php endif; ?>
  <?php $vlog_ = vid_log_of((int)$id); if ($vlog_): ?><details class="vid-log"><summary class="hint"><?= tt('fsr.trail') ?> (<?= count($vlog_) ?>)</summary><table class="tbl" data-nosort style="margin-top:6px;"><tbody><?php foreach ($vlog_ as $lg_): ?><tr><td style="white-space:nowrap;"><?= e(fmt_datetime((string)$lg_['created_at'])) ?></td><td><?= e(t('vid.ev_' . (in_array($lg_['event'], ['created', 'sent', 'accepted', 'disputed', 'manual', 'withdrawn', 'cleared'], true) ? $lg_['event'] : 'created'))) ?></td><td><?= e((string)$lg_['note']) ?></td><td class="hint"><?= e((string)$lg_['user_name']) ?></td></tr><?php endforeach; ?></tbody></table></details><?php endif; ?>
</div>
<style>.vid-acts{display:flex;flex-wrap:wrap;gap:8px;align-items:flex-start}.vid-d>summary{list-style:none;cursor:pointer;display:inline-flex}.vid-d>summary::-webkit-details-marker{display:none}.vid-d[open]{flex:1 1 100%}.vid-f{border:1px dashed var(--line,#d9dee5);border-radius:8px;padding:10px 12px;margin-top:8px}.vid-log{margin-top:10px}.vid-log>summary{cursor:pointer}</style>
<?php if ($vwait_) { $dlDoc = 'vid'; $dlId = (int)$vwait_['id']; $dlNoForm = true; require __DIR__ . '/_dl_card.php'; } ?>
<?php endif; ?>
