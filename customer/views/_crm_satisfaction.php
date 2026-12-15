<?php
/** CRM › Satisfaction (GAS-CP-R97-405): questionnaires asked and answered, the questions themselves (managers), averages, low answers to follow up, one questionnaire with its message.
 *   &state=draft|sent|answered|expired|low|todo &company= &user= &year= &q= &page= · &id=<questionnaire> · &new_company= &new_fsr= &new_project= &new_contact= */
if (!function_exists('crm_sat_has') || !crm_sat_has()) { echo '<div class="card"><div class="empty">' . tt('err.notfound') . '</div></div>'; return; }
$f = ['state' => (string)($_GET['state'] ?? ''), 'company' => (int)($_GET['company'] ?? 0), 'user' => (int)($_GET['user'] ?? 0), 'year' => (string)($_GET['year'] ?? ''), 'q' => trim((string)($_GET['q'] ?? ''))];
if (!in_array($f['state'], ['draft', 'sent', 'answered', 'expired', 'low', 'todo'], true)) $f['state'] = ''; if (!preg_match('/^20\d{2}$/', $f['year'])) $f['year'] = '';
$S = crm_sat_stats(['year' => $f['year'] ?: date('Y')] + array_filter(['company' => $f['company'], 'user' => $f['user']])); $fmt = fn($v) => $v === null ? '—' : number_format((float)$v, 1, ',', '');
$one = (int)($_GET['id'] ?? 0); $X = $one ? crm_sat_get($one) : null; $tok = $X ? (string)($_SESSION['crm_sat'][$one] ?? '') : '';
$pre = ['company' => (int)($_GET['new_company'] ?? 0), 'fsr' => (int)($_GET['new_fsr'] ?? 0), 'project' => (int)($_GET['new_project'] ?? 0), 'contact' => (int)($_GET['new_contact'] ?? 0)]; $openNew = (bool) array_filter($pre) || isset($_GET['new']);
$preR = $pre['fsr'] ? one('SELECT r.id, r.report_no, r.pic_name, r.pic_email, r.vessel_name, p.customer_id, p.vessel_id FROM fsr_reports r JOIN projects p ON p.id = r.project_id WHERE r.id = ?', [$pre['fsr']]) : null;
if ($preR && !$pre['company'] && (int)$preR['customer_id']) $pre['company'] = (int) scalar('SELECT id FROM companies WHERE customer_id = ? ORDER BY id LIMIT 1', [(int)$preR['customer_id']]);
$preP = $pre['project'] ? one('SELECT id, project_code, name, customer_id FROM projects WHERE id = ?', [$pre['project']]) : null; if ($preP && !$pre['company'] && (int)$preP['customer_id']) $pre['company'] = (int) scalar('SELECT id FROM companies WHERE customer_id = ? ORDER BY id LIMIT 1', [(int)$preP['customer_id']]);
$preC = $pre['contact'] ? one('SELECT id, full_name, email, company_id FROM contacts WHERE id = ?' . ct_lock_sql('contacts'), [$pre['contact']]) : null; if ($preC && !$pre['company']) $pre['company'] = (int)$preC['company_id'];
$people = $pre['company'] && function_exists('co_people') ? co_people($pre['company']) : []; $companies = function_exists('co_all') ? co_all() : [];
$keep = ['tab' => 'satisfaction'] + array_filter($f, fn($v) => $v !== '' && $v !== 0);
?>
<div class="kpi kpi--5" style="margin-bottom:16px;">
  <div class="stat"><b><?= (int)$S['answered'] ?> / <?= (int)$S['asked'] ?></b><?= e(t('crm.sat_k_answered', ['y' => $f['year'] ?: date('Y')])) ?><span class="s"><?= $S['rate'] !== null ? round($S['rate'] * 100) . ' %' : '' ?></span></div>
  <div class="stat<?= $S['avg'] !== null ? ($S['avg'] >= 4 ? ' green' : ($S['avg'] >= 3 ? ' gold' : ' red')) : '' ?>"><b><?= $fmt($S['avg']) ?></b><?= tt('crm.sat_k_avg') ?></div>
  <div class="stat<?= $S['nps'] !== null ? ($S['nps'] >= 30 ? ' green' : ($S['nps'] >= 0 ? ' gold' : ' red')) : '' ?>"><b><?= $S['nps'] === null ? '—' : ($S['nps'] > 0 ? '+' : '') . (int)$S['nps'] ?></b><?= tt('crm.sat_k_nps') ?><span class="s"><?= e(t('crm.sat_k_nps_n', ['n' => (int)$S['nps_n']])) ?></span></div>
  <a class="stat<?= $S['low'] ? ' red' : '' ?>" href="<?= url('crm', ['tab' => 'satisfaction', 'state' => 'todo']) ?>"><b><?= (int)$S['low'] ?></b><?= tt('crm.sat_k_low') ?></a>
  <a class="stat" href="<?= url('crm', ['tab' => 'satisfaction', 'state' => 'sent']) ?>"><b><?= crm_sat_count(['state' => 'sent']) ?></b><?= tt('crm.sat_k_waiting') ?></a>
