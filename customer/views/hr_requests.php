<?php
/** Work › HR requests — approval queue for managers (their people) and HR (everyone), plus HR-entered requests (GAS-CP-R54-001). */
require __DIR__ . '/_layout.php';
$u = require_staff();
if (!function_exists('hr2_has') || !hr2_has() || !(hr_can() || hr_is_manager() || hr_over_can())) { http_response_code(403); layout_head(t('hr.requests'), 'hr_requests'); echo '<h1>' . tt('err.noaccess') . '</h1>'; layout_foot(); return; }
$isHr = hr_can(); $year = (int)($_GET['year'] ?? date('Y')); if ($year < 2000 || $year > 2100) $year = (int) date('Y');
$st = (string)($_GET['st'] ?? 'open'); $me = (int)$u['id'];
$pid = $isHr ? (int)($_GET['pid'] ?? 0) : 0; $pp = $pid ? hr_person($pid) : null; if ($pp) { $st = $st === 'open' && !isset($_GET['st']) ? 'all' : $st; if (isset($_GET['year']) && (int)$_GET['year'] === 0) $year = 0; }   // R54-005: per-person history for HR
$fh = fn($v) => $v === null ? '—' : rtrim(rtrim(number_format((float)$v, 2, '.', ''), '0'), '.');
$all = $isHr ? hr_requests_for('hr', $year) : hr_requests_for('manager', $year); if ($pp) $all = array_values(array_filter($all, fn($r) => (int)$r['person_id'] === $pid));
$open = array_filter($st === 'open' && !$pp ? ($isHr ? hr_requests_for('hr', 0) : hr_requests_for('manager', 0)) : $all, fn($r) => in_array($r['status'], ['pending_pd','pending_mgr','pending_hr'], true));   // R77-018: open requests of every year — a request for next January must not vanish behind the year filter
$rows = $st === 'open' ? $open : ($st === 'all' ? $all : array_filter($all, fn($r) => $r['status'] === $st));
require_once __DIR__ . '/_hr_corr.php'; $corrTypes = $isHr ? hr_types() : [];
$canFor = $isHr || hr_over_can(); $people = $canFor ? hr_people() : [];   // R97-235: the General Manager too registers a leave for an employee
layout_head(t('hr.requests'), 'hr_requests');
?>
<?php if (function_exists('pjd_user_ids') && pjd_user_ids()): ?><p class="hint" style="margin:0 0 8px;">➜ <?= tt('pjd.route_hint') ?></p><?php endif; ?>
<div class="page-head"><div><h1><?= $pp ? '📜 ' . e($pp['name_en']) . ' — ' . tt('hr.history') : '✅ ' . tt('hr.requests') ?></h1><p class="lede" style="margin-bottom:0;"><?= $pp ? tt('hr.history_lede') : ($isHr ? tt('hr.requests_lede_hr') : tt('hr.requests_lede_mgr')) ?></p></div>
  <form method="get" action="index.php" class="inline" style="display:flex;gap:6px;"><input type="hidden" name="p" value="hr_requests"><?php if ($isHr): ?><select name="pid" data-js-submit="1"><option value="">— <?= tt('hr.all_people') ?> —</option><?php foreach ($people as $x): ?><option value="<?= (int)$x['id'] ?>"<?= $pid === (int)$x['id'] ? ' selected' : '' ?>><?= e($x['name_en']) ?></option><?php endforeach; ?></select><?php endif; ?><select name="year" data-nosearch data-js-submit="1"><?php if ($pp): ?><option value="0"<?= $year === 0 ? ' selected' : '' ?>><?= tt('hr.all_years') ?></option><?php endif; foreach (array_unique(array_merge(hr_years(), $year ? [$year] : [])) as $yy): ?><option value="<?= $yy ?>"<?= $yy === $year ? ' selected' : '' ?>><?= $yy ?></option><?php endforeach; ?></select>
  <select name="st" data-nosearch data-js-submit="1"><?php foreach (['open' => t('hr.f_open') . ' (' . count($open) . ')', 'approved' => t('hr.s_approved'), 'rejected' => t('hr.s_rejected'), 'cancelled' => t('hr.s_cancelled'), 'all' => t('hr.f_all')] as $k => $lbl): ?><option value="<?= $k ?>"<?= $k === $st ? ' selected' : '' ?>><?= e($lbl) ?></option><?php endforeach; ?></select></form></div>

