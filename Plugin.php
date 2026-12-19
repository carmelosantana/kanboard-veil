<?php

namespace Kanboard\Plugin\Veil;

use Kanboard\Core\Plugin\Base;
use Kanboard\Core\Security\AuthenticationManager;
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
        $this->container['veilSettings'] = static fn ($c) => new VeilSettings($c);
        $this->container['veilState'] = static fn ($c) => new VeilState($c);
        $this->container['veilDictionary'] = static fn ($c) => new Dictionary($c);
        $this->container['veilLifecycle'] = static fn ($c) => new Lifecycle($c);

        // Spec F9: the stylesheet is one of the few things Veil adds while privacy is off.
        $this->hook->on('template:layout:css', ['template' => 'plugins/Veil/Assets/css/veil.css']);

        // Spec R6: dashboard tasks, subtasks and projects (admins' task queries have no project restriction).
        $container = $this->container;
        foreach (['pagination:dashboard:task:query' => 'tasks.project_id', 'pagination:dashboard:subtask:query' => 'tasks.project_id',
            'pagination:dashboard:project:query' => 'projects.id'] as $hook => $column) {
            $this->hook->on($hook, static function ($query) use ($container, $column) {
                $hidden = $container['veilState']->hiddenIds();
                if ($hidden !== []) {
                    $query->notIn($column, $hidden);
                }
            });
        }
        $this->dispatcher->addListener('app.bootstrap', static fn () => $container['veilLifecycle']->bootstrap());
        $this->dispatcher->addListener(AuthenticationManager::EVENT_SUCCESS, static fn () => $container['veilLifecycle']->authenticated());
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
        return '1.0.0';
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
