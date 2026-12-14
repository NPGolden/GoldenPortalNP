<?php
/** One offer: facts, file, the owner's decision, Golden A/S status steps, trail.   GAS-CP-R15-001 */
require __DIR__ . '/_layout.php';
$u = require_login(); $staff = is_staff();
$id = (int)($_GET['id'] ?? 0);
$o = of_has() ? of_load($id) : null;
if (!$o) { http_response_code(404); layout_head(t('err.notfound'), 'offers'); echo '<h1>' . tt('err.notfound') . '</h1>'; layout_foot(); return; }
if (!empty($_GET['accform']) && $staff && function_exists('of_acc_pdf')) {   // R97-283: the empty acceptance form of the offer, for staff
    $b = of_acc_pdf($o, null, in_array(locale(), ['en', 'el', 'it'], true) ? locale() : 'en'); header('Content-Type: application/pdf'); header('Content-Disposition: inline; filename="' . of_acc_name($o) . '"'); header('Content-Length: ' . strlen($b)); header('Cache-Control: no-store'); echo $b; exit;
}
$pending = of_is_pending($o);
$canDecide = $pending && (!$staff || is_cp_admin());
$next = of_next_statuses($o);
$ev = ['file_added' => t('of.ev_file_added'), 'file_removed' => t('of.ev_file_removed'), 'draft' => t('of.ev_draft'), 'sent' => t('of.ev_sent'), 'edited' => t('of.ev_edited'), 'approved' => t('of.st_approved'), 'rejected' => t('of.st_rejected'), 'status_cancelled' => t('of.st_cancelled'), 'status_in_progress' => t('of.st_in_progress'), 'status_to_be_invoiced' => t('of.st_to_be_invoiced'), 'status_finished' => t('of.st_finished'), 'status_sent' => t('of.ev_resent'), 'imported' => t('of.ev_imported'), 'project_active' => t('of.ev_project_active'), 'payment' => t('of.ev_payment'), 'payment_removed' => t('of.ev_payment_removed'), 'signal_on' => t('pp.ev_signal_on'), 'signal_off' => t('pp.ev_signal_off'), 'followup_set' => t('pp.ev_followup_set'), 'followup_done' => t('pp.ev_followup_done')];
foreach (of_status_defs() as $evK => $evD) if (!isset($ev['status_' . $evK])) $ev['status_' . $evK] = $evD['label'];   // R75-001: every stage
layout_head($o['offer_no'] . ' · ' . $o['title'], 'offers');
?>
<p class="eyebrow"><a href="<?= url('offers') ?>"><?= tt('of.title') ?></a> › <?= pr_link((int)$o['project_id'], $o['project_code'], $o['project_name']) ?><?= $o['sub_code'] ? ' › <a href="' . url('subproject', ['id' => $o['subproject_id']]) . '">' . e($o['sub_code']) . '</a>' : '' ?></p>
<div class="page-head">
  <div>
    <h1><span style="font-family:var(--mono);color:var(--gold-text);"><?= e($o['offer_no']) ?></span> <?= e($o['title']) ?> <span class="hint" style="display:inline;font-size:15px;">· <?= e($o['revision']) ?></span> <?= of_origin_pill($o) ?></h1>
    <?php if (!empty($o['sq_no']) || (function_exists('oc_pill') && pi_has())): ?><p class="hint" style="margin:0;"><?= !empty($o['sq_no']) ? '<span class="mono">SQ ' . e($o['sq_no']) . '</span> ' : '' ?><?= function_exists('oc_pill') && pi_has() ? oc_pill($o) : '' ?><?= !empty($o['converted_to']) ? ' → <a href="' . url('offer', ['id' => (int)$o['converted_to']]) . '">' . tt('oc.converted_to') . '</a>' : '' ?><?= !empty($o['converted_from']) ? ' ← <a href="' . url('offer', ['id' => (int)$o['converted_from']]) . '">' . tt('oc.converted_from') . '</a>' : '' ?></p><?php endif; ?>
    <?php if ($staff && function_exists('rs_of_offer')) foreach (rs_of_offer((int)$o['id']) as $rsx): /* R97-091 */ ?><p class="hint" style="margin:0;">🛡 <?= e(t((int)$rsx['renewal_offer_id'] === (int)$o['id'] ? 'rs.of_renewal' : 'rs.of_sold')) ?> <a href="<?= url('rs', ['id' => (int)$rsx['id']]) ?>#renew"><?= e($rsx['contract_no']) ?></a> · <?= e($rsx['title']) ?><?= $rsx['end_date'] ? ' · ' . e(t('rs.until', ['d' => fmt_date($rsx['end_date'])])) : '' ?></p><?php endforeach; ?>
    <p class="lede" style="margin-bottom:0;"><?= e($o['vessel'] ?: tt('pr.novessel')) ?><?= $o['sub_code'] ? ' · ' . e($o['sub_code'] . ' ' . $o['sub_name']) : '' ?><?= $staff && $o['customer_name'] ? ' · ' . e($o['customer_name']) : '' ?></p>
  </div>
  <div class="actions"><?= of_status_pill($o['status']) ?> <?= pill(of_age_tone($o), of_age_label($o)) ?><?php if ($staff && function_exists('acc_offer_covered') && ($oc = acc_offer_covered($id)) && (int)$oc['n']): ?> <a class="pill pill--green" href="<?= url('acc_register', ['state' => 'covered', 'q' => $o['offer_no']]) ?>" title="<?= tt('acc.st_covered') ?>">⏱ <?= e(t('acc.covered_h', ['h' => acc_h((float)$oc['h']), 'n' => (int)$oc['r']])) ?></a><?php endif; ?><?php if ($staff): ?> <a class="btn btn--ghost btn--sm" href="<?= url('offer_edit', ['id' => $id]) ?>">✎ <?= tt('btn.edit') ?></a><?php endif; ?></div>
