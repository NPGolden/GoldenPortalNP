<?php
/** CRM › Activities (GAS-CP-R97-403): the log of calls, meetings, visits, e-mails and notes, and the follow-ups that are open.
 *   &mine=1 (follow-ups given to me) &open=1 (every open follow-up) &user= &kind= &from= &to= &q= &page= */
$f = ['mine' => !empty($_GET['mine']) ? 1 : 0, 'open' => !empty($_GET['open']) ? 1 : 0, 'user' => (int)($_GET['user'] ?? 0), 'kind' => (string)($_GET['kind'] ?? ''), 'from' => (string)($_GET['from'] ?? ''), 'to' => (string)($_GET['to'] ?? ''), 'q' => trim((string)($_GET['q'] ?? ''))];
$pg = max(1, (int)($_GET['page'] ?? 1)); $total = crm_acts_count($f); $rows = crm_acts($f, CRM_PER_PAGE, ($pg - 1) * CRM_PER_PAGE);
$keep = ['tab' => 'acts'] + array_filter($f, fn($v) => $v !== '' && $v !== 0); $mineN = crm_acts_count(['mine' => 1]); $openN = crm_acts_count(['open' => 1]); $today = date('Y-m-d');
$w30 = (int) scalar('SELECT COUNT(*) FROM crm_acts WHERE act_at >= NOW() - INTERVAL 30 DAY'); $me30 = (int) scalar('SELECT COUNT(*) FROM crm_acts WHERE act_at >= NOW() - INTERVAL 30 DAY AND user_id = ?', [crm_me()]);
?>
<div class="kpi kpi--4" style="margin-bottom:16px;">
  <a class="stat<?= $mineN ? ' gold' : '' ?>" href="<?= url('crm', ['tab' => 'acts', 'mine' => 1]) ?>"><b><?= $mineN ?></b><?= tt('crm.ac_mine') ?></a>
  <a class="stat" href="<?= url('crm', ['tab' => 'acts', 'open' => 1]) ?>"><b><?= $openN ?></b><?= tt('crm.ac_open') ?></a>
  <div class="stat"><b><?= $w30 ?></b><?= tt('crm.ac_30') ?></div>
  <a class="stat" href="<?= url('crm', ['tab' => 'acts', 'user' => crm_me()]) ?>"><b><?= $me30 ?></b><?= tt('crm.ac_30_me') ?></a>
</div>
<form method="get" action="index.php" class="fltbar" style="grid-template-columns: 1.4fr 1fr 1fr 1fr 1fr auto;">
  <input type="hidden" name="p" value="crm"><input type="hidden" name="tab" value="acts"><?php if ($f['mine']): ?><input type="hidden" name="mine" value="1"><?php endif; ?><?php if ($f['open']): ?><input type="hidden" name="open" value="1"><?php endif; ?>
  <div class="field"><label><?= tt('pr.search') ?></label><input name="q" value="<?= e($f['q']) ?>" placeholder="<?= tt('crm.ac_search_ph') ?>"></div>
  <div class="field"><label><?= tt('crm.ac_by') ?></label><select name="user"><option value=""><?= tt('flt.any') ?></option><?php foreach ($staffList as $x): ?><option value="<?= (int)$x['id'] ?>"<?= $sel($f['user'], $x['id']) ?>><?= e($x['name']) ?></option><?php endforeach; ?></select></div>
  <div class="field"><label><?= tt('crm.a_kind') ?></label><select name="kind" data-nosearch><option value=""><?= tt('flt.any') ?></option><?php foreach (CRM_ACT_KINDS as $k): ?><option value="<?= $k ?>"<?= $sel($f['kind'], $k) ?>><?= e(crm_kind_label($k)) ?></option><?php endforeach; ?></select></div>
  <div class="field"><label><?= tt('crm.ac_from') ?></label><input type="date" name="from" value="<?= e($f['from']) ?>"></div>
  <div class="field"><label><?= tt('crm.ac_to') ?></label><input type="date" name="to" value="<?= e($f['to']) ?>"></div>
  <div class="btn-row"><button class="btn btn--navy" type="submit"><?= tt('btn.filter') ?></button><a class="btn btn--ghost" href="<?= url('crm', ['tab' => 'acts']) ?>"><?= tt('btn.clear') ?></a></div>
