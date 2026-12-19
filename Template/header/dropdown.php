<?php if (empty($menu_rows)): ?>
    <?php $on = $this->veil->isOn() ?>
    <li class="veil-dropdown">
        <?= $this->url->icon($on ? 'eye-slash' : 'eye', $on ? t('Privacy: on') : t('Privacy: off'), 'VeilController', 'toggle', [
            'plugin' => 'Veil',
            'mode' => $on ? 'off' : 'on',
            'return_to' => $_SERVER['REQUEST_URI'] ?? '',
        ], true) ?>
    </li>
<?php endif ?>
