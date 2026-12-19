<section class="veil-hidden" aria-labelledby="veil-hidden-title">
    <h2 id="veil-hidden-title"><?= t('This is hidden while privacy is on') ?></h2>
    <p><?= t('Turn privacy off to see it again.') ?></p>
    <p><?= $this->url->link(t('Back to the dashboard'), 'DashboardController', 'show', [], false, 'btn') ?></p>
</section>
