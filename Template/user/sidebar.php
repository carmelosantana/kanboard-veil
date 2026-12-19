<?php if ((int) $user['id'] === (int) $this->user->getId()): ?>
    <li <?= $this->app->checkMenuSelection('VeilController') ?>>
        <?= $this->url->link(t('Privacy'), 'VeilController', 'show', ['plugin' => 'Veil']) ?>
    </li>
<?php endif ?>