<?php if (!$pp) require __DIR__ . '/_hrs_cards.php';   // R97-063 ?>
<?php if ($pp): $by = $year ?: (int) date('Y'); $bal = hr_balances($pp, $by); ?>
<div class="card">
  <div class="card-head"><h2><?= tt('hr.balances') ?> <?= $by ?></h2><div><a class="btn btn--ghost btn--sm" href="<?= url('admin_hr', ['tab' => 'people', 'pid' => $pid]) ?>#hr-person">👤 <?= tt('hr.person_edit') ?></a> <a class="btn btn--ghost btn--sm" href="<?= url('planning', ['hy' => $by, 'hu' => (int)($pp['user_id'] ?? 0)]) ?>#hr-report">🗓 <?= tt('pl.title') ?></a> <button class="btn btn--ghost btn--sm" type="button" data-js-print="1">⎙ <?= tt('rp.print') ?></button></div></div>
  <div class="kpi kpi--4"><?php $k = 0; foreach ($bal as $b): if (!$b['counts'] || ($b['total'] <= 0 && $b['taken'] <= 0 && !$b['via_annual'])) continue; if (++$k > 8) break; $un = $b['unit'] === 'hour' ? ' h' : ''; ?><span class="stat<?= $b['available'] !== null && $b['available'] < 0 ? ' red' : '' ?>"><b><?= $b['available'] === null ? '—' : e($fh($b['available'])) . $un ?></b><span class="s"><?= e($b['type']['code']) ?> · <?= tt('hr.available') ?> (<?= e($fh($b['taken'] + $b['opening'])) . $un ?> <?= tt('hr.taken') ?>)</span></span><?php endforeach; ?></div>
  <p class="hint" style="margin:8px 0 0;"><?= e(t('hr.history_summary', ['n' => count($all), 'a' => count(array_filter($all, fn($r) => $r['status'] === 'approved')), 'r' => count(array_filter($all, fn($r) => $r['status'] === 'rejected'))])) ?><?= $pp['hire_date'] ? ' · ' . tt('hr.hire_date') . ' ' . e(fmt_date($pp['hire_date'])) : '' ?><?= $pp['department'] ? ' · ' . e($pp['department']) : '' ?></p>
