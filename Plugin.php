<?php

namespace Kanboard\Plugin\Veil;

use Kanboard\Core\Plugin\Base;
use Kanboard\Core\Security\AuthenticationManager;
use Kanboard\Plugin\Veil\Api\VeilProcedure;
use Kanboard\Plugin\Veil\Core\Lifecycle;
use Kanboard\Plugin\Veil\Core\VeilState;
use Kanboard\Plugin\Veil\Model\Dictionary;
use Kanboard\Plugin\Veil\Model\VeilSettings;

/**
 * Veil: a per-user privacy mode for screen-sharing. While it is on, sensitive text is masked in the response body
 * before it leaves the server, chosen projects are hidden and forms holding masked values are read-only.
 * Spec: docs/specs/2026-12-19-veil-design.md in the harness.
 */
class Plugin extends Base
{
    public function initialize()
    {
        $container = $this->container;
        $this->container['veilSettings'] = static fn ($c) => new VeilSettings($c);
        $this->container['veilState'] = static fn ($c) => new VeilState($c);
        $this->container['veilDictionary'] = static fn ($c) => new Dictionary($c);
        $this->container['veilLifecycle'] = static fn ($c) => new Lifecycle($c);

        // Spec F9: the stylesheet is one of the few things Veil adds while privacy is off.
        $this->hook->on('template:layout:css', ['template' => 'plugins/Veil/Assets/css/veil.css']);
        $this->hook->on('template:layout:js', ['template' => 'plugins/Veil/Assets/js/tabs.js']);
        // In the head, because core leaves its other layout hooks out of public boards and tasks.
        $this->template->hook->attach('template:layout:head', 'Veil:tabs');
        $this->helper->register('veil', '\\Kanboard\\Plugin\\Veil\\Helper\\VeilHelper');
        $this->template->hook->attach('template:user:sidebar:actions', 'Veil:user/sidebar');
        // Spec F2: without Harbor's user-menu rows the toggle is one item in core's dropdown.
        $this->template->hook->attachCallable('template:header:dropdown', 'Veil:header/dropdown',
            static fn () => ['menu_rows' => self::harborDrawsMenuRow()]);

        // Spec F1: Harbor 2.9.0 draws this as a Privacy On/Off row in its user menu.
        $this->hook->on('harbor:user-menu:rows', static fn (): ?array => $container['userSession']->isLogged() ? [
            'label' => t('Privacy'),
            'plugin' => 'Veil',
            'controller' => 'VeilController',
            'action' => 'toggle',
            'current' => $container['veilState']->settings()['enabled'] ? 'on' : 'off',
            'options' => ['on' => t('On'), 'off' => t('Off')],
        ] : null);

        $this->route->addRoute('privacy', 'VeilController', 'show', 'Veil');
        $this->route->addRoute('privacy/save', 'VeilController', 'save', 'Veil');
        $this->route->addRoute('privacy/hidden', 'VeilController', 'hidden', 'Veil');
        $this->route->addRoute('privacy/toggle/:mode', 'VeilController', 'toggle', 'Veil');

        // Spec R6: dashboard tasks, subtasks and projects (admins' task queries have no project restriction).
        foreach (['pagination:dashboard:task:query' => 'tasks.project_id', 'pagination:dashboard:subtask:query' => 'tasks.project_id',
            'pagination:dashboard:project:query' => 'projects.id'] as $hook => $column) {
            $this->hook->on($hook, static function ($query) use ($container, $column) {
                $hidden = $container['veilState']->hiddenIds();
                if ($hidden !== []) {
                    $query->notIn($column, $hidden);
                }
            });
        }
        // Spec F8: agents manage their own settings; API responses are never masked.
        if (isset($this->container['api'])) {
            $procedure = new VeilProcedure($this->container);
            $handler = $this->api->getProcedureHandler();
            $handler->withCallback('getMyVeilSettings', $procedure->getMyVeilSettings(...));
            $handler->withCallback('saveMyVeilSettings', $procedure->saveMyVeilSettings(...));
        }

        $this->dispatcher->addListener('app.bootstrap', static fn () => $container['veilLifecycle']->bootstrap());
        $this->dispatcher->addListener(AuthenticationManager::EVENT_SUCCESS, static fn () => $container['veilLifecycle']->authenticated());
    }

    /** Harbor draws the privacy row in its user menu when it offers the rows hook (Harbor 2.9.0 and later). */
    public static function harborDrawsMenuRow(): bool
    {
        return class_exists('Kanboard\\Plugin\\Harbor\\Plugin')
            && defined('Kanboard\\Plugin\\Harbor\\Plugin::USER_MENU_ROWS_HOOK');
    }

    public function getPluginName()
    {
        return 'Veil';
    }

    public function getPluginDescription()
    {
        return t('Privacy mode for screen-sharing: masks names, contacts and chosen words, and hides projects you pick, for you only.');
    }

    public function getPluginAuthor()
    {
        return 'Carmelo Santana';
    }

    public function getPluginVersion()
    {
        return '1.0.2';
    }

    public function getPluginHomepage()
    {
        return 'https://github.com/carmelosantana/kanboard-veil';
    }

    public function getPluginLicense()
    {
        return 'MIT';
    }

    public function getCompatibleVersion()
    {
        return '>=1.2.47';
    }
}