</form>
<div class="card">
  <h2><?= $f['mine'] ? tt('crm.ac_mine') : ($f['open'] ? tt('crm.ac_open') : tt('crm.tab_acts')) ?> <span class="count"><?= $total ?></span></h2>
  <p class="hint"><?= tt('crm.ac_hint') ?></p>
  <?php if (!$rows): ?><div class="empty"><?= tt('crm.ac_none') ?></div><?php else: ?>
  <div class="table-scroll"><table class="tbl tbl--wrap" data-nosort><thead><tr><th style="width:140px;"><?= tt('th.date') ?></th><th style="width:110px;"><?= tt('crm.a_kind') ?></th><th><?= tt('crm.a_subject') ?></th><th><?= tt('crm.ac_with') ?></th><th><?= tt('crm.ac_by') ?></th><th><?= tt('crm.a_due') ?></th></tr></thead><tbody>
  <?php foreach ($rows as $a): $late = $a['due_at'] && !$a['done_at'] && $a['due_at'] < $today; $can = crm_manage() || (int)$a['user_id'] === crm_me() || (int)$a['due_user_id'] === crm_me(); ?><tr>
    <td class="date"><?= e(fmt_datetime($a['act_at'], false)) ?></td>
    <td><?= crm_kind_icon((string)$a['kind']) ?> <?= e(crm_kind_label((string)$a['kind'])) ?></td>
    <td><b><?= e((string)$a['subject']) ?></b><?php $b_ = function_exists('rt_plain') ? rt_plain((string)$a['body']) : (string)$a['body']; echo $b_ !== '' ? '<div class="hint" style="white-space:pre-wrap;">' . e(mb_strlen($b_) > 400 ? mb_substr($b_, 0, 400) . ' …' : $b_) . '</div>' : ''; ?></td>
    <td><?= $a['company_id'] ? '<a href="' . url('crm_account', ['id' => (int)$a['company_id']]) . '#crm-tl">' . e((string)$a['company_name']) . '</a>' : '' ?><?= $a['contact_id'] ? '<br><a class="hint" href="' . url('contact', ['id' => (int)$a['contact_id']]) . '">👤 ' . e((string)$a['contact_name']) . '</a>' : '' ?><?= $a['vessel'] ? '<br><span class="hint">⚓ ' . e((string)$a['vessel']) . '</span>' : '' ?><?= $a['opp_id'] ? '<br><a class="hint mono" href="' . url('crm_opp', ['id' => (int)$a['opp_id']]) . '">🎯 ' . e((string)$a['opp_no']) . '</a>' : '' ?></td>
    <td class="hint"><?= e((string)$a['user_name']) ?></td>
    <td><?php if ($a['due_at'] && !$a['done_at']): ?><?= pill($late ? 'bad' : 'gold', fmt_date($a['due_at'])) ?> <span class="hint"><?= e((string)$a['due_name']) ?></span><?php if ($can): ?><form method="post" action="<?= url('crm', ['tab' => 'acts']) ?>" class="inline" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="crm_act_done"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>"><input type="hidden" name="back_tab" value="acts"><button class="btn btn--navy btn--sm" type="submit" style="margin-top:4px;">✓ <?= tt('crm.mark_done') ?></button></form><?php endif; ?><?php elseif ($a['done_at']): ?><?= pill('green', t('crm.tl_done', ['d' => fmt_date(substr((string)$a['done_at'], 0, 10))])) ?><?php else: ?>—<?php endif; ?></td>
  </tr><?php endforeach; ?></tbody></table></div>
  <?= pager_html('crm', $pg, $total, CRM_PER_PAGE, $keep) ?>
  <?php endif; ?>
</div>
