<?php

namespace Kanboard\Plugin\Veil\Core;

use Kanboard\Core\Base;
use Kanboard\Plugin\Veil\Helper\VeilStewardTextHelper;
use Kanboard\Plugin\Veil\Helper\VeilTextHelper;
use Pimple\Exception\FrozenServiceException;

/**
 * Request start-up (spec R1, R2): exclusions first, then the text helper, then — once a user with privacy on is
 * known — the guards and the output buffer. Runs at app.bootstrap and again on auth.success.
 */
class Lifecycle extends Base
{
    private bool $started = false;
    private ?OutputFilter $filter = null;

    public function bootstrap(): void
    {
        if ($this->veilState->excluded()) {
            return;
        }
        $this->registerTextHelper();
        $this->activate();
    }

    public function authenticated(): void
    {
        if (!$this->veilState->excluded()) {
            $this->activate();
        }
    }

    public function filter(): ?OutputFilter
    {
        return $this->filter;
    }

    private function activate(): void
    {
        if ($this->started || !$this->veilState->active()) {
            return;
        }
        $this->started = true;
        $this->startBuffer();
    }

    private function startBuffer(): void
    {
        $state = $this->veilState;
        $container = $this->container;
        $this->filter = new OutputFilter(
            static function () use ($state, $container): Scrubber {
                $settings = $state->settings();
                $root = ['data-veil' => 'on', 'data-veil-style' => $settings['style']];
                if ($settings['avatars']) {
                    $root['data-veil-avatars'] = null;
                }

                return new Scrubber(
                    $container['veilDictionary']->matcher($state->userId(), $settings),
                    $settings['style'],
                    in_array('descriptions', $settings['categories'], true),
                    $root,
                    t('hidden'),
                );
            },
            static fn (): array => headers_list(),
            $this->request->isAjax(),
            self::failurePage(),
        );
        ob_start([$this->filter, 'callback']);
        $filter = $this->filter;
        register_shutdown_function(static fn () => $filter->flushFromShutdown());
    }

    private function registerTextHelper(): void
    {
        $class = VeilTextHelper::class;
        if (isset($this->container['stewardFeatures'])
            && class_exists(\Kanboard\Plugin\Steward\Helper\StewardTextHelper::class)
            && $this->container['stewardFeatures']->isEnabled('markdown')) {
            $class = VeilStewardTextHelper::class;
        }
        try {
            $this->helper->register('text', $class);
        } catch (FrozenServiceException) {
            $this->veilState->zonesUnavailable = true;
            $this->logger->error('Veil: the text helper was in use before Veil started; descriptions cannot be masked');
        }
    }

    private static function failurePage(): string
    {
        return '<!DOCTYPE html><html><head><meta charset="utf-8"><title>' . htmlspecialchars(t('Privacy'), ENT_QUOTES, 'UTF-8')
            . '</title></head><body><p>'
            . htmlspecialchars(t('Privacy mode could not prepare this page. Turn privacy off or reload.'), ENT_QUOTES, 'UTF-8')
            . '</p></body></html>';
    }
}