</div>

<div class="cols">
  <div>
    <div class="card">
      <h2><?= tt('of.one') ?></h2>
      <div class="grid grid-3 oa-facts">
        <div><span class="k"><?= tt('of.amount') ?></span><b style="font-size:20px;"><?= e(of_money((float)$o['amount'], $o['currency'])) ?></b></div>
        <div><span class="k"><?= tt('of.sent') ?></span><b><?= e(fmt_date($o['sent_at'])) ?></b><?= $o['valid_until'] ? '<span class="hint">' . tt('of.valid_until') . ' ' . e(fmt_date($o['valid_until'])) . '</span>' : '' ?></div>
        <div><span class="k"><?= tt('of.aging') ?></span><b><?= e(of_age_label($o)) ?></b><span class="hint"><?= tt($pending ? 'of.aging_sent' : 'of.aging_status') ?></span></div>
      </div>
      <?php if ($o['file_id']): ?>
        <div class="rowitem" style="margin-top:14px;"><span class="ico">📄</span><span class="tx"><b><?= e($o['original_name']) ?></b><span><?= e($o['file_mime'] ?? '') ?><?= $o['file_size'] ? ' · ' . number_format((int)$o['file_size'] / 1024, 0) . ' KB' : '' ?></span></span>
          <a class="btn btn--gold btn--sm" href="<?= url('file', ['id' => $o['file_id']]) ?>" target="_blank"><?= tt('rd.view') ?></a></div>
      <?php else: ?><p class="hint" style="margin-top:12px;"><?= tt('oa.nofile') ?></p><?php endif; ?>
      <?php $atts = function_exists('of_attachments') ? of_attachments($id) : []; if ($atts): ?><p class="hint" style="margin:12px 0 4px;"><b><?= tt('of.att') ?></b></p>
        <?php foreach ($atts as $af): ?><div class="rowitem"><span class="ico">📎</span><span class="tx"><b><?= e($af['original_name']) ?></b><span><?= e($af['mime_type'] ?? '') ?><?= $af['size_bytes'] ? ' · ' . number_format((int)$af['size_bytes'] / 1024, 0) . ' KB' : '' ?><?= $staff ? ' · ' . tt('vis.' . $af['visibility']) . ($af['by_name'] ? ' · ' . e($af['by_name']) : '') . ' · ' . e(fmt_date(substr((string)$af['created_at'], 0, 10))) : '' ?></span></span>
          <a class="btn btn--gold btn--sm" href="<?= url('file', ['id' => (int)$af['id']]) ?>" target="_blank"><?= tt('rd.view') ?></a><?= $staff && function_exists('ft_btn') ? ft_btn('sp_files', $af) : '' ?></div><?php endforeach; ?>
        <?php if ($staff && function_exists('ft_all_btn') && ($allB = ft_all_btn('sp_files', $atts))): ?><p style="margin:8px 0 0;"><?= $allB ?></p><?php endif; /* R97-190 */ ?>
      <?php endif; ?>
      <?php if ($o['notes']): ?><div class="tk-desc"><?= rt_html($o['notes']) ?></div><?php endif; ?>
    </div>

    <?php if ($o['decided_at']): ?>
      <div class="card oa-decision oa-decision--<?= in_array($o['status'], ['rejected'], true) ? 'bad' : 'ok' ?>">
        <h2><?= tt('oa.decision') ?></h2>
        <p><strong><?= e(in_array($o['status'], ['rejected', 'cancelled'], true) ? of_status_label($o['status']) : t('of.st_approved')) ?></strong> — <?= e($o['decided_name'] ?? '') ?> · <?= e(fmt_datetime($o['decided_at'])) ?><?= $o['decided_ip'] ? ' · IP ' . e($o['decided_ip']) : '' ?></p>
        <?php if ($o['decision_note']): ?><blockquote class="oa-note"><?= rt_html($o['decision_note']) ?></blockquote><?php endif; ?>
      </div>
    <?php endif; ?>

    <?php if ($canDecide): ?>
      <div class="card">
        <h2><?= tt($staff ? 'oa.decide_behalf' : 'of.your_decision') ?></h2>
        <p class="hint"><?= tt('of.decide_hint') ?></p>
        <?php if (function_exists('of_acc_store')): ?><p class="hint">✍ <?= tt('of.af_portal_note') ?><?php if ($staff): ?> <a href="<?= url('offer', ['id' => $id, 'accform' => 1]) ?>" target="_blank" rel="noopener">⤓ <?= tt('of.af_blank') ?></a><?php endif; ?></p><?php endif; ?>
        <form method="post" action="<?= url('offer', ['id' => $id]) ?>" data-lock>
          <?= csrf_field() ?><input type="hidden" name="action" value="of_decide"><input type="hidden" name="id" value="<?= $id ?>">
          <div class="field"><label for="note"><?= tt('oa.note') ?></label><textarea id="note" name="note" rows="3" placeholder="<?= tt('of.note_ph') ?>"></textarea></div>
          <?php if ($staff && function_exists('sl_has') && sl_has()): ?><div class="field"><label><?= tt('sl.lost_reason') ?> <span class="hint"><?= tt('sl.lost_reason_hint') ?></span></label><select name="lost_reason" data-nosearch><option value="">—</option><?php foreach (SL_LOST as $lr): ?><option value="<?= $lr ?>"><?= e(t('sl.lost_' . $lr)) ?></option><?php endforeach; ?></select></div><?php endif; ?>
          <?php if ($staff && function_exists('crm_cmp_has') && crm_cmp_has() && ($crmCmp_ = crm_competitors())): /* R97-404 */ ?><div class="field"><label><?= tt('crm.cmp_one') ?> <span class="hint"><?= tt('crm.cmp_offer_hint') ?></span></label><select name="competitor_id"><option value="">—</option><?php foreach ($crmCmp_ as $cc_): ?><option value="<?= (int)$cc_['id'] ?>"><?= e($cc_['name']) ?></option><?php endforeach; ?></select></div><?php endif; ?>
          <div class="btn-row">
            <button class="btn btn--gold" type="submit" name="decision" value="approved" data-confirm="<?= tt('of.confirm_approve') ?>" data-confirm-title="<?= tt('dlg.title') ?>" data-confirm-ok="<?= tt('oa.approve') ?>" data-confirm-cancel="<?= tt('btn.cancel') ?>">✓ <?= tt('of.approve') ?></button>
            <button class="btn btn--danger" type="submit" name="decision" value="rejected" data-confirm="<?= tt('of.confirm_reject') ?>" data-confirm-title="<?= tt('dlg.title') ?>" data-confirm-ok="<?= tt('oa.reject') ?>" data-confirm-cancel="<?= tt('btn.cancel') ?>" data-confirm-danger>✕ <?= tt('of.reject') ?></button>
          </div>
        </form>
      </div>
    <?php elseif ($pending && $staff): ?>
      <div class="card"><p class="hint" style="margin:0;"><?= tt('of.awaiting_owner') ?></p></div>
    <?php endif; ?>

    <?php if ($staff && function_exists('pp_can') && pp_can() && of_is_pending($o)): $sig = pp_signals($id); $prob = pp_prob($o, $sig); $base = pp_base($o['status']); $late = pp_overdue_days($o); $plan = pp_cadence_plan($o); $staffList = function_exists('mt_staff') ? mt_staff() : []; $ownerId = pp_owner($o); ?>
      <div class="card" id="followup">
        <div class="card-head"><h2>🎯 <?= tt('pp.card') ?></h2><span><?= pp_prob_pill($prob) ?> <span class="hint"><?= e(t('pp.prob_explain', ['b' => $base, 's' => $prob - $base >= 0 ? '+' . ($prob - $base) : (string)($prob - $base)])) ?></span></span></div>
        <?php if (isset(PP_STAGE_DAYS[$o['status']])): $dis = (int) floor((time() - strtotime($o['status_at'] ?: $o['sent_at'] ?: date('Y-m-d'))) / 86400); ?><p class="hint" style="margin:0 0 8px;"><?= e(t('pp.days_in_stage', ['n' => $dis, 'x' => PP_STAGE_DAYS[$o['status']]])) ?><?= $dis > PP_STAGE_DAYS[$o['status']] ? ' ' . pill('bad', t('pp.stage_late')) : '' ?></p><?php endif; ?>
        <div class="grid grid-2">
          <div>
            <h3 class="ed-h"><?= tt('pp.next_action') ?></h3>
            <?php if ($o['next_action_type']): ?><p style="margin:0 0 6px;"><b><?= e(pp_action_label($o['next_action_type'])) ?></b> · <?= e(fmt_date($o['next_action_at'])) ?><?= $late > 0 ? ' ' . pill('bad', t('pp.overdue_d', ['d' => $late])) : ($late === 0 ? ' ' . pill('gold', t('pp.today')) : '') ?><?= $ownerId ? ' · ' . e((string)(array_values(array_filter($staffList, fn($x) => (int)$x['id'] === $ownerId))[0]['name'] ?? '')) : '' ?><?= $o['next_action_note'] ? '<br><span class="hint" style="white-space:pre-wrap;">' . e($o['next_action_note']) . '</span>' : '' ?></p>
            <?php else: ?><p class="flash flash--warn" style="margin:0 0 6px;"><?= tt('pp.no_action') ?></p><?php endif; ?>
            <form method="post" action="<?= url('offer', ['id' => $id]) ?>#followup" data-lock>
              <?= csrf_field() ?><input type="hidden" name="action" value="pp_action"><input type="hidden" name="id" value="<?= $id ?>">
              <?php if ($o['next_action_type']): ?><label class="chk"><input type="checkbox" name="done" value="1"> <?= tt('pp.mark_done') ?></label><div class="field"><label><?= tt('pp.outcome') ?></label><textarea name="outcome" rows="6" maxlength="<?= pp_wide() ? 6000 : 900 ?>" placeholder="<?= tt('pp.outcome_ph') ?>" style="width:100%;min-height:130px;resize:vertical;"></textarea></div><?php endif; ?>
              <div class="grid grid-3">
                <div class="field"><label><?= tt('pp.act_type') ?></label><select name="type" data-nosearch><?php foreach (PP_ACTIONS as $a): ?><option value="<?= $a ?>"<?= $a === ($o['next_action_type'] ?: 'call') ? ' selected' : '' ?>><?= e(pp_action_label($a)) ?></option><?php endforeach; ?></select></div>
                <div class="field"><label><?= tt('th.date') ?></label><input type="date" name="date" value="<?= e($o['next_action_at'] ?: date('Y-m-d', strtotime('+7 days'))) ?>" required></div>
                <div class="field"><label><?= tt('pp.owner') ?></label><select name="user_id"><?php foreach ($staffList as $x): ?><option value="<?= (int)$x['id'] ?>"<?= (int)$x['id'] === $ownerId ? ' selected' : '' ?>><?= e($x['name']) ?></option><?php endforeach; ?></select></div>
              </div>
              <div class="field"><label><?= tt('pp.comment') ?></label><textarea name="note" rows="4" maxlength="<?= pp_wide() ? 2000 : 300 ?>" placeholder="<?= tt('pp.comment_ph') ?>" style="width:100%;min-height:90px;resize:vertical;"><?= e((string)$o['next_action_note']) ?></textarea></div>
              <button class="btn btn--sm" type="submit"><?= tt('pp.save_action') ?></button>
            </form>
            <p class="hint" style="margin:8px 0 0;"><b><?= tt('pp.cadence') ?>:</b> <?= implode(' · ', array_map(fn($c) => e(pp_action_label($c['type'])) . ' ' . e(fmt_date($c['date'])) . (!empty($c['validity']) ? ' (' . tt('of.valid_until') . ')' : ''), $plan)) ?></p>
          </div>
          <div>
            <h3 class="ed-h"><?= tt('pp.signals') ?></h3>
            <form method="post" action="<?= url('offer', ['id' => $id]) ?>#followup" data-lock>
              <?= csrf_field() ?><input type="hidden" name="action" value="pp_signal"><input type="hidden" name="id" value="<?= $id ?>">
              <?php foreach (PP_SIGNALS as $k => $d): $auto = in_array($k, PP_AUTO_SIGNALS, true); $on = isset($sig[$k]); ?>
              <label class="chk" style="display:flex;gap:8px;align-items:center;margin:4px 0;"><input type="checkbox" name="sig[<?= $k ?>]" value="1"<?= $on ? ' checked' : '' ?><?= $auto ? ' disabled' : '' ?>> <span><?= e(t('pp.sig_' . $k)) ?> <b style="color:<?= $d > 0 ? 'var(--green)' : 'var(--red)' ?>"><?= $d > 0 ? '+' : '' ?><?= $d ?></b><?= $auto ? ' <span class="hint">(' . tt('pp.auto') . ')</span>' : '' ?><?= $on && !empty($sig[$k]['set_name']) ? ' <span class="hint">' . e($sig[$k]['set_name']) . ' ' . e(fmt_date(substr((string)$sig[$k]['set_at'], 0, 10))) . '</span>' : '' ?></span></label>
              <?php endforeach; ?>
              <button class="btn btn--ghost btn--sm" type="submit"><?= tt('btn.save') ?></button>
            </form>
            <p class="hint" style="margin:8px 0 0;"><?= tt('pp.signals_hint') ?></p>
          </div>
        </div>
        <?php /* R97-240: the follow-up log — every planned action, every outcome and every signal, newest first, in full */
          $ppKinds = ['followup_done' => ['✔', t('pp.ev_followup_done')], 'followup_set' => ['🗓', t('pp.ev_followup_set')], 'signal_on' => ['▲', t('pp.ev_signal_on')], 'signal_off' => ['▽', t('pp.ev_signal_off')]];
          $ppLog = array_reverse(array_values(array_filter($o['events'] ?? [], fn($x) => isset($ppKinds[$x['event']])))); $ppShow = 8; ?>
        <h3 class="ed-h" style="margin-top:14px;"><?= tt('pp.log') ?> <span class="hint">(<?= count($ppLog) ?>)</span></h3>
        <?php if (!$ppLog): ?><p class="hint"><?= tt('pp.log_none') ?></p><?php else: $ppRow = function (array $x) use ($ppKinds) { [$ic, $lb] = $ppKinds[$x['event']]; return '<div style="border-left:3px solid ' . ($x['event'] === 'followup_done' ? 'var(--green)' : ($x['event'] === 'followup_set' ? 'var(--gold)' : 'var(--line,#ccc)')) . ';padding:6px 0 6px 10px;margin:6px 0;"><div><b>' . $ic . ' ' . e($lb) . '</b> <span class="hint">' . e(fmt_datetime((string)$x['created_at'])) . ($x['user_name'] ? ' · ' . e((string)$x['user_name']) : '') . '</span></div>' . ((string)$x['note'] !== '' ? '<div style="white-space:pre-wrap;overflow-wrap:anywhere;margin-top:2px;">' . e((string)$x['note']) . '</div>' : '') . '</div>'; }; ?>
          <?php foreach (array_slice($ppLog, 0, $ppShow) as $x) echo $ppRow($x); ?>
          <?php if (count($ppLog) > $ppShow): ?><details><summary class="hint" style="cursor:pointer;"><?= e(t('pp.log_more', ['n' => count($ppLog) - $ppShow])) ?></summary><?php foreach (array_slice($ppLog, $ppShow) as $x) echo $ppRow($x); ?></details><?php endif; ?>
        <?php endif; ?>
      </div>
    <?php endif; ?>
    <?php if ($staff && $next): ?>
      <div class="card">
        <h2><?= tt('of.progress') ?></h2>
        <form method="post" action="<?= url('offer', ['id' => $id]) ?>" data-lock>
          <?= csrf_field() ?><input type="hidden" name="action" value="of_status"><input type="hidden" name="id" value="<?= $id ?>">
          <div class="field"><label><?= tt('oa.note') ?></label><input name="note" maxlength="1000"></div>
          <div class="btn-row"><?php foreach ($next as $s): ?><button class="btn <?= $s === 'cancelled' ? 'btn--ghost' : '' ?>" type="submit" name="status" value="<?= $s ?>"<?= $s === 'cancelled' || $s === 'sent' ? ' data-confirm="' . tt('of.confirm_' . $s) . '" data-confirm-title="' . tt('dlg.title') . '" data-confirm-ok="' . tt('btn.ok') . '" data-confirm-cancel="' . tt('btn.cancel') . '"' : '' ?>><?= $s === 'sent' ? '↺ ' . tt('of.resend') : '→ ' . e(of_status_label($s)) ?></button><?php endforeach; ?></div>
          <p class="hint" style="margin-top:8px;"><?= tt('of.flow_hint') ?></p>
        </form>
      </div>
    <?php endif; ?>
  </div>

  <?php if ($staff && ofn_has()): $notes = ofn_list($id); $editN = (int)($_GET['note'] ?? 0); $en = $editN ? one('SELECT * FROM offer_notes WHERE id = ? AND offer_id = ?', [$editN, $id]) : null; if ($en && !ofn_can_edit($en)) $en = null; $tasks = of_tasks($id); ?>
  <div>
    <div class="card" id="notes">
      <h2><?= tt('ofn.title') ?> <span class="hint" style="font-weight:400;">(<?= count($notes) ?>)</span></h2>
      <p class="hint" style="margin-top:-4px;"><?= tt('ofn.lede') ?></p>
      <?php if (!$notes): ?><p class="hint"><?= tt('ofn.none') ?></p><?php else: ?>
      <ul class="ofn"><?php foreach ($notes as $n): ?>
        <li id="note-<?= (int)$n['id'] ?>"><div class="ofn-h"><b><?= e($n['author'] ?: $n['user_name'] ?: '—') ?></b> · <span class="hint"><?= e(fmt_datetime($n['created_at'])) ?><?= $n['updated_at'] ? ' · ' . tt('ofn.edited') : '' ?></span>
          <?php if (ofn_can_edit($n)): ?> · <a href="<?= url('offer', ['id' => $id, 'note' => (int)$n['id']]) ?>#note-form"><?= tt('btn.edit') ?></a>
            <form method="post" action="<?= url('offer', ['id' => $id]) ?>" style="display:inline;" data-lock data-confirm="<?= tt('ofn.delete_confirm') ?>" data-confirm-title="<?= tt('dlg.title') ?>" data-confirm-ok="<?= tt('btn.delete') ?>" data-confirm-cancel="<?= tt('btn.cancel') ?>"><?= csrf_field() ?><input type="hidden" name="action" value="ofn_delete"><input type="hidden" name="id" value="<?= (int)$n['id'] ?>"><button class="btn btn--ghost btn--sm btn--danger-text" type="submit">✕</button></form><?php endif; ?></div>
          <div class="ofn-b"><?= mt_html($n['body']) ?></div></li>
      <?php endforeach; ?></ul>
      <?php endif; ?>
      <form method="post" action="<?= url('offer', ['id' => $id]) ?>" id="note-form" data-lock>
        <?= csrf_field() ?><input type="hidden" name="action" value="ofn_save"><input type="hidden" name="offer" value="<?= $id ?>"><input type="hidden" name="note_id" value="<?= $en ? (int)$en['id'] : 0 ?>">
        <div class="field"><label for="ofn-body"><?= tt($en ? 'ofn.edit' : 'ofn.add') ?></label><textarea data-mt id="ofn-body" name="body" rows="3" maxlength="8000" required placeholder="<?= tt('ofn.ph') ?>"><?= e($en['body'] ?? '') ?></textarea></div>
        <div class="btn-row"><button class="btn btn--gold" type="submit"><?= tt($en ? 'btn.save' : 'ofn.post') ?></button><?php if ($en): ?><a class="btn btn--ghost" href="<?= url('offer', ['id' => $id]) ?>#notes"><?= tt('btn.cancel') ?></a><?php endif; ?><span class="hint"><?= tt('ofn.hint') ?></span></div>
      </form>
    </div>
    <div class="card">
      <h2><?= tt('td.title') ?> <span class="hint" style="font-weight:400;">(<?= count($tasks) ?>)</span> <a class="btn btn--ghost btn--sm" style="margin-left:8px;" href="<?= url('task_edit', ['offer' => $id]) ?>">+ <?= tt('td.new') ?></a></h2>
      <?php if (!$tasks): ?><p class="hint"><?= tt('ofn.no_tasks') ?></p><?php else: ?><ul class="eq-ct"><?php foreach ($tasks as $tk): ?><li><a href="<?= url('task_edit', ['id' => (int)$tk['id']]) ?>"><b><?= e($tk['title']) ?></b></a> · <?= e(fmt_date(substr($tk['due_at'], 0, 10))) ?><?= $tk['assignee'] ? ' · ' . e($tk['assignee']) : '' ?> <?= pill($tk['status'] === 'open' ? (substr($tk['due_at'], 0, 10) < date('Y-m-d') ? 'bad' : 'gold') : ($tk['status'] === 'done' ? 'green' : 'mute'), t('eq.ts_' . $tk['status'])) ?></li><?php endforeach; ?></ul><?php endif; ?>
    </div>
  </div>
  <?php endif; ?>

  <details class="card card--details">
    <summary><h2><?= tt('fsr.trail') ?></h2></summary>
    <ul class="trail"><?php foreach ($o['events'] as $x): ?>
      <li><b><?= e($ev[$x['event']] ?? $x['event']) ?></b> — <?= e($x['user_name'] ?: '') ?> · <?= e(fmt_datetime($x['created_at'])) ?><?= $x['ip'] ? ' · IP ' . e($x['ip']) : '' ?><?= $x['note'] ? '<br><span class="hint">' . e(fin_visible() ? mb_substr($x['note'], 0, 300) : preg_replace('/\d[\d.,]*\s?(EUR|USD|GBP|€|\$|£)/u', fin_masked(), mb_substr($x['note'], 0, 300))) . '</span>' : '' ?></li>
    <?php endforeach; ?></ul>
  </details>
