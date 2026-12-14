<?php
/** CRM › Settings (GAS-CP-R97-403): the probability of each stage of an opportunity — managers of the CRM only; later parts add their own cards. */
if (!crm_manage()) { echo '<div class="card"><div class="empty">' . tt('err.noaccess') . '</div></div>'; return; }
$P = crm_stage_prob();
?>
<div class="card">
  <h2><?= tt('crm.set_prob') ?></h2><p class="hint"><?= tt('crm.set_prob_hint') ?></p>
  <form method="post" action="<?= url('crm', ['tab' => 'settings']) ?>" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="crm_settings">
    <div class="form-grid" style="max-width:520px;"><?php foreach (CRM_STAGES as $s): ?><label><?= e(crm_stage_label($s)) ?> (%)<input type="number" name="prob_<?= $s ?>" min="0" max="100" step="1" value="<?= (int)$P[$s] ?>"></label><?php endforeach; ?></div>
    <div class="btn-row"><button class="btn btn--navy" type="submit"><?= tt('btn.save') ?></button></div>
  </form>
</div>
<?php foreach (function_exists('crm_settings_cards') ? crm_settings_cards() : [] as $card_) require __DIR__ . '/' . $card_; ?>