</div>
<?php if ($S['q']): ?><div class="card card--tight"><div class="table-scroll"><table class="tbl tbl--compact tbl--wrap" data-nosort><thead><tr><th><?= tt('crm.sq_question') ?></th><th class="num" style="width:110px;"><?= tt('crm.sq_result') ?></th><th class="num" style="width:90px;"><?= tt('crm.sq_answers') ?></th></tr></thead><tbody>
<?php foreach ($S['q'] as $q_): ?><tr><td><?= e($q_['label']) ?></td><td class="num"><?= $q_['qtype'] === 'yesno' ? '<b>' . round($q_['avg'] * 100) . ' %</b> ' . tt('crm.svp_yes') : ($q_['qtype'] === 'rate5' ? crm_sat_score_pill($q_['avg']) : '<b>' . $fmt($q_['avg']) . '</b> / 10') ?></td><td class="num"><?= (int)$q_['n'] ?></td></tr><?php endforeach; ?>
</tbody></table></div></div><?php endif; ?>

<?php if ($X): $sc = crm_sat_score($X); $st = crm_sat_state($X); $can = crm_sat_can_edit($X); ?>
<div class="card" id="sat-one" style="border-left:4px solid var(--cp-gold,#C89B3C);">
  <div class="card-head"><h2>⭐ <?= e((string)$X['to_name']) ?> <span class="hint" style="font-weight:400;"><?= e((string)$X['to_email']) ?></span> <?= crm_sat_pill($X) ?></h2><a class="btn btn--ghost btn--sm" href="<?= url('crm', $keep) ?>">✕</a></div>
  <p class="hint"><?= tt('crm.sat_kind_' . $X['kind']) ?><?= $X['report_no'] ? ' · <a class="mono" href="' . url('fsr', ['id' => (int)$X['fsr_id']]) . '">' . e((string)$X['report_no']) . '</a>' : '' ?><?= $X['project_code'] ? ' · ' . e((string)$X['project_code']) : '' ?><?= $X['company_id'] ? ' · <a href="' . url('crm_account', ['id' => (int)$X['company_id']]) . '#acc-sat">' . e((string)$X['company_name']) . '</a>' : '' ?><?= $X['vessel'] ? ' · ⚓ ' . e((string)$X['vessel']) : '' ?> · <?= e(t('crm.sat_by', ['u' => (string)$X['by_name'], 'd' => fmt_datetime((string)$X['created_at'], false)])) ?><?= $X['mailed_at'] ? ' · ' . e(t('crm.sat_mailed', ['d' => fmt_datetime((string)$X['mailed_at'], false)])) : '' ?></p>
  <?php if ($X['answered_at']): ?>
    <?php $ans_ = crm_sat_replies($one); if ($ans_): ?><div class="table-scroll"><table class="tbl tbl--compact tbl--wrap" data-nosort style="max-width:760px;"><tbody><?php foreach ($ans_ as $a_): $n_ = $a_['val_num'] === null ? null : (int)$a_['val_num']; ?><tr><td><?= e((string)$a_['label']) ?></td><td<?= $a_['qtype'] === 'text' ? '' : ' class="num" style="width:110px;"' ?>><?php
        if ($a_['qtype'] === 'text') echo '<span style="white-space:pre-wrap;">' . e((string)$a_['val_text']) . '</span>';
        elseif ($a_['qtype'] === 'rate5') echo pill($n_ >= 4 ? 'green' : ($n_ >= 3 ? 'gold' : 'bad'), $n_ . ' / 5');
        elseif ($a_['qtype'] === 'score10') echo pill($n_ >= 9 ? 'green' : ($n_ >= 7 ? 'gold' : 'bad'), $n_ . ' / 10');
        else echo pill($n_ ? 'green' : 'bad', t($n_ ? 'crm.svp_yes' : 'crm.svp_no')); ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
    <p><?= e(t('crm.sat_answered_on', ['d' => fmt_datetime((string)$X['answered_at'], false)])) ?> · <?= tt('crm.sat_k_avg') ?> <?= crm_sat_score_pill($sc) ?><?= !empty($X['contact_me']) ? ' ' . pill('bad', t('crm.sat_contact_me')) : '' ?></p>
    <?php if ((string)$X['comment'] !== ''): ?><blockquote style="margin:8px 0;padding:8px 12px;border-left:3px solid var(--line,#d9dee7);white-space:pre-wrap;"><?= e((string)$X['comment']) ?></blockquote><?php endif; ?>
    <?php if ($X['reviewed_at']): ?><p class="hint">✓ <?= e(t('crm.sat_reviewed_on', ['d' => fmt_datetime((string)$X['reviewed_at'], false), 'u' => crm_staff_name((int)$X['reviewed_by'])])) ?><?= $X['review_note'] ? ' — ' . e((string)$X['review_note']) : '' ?><?= $X['complaint_id'] ? ' · ' . tt('crm.sat_has_cpl') : '' ?></p>
    <?php elseif (crm_sat_low($X)): ?>
      <div class="flash flash--warn"><?= tt('crm.sat_low_hint') ?></div>
      <div class="btn-row" style="align-items:flex-end;">
        <form method="post" action="<?= url('crm', ['tab' => 'satisfaction']) ?>" data-lock style="display:flex;gap:6px;align-items:flex-end;flex-wrap:wrap;"><?= csrf_field() ?><input type="hidden" name="action" value="crm_sat_reviewed"><input type="hidden" name="id" value="<?= $one ?>"><div class="field" style="margin:0;"><label><?= tt('crm.sat_review_note') ?></label><input name="review_note" maxlength="600" style="min-width:280px;"></div><button class="btn btn--navy btn--sm" type="submit">✓ <?= tt('crm.sat_review_btn') ?></button></form>
        <?php if (function_exists('crm_cpl_has') && crm_cpl_has()): ?><a class="btn btn--ghost btn--sm" href="<?= url('crm', ['tab' => 'complaints', 'from_survey' => $one]) ?>#cpl-new">📣 <?= tt('crm.sat_to_cpl') ?></a><?php endif; ?>
      </div>
    <?php endif; ?>
  <?php elseif ($tok !== '' && $can): $tx = crm_sat_mail_text($X, $tok); ?>
    <p><?= tt('crm.sat_send_hint') ?></p>
    <?= function_exists('em_card_html') ? em_card_html(['kind' => 'contacts', 'text' => $tx, 'title' => t('crm.sat_mail_title'), 'open' => true, 'ctx' => [], 'people' => [['email' => (string)$X['to_email'], 'name' => (string)$X['to_name'], 'role' => '', 'on' => true]], 'atts' => [], 'company_id' => (int)$X['company_id'], 'rows' => 12, 'hidden' => '<input type="hidden" name="crm_survey" value="' . $one . '">', 'back' => url('crm', ['tab' => 'satisfaction', 'id' => $one])]) : '' ?>
    <p class="hint"><?= tt('crm.sat_link_once') ?></p>
  <?php elseif ($can): ?>
    <p class="hint"><?= $st === 'expired' ? tt('crm.sat_expired_hint') : ($X['mailed_at'] ? tt('crm.sat_waiting_hint') : tt('crm.sat_nolink_hint')) ?></p>
    <form method="post" action="<?= url('crm', ['tab' => 'satisfaction']) ?>" class="inline" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="crm_sat_renew"><input type="hidden" name="id" value="<?= $one ?>"><button class="btn btn--ghost btn--sm" type="submit" data-confirm="<?= tt('crm.sat_renew_q') ?>" data-confirm-title="<?= tt('dlg.title') ?>">↻ <?= tt('crm.sat_renew') ?></button></form>
  <?php endif; ?>
  <?php if ($can && (!$X['answered_at'] || crm_manage())): ?><form method="post" action="<?= url('crm', ['tab' => 'satisfaction']) ?>" class="inline" data-lock style="margin-top:8px;"><?= csrf_field() ?><input type="hidden" name="action" value="crm_sat_delete"><input type="hidden" name="id" value="<?= $one ?>"><button class="btn btn--ghost btn--sm" type="submit" data-confirm="<?= tt('crm.sat_del_q') ?>" data-confirm-title="<?= tt('dlg.title') ?>" data-confirm-danger>🗑 <?= tt('btn.delete') ?></button></form><?php endif; ?>
