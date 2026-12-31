<?php /* GAS-CP-R97-398 — Wishes to contacts: the celebrations with who sends what, the message to read and send, and the templates. R97-459: selection of the list → one draft each; language and tone fill the message at once. */
require __DIR__ . '/_layout.php'; require_staff();
if (!function_exists('grt_can') || !grt_has() || !(grt_can() || grt_admin())) { http_response_code(403); layout_head(t('grt.title'), 'contacts'); echo '<h1>' . tt(function_exists('grt_has') && !grt_has() ? 'erg.tw_need' : 'err.noaccess') . '</h1>'; layout_foot(); return; }
$tab = ($_GET['tab'] ?? '') === 'tpl' && grt_admin() ? 'tpl' : 'list'; $cid = (int)($_GET['id'] ?? 0); $kind = in_array($_GET['kind'] ?? '', GRT_KINDS, true) ? (string)$_GET['kind'] : 'nameday'; $self = url('greetings');
$me = (int)current_user()['id']; layout_head(t('grt.title'), 'greetings'); ?>
<?php if (!empty($_SESSION['grt_link'])): $gl_ = (string)$_SESSION['grt_link']; unset($_SESSION['grt_link']); ?><div class="flash flash--good"><a href="<?= e($gl_) ?>" target="_blank" rel="noopener noreferrer"><?= tt('em.odraft_open') ?> ›</a></div><?php endif; ?>
<div class="page-head"><div><div class="eyebrow"><a href="<?= url('contacts') ?>"><?= tt('nav.contacts') ?></a></div><h1>🎉 <?= tt('grt.title') ?></h1><p class="lede"><?= tt('grt.lede') ?></p></div>
  <div class="btn-row"><?php if (grt_admin()): ?><a class="btn btn--ghost" href="<?= url('greetings', $tab === 'tpl' ? [] : ['tab' => 'tpl']) ?>"><?= $tab === 'tpl' ? '‹ ' . tt('grt.title') : '⚙ ' . tt('grt.tpl_title') ?></a><?php endif; ?></div></div>
<?php if ($tab === 'tpl'): $T = grt_templates(); $staffAll = all("SELECT id, full_name FROM customer_users WHERE is_active = 1 AND role IN ('staff','admin') ORDER BY full_name"); $as = grt_assistants(); $def = grt_default_owner(); ?>
<form method="post" action="<?= $self ?>" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="grt_tpl_save">
<div class="card"><h2>👥 <?= tt('grt.who_title') ?></h2><p class="hint"><?= tt('grt.who_lede') ?></p>
  <div class="form-grid">
    <div class="field"><label><?= tt('grt.assistants') ?></label><div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(190px,1fr));gap:4px 14px;"><?php foreach ($staffAll as $s_): ?><label class="chk" style="display:flex;align-items:center;gap:8px;margin:0;font-weight:500;"><input type="checkbox" style="width:auto;margin:0;" name="assistants[]" value="<?= (int)$s_['id'] ?>"<?= in_array((int)$s_['id'], $as, true) ? ' checked' : '' ?>> <?= e($s_['full_name']) ?></label><?php endforeach; ?></div></div>
    <div class="field"><label><?= tt('grt.default_owner') ?></label><select name="default_owner"><option value="0">—</option><?php foreach ($staffAll as $s_): ?><option value="<?= (int)$s_['id'] ?>"<?= $def === (int)$s_['id'] ? ' selected' : '' ?>><?= e($s_['full_name']) ?></option><?php endforeach; ?></select><span class="hint"><?= tt('grt.default_owner_hint') ?></span></div>
  </div></div>
<div class="card"><h2>✉ <?= tt('grt.tpl_title') ?></h2><p class="hint"><?= tt('grt.tpl_lede') ?></p>
  <?php $tn = 0; foreach (GRT_LANGS as $l => $ln): ?><h3 style="margin-top:16px;"><?= e($ln) ?></h3><div class="form-grid"><?php foreach (GRT_KINDS as $k): foreach (GRT_TONES as $tone): $tn++; ?>
    <div class="field"><label>Template <?= $tn ?> — <?= tt('ct.' . $k) ?> · <?= tt('grt.tone_' . $tone) ?></label><input name="s[<?= $l ?>][<?= $k ?>][<?= $tone ?>]" maxlength="150" value="<?= e($T[$l][$k][$tone][0]) ?>"><textarea name="b[<?= $l ?>][<?= $k ?>][<?= $tone ?>]" rows="7" maxlength="2000" data-plain style="margin-top:6px;"><?= e($T[$l][$k][$tone][1]) ?></textarea></div>
  <?php endforeach; endforeach; ?></div><?php endforeach; ?>
  <div class="btn-row" style="margin-top:12px;"><button class="btn" type="submit"><?= tt('btn.save') ?></button><span class="hint"><?= tt('grt.tpl_reset') ?></span></div></div>
