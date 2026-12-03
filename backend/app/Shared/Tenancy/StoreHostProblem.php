<?php

namespace App\Shared\Tenancy;

use Symfony\Component\HttpFoundation\Response;

/**
 * Why a store host cannot show a store (decision #204). Each case has its own page in the
 * central website design (content::central.errors.store-host), HTTP status and texts
 * (content::site.errors.store.{value}_*). Store states the store's theme can render
 * (suspended, not launched, maintenance) keep their themed pages instead.
 */
enum StoreHostProblem: string
{
    /** A sub-domain of the platform that matches no store. */
    case NotFound = 'not_found';

    /** A platform sub-domain kept for the platform itself (admin, api, mail …). */
    case Reserved = 'reserved';

    /** A custom domain pointing at the platform that no store connected. */
    case DomainNotConnected = 'domain_not_connected';

    /** A custom domain a store added but has not verified yet. */
    case DomainPending = 'domain_pending';

    /** The store was closed by its owner or the platform. */
    case Closed = 'closed';

    /** The store is still being created (database, theme, first data). */
    case Preparing = 'preparing';

    public function status(): int
    {
        return match ($this) {
            self::Closed => Response::HTTP_GONE,
            self::Preparing => Response::HTTP_SERVICE_UNAVAILABLE,
            default => Response::HTTP_NOT_FOUND,
        };
    }

    /**
     * Seconds for Retry-After, null when retrying will not help.
     */
    public function retryAfter(): ?int
    {
        return $this === self::Preparing ? 120 : null;
    }

    public function icon(): string
    {
        return match ($this) {
            self::NotFound, self::Reserved => 'search',
            self::DomainNotConnected, self::DomainPending => 'globe',
            self::Closed => 'lock',
            self::Preparing => 'settings',
        };
    }
}