</div>
<?php endif; ?>

<div class="card card--tight" id="sat-new">
  <details<?= $openNew ? ' open' : '' ?>><summary class="btn btn--gold btn--sm" style="display:inline-block;cursor:pointer;">+ <?= tt('crm.sat_new') ?></summary>
  <form method="post" action="<?= url('crm', ['tab' => 'satisfaction']) ?>" data-lock style="margin-top:12px;"><?= csrf_field() ?><input type="hidden" name="action" value="crm_sat_new"><?php if ($preR): ?><input type="hidden" name="fsr_id" value="<?= (int)$preR['id'] ?>"><?php endif; ?><?php if ($preP): ?><input type="hidden" name="project_id" value="<?= (int)$preP['id'] ?>"><?php endif; ?>
    <?php if ($preR): ?><p class="flash flash--good" style="margin-top:0;"><?= e(t('crm.sat_for_fsr', ['n' => (string)$preR['report_no'], 'v' => (string)$preR['vessel_name']])) ?></p><?php elseif ($preP): ?><p class="flash flash--good" style="margin-top:0;"><?= e(t('crm.sat_for_project', ['n' => (string)$preP['project_code'], 't' => (string)$preP['name']])) ?></p><?php endif; ?>
    <div class="form-grid">
      <label><?= tt('crm.sat_about') ?><select name="kind" data-nosearch><?php foreach (CRM_SAT_KINDS as $k): ?><option value="<?= $k ?>"<?= $sel($preR ? 'service' : ($preP ? 'project' : 'general'), $k) ?>><?= tt('crm.sat_kind_' . $k) ?></option><?php endforeach; ?></select></label>
      <label><?= tt('crm.sat_lang') ?><select name="lang" data-nosearch><option value="en">English</option><option value="el">Ελληνικά</option><option value="it">Italiano</option></select></label>
      <label><?= tt('crm.f_company') ?><select name="company_id"><option value="">—</option><?php foreach ($companies as $c): ?><option value="<?= (int)$c['id'] ?>"<?= $sel($pre['company'], $c['id']) ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></label>
      <?php if ($people): ?><label><?= tt('crm.a_person') ?><select name="contact_id"><option value="">—</option><?php foreach ($people as $p_): if (!$p_['email']) continue; ?><option value="<?= (int)$p_['id'] ?>"<?= $sel($pre['contact'], $p_['id']) ?>><?= e($p_['full_name']) ?> — <?= e((string)$p_['email']) ?></option><?php endforeach; ?></select></label><?php else: ?><span><?php if ($preC): ?><input type="hidden" name="contact_id" value="<?= (int)$preC['id'] ?>"><?php endif; ?></span><?php endif; ?>
      <label><?= tt('crm.sat_to_name') ?><input name="to_name" maxlength="120" value="<?= e((string)($preC['full_name'] ?? ($preR['pic_name'] ?? ''))) ?>"></label>
      <label><?= tt('crm.sat_to_email') ?><input type="email" name="to_email" maxlength="190" value="<?= e((string)($preC['email'] ?? ($preR['pic_email'] ?? ''))) ?>"></label>
    </div>
    <p class="hint"><?= tt('crm.sat_new_hint') ?></p>
    <div class="btn-row"><button class="btn btn--navy" type="submit"><?= tt('crm.sat_create') ?></button></div>
  </form></details>
