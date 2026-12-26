<?php if ($this->user->getId() > 0): ?>
    <meta name="veil-tabs" data-veil-user="<?= (int) $this->user->getId() ?>" data-veil-revision="<?= $this->veil->revision() ?>"
          data-title="<?= t('Privacy') ?>"
          data-heading="<?= t('Privacy changed in another tab') ?>"
          data-hint="<?= $this->veil->isOn()
              ? t('Turn privacy back on there to resume editing here.')
              : t('Turn privacy back off there to resume editing here.') ?>"
          data-warning="<?= t('Reloading this tab discards unsaved changes.') ?>">
<?php endif ?>