</form>
<?php elseif ($cid && ($c = ct_load($cid))): /* ---- the message ---- */
  $r = grt_route($c); $oc = grt_occasion($c, $kind); $sent = $oc ? (grt_sent_map([$cid])[$cid . ':' . $kind . ':' . $oc['yr']] ?? null) : null;
  $lang = isset(GRT_LANGS[$_GET['lang'] ?? '']) ? (string)$_GET['lang'] : grt_lang($c); $tone = in_array($_GET['tone'] ?? '', GRT_TONES, true) ? (string)$_GET['tone'] : (in_array($c['greet_tone'] ?? '', GRT_TONES, true) ? (string)$c['greet_tone'] : 'friendly');
  $as = isset($_GET['as']) ? mb_substr(trim((string)$_GET['as']), 0, 60) : grt_address_as($c, $lang); $queue = !empty($_GET['queue']); $left = $queue ? count(grt_queue()) : 0; ?>
<div class="card" style="max-width:860px;">
  <h2><?= $kind === 'birthday' ? '🎂' : '🎉' ?> <?= e($c['full_name']) ?> <span class="hint" style="font-weight:400;">— <?= tt('ct.' . $kind) ?><?= $oc ? ' · ' . e(fmt_date($oc['date'])) : '' ?><?= ($c['customer_name'] ?: $c['company_name']) ? ' · ' . e((string)($c['customer_name'] ?: $c['company_name'])) : '' ?></span></h2>
  <?php if ($queue && $left): ?><p class="hint"><?= e(t('grt.queue_left', ['n' => $left])) ?></p><?php endif; ?>
  <?php if ($sent): ?><p><?= pill('green', '✓ ' . t('grt.sent_by', ['n' => (string)$sent['from_name'], 'd' => fmt_datetime($sent['sent_at'])])) ?><?= (int)$sent['user_id'] !== (int)$sent['from_user_id'] ? ' <span class="hint">' . e(t('grt.note_by', ['n' => (string)$sent['user_name']])) . '</span>' : '' ?></p><p class="hint"><?= e((string)$sent['subject']) ?></p>
  <?php elseif (!$oc): ?><p class="hint"><?= tt('grt.e_no_occasion') ?></p>
  <?php elseif (!$r['ok']): ?><p><?= pill('gold', t('grt.why_' . $r['why'], ['n' => (string)($r['from']['full_name'] ?? '')])) ?></p>
  <?php else: [$subj, $body] = grt_text($lang, $kind, $tone, $as, (string)$r['from']['full_name']); ?>
  <form method="get" action="index.php" class="fltbar" style="grid-template-columns: 1fr 1fr 1fr auto; align-items:end; margin-bottom:12px;"><input type="hidden" name="p" value="greetings"><input type="hidden" name="id" value="<?= $cid ?>"><input type="hidden" name="kind" value="<?= e($kind) ?>"><?php if ($queue): ?><input type="hidden" name="queue" value="1"><?php endif; ?>
    <div class="field"><label><?= tt('grt.lang') ?></label><select name="lang" data-nosearch data-grt-refill="lang"><?php foreach (GRT_LANGS as $l => $ln): ?><option value="<?= $l ?>"<?= $l === $lang ? ' selected' : '' ?>><?= e($ln) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label><?= tt('grt.tone') ?></label><select name="tone" data-nosearch data-grt-refill="tone"><?php foreach (GRT_TONES as $t_): ?><option value="<?= $t_ ?>"<?= $t_ === $tone ? ' selected' : '' ?>><?= tt('grt.tone_' . $t_) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label><?= tt('grt.address_as') ?></label><input name="as" maxlength="60" value="<?= e($as) ?>"></div>
    <div class="fltbar-actions"><button class="btn btn--ghost btn--sm" type="submit">↻ <?= tt('grt.refill') ?></button></div></form>
  <p class="hint" style="margin:-4px 0 12px;"><?= tt('grt.refill_hint') ?></p>
  <?php /* R97-459: choosing a language or a tone fills the message again at once — before, nothing changed until «Fill again» was pressed, so the tone seemed not to work.
           On a change of language the form of address goes back to the proposal of that language, unless the person wrote another one. */ ?>
  <script nonce="<?= csp_nonce() ?>">document.querySelectorAll('[data-grt-refill]').forEach(function (s) { s.addEventListener('change', function () { var a = s.form.querySelector('input[name=as]'); if (a && s.getAttribute('data-grt-refill') === 'lang' && a.value === a.defaultValue) a.disabled = true; s.form.submit(); }); });</script>
  <form method="post" action="<?= $self ?>" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="grt_send"><input type="hidden" name="id" value="<?= $cid ?>"><input type="hidden" name="kind" value="<?= e($kind) ?>"><input type="hidden" name="lang" value="<?= e($lang) ?>"><input type="hidden" name="tone" value="<?= e($tone) ?>"><input type="hidden" name="address_as" value="<?= e($as) ?>"><?php if ($queue): ?><input type="hidden" name="queue" value="1"><?php endif; ?>
    <p style="margin:0 0 8px;"><span class="hint" style="display:inline;"><?= tt('grt.from') ?></span> <b><?= e((string)$r['from']['full_name']) ?></b> <span class="hint" style="display:inline;">&lt;<?= e((string)$r['from']['email']) ?>&gt;</span><?= $r['behalf'] ? ' ' . pill('navy', t('grt.behalf')) : '' ?> &nbsp; <span class="hint" style="display:inline;"><?= tt('grt.to') ?></span> <b><?= e((string)$c['email']) ?></b></p>
    <div class="field"><label><?= tt('em.subject') ?></label><input name="subject" maxlength="200" value="<?= e($subj) ?>" required></div>
    <div class="field"><label><?= tt('grt.message') ?></label><textarea name="body" rows="11" maxlength="4000" data-plain required><?= e($body) ?></textarea><span class="hint"><?= tt('grt.message_hint') ?></span></div>
    <div class="btn-row" style="margin-top:10px;"><button class="btn btn--gold" type="submit">✉ <?= tt('grt.send') ?></button><?php if ($queue): $nx = array_values(array_filter(grt_queue(), fn($x) => !((int)$x['c']['id'] === $cid && $x['kind'] === $kind))); if ($nx): ?><a class="btn btn--ghost" href="<?= url('greetings', ['id' => (int)$nx[0]['c']['id'], 'kind' => $nx[0]['kind'], 'queue' => 1]) ?>"><?= tt('grt.skip') ?> ›</a><?php endif; endif; ?><a class="btn btn--ghost" href="<?= $self ?>"><?= tt('btn.cancel') ?></a></div>
  </form>
  <?php endif; ?>
