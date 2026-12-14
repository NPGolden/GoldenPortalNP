<?php
/** CRM › Suggestions (GAS-CP-R97-406): accounts and units nobody is watching — one press opens an opportunity; a suggestion can be put aside for six months. */
if (!function_exists('crm_ideas')) { echo '<div class="card"><div class="empty">' . tt('err.notfound') . '</div></div>'; return; }
$I = crm_ideas(40); $icons = ['dormant' => '💤', 'quiet_key' => '🔕', 'warranty' => '🛡', 'old_unit' => '⏳', 'reader' => '📰']; $tot = 0; foreach ($I as $r_) $tot += count($r_);
?>
<div class="kpi kpi--5" style="margin-bottom:16px;"><?php foreach (CRM_IDEA_KINDS as $k): ?><a class="stat<?= count($I[$k]) ? ' gold' : '' ?>" href="#idea-<?= $k ?>"><b><?= count($I[$k]) ?></b><?= $icons[$k] ?> <?= tt('crm.id_t_' . $k) ?></a><?php endforeach; ?></div>
<?php if (!$tot): ?><div class="card"><div class="empty"><?= tt('crm.id_none') ?></div></div><?php endif; ?>
<?php foreach (CRM_IDEA_KINDS as $k): if (!$I[$k]) continue; ?>
<div class="card" id="idea-<?= $k ?>">
  <h2><?= $icons[$k] ?> <?= tt('crm.id_t_' . $k) ?> <span class="count"><?= count($I[$k]) ?></span></h2><p class="hint"><?= tt('crm.id_h_' . $k) ?></p>
  <div class="table-scroll"><table class="tbl tbl--compact tbl--wrap" data-nosort><tbody>
  <?php foreach ($I[$k] as $r): $new = array_filter(['new_company' => (int)$r['company_id'], 'new_vessel' => (int)$r['vessel_id'], 'new_contact' => (int)($r['contact_id'] ?? 0), 'new_title' => (string)$r['opp'], 'new_source' => (string)$r['src']]) + ['new' => 1]; ?><tr>
    <td><?= !empty($r['url']) ? '<a href="' . e($r['url']) . '"><b>' . e($r['title']) . '</b></a>' : ($r['company_id'] ? '<a href="' . url('crm_account', ['id' => (int)$r['company_id']]) . '"><b>' . e($r['title']) . '</b></a>' : '<b>' . e($r['title']) . '</b>') ?><br><span class="hint"><?= e($r['sub']) ?></span></td>
    <td style="width:330px;"><div style="display:flex;gap:6px;justify-content:flex-end;align-items:center;flex-wrap:wrap;"><a class="btn btn--navy btn--sm" href="<?= url('crm', $new) ?>">🎯 <?= tt('crm.id_open') ?></a>
      <form method="post" action="<?= url('crm', ['tab' => 'ideas']) ?>" class="inline" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="crm_idea_dismiss"><input type="hidden" name="kind" value="<?= $k ?>"><input type="hidden" name="ref" value="<?= (int)$r['ref'] ?>"><button class="btn btn--ghost btn--sm" type="submit" title="<?= tt('crm.id_aside_tip') ?>">✕ <?= tt('crm.id_aside') ?></button></form></div></td>
  </tr><?php endforeach; ?></tbody></table></div>
</div>
<?php endforeach; ?>
<p class="hint"><?= tt('crm.id_foot') ?></p>
