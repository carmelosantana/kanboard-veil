<?php if (empty($menu_rows)): ?>
    <?php $on = $this->veil->isOn() ?>
    <li class="veil-dropdown">
        <form method="post" action="<?= $this->url->href('VeilController', 'toggle', ['plugin' => 'Veil', 'mode' => $on ? 'off' : 'on']) ?>">
            <?= $this->form->csrf() ?>
            <input type="hidden" name="return_to" value="<?= $this->text->e($_SERVER['REQUEST_URI'] ?? '') ?>">
            <button type="submit" class="veil-dropdown-toggle" aria-pressed="<?= $on ? 'true' : 'false' ?>">
                <i class="fa fa-fw <?= $on ? 'fa-eye-slash' : 'fa-eye' ?>" aria-hidden="true"></i>
                <?= $on ? t('Privacy: on') : t('Privacy: off') ?>
            </button>
        </form>
    </li>
<?php endif ?>