</div>
<?php else: /* ---- the list ---- */
  $scope = in_array($_GET['who'] ?? '', ['mine', 'all'], true) ? (string)$_GET['who'] : 'all'; $st = in_array($_GET['st'] ?? '', ['open', 'sent'], true) ? (string)$_GET['st'] : ''; $days = (int)($_GET['days'] ?? 30); if (!in_array($days, [7, 30, 45], true)) $days = 30;
  $rows = []; $ids = [];
  foreach (all('SELECT ct.*, c.name AS customer_name, ou.full_name AS owner_name FROM contacts ct LEFT JOIN customers c ON c.id = ct.customer_id LEFT JOIN customer_users ou ON ou.id = ct.owner_id WHERE ct.is_active = 1' . ct_lock_sql('ct') . ' AND (ct.birthday IS NOT NULL OR ct.nameday_md IS NOT NULL)') as $c) foreach (GRT_KINDS as $k) { $oc = grt_occasion($c, $k); if ($oc && $oc['days'] <= $days && $oc['days'] >= -3) { $rows[] = ['c' => $c, 'kind' => $k] + $oc; $ids[(int)$c['id']] = 1; } }
  $sentMap = grt_sent_map(array_keys($ids)); $def = grt_default_owner();
  foreach ($rows as &$x) { $x['sent'] = $sentMap[(int)$x['c']['id'] . ':' . $x['kind'] . ':' . $x['yr']] ?? null; $x['route'] = $x['sent'] ? null : grt_route($x['c']); } unset($x);
  if ($scope === 'mine') $rows = array_values(array_filter($rows, fn($x) => (int)$x['c']['owner_id'] === $me || (!(int)$x['c']['owner_id'] && $def === $me)));
  if ($st === 'open') $rows = array_values(array_filter($rows, fn($x) => !$x['sent'])); elseif ($st === 'sent') $rows = array_values(array_filter($rows, fn($x) => $x['sent']));
  usort($rows, fn($a, $b) => [$a['days'], $a['c']['full_name']] <=> [$b['days'], $b['c']['full_name']]);
  $queue = grt_queue(); $keep = array_filter(['who' => $scope === 'all' ? '' : $scope, 'st' => $st, 'days' => $days === 30 ? '' : $days]); [$page, $bar] = page_list($rows, 'greetings', $keep); ?>
