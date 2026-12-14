<?php /** CRM › Settings: the Monday list of Sales and the retention period of contacts (GAS-CP-R97-407). */ if (!crm_manage()) return; ?>
<div class="card">
  <h2><?= tt('crm.set_more') ?></h2>
  <form method="post" action="<?= url('crm', ['tab' => 'settings']) ?>" data-lock><?= csrf_field() ?><input type="hidden" name="action" value="crm_set_more">
    <div class="form-grid" style="max-width:720px;">
      <label class="chk" style="align-self:end;"><input type="checkbox" name="weekly_on" value="1"<?= cp_setting('crm_weekly_on', '1') === '1' ? ' checked' : '' ?>> <?= tt('crm.set_weekly') ?></label>
      <label><?= tt('crm.set_retention') ?><input type="number" name="retention" min="12" max="120" step="1" value="<?= crm_retention_months() ?>"></label>
    </div>
    <p class="hint"><?= tt('crm.set_more_hint') ?></p>
    <div class="btn-row"><button class="btn btn--navy" type="submit"><?= tt('btn.save') ?></button></div>
  </form>
</div>