</div>
<?php endif; ?>
<div class="card">
  <?php if (!$rows): ?><p class="hint"><?= tt('hr.no_requests2') ?></p><?php else: ?>
  <div class="table-scroll"><table class="tbl"><thead><tr><th><?= tt('ll.who') ?></th><th><?= tt('hr.type') ?></th><th><?= tt('pl.from') ?></th><th><?= tt('pl.to') ?></th><th class="num"><?= tt('hr.days') ?> / h</th><th><?= tt('hr.reason') ?></th><th class="num"><?= tt('hr.available') ?></th><th><?= tt('th.status') ?></th><th><?= tt('hr.decision') ?></th></tr></thead><tbody>
  <?php foreach ($rows as $r): $open1 = in_array($r['status'], ['pending_pd','pending_mgr','pending_hr'], true);
    $mine = $isHr ? $open1 : hr_req_mine($r);   // R97-337: also the step of the Project Director   // HR may decide at both stages (a manager's stage is then recorded under HR's name)
    $p = hr_person((int)$r['person_id']); $b = $p ? hr_balance($p, (int)$r['type_id'], (int) substr($r['date_from'], 0, 4)) : null; ?>
  <tr><td><b><?= $isHr && function_exists('hr3_has') && hr3_has() ? '<a href="' . url('hr_person', ['id' => (int)$r['person_id']]) . '#hr-req" title="' . tt('hr.card') . '">🪪 ' . e($r['name_en']) . '</a>' : e($r['name_en']) ?></b><?= $r['name_el'] ? '<br><span class="hint">' . e($r['name_el']) . '</span>' : '' ?></td>
    <td><b><?= e($r['code']) ?></b> <?= e(hr_type((int)$r['type_id'])['name'] ?? $r['type_name']) ?><?= $r['doc_path'] ? ' <a href="' . url('hr_doc', ['id' => (int)$r['id']]) . '" target="_blank" title="' . e($r['doc_name']) . '">📎</a>' : '' ?></td>
    <td><?= e(fmt_date($r['date_from'])) ?><?= $r['time_from'] ? ' <span class="hint">' . e(substr($r['time_from'], 0, 5)) . '</span>' : '' ?></td><td><?= e(fmt_date($r['date_to'])) ?><?= $r['time_to'] ? ' <span class="hint">' . e(substr($r['time_to'], 0, 5)) . '</span>' : '' ?></td>
    <td class="num"><?= $r['unit'] === 'hour' ? e($fh($r['hours'])) . ' h' : e($fh($r['days'])) ?></td><td><?= !empty($r['reason_code']) ? '<b>' . e(hr_reason_label($r['reason_code'])) . '</b>' . ($r['reason'] ? ' — ' : '') : '' ?><?= e($r['reason'] ?? '') ?><?= !empty($r['reason_at']) ? ' <span class="hint" title="' . tt('hr.reason_edited') . '">✎</span>' : '' ?><?= !empty($r['doc_due']) && !$r['doc_path'] && !in_array($r['status'], ['cancelled', 'rejected'], true) ? '<br>' . pill($r['doc_due'] < date('Y-m-d') ? 'bad' : 'gold', '📄 ' . t('hr.doc_due_s', ['d' => fmt_date($r['doc_due'])])) : '' ?><?php if ($isHr && !$open1 && !in_array($r['status'], ['cancelled', 'rejected'], true) && function_exists('hr_req_has_reasons') && hr_req_has_reasons()): $tk = hr_type((int)$r['type_id']) ?: ['kind' => 'leave']; ?><details class="hint" style="margin-top:4px;"><summary>✎ <?= tt('hr.reason_edit') ?></summary><form method="post" action="<?= url('hr_requests', ['year' => $year, 'st' => $st]) ?>" enctype="multipart/form-data" data-lock style="display:flex;gap:4px;flex-wrap:wrap;margin-top:4px;"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><select name="reason_code" data-nosearch style="max-width:150px;"><?php foreach (hr_reasons_for($tk) as $c): ?><option value="<?= e($c) ?>"<?= ($r['reason_code'] ?? '') === $c ? ' selected' : '' ?>><?= e(hr_reason_label($c)) ?></option><?php endforeach; ?></select><input name="reason" maxlength="300" value="<?= e((string)($r['reason'] ?? '')) ?>" style="width:130px;"><button class="btn btn--ghost btn--sm" type="submit" name="action" value="hr_req_reason">✓</button><input type="file" name="doc" accept=".pdf,image/*" style="max-width:150px;font-size:12px;"><button class="btn btn--ghost btn--sm" type="submit" name="action" value="hr_req_doc">⤴ <?= tt('hr.doc_upload') ?></button></form></details><?php endif; ?></td>
    <td class="num<?= $b && $b['available'] !== null && $b['available'] < 0 ? ' bad' : '' ?>"><?= $b && $b['available'] !== null ? e($fh($b['available'])) . ($b['unit'] === 'hour' ? ' h' : '') : '—' ?></td>
    <td><?= hr_status_pill($r['status']) ?><?= isset($r['counted']) && !$r['counted'] ? ' ' . pill('mute', t('hr.history_only_s')) : '' ?><?= $r['efka_note'] ? '<br><span class="hint">ΕΦΚΑ: ' . e($r['efka_note']) . '</span>' : '' ?></td>
    <td><?php if ($open1 && $mine): ?>
      <form method="post" action="<?= url('hr_requests', ['year' => $year, 'st' => $st]) ?>" data-lock style="display:flex;gap:4px;flex-wrap:wrap;align-items:center;"><?= csrf_field() ?><input type="hidden" name="action" value="hr_req_decide"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
        <?php if (function_exists('hr_req_has_reasons') && hr_req_has_reasons()): $tk = hr_type((int)$r['type_id']) ?: ['kind' => 'leave']; ?><select name="reason_code" data-nosearch title="<?= tt('hr.reason') ?>" style="max-width:150px;"><option value=""><?= tt('hr.reason_keep') ?></option><?php foreach (hr_reasons_for($tk) as $c): ?><option value="<?= e($c) ?>"<?= ($r['reason_code'] ?? '') === $c ? ' selected' : '' ?>><?= e(hr_reason_label($c)) ?></option><?php endforeach; ?></select><input name="reason" maxlength="300" value="<?= e((string)($r['reason'] ?? '')) ?>" placeholder="<?= tt('hr.reason_text_ph') ?>" style="width:130px;"><?php endif; ?>
        <input name="note" maxlength="300" placeholder="<?= tt('hr.note_ph') ?>" style="width:150px;"><?php if ($isHr && $r['status'] === 'pending_hr'): ?><input name="efka" maxlength="120" placeholder="<?= tt('hr.efka_ph') ?>" style="width:120px;"><?php endif; ?>
        <button class="btn btn--gold btn--sm" type="submit" name="decision" value="approve">✔ <?= tt('hr.approve') ?></button><button class="btn btn--ghost btn--sm" type="submit" name="decision" value="reject" data-js-confirm="<?= tt('hr.reject_confirm') ?>">✖ <?= tt('hr.reject') ?></button></form>
      <?php else: ?><span class="hint"><?= ($pl = hr_req_pd_line($r)) !== '' ? $pl . '<br>' : '' ?><?= $r['manager_at'] ? e($r['manager_name'] ?? '') . ' ' . e(fmt_date($r['manager_at'])) . ($r['manager_note'] ? ' — ' . e($r['manager_note']) : '') . '<br>' : '' ?><?= $r['hr_at'] ? 'HR ' . e($r['hr_name'] ?? '') . ' ' . e(fmt_date($r['hr_at'])) . ($r['hr_note'] ? ' — ' . e($r['hr_note']) : '') : '' ?></span><?php endif; ?><?= hr_corr_mark($r) ?><?php if ($isHr) hr_corr_form($r, $corrTypes, true, 'hr', ['year' => $year, 'st' => $st]); ?><?php if ($isHr): ?><?php if (function_exists('hr_req_charge_why')): $cw_ = hr_req_charge_why($r); if ($cw_ === ''): ?><form method="post" action="<?= url('hr_requests') ?>" class="inline" data-lock data-confirm="<?= e(t('hr.chg_confirm', ['e' => hr_request_text($r)])) ?>" data-confirm-title="<?= tt('dlg.title') ?>" style="display:inline-flex;gap:4px;flex-wrap:wrap;align-items:center;margin-top:4px;"><?= csrf_field() ?><input type="hidden" name="action" value="hr_req_to_annual"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="year" value="<?= (int)$year ?>"><input type="hidden" name="st" value="<?= e((string)$st) ?>"><input name="note" maxlength="120" placeholder="<?= tt('hr.corr_note') ?>" style="width:140px;"><?php if (function_exists('hr_over_can') && hr_over_can()): ?><label class="chk hint" title="<?= tt('hr.over_balance_hint') ?>"><input type="checkbox" name="over_balance" value="1"> <?= tt('hr.over_balance') ?></label><?php endif; ?><button class="btn btn--sm" type="submit">⇄ <?= tt('hr.chg_btn') ?></button></form><?php elseif ($cw_ === 'early'): ?><span class="hint" style="display:block;margin-top:4px;"><?= e(t('hr.chg_from', ['d' => fmt_date(hr_req_charge_from($r))])) ?></span><?php endif; endif; ?><?php endif; ?></td></tr>
  <?php endforeach; ?>
  </tbody></table></div>
  <?php endif; ?>
