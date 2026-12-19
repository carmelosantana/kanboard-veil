<?php

namespace Kanboard\Plugin\Veil\Api;

use JsonRPC\Exception\AccessDeniedException;
use Kanboard\Core\Base;

/**
 * JSON-RPC access to the caller's own privacy settings (spec F8). Responses are never masked. Only a user
 * signed in with their own credentials may call these: the application token (user "jsonrpc") has no user.
 */
class VeilProcedure extends Base
{
    /** @return array{enabled: bool, style: string, categories: list<string>, words: list<string>, hidden: list<int>, avatars: bool} */
    public function getMyVeilSettings(): array
    {
        return $this->veilSettings->get($this->caller());
    }

    /**
     * Change the given settings and keep the rest. Hidden project ids the caller cannot see are dropped.
     * Returns false, and writes nothing, when nothing is given or any value is invalid.
     */
    public function saveMyVeilSettings(
        mixed $enabled = null,
        mixed $style = null,
        mixed $categories = null,
        mixed $words = null,
        mixed $hidden = null,
        mixed $avatars = null,
    ): bool {
        $userId = $this->caller();
        $input = array_filter(compact('enabled', 'style', 'categories', 'words', 'hidden', 'avatars'), static fn ($v) => $v !== null);
        if ($input === []) {
            return false;
        }
        foreach (['enabled', 'avatars'] as $flag) {
            if (isset($input[$flag]) && !is_bool($input[$flag])) {
                return false;
            }
        }
        foreach (['categories', 'words', 'hidden'] as $list) {
            if (isset($input[$list]) && (!is_array($input[$list]) || !array_is_list($input[$list]))) {
                return false;
            }
        }

        return $this->veilSettings->save($userId, $input) === [];
    }

    private function caller(): int
    {
        $userId = (int) $this->userSession->getId();
        $username = $this->api->getUsername();
        if ($userId < 1 || !is_string($username) || $username === '' || $username === 'jsonrpc'
            || $username !== $this->userSession->getUsername()) {
            throw new AccessDeniedException();
        }

        return $userId;
    }
}