<div class="card">
  <?php if (!grt_send_on()): ?><p><?= pill('bad', t('grt.why_send_off')) ?></p><?php endif; ?>
  <form method="get" action="index.php" class="fltbar" style="grid-template-columns: repeat(3, minmax(150px, 220px)) auto 1fr; align-items:end;"><input type="hidden" name="p" value="greetings">
    <div class="field"><label><?= tt('grt.f_who') ?></label><select name="who" data-nosearch><option value="all"><?= tt('grt.f_all') ?></option><option value="mine"<?= $scope === 'mine' ? ' selected' : '' ?>><?= tt('grt.f_mine') ?></option></select></div>
    <div class="field"><label><?= tt('th.status') ?></label><select name="st" data-nosearch><option value=""><?= tt('grt.f_any') ?></option><option value="open"<?= $st === 'open' ? ' selected' : '' ?>><?= tt('grt.f_open') ?></option><option value="sent"<?= $st === 'sent' ? ' selected' : '' ?>><?= tt('grt.f_sent') ?></option></select></div>
    <div class="field"><label><?= tt('grt.f_days') ?></label><select name="days" data-nosearch><?php foreach ([7, 30, 45] as $d_): ?><option value="<?= $d_ ?>"<?= $days === $d_ ? ' selected' : '' ?>><?= e(t('cel.next_days', ['n' => $d_])) ?></option><?php endforeach; ?></select></div>
    <div class="fltbar-actions"><button class="btn btn--sm" type="submit"><?= tt('btn.apply') ?></button></div>
    <div class="fltbar-actions" style="justify-self:end;"><?php if ($queue): ?><a class="btn btn--gold" href="<?= url('greetings', ['id' => (int)$queue[0]['c']['id'], 'kind' => $queue[0]['kind'], 'queue' => 1]) ?>">✉ <?= e(t('grt.prepare_all', ['n' => count($queue)])) ?></a><?php endif; ?></div></form>
  <h2 style="margin-top:14px;">Table 1 — <?= tt('grt.t_list') ?> <span class="count"><?= count($rows) ?></span></h2>
  <?php if (!$rows): ?><p class="hint"><?= tt('ct.none_upcoming') ?></p><?php else: ?>
  <?php $canSel = (bool) array_filter($page, fn($x) => !$x['sent'] && $x['route']['ok']); if ($canSel): /* R97-459: the ticked contacts, one personal draft each */ ?>
  <form method="post" action="<?= $self ?>" id="grtbulk" class="fltbar" style="grid-template-columns: minmax(170px, 260px) minmax(170px, 260px) auto 1fr; align-items:end; margin:8px 0 10px;" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="grt_bulk"><input type="hidden" name="who" value="<?= e($scope) ?>"><input type="hidden" name="st" value="<?= e($st) ?>"><input type="hidden" name="days" value="<?= $days ?>">
    <div class="field"><label><?= tt('grt.lang') ?></label><select name="lang" data-nosearch><option value=""><?= tt('grt.bulk_lang_auto') ?></option><?php foreach (GRT_LANGS as $l => $ln): ?><option value="<?= $l ?>"><?= e($ln) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label><?= tt('grt.tone') ?></label><select name="tone" data-nosearch><option value=""><?= tt('grt.bulk_tone_last') ?></option><?php foreach (GRT_TONES as $t_): ?><option value="<?= $t_ ?>"><?= tt('grt.tone_' . $t_) ?></option><?php endforeach; ?></select></div>
    <div class="fltbar-actions"><button class="btn btn--gold" type="submit">✉ <?= tt('grt.bulk_btn') ?> <span data-grt-n></span></button></div>
    <p class="hint" style="grid-column:1 / -1; margin:0;"><?= e(t('grt.bulk_hint', ['h' => EM_SEND_PER_HOUR, 'd' => GRT_PER_DAY])) ?></p></form>
  <script nonce="<?= csp_nonce() ?>">(function () { var n = document.querySelector('[data-grt-n]'); function c() { var k = document.querySelectorAll('input[name="items[]"]:checked').length; n.textContent = k ? '(' + k + ')' : ''; } document.addEventListener('change', function (e) { if (e.target.matches && e.target.matches('input[name="items[]"], input[data-check-all]')) setTimeout(c, 0); }); })();</script>
  <?php endif; ?>
  <div class="table-scroll"><table class="tbl"><thead><tr><th style="width:1%;"><?php if ($canSel): ?><input type="checkbox" data-check-all="items[]" title="<?= tt('grt.sel_all') ?>" aria-label="<?= tt('grt.sel_all') ?>"><?php endif; ?></th><th><?= tt('grt.th_when') ?></th><th><?= tt('grt.th_contact') ?></th><th><?= tt('grt.th_occasion') ?></th><th><?= tt('grt.th_owner') ?></th><th><?= tt('th.status') ?></th><th></th></tr></thead><tbody>
  <?php foreach ($page as $x): $c = $x['c']; $r = $x['route']; ?><tr<?= $x['days'] === 0 && !$x['sent'] ? ' style="background:#FFFBEA;"' : '' ?>>
    <td><?php if (!$x['sent'] && $r['ok']): ?><input type="checkbox" form="grtbulk" name="items[]" value="<?= (int)$c['id'] ?>:<?= e($x['kind']) ?>" aria-label="<?= e($c['full_name']) ?>"><?php endif; ?></td>
    <td style="white-space:nowrap;" data-sort="<?= e($x['date']) ?>"><?= $x['days'] === 0 ? '<b>' . tt('dash.today') . '</b>' : ($x['days'] < 0 ? e(t('grt.days_ago', ['n' => -$x['days']])) : e(t('ct.in_days', ['n' => $x['days']]))) ?><br><span class="hint"><?= e(fmt_date($x['date'])) ?></span></td>
    <td><a href="<?= url('contact', ['id' => (int)$c['id']]) ?>"><b><?= e($c['full_name']) ?></b></a><?= ($c['customer_name'] ?: $c['company']) ? '<br><span class="hint">' . e((string)($c['customer_name'] ?: $c['company'])) . '</span>' : '' ?></td>
    <td><?= $x['kind'] === 'birthday' ? '🎂 ' . tt('ct.birthday') : '🎉 ' . tt('ct.nameday') ?></td>
    <td><?= $c['owner_name'] ? e((string)$c['owner_name']) : '<span class="hint">' . tt('grt.no_owner') . '</span>' ?></td>
    <td><?php if ($x['sent']): ?><?= pill('green', '✓ ' . t('grt.sent_by', ['n' => (string)$x['sent']['from_name'], 'd' => fmt_date(substr((string)$x['sent']['sent_at'], 0, 10))])) ?><?php elseif (!$r['ok']): ?><?= pill($r['why'] === 'no_greet' ? 'mute' : 'gold', t('grt.why_' . $r['why'], ['n' => (string)($r['from']['full_name'] ?? '')])) ?><?php else: ?><?= pill('navy', t('grt.to_send')) ?><?php endif; ?></td>
    <td class="num"><?php if ($x['sent']): ?><form method="post" action="<?= $self ?>" style="display:inline;" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="grt_redo"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><input type="hidden" name="kind" value="<?= e($x['kind']) ?>"><button class="btn btn--sm btn--ghost" type="submit" title="<?= tt('grt.redo_hint') ?>">↻ <?= tt('grt.redo') ?></button></form><?php elseif ($r['ok']): ?><a class="btn btn--sm<?= $x['days'] <= 0 ? ' btn--gold' : ' btn--ghost' ?>" href="<?= url('greetings', ['id' => (int)$c['id'], 'kind' => $x['kind']]) ?>">✉ <?= tt('grt.send_btn') ?></a><?php endif; ?></td></tr><?php endforeach; ?>
  </tbody></table></div><?= $bar ?>
  <?php endif; ?>
  <p class="hint" style="margin-top:10px;"><?= tt('grt.foot') ?></p>
</div>
<?php endif; layout_foot(); ?>