</div>

<?php if (crm_manage()): $QQ = crm_satq_all(); $qOpen = isset($_GET['questions']); $tyOpt = fn($cur) => implode('', array_map(fn($k) => '<option value="' . $k . '"' . ($cur === $k ? ' selected' : '') . '>' . tt('crm.sq_t_' . $k) . '</option>', CRM_SAT_QTYPES)); $scOpt = fn($cur) => implode('', array_map(fn($k) => '<option value="' . $k . '"' . ($cur === $k ? ' selected' : '') . '>' . tt($k === 'all' ? 'crm.sq_all' : 'crm.sat_kind_' . $k) . '</option>', CRM_SAT_SCOPES)); ?>
<div class="card card--tight" id="sat-q">
  <details<?= $qOpen ? ' open' : '' ?>><summary class="btn btn--ghost btn--sm" style="display:inline-block;cursor:pointer;">⚙ <?= tt('crm.sq_title') ?> <span class="count"><?= count(array_filter($QQ, fn($x) => (int)$x['active'])) ?></span></summary>
  <p class="hint" style="margin-top:10px;"><?= tt('crm.sq_hint') ?></p>
  <?php foreach ($QQ as $n_ => $q_): $qid = (int)$q_['id']; ?>
  <details style="border-top:1px solid var(--line,#d9dee7);padding:8px 0;<?= (int)$q_['active'] ? '' : 'opacity:.6;' ?>"><summary style="cursor:pointer;display:flex;gap:8px;align-items:center;flex-wrap:wrap;"><b><?= $n_ + 1 ?>.</b> <span style="flex:1 1 260px;min-width:0;"><?= e(crm_satq_text($q_, locale())) ?></span><?= pill($q_['qtype'] === 'text' ? 'navy' : 'blue', t('crm.sq_t_' . $q_['qtype'])) ?><?= $q_['scope'] !== 'all' ? ' ' . pill('gold', t('crm.sat_kind_' . $q_['scope'])) : '' ?><?= (int)$q_['active'] ? '' : ' ' . pill('mute', t('crm.sq_not_used')) ?></summary>
  <form method="post" action="<?= url('crm', ['tab' => 'satisfaction']) ?>" data-lock style="padding:10px 0 0;"><?= csrf_field() ?><input type="hidden" name="action" value="crm_satq_save"><input type="hidden" name="id" value="<?= $qid ?>">
    <div class="form-grid">
      <label class="span2"><?= tt('crm.sq_en') ?><input name="text_en" maxlength="300" required value="<?= e((string)$q_['text_en']) ?>"></label>
      <label><?= tt('crm.sq_el') ?><input name="text_el" maxlength="300" value="<?= e((string)$q_['text_el']) ?>"></label>
      <label><?= tt('crm.sq_it') ?><input name="text_it" maxlength="300" value="<?= e((string)$q_['text_it']) ?>"></label>
      <label><?= tt('crm.sq_type') ?><?php if ((int)$q_['used']): ?><input type="hidden" name="qtype" value="<?= e((string)$q_['qtype']) ?>"><input value="<?= tt('crm.sq_t_' . $q_['qtype']) ?>" disabled><?php else: ?><select name="qtype" data-nosearch><?= $tyOpt((string)$q_['qtype']) ?></select><?php endif; ?></label>
      <label><?= tt('crm.sq_scope') ?><select name="scope" data-nosearch><?= $scOpt((string)$q_['scope']) ?></select></label>
      <label><?= tt('crm.sq_order') ?><input type="number" name="sort" min="0" max="9999" value="<?= (int)$q_['sort'] ?>"></label>
      <span><label class="chk"><input type="checkbox" name="active" value="1"<?= (int)$q_['active'] ? ' checked' : '' ?>> <?= tt('crm.sq_active') ?></label><?php if ($q_['qtype'] !== 'text'): ?><br><label class="chk"><input type="checkbox" name="alert" value="1"<?= (int)$q_['alert'] ? ' checked' : '' ?>> <?= tt('crm.sq_alert') ?></label><?php endif; ?></span>
    </div>
    <div class="btn-row" style="margin-top:6px;"><button class="btn btn--navy btn--sm" type="submit"><?= tt('btn.save') ?></button><span class="hint"><?= (int)$q_['used'] ? e(t('crm.sq_used', ['n' => (int)$q_['used']])) : '' ?></span></div>
  </form>
  <form method="post" action="<?= url('crm', ['tab' => 'satisfaction']) ?>" data-lock style="margin:-4px 0 10px;"><?= csrf_field() ?><input type="hidden" name="action" value="crm_satq_delete"><input type="hidden" name="id" value="<?= $qid ?>"><button class="btn btn--ghost btn--sm" type="submit" data-confirm="<?= tt((int)$q_['used'] ? 'crm.sq_off_q' : 'crm.sq_del_q') ?>" data-confirm-title="<?= tt('dlg.title') ?>" data-confirm-danger>🗑 <?= tt((int)$q_['used'] ? 'crm.sq_off' : 'btn.delete') ?></button></form>
  </details>
  <?php endforeach; ?>
  <form method="post" action="<?= url('crm', ['tab' => 'satisfaction']) ?>" data-lock style="border-top:2px solid var(--cp-gold,#C89B3C);padding-top:10px;"><?= csrf_field() ?><input type="hidden" name="action" value="crm_satq_save"><input type="hidden" name="active" value="1"><input type="hidden" name="alert" value="1">
    <h3 style="margin:0 0 6px;">+ <?= tt('crm.sq_new') ?></h3>
    <div class="form-grid">
      <label class="span2"><?= tt('crm.sq_en') ?><input name="text_en" maxlength="300" required></label>
      <label><?= tt('crm.sq_el') ?><input name="text_el" maxlength="300"></label>
      <label><?= tt('crm.sq_it') ?><input name="text_it" maxlength="300"></label>
      <label><?= tt('crm.sq_type') ?><select name="qtype" data-nosearch><?= $tyOpt('rate5') ?></select></label>
      <label><?= tt('crm.sq_scope') ?><select name="scope" data-nosearch><?= $scOpt('all') ?></select></label>
    </div>
    <div class="btn-row" style="margin-top:6px;"><button class="btn btn--gold btn--sm" type="submit"><?= tt('crm.sq_add') ?></button></div>
  </form>
  </details>
