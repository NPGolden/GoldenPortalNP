<?php
/**
 * Staff: add or edit a vessel.                               GAS-CP-R4-003
 *   ?p=vessel_new      ?p=vessel_edit&id=ID
 */
require __DIR__ . '/_layout.php';
$u    = require_staff();
$edit = ($page ?? '') === 'vessel_edit';
$id   = (int)($_GET['id'] ?? 0);
$v    = [];
if ($edit) {
    $v = one('SELECT v.*, (SELECT COUNT(*) FROM projects p WHERE p.vessel_id = v.id) AS n_projects FROM vessels v WHERE v.id = ?', [$id]);
    if (!$v) { http_response_code(404); exit(t('err.notfound')); }
}
$customers = all('SELECT id, name FROM customers WHERE is_active = 1 ORDER BY name');
if (!empty($_GET['rm_alias']) && function_exists('vm_has') && vm_has() && hash_equals(csrf_token(), (string)($_GET['_csrf'] ?? ''))) { vm_alias_remove((int)$_GET['rm_alias']); redirect('vessel_edit', ['id' => (int)($_GET['id'] ?? 0)]); }
$sel = fn($a, $b) => (string)$a === (string)$b ? ' selected' : '';
$title = $edit ? t('v.edit') : t('v.new');
layout_head($title, 'vessels');
?>
<p class="eyebrow"><a href="<?= url('vessels') ?>"><?= tt('v.title') ?></a><?= $edit ? ' › ' . e($v['name']) : '' ?></p>
<h1><?= e($title) ?></h1>

