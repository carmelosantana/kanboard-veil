<?php

namespace Kanboard\Plugin\Veil\Controller;

use Kanboard\Controller\BaseController;
use Kanboard\Core\Controller\AccessForbiddenException;
use Kanboard\Plugin\Veil\Core\Guard;
use Kanboard\Plugin\Veil\Core\Lifecycle;

/**
 * The privacy toggle, the settings page and the neutral page shown for a hidden project (spec F1–F3, F5).
 * Every action works on the session user only: a user_id naming anyone else is refused, admins included.
 */
class VeilController extends BaseController
{
    public function toggle(): void
    {
        // Harbor's row posts a form; core's dropdown fallback is a link carrying the token, as core's logout is,
        // because core's dropdown removes its menu before a form inside it can submit.
        if ($this->request->isPost()) {
            $this->checkCSRFForm();
        } else {
            $this->checkCSRFParam();
        }
        $userId = $this->ownUserId();

        $mode = $this->request->getStringParam('mode');
        if (!in_array($mode, ['on', 'off'], true)) {
            $this->response->json(['error' => 'Unknown privacy mode'], 400);
            return;
        }

        $this->veilSettings->setEnabled($userId, $mode === 'on');
        $this->response->redirect($this->returnTo());
    }

    public function show(array $values = [], array $errors = [], ?string $newWords = null): void
    {
        $userId = $this->ownUserId();
        $settings = $this->veilSettings->get($userId);

        $this->response->html($this->helper->layout->user('Veil:settings/show', [
            'user' => $this->userModel->getById($userId),
            'title' => t('Privacy'),
            'settings' => $settings,
            'values' => $values + $settings,
            'errors' => $errors,
            'new_words' => $newWords,
            // While privacy is on the page names no hidden project and no saved word (spec R7).
            'projects' => $settings['enabled'] ? [] : $this->veilSettings->accessibleProjects($userId),
        ]));
    }

    public function save(): void
    {
        if (!$this->requirePost()) {
            return;
        }
        $userId = $this->ownUserId();
        $current = $this->veilSettings->get($userId);
        $form = $this->request->getValues();
        $input = [];

        foreach (['enabled', 'avatars', 'style'] as $field) {
            if (array_key_exists($field, $form)) {
                $input[$field] = $form[$field];
            }
        }
        if (array_key_exists('categories', $form)) {
            $input['categories'] = self::filled($form['categories']);
        }
        $newWords = null;
        if (array_key_exists('words', $form)) {
            $newWords = is_string($form['words']) ? $form['words'] : '';
            $typed = self::lines($newWords);
            // While privacy is on, the saved words are not on the page, so the field only adds to them.
            $input['words'] = $current['enabled'] ? array_merge($current['words'], $typed) : $typed;
        }
        if (array_key_exists('hidden', $form) && !$current['enabled']) {
            $input['hidden'] = self::filled($form['hidden']);
        }

        $errors = $this->veilSettings->save($userId, $input);
        if ($errors !== []) {
            [$values] = $this->veilSettings->validate($userId, array_diff_key($input, $errors));
            $this->show($values, $errors, $newWords);
            return;
        }

        $this->flash->success(t('Privacy settings saved.'));
        $this->response->redirect($this->helper->url->to('VeilController', 'show', ['plugin' => 'Veil']));
    }

    /** The neutral page. Once privacy is off it has nothing to hide, so it gives way to the page it stood in for. */
    public function hidden(): void
    {
        if (!$this->veilState->active()) {
            $back = $this->request->getStringParam('back');
            if (!is_string($back)) {
                $back = '';
            }
            $pages = (array) session_get(Lifecycle::HIDDEN_PAGES);
            $page = $pages[$back] ?? '';
            unset($pages[$back]);
            session_set(Lifecycle::HIDDEN_PAGES, $pages);
            $this->response->redirect($this->localPage($page));
            return;
        }
        $this->response->html($this->helper->layout->app('Veil:hidden', ['title' => t('Hidden')]));
    }

    private function requirePost(): bool
    {
        if ($this->request->isPost()) {
            $this->checkCSRFForm();
            return true;
        }
        $this->response->withHeader('Allow', 'POST')->status(405);

        return false;
    }

    private function ownUserId(): int
    {
        $userId = (int) $this->userSession->getId();
        foreach ([$this->request->getStringParam('user_id'), $this->request->getRawValue('user_id')] as $asked) {
            if ($userId > 0 && ($asked === null || $asked === '' || $asked === (string) $userId)) {
                continue;
            }
            throw new AccessForbiddenException();
        }
        if ($userId <= 0) {
            throw new AccessForbiddenException();
        }

        return $userId;
    }

    private function returnTo(): string
    {
        $returnTo = $this->request->isPost()
            ? $this->request->getRawValue('return_to')
            : $this->request->getStringParam('return_to');
        return $this->localPage($returnTo);
    }

    private function localPage(mixed $returnTo): string
    {
        // Accept only an origin-relative URL, as Harbor's density and theme forms do.
        if (!is_string($returnTo) || !preg_match('~^/(?!/)~', $returnTo)
            || str_contains($returnTo, '\\') || preg_match('/[[:cntrl:]]/', $returnTo)
            || Guard::carriesToken($returnTo)) {
            return $this->helper->url->to('DashboardController', 'show');
        }

        return $returnTo;
    }

    /** @return list<mixed> the posted list without the empty companion value the form sends */
    private static function filled(mixed $list): array
    {
        return array_values(array_filter(is_array($list) ? $list : [], static fn ($v) => $v !== ''));
    }

    /** @return list<string> */
    private static function lines(string $text): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R/u', $text) ?: []), static fn ($l) => $l !== ''));
    }
}
