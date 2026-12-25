<?php

namespace Kanboard\Plugin\Veil\Core;

use Kanboard\Core\Base;
use Kanboard\Plugin\Veil\Helper\VeilStewardTextHelper;
use Kanboard\Plugin\Veil\Helper\VeilTextHelper;
use Kanboard\Model\ProjectModel;
use Kanboard\Model\ProjectUserRoleModel;
use Kanboard\Plugin\Veil\Model\VeilChatProjectModel;
use Kanboard\Plugin\Veil\Model\VeilProjectModel;
use Kanboard\Plugin\Veil\Model\VeilProjectUserRoleModel;
use Pimple\Exception\FrozenServiceException;

/**
 * Request start-up (spec R1, R2): exclusions first, then the text helper, then — once a user with privacy on is
 * known — the guards and the output buffer. Runs at app.bootstrap and again on auth.success.
 */
class Lifecycle extends Base
{
    /** Bounded list of return paths for independent hidden tabs. */
    public const HIDDEN_PAGES = 'veil_hidden_page';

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
        $guard = new Guard($this->container);
        if ($guard->isRefusedSave()) {
            $message = t('Privacy is on, so saving is off. Turn privacy off to save changes.');
            if ($this->request->isAjax()) {
                $this->response->json(['error' => $message], 403);
            } else {
                $this->flash->failure($message);
                $this->response->redirect($guard->returnPath());
            }

            return;
        }
        $this->swapModels();
        if ($guard->isHiddenRequest()) {
            $params = ['plugin' => 'Veil'];
            // Only an opaque key travels in the neutral URL, even when several tabs refresh at once.
            if ($this->request->getMethod() === 'GET' && !$this->request->isAjax()) {
                $params['back'] = bin2hex(random_bytes(12));
                $pages = (array) session_get(self::HIDDEN_PAGES);
                $pages[$params['back']] = (string) $this->request->getUri();
                session_set(self::HIDDEN_PAGES, array_slice($pages, -32, null, true));
            }
            $this->response->redirect($this->helper->url->to('VeilController', 'hidden', $params));

            return;
        }
        $this->startBuffer();
    }

    /**
     * Spec R6: filtered models, swapped in only while privacy is on. A model another plugin already replaced is
     * extended when Veil knows it (AgentChat), otherwise left alone and logged; hidden names are still masked.
     */
    private function swapModels(): void
    {
        $this->swap('projectUserRoleModel', [ProjectUserRoleModel::class => VeilProjectUserRoleModel::class]);
        $this->swap('projectModel', [
            ProjectModel::class => VeilProjectModel::class,
            'Kanboard\\Plugin\\AgentChat\\Model\\ProjectModelWithChatFiles' => VeilChatProjectModel::class,
        ]);
    }

    /** @param array<string, string> $replacements registered class => Veil class */
    private function swap(string $service, array $replacements): void
    {
        $current = get_class($this->container[$service]);
        $replacement = $replacements[$current] ?? null;
        if ($replacement === null) {
            if (!in_array($current, $replacements, true)) {
                $this->logger->warning("Veil: $service is $current; hidden projects stay listed there (their names are masked)");
            }

            return;
        }
        unset($this->container[$service]);
        $this->container[$service] = static fn ($c) => new $replacement($c);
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
                    t('Read-only while privacy is on'),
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