</div>

<?php if (function_exists('hr_log_can') && hr_log_can() && !$pp): $lg = hr_log_rows(30); /* R97-246 */ ?>
<details class="card card--details" id="hr-log"<?= !empty($_GET['log']) ? ' open' : '' ?>><summary><h2>🧾 <?= e(t('hr.log_title', ['n' => 30])) ?> <span class="count"><?= count($lg) ?></span></h2></summary>
  <p class="hint"><?= tt('hr.log_lede') ?></p>
  <?php if (!$lg): ?><p class="hint"><?= tt('hr.log_none') ?></p><?php else: ?>
  <div class="table-scroll"><table class="tbl tbl--compact"><thead><tr><th><?= tt('hr.log_th_when') ?></th><th><?= tt('ll.who') ?></th><th><?= tt('hr.log_th_action') ?></th><th><?= tt('hr.log_th_before') ?></th><th><?= tt('hr.log_th_after') ?></th><th><?= tt('hr.log_th_by') ?></th><th><?= tt('hr.corr_note') ?></th></tr></thead><tbody>
  <?php foreach ($lg as $l): ?><tr><td class="nowrap"><?= e(fmt_datetime($l['created_at'])) ?></td><td><b><?= e($l['name_en']) ?></b></td><td><?= pill($l['field'] === 'cancelled' ? 'bad' : ($l['field'] === 'corrected' ? 'gold' : 'blue'), t('hr.log_a_' . $l['field'])) ?></td><td><?= e((string)$l['old_value']) ?></td><td><?= e((string)$l['new_value']) ?></td><td><?= e((string)$l['by_name']) ?></td><td><?= e((string)$l['note']) ?></td></tr><?php endforeach; ?>
  </tbody></table></div><?php endif; ?>
