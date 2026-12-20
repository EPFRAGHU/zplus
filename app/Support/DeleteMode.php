<?php

namespace App\Support;

/**
 * "Show delete options" (sidebar switch). On by default for both agencies since v2.111.0 (owner, 20 Dec 2026: delete
 * at once any duplicate or mistake); the user may still switch it off for the session. What can be deleted is unchanged:
 * paid / locked records stay protected (App\Support\SafeDelete), and a refusal shows links that clear the blocker.
 */
final class DeleteMode
{
    public static function on(): bool
    {
        return (bool) session('delete_mode', true);
    }
}