</div>
<?php if ($staff && function_exists('pi_can_view') && pi_can_view()) require __DIR__ . '/_offer_proformas.php'; ?>
<?php require __DIR__ . '/_offer_builder.php'; ?>
<?php if ($staff && function_exists('em_card_html')): $emAtts = $o['file_id'] ? [['f:' . (int)$o['file_id'], (string)$o['original_name']]] : []; foreach (function_exists('of_attachments') ? of_attachments($id) : [] as $af) if ($af['visibility'] === 'external') $emAtts[] = ['f:' . (int)$af['id'], (string)$af['original_name']];
  $crmRem = function_exists('crm_offer_can_remind') && crm_can() && crm_offer_can_remind($o); $crmRemOn = $crmRem && isset($_GET['remind']); $crmRl = in_array($_GET['rl'] ?? '', CRM_REMIND_LANGS, true) ? (string)$_GET['rl'] : 'en';   // R97-407: reminder to the customer, prepared here and sent by the person
  if ($crmRem && !$crmRemOn) { echo '<div class="card card--tight" id="crm-remind"><span class="hint">' . e(t('crm.rm_offer_hint', ['d' => fmt_date(substr((string)$o['sent_at'], 0, 10))])) . '</span> '; foreach (CRM_REMIND_LANGS as $rl_) echo '<a class="btn btn--ghost btn--sm" href="' . url('offer', ['id' => $id, 'remind' => 1, 'rl' => $rl_]) . '#crm-remind">🔔 ' . tt('crm.rm_prepare') . ' · ' . strtoupper($rl_) . '</a> '; echo '</div>'; }
  if ($crmRemOn) echo '<div id="crm-remind" class="flash flash--good">' . tt('crm.rm_ready') . '</div>';
  echo em_card_html(($crmRemOn ? ['text' => crm_offer_reminder_text($o, $crmRl), 'open' => true, 'title' => t('crm.rm_prepare'), 'hidden' => '<input type="hidden" name="crm_offer_rem" value="' . $id . '">'] : []) + ['kind' => 'offer', 'ctx' => ['no' => $o['offer_no'] . ' ' . $o['revision'], 'title' => (string)$o['title'], 'vessel' => (string)($o['vessel'] ?? ''), 'customer' => (string)($o['customer_name'] ?? ''), 'project' => (string)($o['project_code'] ?? ''), 'doc' => t('em.w_offer', ['no' => $o['offer_no'] . ' ' . $o['revision']]), 'project_id' => (int)$o['project_id'], 'customer_id' => (int)($o['customer_id'] ?? 0)],
    'people' => em_people((int)($o['vessel_id'] ?? 0) ?: null, (int)($o['customer_id'] ?? 0) ?: null), 'atts' => $emAtts, 'back' => url('offer', ['id' => $id])]); endif; ?>
<?php $adAction = 'of_delete'; $adId = $id; $adBack = 'offers'; $adConfirm = t('of.delete_confirm', ['no' => $o['offer_no'] . ' ' . $o['revision']]); $adNote = t('of.delete_note'); require __DIR__ . '/_admin_delete.php'; ?>
<?php $dlDoc = 'offer'; $dlId = $id; require __DIR__ . '/_dl_card.php'; ?>
<?php layout_foot(); ?>