</div>
<?php endif; ?>

<form method="get" action="index.php" class="fltbar" style="grid-template-columns: 1.4fr 1fr 1fr 1fr 1fr auto;">
  <input type="hidden" name="p" value="crm"><input type="hidden" name="tab" value="satisfaction">
  <div class="field"><label><?= tt('pr.search') ?></label><input name="q" value="<?= e($f['q']) ?>" placeholder="<?= tt('crm.sat_search_ph') ?>"></div>
  <div class="field"><label><?= tt('th.status') ?></label><select name="state" data-nosearch><option value=""><?= tt('flt.all') ?></option><?php foreach (['draft', 'sent', 'answered', 'expired'] as $s_): ?><option value="<?= $s_ ?>"<?= $sel($f['state'], $s_) ?>><?= tt('crm.sat_s_' . $s_) ?></option><?php endforeach; ?><option value="low"<?= $sel($f['state'], 'low') ?>><?= tt('crm.sat_f_low') ?></option><option value="todo"<?= $sel($f['state'], 'todo') ?>><?= tt('crm.sat_k_low') ?></option></select></div>
  <div class="field"><label><?= tt('crm.f_company') ?></label><select name="company"><option value=""><?= tt('flt.any') ?></option><?php foreach ($companies as $c): ?><option value="<?= (int)$c['id'] ?>"<?= $sel($f['company'], $c['id']) ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
  <div class="field"><label><?= tt('crm.sat_asked_by') ?></label><select name="user"><option value=""><?= tt('flt.any') ?></option><?php foreach ($staffList as $x): ?><option value="<?= (int)$x['id'] ?>"<?= $sel($f['user'], $x['id']) ?>><?= e($x['name']) ?></option><?php endforeach; ?></select></div>
  <div class="field"><label><?= tt('crm.tg_year') ?></label><select name="year" data-nosearch><option value=""><?= tt('flt.any') ?></option><?php for ($y_ = (int) date('Y'); $y_ >= (int) date('Y') - 3; $y_--): ?><option value="<?= $y_ ?>"<?= $sel($f['year'], $y_) ?>><?= $y_ ?></option><?php endfor; ?></select></div>
  <div class="btn-row"><button class="btn btn--navy" type="submit"><?= tt('btn.filter') ?></button><a class="btn btn--ghost" href="<?= url('crm', ['tab' => 'satisfaction']) ?>"><?= tt('btn.clear') ?></a></div>
