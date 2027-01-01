<?php
/** New / edit contact.                                          GAS-CP-R17-001
 *   ?p=contact_edit[&customer=ID][&vessel=ID]   new      ?p=contact_edit&id=ID   edit */
require __DIR__ . '/_layout.php';
$u = require_staff();
if (!ct_has()) redirect('contacts');
$id = (int)($_GET['id'] ?? 0);
$c = $id ? ct_load($id) : null;
if ($id && !$c) { http_response_code(404); exit(t('err.notfound')); }
$customers = all('SELECT id, name FROM customers WHERE is_active = 1 ORDER BY name');
$co = co_has(); $companies = $co ? co_all() : [];
$curCo = $c ? (int)($c['company_id'] ?? 0) : (int)($_GET['company'] ?? 0);
$curCh = $c ? array_filter(explode(',', (string)($c['channels'] ?? ''))) : ['email'];
$curSub = $c ? array_filter(explode(',', (string)($c['subscriptions'] ?? ''))) : array_keys(ct_subscriptions());   // R97-042: a new contact starts on all four lists
$vessels = all('SELECT v.id, v.name, v.customer_id, cu.name AS customer FROM vessels v LEFT JOIN customers cu ON cu.id = v.customer_id ORDER BY cu.name, v.name');
$people = all("SELECT id, full_name, email FROM customer_users WHERE role = 'customer' AND is_active = 1 ORDER BY full_name");
$links = []; foreach ($c['vessels'] ?? [] as $v) $links[(int)$v['vessel_id']] = $v;
if (!$c && ($pv = (int)($_GET['vessel'] ?? 0))) $links[$pv] = ['role' => '', 'is_primary' => 1];
$curCustomer = $c ? (int)$c['customer_id'] : (int)($_GET['customer'] ?? 0);
if (!$c && $curCustomer === 0 && $links) foreach ($vessels as $v) if (isset($links[(int)$v['id']])) { $curCustomer = (int)$v['customer_id']; break; }
$v = fn(string $k, $d = '') => e((string)($c[$k] ?? $d));
$sel = fn($a, $b) => (string)$a === (string)$b ? ' selected' : '';
$title = $c ? t('ct.edit') . ' — ' . $c['full_name'] : t('ct.new');
$ctClosed = $c && !empty($c['is_locked']) && function_exists('su_gate');   // R97-410
layout_head($ctClosed && !su_open('ctp') ? t('ct.lock_label') : $title, 'contacts');
if ($ctClosed) { if (!su_gate('ctp', 'contact_edit:' . $id)) { layout_foot(); return; } echo su_bar('ctp'); }
?>
<p class="eyebrow"><a href="<?= url('contacts') ?>"><?= tt('ct.title') ?></a></p>
<h1><?= e($title) ?></h1>
<p class="lede"><?= tt('ct.lede_form') ?></p>
<form method="post" action="<?= url('contact_edit', $id ? ['id' => $id] : []) ?>" data-lock>
  <?= csrf_field() ?><input type="hidden" name="action" value="ct_save"><input type="hidden" name="id" value="<?= $id ?>">
  <div class="cols ct-cols">
  <div>
    <div class="card">
      <h2><?= tt('ct.details') ?></h2>
      <div class="grid grid-2">
        <div class="field"><label for="full_name"><?= tt('au.name') ?> *</label><input id="full_name" name="full_name" required maxlength="120" value="<?= $v('full_name') ?>"></div>
        <div class="field"><label for="position"><?= tt('ct.position') ?></label><input id="position" name="position" maxlength="120" value="<?= $v('position') ?>" placeholder="<?= tt('ct.position_ph') ?>"></div>
        <div class="field"><label for="customer_id"><?= tt('rp.customer') ?></label><select id="customer_id" name="customer_id"><option value=""><?= tt('ct.no_customer') ?></option><?php foreach ($customers as $cu): ?><option value="<?= $cu['id'] ?>"<?= $sel($cu['id'], $curCustomer) ?>><?= e($cu['name']) ?></option><?php endforeach; ?></select><p class="hint"><?= tt('ct.customer_hint') ?></p></div>
        <?php if ($co): ?><div class="field"><label for="company_id"><?= tt('co.one') ?></label><select id="company_id" name="company_id"><option value=""><?= tt('co.none_sel') ?></option><?php foreach ($companies as $cc): ?><option value="<?= $cc['id'] ?>" data-cid="<?= (int)$cc['customer_id'] ?>"<?= $sel($cc['id'], $curCo) ?>><?= e($cc['name'] . ' · ' . (co_kinds()[$cc['kind']] ?? $cc['kind'])) ?></option><?php endforeach; ?><?php if (ct_manage()): ?><option value="new">+ <?= tt('org.new_inline') ?></option><?php endif; ?></select>
        <?php if (cc_has()): $mine = $c ? array_map(fn($x) => (int)$x['id'], array_filter(ct_companies((int)$c['id']), fn($x) => !$x['is_primary'])) : []; ?><div class="field" style="margin-top:6px;"><label for="other_companies"><?= tt('ct.other_orgs') ?></label><select id="other_companies" name="other_companies[]" multiple size="4"><?php foreach ($companies as $cc): ?><option value="<?= $cc['id'] ?>"<?= in_array((int)$cc['id'], $mine, true) ? ' selected' : '' ?>><?= e($cc['name']) ?></option><?php endforeach; ?></select><p class="hint"><?= tt('ct.other_orgs_h') ?></p></div><?php endif; ?>
        <div id="co-new" hidden style="display:flex; gap:6px; margin-top:6px;" title="<?= tt('org.co_new_hint') ?>"><input name="new_company" maxlength="160" placeholder="<?= tt('co.one') ?>" style="flex:2;"><select name="new_company_kind" data-nosearch style="flex:1;"><?php foreach (co_kinds() as $k => $lab): ?><option value="<?= $k ?>"<?= $k === 'owner' ? ' selected' : '' ?>><?= e($lab) ?></option><?php endforeach; ?></select></div><p class="hint"><?= tt('co.pick_hint') ?><?php if (is_cp_admin()): ?> <a href="<?= url('companies') ?>#form"><?= tt('co.new') ?> →</a><?php endif; ?></p></div>
        <?php else: ?><div class="field"><label for="company"><?= tt('ct.company') ?></label><input id="company" name="company" maxlength="160" value="<?= $v('company') ?>" placeholder="<?= tt('ct.company_ph') ?>"></div><?php endif; ?>
        <div class="field"><label for="category"><?= tt('ct.category') ?></label><select id="category" name="category"><?php foreach (ct_categories() as $k => $lab): ?><option value="<?= $k ?>"<?= $sel($k, $c['category'] ?? 'other') ?>><?= e($lab) ?></option><?php endforeach; ?></select><?php if (ct_cats_has()): ?><p class="hint"><?= tt('ct.cat_main_hint') ?></p><?php endif; ?></div>
        <div class="field"><label for="user_id"><?= tt('ct.portal_account') ?></label><select id="user_id" name="user_id"><option value="">—</option><?php foreach ($people as $p): ?><option value="<?= $p['id'] ?>"<?= $sel($p['id'], $c['user_id'] ?? 0) ?>><?= e($p['full_name'] . ' · ' . $p['email']) ?></option><?php endforeach; ?></select><p class="hint"><?= tt('ct.account_hint') ?></p></div>
        <?php if (ct_cats_has()): $ctMore_ = $c ? array_slice(ct_cats_of($c), 1) : []; /* R97-468 */ ?><div class="field field--full" id="ct-cats"><label><?= tt('ct.cats_more') ?></label><input type="hidden" name="cats_form" value="1"><div class="ct-cats-grid"><?php foreach (ct_categories() as $k => $lab): if ($k === 'other') continue; ?><label class="chk" style="margin:0;"><input type="checkbox" name="categories[]" value="<?= $k ?>"<?= in_array($k, $ctMore_, true) ? ' checked' : '' ?>> <?= e($lab) ?></label><?php endforeach; ?></div><p class="hint" style="margin:4px 0 0;"><?= tt('ct.cats_more_hint') ?></p></div><?php endif; ?>
      </div>
      <div class="grid grid-3">
        <div class="field"><label for="email"><?= tt('au.email') ?></label><input id="email" name="email" type="email" maxlength="190" value="<?= $v('email') ?>"></div>
        <div class="field"><label for="mobile"><?= tt('ct.mobile') ?></label><input id="mobile" name="mobile" maxlength="60" value="<?= $v('mobile') ?>"></div>
        <?php if (function_exists('nl_tr_has') && nl_tr_has()): ?><div class="field"><label for="nl_lang"><?= tt('ct.nl_lang') ?></label><select id="nl_lang" name="nl_lang" data-nosearch><option value=""><?= tt('ct.nl_lang_none') ?></option><?php foreach (NL_LANGS as $lk => $ln): ?><option value="<?= $lk ?>"<?= (string)($c['nl_lang'] ?? '') === $lk ? ' selected' : '' ?>><?= e($ln) ?></option><?php endforeach; ?></select><p class="hint"><?= tt('ct.nl_lang_hint') ?></p></div><?php endif; ?>
        <div class="field"><label for="phone"><?= tt('ct.phone') ?></label><input id="phone" name="phone" maxlength="60" value="<?= $v('phone') ?>"></div>
      </div>
      <?php if (function_exists('ctp_has') && ctp_has()): /* R97-463: further e-mail addresses, mobiles and land phones */
        $pts_ = $id ? ctp_of($id) : ['email' => [], 'mobile' => [], 'phone' => []]; $ptAll_ = array_merge($pts_['email'], $pts_['mobile'], $pts_['phone']);
        $ptK_ = ['email' => t('au.email'), 'mobile' => t('ct.mobile'), 'phone' => t('ct.phone')];
        $nlTo_ = ''; $wiTo_ = ''; foreach ($pts_['email'] as $pr_) { if (!empty($pr_['use_nl'])) $nlTo_ = (string)$pr_['value']; if (!empty($pr_['use_wish'])) $wiTo_ = (string)$pr_['value']; }
        $ptRow_ = function (string $k, string $val, string $lab) use ($ptK_): string { $o = '<div class="ctp-row"><select name="pt_kind[]" data-nosearch aria-label="' . e(t('ctp.kind')) . '">'; foreach ($ptK_ as $kk => $kl) $o .= '<option value="' . $kk . '"' . ($kk === $k ? ' selected' : '') . '>' . e($kl) . '</option>';
            return $o . '</select><input name="pt_value[]" maxlength="190" value="' . e($val) . '" placeholder="' . e(t('ctp.value_ph')) . '" aria-label="' . e(t('ctp.value')) . '"><input name="pt_label[]" maxlength="40" value="' . e($lab) . '" placeholder="' . e(t('ctp.label_ph')) . '" aria-label="' . e(t('ctp.label')) . '"><button class="btn btn--ghost btn--sm ctp-del" type="button" title="' . e(t('btn.delete')) . '">✕</button></div>'; }; ?>
      <div class="ctp" id="ctp"><input type="hidden" name="pt_form" value="1">
        <div class="ctp-head"><b><?= tt('ctp.title') ?></b><span class="hint"><?= tt('ctp.hint') ?></span></div>
        <div id="ctp-rows"><?php foreach ($ptAll_ as $pr_) echo $ptRow_((string)$pr_['kind'], (string)$pr_['value'], (string)($pr_['label'] ?? '')); ?></div>
        <div class="btn-row" style="margin:6px 0 0;"><?php foreach ($ptK_ as $kk => $kl): ?><button class="btn btn--ghost btn--sm ctp-add" type="button" data-kind="<?= $kk ?>">+ <?= e($kl) ?></button><?php endforeach; ?></div>
        <div class="grid grid-2 ctp-use" id="ctp-use" style="margin-top:10px;">
          <div class="field"><label for="nl_to"><?= tt('ctp.nl_to') ?></label><select id="nl_to" name="nl_to" data-nosearch data-cur="<?= e($nlTo_) ?>"></select></div>
          <div class="field"><label for="wish_to"><?= tt('ctp.wish_to') ?></label><select id="wish_to" name="wish_to" data-nosearch data-cur="<?= e($wiTo_) ?>"></select></div>
        </div>
        <template id="ctp-tpl"><?= $ptRow_('email', '', '') ?></template>
      </div>
      <style>.ctp{border:1px dashed var(--line,#d9dee5);border-radius:8px;padding:10px 12px;margin:0 0 14px}.ctp-head{display:flex;flex-wrap:wrap;gap:6px 12px;align-items:baseline;margin-bottom:8px}.ctp-row{display:grid;grid-template-columns:150px minmax(0,1fr) 180px 40px;gap:8px;margin-bottom:6px;align-items:center}.ctp-row input,.ctp-row select{margin:0}@media (max-width:720px){.ctp-row{grid-template-columns:1fr 1fr}.ctp-row input[name="pt_value[]"]{grid-column:1 / -1}}</style>
      <script nonce="<?= csp_nonce() ?>">(function(){ var box = document.getElementById('ctp'), rows = document.getElementById('ctp-rows'), tpl = document.getElementById('ctp-tpl'), use = document.getElementById('ctp-use'), f = box && box.closest('form'); if (!box || !rows || !tpl || !f) return;
        var first = f.elements['email'], sels = [document.getElementById('nl_to'), document.getElementById('wish_to')], FIRST = <?= json_encode(t('ctp.first'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
        function mails(){ var o = [], seen = {}; var a = (first && first.value || '').trim().toLowerCase(); if (a) { o.push(a); seen[a] = 1; } rows.querySelectorAll('.ctp-row').forEach(function(r){ if (r.querySelector('select').value !== 'email') return; var v = r.querySelector('input[name="pt_value[]"]').value.trim().toLowerCase(); if (v && !seen[v]) { seen[v] = 1; o.push(v); } }); return o; }
        function sync(){ var m = mails(); use.style.display = m.length > 1 ? '' : 'none'; sels.forEach(function(s){ var cur = (s.value || s.dataset.cur || '').toLowerCase(); s.innerHTML = ''; m.forEach(function(v, i){ var op = document.createElement('option'); op.value = i === 0 ? '' : v; op.textContent = v + (i === 0 ? ' - ' + FIRST : ''); if (i > 0 && v === cur) op.selected = true; s.appendChild(op); }); s.dataset.cur = s.value; }); }
        function wire(r){ r.querySelector('.ctp-del').addEventListener('click', function(){ r.remove(); sync(); }); r.querySelectorAll('input,select').forEach(function(x){ x.addEventListener('input', sync); x.addEventListener('change', function(){ var k = r.querySelector('select').value, i = r.querySelector('input[name="pt_value[]"]'); i.type = k === 'email' ? 'email' : 'tel'; sync(); }); }); var k = r.querySelector('select').value; r.querySelector('input[name="pt_value[]"]').type = k === 'email' ? 'email' : 'tel'; }
        rows.querySelectorAll('.ctp-row').forEach(wire); if (first) first.addEventListener('input', sync);
        box.querySelectorAll('.ctp-add').forEach(function(b){ b.addEventListener('click', function(){ var r = tpl.content.firstElementChild.cloneNode(true); r.querySelector('select').value = b.dataset.kind; rows.appendChild(r); wire(r); r.querySelector('input[name="pt_value[]"]').focus(); sync(); }); });
        sels.forEach(function(s){ s.addEventListener('change', function(){ s.dataset.cur = s.value; }); }); sync(); })();</script>
      <?php endif; ?>
      <div class="grid grid-3">
        <div class="field"><label for="birthday"><?= tt('ct.birthday') ?></label><input id="birthday" name="birthday" type="date" value="<?= $c && ct_year_known($c['birthday']) ? $v('birthday') : '' ?>"><p class="hint"><?= tt('ct.birthday_hint') ?></p></div>
        <div class="field"><label for="birthday_md"><?= tt('ct.birthday_md') ?></label><input id="birthday_md" name="birthday_md" maxlength="12" value="<?= $c && $c['birthday'] && !ct_year_known($c['birthday']) ? e(substr($c['birthday'], 8, 2) . '.' . substr($c['birthday'], 5, 2)) : '' ?>" placeholder="15.03"></div>
        <div class="field"><label for="nameday"><?= tt('ct.nameday') ?></label><input id="nameday" name="nameday" maxlength="12" value="<?= $c && $c['nameday_md'] ? e(substr($c['nameday_md'], 3, 2) . '.' . substr($c['nameday_md'], 0, 2)) : '' ?>" placeholder="06.12"><p class="hint"><?= tt('ct.nameday_hint') ?></p></div>
      </div>
      <?php if (function_exists('ctn_ai_can') && ctn_ai_can()): /* R97-464: the assistant proposes the name day by the Orthodox and the Catholic calendar */ ?>
      <div class="ctn-ai-box"><div class="btn-row" style="margin:0;"><button class="btn btn--ghost btn--sm" type="button" id="ctn-ai-btn" data-busy="<?= tt('ob.ai_busy') ?>">✨ <?= tt('ctn.btn') ?></button><span class="hint"><?= tt('ctn.hint') ?></span></div><div id="ctn-ai-out" class="is-hidden" aria-live="polite"></div></div>
      <style>.ctn-ai-box{border:1px dashed var(--line,#d9dee5);border-radius:8px;padding:10px 12px;margin:0 0 14px}#ctn-ai-out{margin-top:10px}.ctn-ai-g{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px}.ctn-ai-c{border:1px solid var(--line,#e3e7ee);border-radius:8px;padding:10px 12px;display:flex;flex-direction:column;gap:6px}.ctn-ai-c .ctn-ai-d{font-size:1.25em;font-weight:700}.ctn-ai-c .btn{align-self:flex-start;margin-top:auto}@media (max-width:720px){.ctn-ai-g{grid-template-columns:minmax(0,1fr)}}</style>
      <script nonce="<?= csp_nonce() ?>">(function(){ var b = document.getElementById('ctn-ai-btn'), o = document.getElementById('ctn-ai-out'), f = b && b.closest('form'), nd = document.getElementById('nameday'); if (!b || !o || !f || !nd) return;
        var J = <?= json_encode(['need' => t('ctn.need'), 'wait' => t('ctn.wait'), 'none' => t('ctn.none'), 'use' => t('ctn.use'), 'set' => t('ctn.set'), 'orthodox' => t('ctn.cal_orthodox'), 'catholic' => t('ctn.cal_catholic'), 'moving' => t('ctn.moving'), 'foot' => t('ctn.foot'), 'for' => t('ctn.for'), 'failed' => t('ai.failed'), 'high' => t('ctn.c_high'), 'medium' => t('ctn.c_medium'), 'low' => t('ctn.c_low')], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
        function el(t, c, x){ var e = document.createElement(t); if (c) e.className = c; if (x != null) e.textContent = x; return e; }
        function msg(t, bad){ o.innerHTML = ''; o.appendChild(el('p', bad ? 'flash flash--bad' : 'hint', t)); o.classList.remove('is-hidden'); }
        function val(n){ var i = f.elements[n]; return i && typeof i.value === 'string' ? i.value : ''; }
        b.addEventListener('click', function(){ var nm = val('full_name').trim(); if (nm.length < 2) { msg(J.need, true); if (f.elements['full_name']) f.elements['full_name'].focus(); return; }
          b.disabled = true; var lbl = b.textContent; b.textContent = '✨ ' + b.dataset.busy; msg(J.wait); var fd = new FormData(); fd.append('name', nm); fd.append('company_id', /^\d+$/.test(val('company_id')) ? val('company_id') : '0'); fd.append('customer_id', /^\d+$/.test(val('customer_id')) ? val('customer_id') : '0'); fd.append('email', val('email'));
          fetch('index.php?p=ctn_ai', {method: 'POST', body: fd, credentials: 'same-origin', headers: {'X-CSRF': <?= json_encode((string)($_SESSION['csrf'] ?? '')) ?>}}).then(function(r){ return r.json(); }).then(function(r){ b.disabled = false; b.textContent = lbl;
            if (!r || !r.ok) { msg((r && r.error) || J.failed, true); return; } o.innerHTML = '';
            if (r.first_name) o.appendChild(el('p', 'hint', J['for'].replace('{n}', r.first_name))); if (r.summary) o.appendChild(el('p', null, r.summary));
            if (!r.options || !r.options.length) { o.appendChild(el('p', 'hint', J.none)); o.classList.remove('is-hidden'); return; }
            var g = el('div', 'ctn-ai-g'); r.options.forEach(function(c){ var d = el('div', 'ctn-ai-c'), h = el('div'); h.appendChild(el('span', 'pill pill--mute', J[c.calendar] || c.calendar)); h.appendChild(document.createTextNode(' ')); h.appendChild(el('span', 'pill pill--' + (c.confidence === 'high' ? 'green' : (c.confidence === 'medium' ? 'gold' : 'mute')), J[c.confidence] || c.confidence)); if (c.moving) { h.appendChild(document.createTextNode(' ')); h.appendChild(el('span', 'pill pill--gold', J.moving)); } d.appendChild(h);
              d.appendChild(el('div', 'ctn-ai-d', c.show)); if (c.saint) d.appendChild(el('div', null, c.saint)); var t = []; if (c.moving && c.moving_rule) t.push(c.moving_rule); if (c.note) t.push(c.note); if (t.length) d.appendChild(el('p', 'hint', t.join(' · ')));
              var u = el('button', 'btn btn--gold btn--sm', J.use); u.type = 'button'; u.addEventListener('click', function(){ nd.value = c.show; nd.dispatchEvent(new Event('input', {bubbles: true})); nd.dispatchEvent(new Event('change', {bubbles: true})); var old = o.querySelector('.ctn-ai-ok'); if (old) old.remove(); var p = el('p', 'flash flash--good ctn-ai-ok', J.set.replace('{d}', c.show)); o.insertBefore(p, o.firstChild); }); d.appendChild(u); g.appendChild(d); });
            o.appendChild(g); o.appendChild(el('p', 'hint', J.foot)); o.classList.remove('is-hidden');
          }).catch(function(){ b.disabled = false; b.textContent = lbl; msg(J.failed, true); }); }); })();</script>
      <?php endif; ?>
      <?php if ($co): ?>
      <div class="grid grid-2">
        <div class="field"><label><?= tt('ct.channels') ?></label><p class="hint" style="margin:0 0 6px;"><?= tt('ct.channels_hint') ?></p><div class="chips chips--wrap"><?php foreach (ct_channels() as $k => $lab): ?><label><input type="checkbox" name="channels[]" value="<?= $k ?>"<?= in_array($k, $curCh, true) ? ' checked' : '' ?>><span><?= e($lab) ?></span></label><?php endforeach; ?></div></div>
        <div class="field"><label><?= tt('ct.subscriptions') ?></label><p class="hint" style="margin:0 0 6px;"><?= tt('ct.subscriptions_hint') ?></p><div class="chips chips--wrap"><?php foreach (ct_subscriptions() as $k => $lab): ?><label><input type="checkbox" name="subscriptions[]" value="<?= $k ?>"<?= in_array($k, $curSub, true) ? ' checked' : '' ?>><span><?= e($lab) ?></span></label><?php endforeach; ?></div></div>
        <?php if (function_exists('kym_has') && kym_has()): $curBr = isset($c) && $c ? kym_brands($c) : ['golden']; ?><div class="field"><label><?= tt('kym.brands') ?></label><p class="hint" style="margin:0 0 6px;"><?= tt('kym.brands_hint') ?></p><input type="hidden" name="brands_form" value="1"><div class="chips chips--wrap"><?php foreach (KYM_SITES as $bk => $bl): ?><label><input type="checkbox" name="brands[]" value="<?= $bk ?>"<?= in_array($bk, $curBr, true) ? ' checked' : '' ?>><span><?= e($bl) ?></span></label><?php endforeach; ?></div></div><?php endif; ?>
      </div>
      <?php endif; ?>
      <?php if (function_exists('grt_has') && grt_has()): /* R97-398 */ $grtStaff = all("SELECT id, full_name FROM customer_users WHERE is_active = 1 AND role IN ('staff','admin') ORDER BY full_name"); ?>
      <div class="form-grid">
        <div class="field"><label for="owner_id"><?= tt('grt.th_owner') ?></label><select id="owner_id" name="owner_id"><option value="0">—</option><?php foreach ($grtStaff as $s_): ?><option value="<?= (int)$s_['id'] ?>"<?= $c && (int)($c['owner_id'] ?? 0) === (int)$s_['id'] ? ' selected' : '' ?>><?= e($s_['full_name']) ?></option><?php endforeach; ?></select><p class="hint"><?= tt('grt.owner_hint') ?></p></div>
        <div class="field"><label for="greet_name"><?= tt('grt.address_as') ?></label><input id="greet_name" name="greet_name" maxlength="60" value="<?= $c ? e((string)($c['greet_name'] ?? '')) : '' ?>"><p class="hint"><?= tt('grt.address_hint') ?></p></div>
        <?php if (function_exists('ct_lock_has') && ct_lock_has() && ct_lock_sees()): /* R97-409 */ ?><div class="field"><label class="chk"><input type="hidden" name="lock_form" value="1"><input type="checkbox" name="is_locked" value="1"<?= $c && !empty($c['is_locked']) ? ' checked' : '' ?>> 🔒 <?= tt('ct.lock_label') ?></label><p class="hint"><?= tt('ct.lock_hint') ?><?= $c && !empty($c['is_locked']) && !empty($c['locked_at']) ? ' ' . e(t('ct.lock_set', ['n' => (string)($c['locked_by_name'] ?? ''), 'd' => fmt_datetime((string)$c['locked_at'])])) : '' ?></p></div><?php endif; ?>
        <div class="field"><label class="chk"><input type="hidden" name="grt_form" value="1"><input type="checkbox" name="no_greet" value="1"<?= $c && !empty($c['no_greet']) ? ' checked' : '' ?>> <?= tt('grt.no_greet') ?></label><p class="hint"><?= tt('grt.no_greet_hint') ?><?= $c && !empty($c['no_greet']) && !empty($c['no_greet_at']) ? ' ' . e(t('grt.ng_set', ['n' => (string)($c['no_greet_by_name'] ?? ''), 'd' => fmt_datetime((string)$c['no_greet_at'])])) : '' ?></p></div>
      </div>
      <?php endif; ?>
      <div class="field"><label for="interests"><?= tt('ct.interests') ?></label><textarea id="interests" name="interests" rows="3" placeholder="<?= tt('ct.interests_ph') ?>"><?= $v('interests') ?></textarea></div>
      <?php if ($c): ?><label class="chk"><input type="checkbox" name="is_active" value="1"<?= $c['is_active'] ? ' checked' : '' ?>> <?= tt('au.active') ?></label><?php else: ?><input type="hidden" name="is_active" value="1"><?php endif; ?>
    </div>
    <?php if (!$c): ?>
    <div class="card"><h2><?= tt('ct.first_note') ?></h2><div class="field"><textarea name="note" rows="3" placeholder="<?= tt('ct.note_ph') ?>"></textarea></div></div>
    <?php endif; ?>
  </div>
  <div>
    <div class="card">
      <h2><?= tt('nav.vessels') ?></h2>
      <p class="hint"><?= tt('ct.vessels_hint') ?></p>
      <input type="hidden" name="vessel[]" value="">
      <div class="field" style="margin-bottom:8px;"><input id="vfilter" placeholder="<?= tt('ct.vessel_filter') ?>" autocomplete="off"></div>
      <div class="ct-vlist" id="vlist">
        <?php $grp = null; foreach ($vessels as $vv): $vid = (int)$vv['id']; $on = isset($links[$vid]); ?>
          <?php if ($vv['customer'] !== $grp): $grp = $vv['customer']; ?><div class="ct-vgrp" data-cid="<?= (int)$vv['customer_id'] ?>"><?= e($grp ?: t('ct.no_customer')) ?></div><?php endif; ?>
          <div class="ct-vrow<?= $on ? ' is-on' : '' ?>" data-cid="<?= (int)$vv['customer_id'] ?>" data-name="<?= e(mb_strtolower($vv['name'] . ' ' . ($vv['customer'] ?? ''))) ?>">
            <label class="chk"><input type="checkbox" name="vessel[]" value="<?= $vid ?>"<?= $on ? ' checked' : '' ?>> <b><?= e($vv['name']) ?></b></label>
            <input name="vrole[<?= $vid ?>]" maxlength="80" value="<?= e($links[$vid]['role'] ?? '') ?>" placeholder="<?= tt('ct.role_ph') ?>">
            <label class="chk ct-prim" title="<?= tt('ct.primary') ?>"><input type="radio" name="primary_vessel" value="<?= $vid ?>"<?= !empty($links[$vid]['is_primary']) ? ' checked' : '' ?>> ★</label>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
    <div class="btn-row"><button class="btn btn--gold" type="submit"><?= $c ? tt('btn.save') : tt('ct.create') ?></button><a class="btn btn--ghost" href="<?= $id ? url('contact', ['id' => $id]) : url('contacts') ?>"><?= tt('btn.cancel') ?></a></div>
  </div>
  </div>
</form>
<script nonce="<?= csp_nonce() ?>">
(function(){
  var f = document.getElementById('vfilter'), rows = [].slice.call(document.querySelectorAll('#vlist .ct-vrow')), grps = [].slice.call(document.querySelectorAll('#vlist .ct-vgrp')), cs = document.getElementById('customer_id');
  function apply(){ var q = f.value.trim().toLowerCase(), cid = cs.value; var seen = {};
    rows.forEach(function(r){ var ok = (!q || r.dataset.name.indexOf(q) >= 0) && (!cid || q || r.dataset.cid === cid || r.classList.contains('is-on')); r.style.display = ok ? '' : 'none'; if (ok) seen[r.dataset.cid] = 1; });
    grps.forEach(function(g){ g.style.display = seen[g.dataset.cid] ? '' : 'none'; }); }
  rows.forEach(function(r){ r.querySelector('input[type=checkbox]').addEventListener('change', function(){ r.classList.toggle('is-on', this.checked); }); });
  f.addEventListener('input', apply); cs.addEventListener('change', apply); apply();
  var co = document.getElementById('company_id'); if (co) co.addEventListener('change', function(){ var nw = document.getElementById('co-new'); if (nw) { nw.hidden = co.value !== 'new'; if (co.value === 'new') nw.querySelector('input').focus(); } var cid = co.selectedOptions[0] ? co.selectedOptions[0].dataset.cid : ''; if (cid && cid !== '0') { cs.value = cid; apply(); } });
})();
</script>
<?php layout_foot(); ?>
