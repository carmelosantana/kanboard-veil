<?php

namespace Kanboard\Plugin\Veil\Test;

require_once 'tests/units/Base.php';

use Kanboard\Core\Http\Router;
use Kanboard\Plugin\Veil\Plugin;
use KanboardTests\units\Base;
use Symfony\Contracts\EventDispatcher\Event;

/** Shared set-up: a routed web request, the plugin initialised, a signed-in user with privacy settings. */
abstract class VeilHarness extends Base
{
    protected function route(string $controller, string $plugin = '', string $action = 'show'): void
    {
        $router = new Router($this->container);
        (function () use ($controller, $plugin, $action) {
            $this->currentControllerName = $controller;
            $this->currentPluginName = $plugin;
            $this->currentActionName = $action;
        })->call($router);
        unset($this->container['router']);
        $this->container['router'] = $router;
    }

    protected function boot(): Plugin
    {
        $plugin = new Plugin($this->container);
        $plugin->initialize();

        return $plugin;
    }

    protected function bootstrap(): void
    {
        $this->container['dispatcher']->dispatch(new Event(), 'app.bootstrap');
    }

    protected function signIn(int $userId): void
    {
        $this->container['userSession']->initialize($this->container['userModel']->getById($userId));
    }

    protected function enable(int $userId, array $settings = []): void
    {
        $errors = $this->container['veilSettings']->save($userId, ['enabled' => true] + $settings);
        $this->assertSame([], $errors);
    }

    /** Close buffers a test started, so PHPUnit sees its own level again. */
    protected function endBuffers(int $level): string
    {
        $out = '';
        while (ob_get_level() > $level) {
            $out = ob_get_clean() . $out;
        }

        return $out;
    }
}