<div class="card">
  <form method="post" action="<?= url($edit ? 'vessel_edit' : 'vessel_new', $edit ? ['id' => $id] : []) ?>" data-lock>
    <?= csrf_field() ?><input type="hidden" name="action" value="vessel_save">
    <?php if ($edit): ?><input type="hidden" name="id" value="<?= $id ?>"><?php endif; ?>
    <div class="grid grid-2">
      <div class="field"><label><?= tt('nav.vessels') ?></label><input name="name" required maxlength="120" value="<?= e($v['name'] ?? '') ?>" placeholder="MY-GY-85-02"></div>
      <div class="field"><label><?= tt('v.customer') ?></label>
        <select name="customer_id"><option value=""><?= tt('v.unassigned') ?></option>
          <?php foreach ($customers as $c): ?><option value="<?= $c['id'] ?>"<?= $sel($c['id'], $v['customer_id'] ?? '') ?>><?= e($c['name']) ?></option><?php endforeach; ?>
        </select><p class="hint"><?= tt('v.customer_hint') ?></p></div>
      <div class="field"><label><?= tt('v.imo') ?></label><input name="imo" maxlength="16" value="<?= e($v['imo'] ?? '') ?>"></div>
      <div class="field"><label><?= tt('v.yard') ?></label><input name="yard" maxlength="120" value="<?= e($v['yard'] ?? '') ?>"></div>
      <?php if (function_exists('vm_cf_col') && vm_cf_col()): ?><div class="field"><label><?= tt('v.class') ?></label><input name="class_society" maxlength="80" list="v-class-list" value="<?= e((string)($v['class_society'] ?? '')) ?>"><datalist id="v-class-list"><?php foreach (['ABS', 'Bureau Veritas', 'DNV', "Lloyd's Register", 'RINA', 'Hellenic Register of Shipping', 'Not classed'] as $cs): ?><option value="<?= e($cs) ?>"><?php endforeach; ?></datalist></div>
      <div class="field"><label><?= tt('v.flag') ?></label><input name="flag" maxlength="80" value="<?= e((string)($v['flag'] ?? '')) ?>"></div><?php endif; ?>
      <?php if (function_exists('vm_use_col') && vm_use_col()): /* R97-453 */ $vu_ = vm_use_clean($v['use_type'] ?? ''); ?><div class="field"><label><?= tt('v.use') ?></label><select name="use_type" data-nosearch><option value=""><?= tt('v.use_none') ?></option><?php foreach (VM_USES as $uk_): ?><option value="<?= $uk_ ?>"<?= $vu_ === $uk_ ? ' selected' : '' ?>><?= tt('v.use_' . $uk_) ?></option><?php endforeach; ?></select></div><?php endif; ?>
      <?php if (function_exists('vm_yb_col') && vm_yb_col()): /* R97-447 */ ?><div class="field"><label><?= tt('v.year_built') ?></label><input name="year_built" inputmode="numeric" maxlength="4" pattern="[0-9]{4}" placeholder="<?= date('Y') ?>" value="<?= !empty($v['year_built']) ? (int)$v['year_built'] : '' ?>"></div><?php endif; ?>
      <?php if (function_exists('vm_url_col') && vm_url_col()): ?><div class="field" style="grid-column:1 / -1;"><label>🌐 <?= tt('v.url') ?></label><input name="info_url" type="url" inputmode="url" maxlength="500" placeholder="https://…" value="<?= e((string)($v['info_url'] ?? '')) ?>"><p class="hint" style="margin:4px 0 0;"><?= tt('v.url_hint') ?></p></div><?php endif; ?>
      <div class="field"><label><?= tt('th.status') ?></label>
        <select name="is_active"><option value="1"<?= $sel(1, $v['is_active'] ?? 1) ?>><?= tt('v.active') ?></option><option value="0"<?= $sel(0, $v['is_active'] ?? 1) ?>><?= tt('v.inactive') ?></option></select></div>
    </div>
    <?php if (function_exists('vid_ai_can') && vid_ai_can()): /* R97-451: the assistant searches IMO, class, flag, year of build and shipyard */ ?>
    <div class="vid-ai-box"><div class="btn-row" style="margin:0;"><button class="btn btn--ghost btn--sm" type="button" id="vid-ai-btn" data-busy="<?= tt('ob.ai_busy') ?>">✨ <?= tt('vid.ai_btn') ?></button><span class="hint"><?= tt('vid.ai_hint') ?></span></div><div id="vid-ai-out" class="is-hidden" aria-live="polite"></div></div>
    <style>.vid-ai-box{border:1px dashed var(--line,#d9dee5);border-radius:8px;padding:10px 12px;margin:0 0 14px}#vid-ai-out{margin-top:10px}.vid-ai-c{border:1px solid var(--line,#e3e7ee);border-radius:8px;padding:10px 12px;margin-bottom:8px}.vid-ai-g{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:8px;margin:6px 0}.vid-ai-g span{display:block;font-size:.72em;letter-spacing:.06em;text-transform:uppercase;color:var(--muted,#6b7280)}.vid-ai-g b{overflow-wrap:anywhere}@media (max-width:820px){.vid-ai-g{grid-template-columns:repeat(2,minmax(0,1fr))}}</style>
    <script nonce="<?= csp_nonce() ?>">(function(){ var b = document.getElementById('vid-ai-btn'), o = document.getElementById('vid-ai-out'), f = b && b.closest('form'); if (!b || !o || !f) return;
      var F = ['imo', 'class_society', 'flag', 'year_built', 'yard'], L = <?= json_encode(['imo' => t('v.imo'), 'class_society' => t('v.class'), 'flag' => t('v.flag'), 'year_built' => t('v.year_built'), 'yard' => t('v.shipyard')], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>, C = <?= json_encode(['high' => t('vid.ai_c_high'), 'medium' => t('vid.ai_c_medium'), 'low' => t('vid.ai_c_low')], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
      function el(t, c, x){ var e = document.createElement(t); if (c) e.className = c; if (x != null) e.textContent = x; return e; }
      function msg(t, bad){ o.innerHTML = ''; o.appendChild(el('p', bad ? 'flash flash--bad' : 'hint', t)); o.classList.remove('is-hidden'); }
      function fill(c, all){ var n = 0; F.forEach(function(k){ var i = f.elements[k]; if (!i || !c[k]) return; if (all || i.value.trim() === '') { if (i.value !== String(c[k])) n++; i.value = c[k]; i.classList.add('vid-ai-set'); } }); var d = el('p', 'flash flash--good', <?= json_encode(t('vid.ai_filled'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>.replace('{n}', n)); o.insertBefore(d, o.firstChild); }
      b.addEventListener('click', function(){ var nm = (f.elements['name'].value || '').trim(); if (nm.length < 2) { msg(<?= json_encode(t('vid.ai_need'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>, true); f.elements['name'].focus(); return; }
        b.disabled = true; var lbl = b.textContent; b.textContent = '✨ ' + b.dataset.busy; msg(<?= json_encode(t('vid.ai_wait'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>); var fd = new FormData(); fd.append('name', nm); F.concat(['former_names']).forEach(function(k){ if (f.elements[k]) fd.append(k, f.elements[k].value || ''); });
        fetch('index.php?p=vid_ai', {method: 'POST', body: fd, credentials: 'same-origin', headers: {'X-CSRF': <?= json_encode((string)($_SESSION['csrf'] ?? '')) ?>}}).then(function(r){ return r.json(); }).then(function(r){ b.disabled = false; b.textContent = lbl;
          if (!r || !r.ok) { msg((r && r.error) || <?= json_encode(t('ai.failed'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>, true); return; } o.innerHTML = '';
          if (r.summary) o.appendChild(el('p', null, r.summary)); if (!r.candidates.length) { o.appendChild(el('p', 'hint', <?= json_encode(t('vid.ai_none'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>)); o.classList.remove('is-hidden'); return; }
          r.candidates.forEach(function(c){ var d = el('div', 'vid-ai-c'), h = el('div'); h.appendChild(el('b', null, c.name || nm)); h.appendChild(document.createTextNode(' ')); h.appendChild(el('span', 'pill pill--' + (c.confidence === 'high' ? 'green' : (c.confidence === 'medium' ? 'gold' : 'mute')), C[c.confidence] || c.confidence));
            var bits = []; if (c.type) bits.push(c.type); if (c.length_m) bits.push(c.length_m + ' m'); if (c.former_names) bits.push('ex ' + c.former_names); if (bits.length) h.appendChild(el('span', 'hint', ' ' + bits.join(' · '))); d.appendChild(h);
            var g = el('div', 'vid-ai-g'); F.forEach(function(k){ var x = el('div'); x.appendChild(el('span', null, L[k])); x.appendChild(el('b', null, c[k] ? String(c[k]) : '—')); g.appendChild(x); }); d.appendChild(g);
            var s = el('p', 'hint'); s.style.margin = '0 0 6px'; var t = []; if (c.note) t.push(c.note); if (c.imo_bad) t.push(<?= json_encode(t('vid.ai_imo_bad'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>); s.textContent = t.join(' · ') + (t.length ? ' · ' : '');
            if (c.url && /^https:\/\//i.test(c.url)) { var a = el('a', null, (c.source || <?= json_encode(t('ob.ai_source'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>) + ' ↗'); a.href = c.url; a.target = '_blank'; a.rel = 'noopener noreferrer nofollow'; s.appendChild(a); } else s.appendChild(document.createTextNode(<?= json_encode(t('ob.ai_nosrc'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>)); d.appendChild(s);
            var br = el('div', 'btn-row'); br.style.margin = '0'; var u1 = el('button', 'btn btn--gold btn--sm', <?= json_encode(t('vid.ai_use_empty'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>); u1.type = 'button'; u1.addEventListener('click', function(){ fill(c, false); }); var u2 = el('button', 'btn btn--ghost btn--sm', <?= json_encode(t('vid.ai_use_all'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>); u2.type = 'button'; u2.addEventListener('click', function(){ fill(c, true); }); br.appendChild(u1); br.appendChild(u2); d.appendChild(br); o.appendChild(d); });
          o.appendChild(el('p', 'hint', <?= json_encode(t('vid.ai_foot'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>)); o.classList.remove('is-hidden');
        }).catch(function(){ b.disabled = false; b.textContent = lbl; msg(<?= json_encode(t('ai.failed'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>, true); }); }); })();</script>
    <?php endif; ?>
    <?php if (function_exists('vm_has') && vm_has()): $vid0 = (int)($v['id'] ?? 0); $als = $vid0 ? vm_aliases($vid0) : []; ?>
    <div class="grid grid-2">
      <div class="field"><label><?= tt('vm.former_names') ?></label><input name="former_names" maxlength="255" value="<?= e($v['former_names'] ?? '') ?>" placeholder="ETHOS; RAHIL"><p class="hint"><?= tt('vm.former_hint') ?></p></div>
      <div class="field"><label><?= tt('vm.aliases') ?></label><textarea name="aliases" rows="3" placeholder="GIPTA&#10;M/Y GIPTA (OLD)"></textarea><p class="hint"><?= tt('vm.aliases_hint') ?></p>
        <?php if ($als): ?><p class="hint" style="margin-top:6px;"><?php foreach ($als as $a): ?><span class="pill pill--mute" style="margin:0 6px 4px 0;"><?= e($a['alias']) ?> <a href="<?= url('vessel_edit', ['id' => $vid0, 'rm_alias' => $a['id'], '_csrf' => csrf_token()]) ?>" title="<?= tt('vm.remove') ?>" style="text-decoration:none;">×</a></span><?php endforeach; ?></p><?php endif; ?></div>
    </div>
    <p class="hint"><?= tt('vm.name_rule') ?></p>
    <?php endif; ?>
    <div class="btn-row">
      <button class="btn" type="submit"><?= tt('btn.save') ?></button>
      <a class="btn btn--ghost" href="<?= url('vessels') ?>"><?= tt('btn.cancel') ?></a>
    </div>
  </form>
</div>

<?php if ($edit && is_cp_admin()): ?>
<div class="danger-zone">
  <h2><?= tt('dz.title') ?></h2>
  <p><?= e(t('v.delete_hint', ['n' => (int)$v['n_projects']])) ?></p>
  <form method="post" action="<?= url('vessel_edit', ['id' => $id]) ?>" data-lock
        data-confirm="<?= e(t('v.delete_confirm', ['name' => $v['name'], 'n' => (int)$v['n_projects']])) ?>"
        data-confirm-title="<?= tt('dlg.title') ?>" data-confirm-ok="<?= tt('btn.delete') ?>" data-confirm-cancel="<?= tt('btn.cancel') ?>" data-confirm-danger>
    <?= csrf_field() ?><input type="hidden" name="action" value="vessel_delete"><input type="hidden" name="id" value="<?= $id ?>">
    <button class="btn btn--danger" type="submit">🗑 <?= tt('v.delete') ?></button>
  </form>
</div>
<?php endif; ?>
<?php layout_foot(); ?>