</form>
<?php $pg = max(1, (int)($_GET['page'] ?? 1)); $total = crm_sat_count($f); $rows = crm_sat_list($f, CRM_PER_PAGE, ($pg - 1) * CRM_PER_PAGE); ?>
<div class="card">
  <h2><?= tt('crm.sat_list') ?> <span class="count"><?= $total ?></span></h2>
  <?php if (!$rows): ?><div class="empty"><?= tt('crm.sat_none') ?></div><?php else: ?>
  <div class="table-scroll"><table class="tbl tbl--wrap" data-nosort><thead><tr><th><?= tt('crm.a_person') ?></th><th><?= tt('crm.f_company') ?></th><th><?= tt('crm.sat_about') ?></th><th><?= tt('th.date') ?></th><th class="num"><?= tt('crm.sat_k_avg') ?></th><th class="num"><?= tt('crm.sat_c_nps') ?></th><th><?= tt('th.status') ?></th></tr></thead><tbody>
  <?php foreach ($rows as $r): $sc = crm_sat_score($r); ?><tr>
    <td><a href="<?= url('crm', $keep + ['id' => (int)$r['id']]) ?>#sat-one"><b><?= e((string)$r['to_name']) ?></b></a><br><span class="hint"><?= e((string)$r['to_email']) ?></span></td>
    <td><?= $r['company_id'] ? '<a href="' . url('crm_account', ['id' => (int)$r['company_id']]) . '#acc-sat">' . e((string)$r['company_name']) . '</a>' : '—' ?><?= $r['vessel'] ? '<br><span class="hint">⚓ ' . e((string)$r['vessel']) . '</span>' : '' ?></td>
    <td><?= tt('crm.sat_kind_' . $r['kind']) ?><?= $r['report_no'] ? '<br><span class="hint mono">' . e((string)$r['report_no']) . '</span>' : ($r['project_code'] ? '<br><span class="hint mono">' . e((string)$r['project_code']) . '</span>' : '') ?></td>
    <td class="date"><?= e(fmt_date(substr((string)($r['answered_at'] ?: $r['created_at']), 0, 10))) ?><br><span class="hint"><?= e((string)$r['by_name']) ?></span></td>
    <td class="num"><?= $r['answered_at'] ? crm_sat_score_pill($sc) : '—' ?></td><td class="num"><?= $r['nps'] === null ? '—' : (int)$r['nps'] ?></td>
    <td><?= crm_sat_pill($r) ?><?= $r['answered_at'] && crm_sat_low($r) && !$r['reviewed_at'] ? ' ' . pill('bad', t('crm.sat_todo')) : '' ?><?= !empty($r['contact_me']) ? '<br>' . pill('bad', t('crm.sat_contact_me')) : '' ?></td>
  </tr><?php endforeach; ?></tbody></table></div>
  <?= pager_html('crm', $pg, $total, CRM_PER_PAGE, $keep) ?>
  <?php endif; ?>
  <p class="hint"><?= tt('crm.sat_list_hint2') ?></p>
</div>
