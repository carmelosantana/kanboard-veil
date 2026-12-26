<?php if ($this->user->getId() > 0): ?>
    <dialog id="veil-draft" data-veil-user="<?= (int) $this->user->getId() ?>" data-veil-revision="<?= $this->veil->revision() ?>" data-title="<?= t('Privacy') ?>" aria-labelledby="veil-draft-title">
        <h2 id="veil-draft-title"><?= t('Privacy changed in another tab') ?></h2>
        <p><?= $this->veil->isOn()
            ? t('Turn privacy back on there to resume editing here.')
            : t('Turn privacy back off there to resume editing here.') ?></p>
        <p><?= t('Reloading this tab discards unsaved changes.') ?></p>
    </dialog>
<?php endif ?>
