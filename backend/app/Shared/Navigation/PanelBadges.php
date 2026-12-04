<?php

namespace App\Shared\Navigation;

use App\Shared\Navigation\Contracts\PanelBadgeCounter;
use App\Shared\Support\RequestMemo;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Container\Container;

/**
 * Sidebar badge counts of a panel surface for the signed-in user: the merged output of
 * every PanelBadgeCounter tagged PanelBadgeCounter::TAG for that surface. Each counter
 * checks the user's permissions itself (no count for an item the user cannot open).
 * Used by the panel shell (first render) and the panels' badge JSON endpoints (live refresh).
 */
final class PanelBadges
{
    /**
     * Gate of the badge JSON endpoints: any signed-in member of an admin / vendor panel.
     */
    public const ABILITY = 'panel.badges';

    public function __construct(private readonly Container $container) {}

    /**
     * @return array<string, int> badge key => count
     */
    public function for(string $surface, ?Authenticatable $user): array
    {
        if ($user === null) {
            return [];
        }

        // Once per request: the shell and a dashboard showing the same counts both ask.
        return RequestMemo::remember('panel-badges:'.$surface.':'.$user::class.':'.$user->getAuthIdentifier(), function () use ($surface, $user): array {
            $counts = [];

            foreach ($this->container->tagged(PanelBadgeCounter::TAG) as $counter) {
                if ($counter instanceof PanelBadgeCounter && $counter->surface() === $surface) {
                    $counts = [...$counts, ...array_map('intval', $counter->counts($user))];
                }
            }

            return $counts;
        });
    }
}