</details>
<?php endif; ?>
<?php if ($canFor): ?>
<div class="card" id="req-new">
  <h2>+ <?= tt('hr.new_request_for') ?></h2>
  <p class="hint"><?= tt('hr.new_request_for_hint') ?><?= $isHr ? ' ' . tt('hr.by_hr_hint') : '' ?></p>
  <form method="post" action="<?= url('hr_requests', ['year' => $year]) ?>" enctype="multipart/form-data" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="hr_req_new">
    <div class="grid grid-3">
      <div class="field"><label><?= tt('ll.who') ?></label><select name="person_id" required><option value=""></option><?php foreach ($people as $p): ?><option value="<?= (int)$p['id'] ?>"><?= e($p['name_en']) ?><?= $p['user_id'] ? '' : ' (' . t('hr.no_account') . ')' ?></option><?php endforeach; ?></select></div>
      <div class="field"><label><?= tt('hr.type') ?></label><select name="type_id" id="hr_type" data-nosearch><?php foreach (hr_types() as $tid => $t): ?><option value="<?= $tid ?>" data-kind="<?= e((string)$t['kind']) ?>" data-unit="<?= $t['unit'] ?>"><?= e($t['code'] . ' · ' . $t['name']) ?><?= $t['unit'] === 'hour' ? ' (h)' : '' ?></option><?php endforeach; ?></select></div>
      <div class="field"><label><?= tt('pl.from') ?></label><input type="date" name="date_from" required value="<?= date('Y-m-d') ?>"></div>
      <div class="field hr-day"><label><?= tt('pl.to') ?></label><input type="date" name="date_to"></div>
      <div class="field hr-hour"><label><?= tt('hr.hours') ?></label><input name="hours" inputmode="decimal" placeholder="2"></div>
      <div class="field hr-hour"><label><?= tt('hr.time') ?></label><div style="display:flex;gap:6px;"><input type="time" name="time_from"><input type="time" name="time_to"></div></div>
      <?php if (function_exists('hr_req_has_reasons') && hr_req_has_reasons()): require_once __DIR__ . '/_hr_reason.php'; hr_reason_fields('hr_type', [null, null], true); else: ?><div class="field"><label><?= tt('hr.reason') ?></label><input name="reason" maxlength="300"></div><?php endif; ?>
      <div class="field"><label><?= tt('hr.document') ?></label><input type="file" name="doc" accept=".pdf,image/*"></div>
    </div>
    <?php if (hr_over_can()): ?><label class="chk" style="margin:8px 0;" title="<?= tt('hr.over_balance_hint') ?>"><input type="checkbox" name="over_balance" value="1"<?= $isHr ? '' : ' checked required' ?>> <?= tt('hr.over_balance') ?></label><p class="hint"><?= tt('hr.over_balance_hint') ?></p><?php endif; ?>
    <div class="btn-row"><button class="btn btn--gold btn--sm" type="submit"><?= tt('hr.send_request') ?></button></div>
  </form>
</div>
<script nonce="<?= csp_nonce() ?>">(function(){var s=document.getElementById('hr_type');if(!s)return;var f=s.closest('form');function ui(){var o=s.options[s.selectedIndex],h=o&&o.dataset.unit==='hour';f.querySelectorAll('.hr-day').forEach(function(x){x.style.display=h?'none':'';});f.querySelectorAll('.hr-hour').forEach(function(x){x.style.display=h?'':'none';});}s.addEventListener('change',ui);ui();})();</script>
<?php endif; ?>
<?php if (function_exists('hr_tr_has') && hr_tr_has() && !$pp): $trq = hr_training_queue(); $team = $isHr ? [] : hr_team_of($me); ?>
<div class="card" id="hr-tr-queue">
  <h2>🎓 <?= tt('hr.tr_queue') ?> <?= $trq ? pill('gold', (string) count($trq)) : '' ?></h2>
  <p class="hint"><?= tt('hr.tr_queue_hint') ?></p>
  <?php if (!$trq): ?><p class="hint">—</p><?php else: ?>
  <div class="table-scroll"><table class="tbl"><thead><tr><th><?= tt('hr.person') ?></th><th><?= tt('hr.tr_title') ?></th><th><?= tt('hr.dates') ?></th><th><?= tt('hr.notes') ?></th><th></th></tr></thead><tbody>
  <?php foreach ($trq as $m): ?><tr><td><b><?= e($m['name_en']) ?></b><br><span class="hint"><?= e(fmt_datetime($m['applied_at'])) ?></span></td><td><?= $isHr ? '<a href="' . url('hr_training', ['id' => (int)$m['training_id']]) . '">' . e($m['title']) . '</a>' : e($m['title']) ?> <?= hr_tr_kind_pill($m['kind']) ?></td><td class="hint"><?= $m['date_from'] ? e(fmt_date($m['date_from'])) : tt('hr.tr_tba') ?></td><td class="hint"><?= e((string)$m['note']) ?></td>
    <td class="row-actions"><form method="post" action="<?= url('hr_requests') ?>" class="inline" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="hr_trm_save"><input type="hidden" name="mid" value="<?= (int)$m['id'] ?>"><input type="hidden" name="back" value="queue"><input type="hidden" name="note" value="<?= e((string)$m['note']) ?>"><button class="btn btn--gold btn--sm" type="submit" name="status" value="approved">✓ <?= tt('hr.approve') ?></button> <button class="btn btn--ghost btn--sm" type="submit" name="status" value="rejected">✗ <?= tt('hr.reject') ?></button></form></td></tr><?php endforeach; ?>
  </tbody></table></div>
  <?php endif; ?>
  <?php if ($team): ?>
  <h3 style="margin-top:14px;">📈 <?= tt('hr.ev_team') ?></h3>
  <p class="hint"><?= tt('hr.ev_team_hint') ?></p>
  <ul style="columns:2;"><?php foreach ($team as $tp): $last = hr_evaluations((int)$tp['id'])[0] ?? null; ?><li><a href="<?= url('hr_eval', ['pid' => (int)$tp['id']]) ?>"><?= e($tp['name_en']) ?></a> <span class="hint">· <?= $last ? (int)$last['year'] . ' · ' . e((string)$last['overall']) . ' · ' . e(t('hr.es_' . $last['status'])) : tt('hr.ev_none') ?></span></li><?php endforeach; ?></ul>
  <?php endif; ?>
</div>
<?php endif; ?>
<?php layout_foot(); ?>
