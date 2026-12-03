<?php

namespace App\Modules\Ai\Services\Providers;

use App\Modules\Ai\Enums\AiAction;
use App\Modules\Ai\Enums\AiCapability;
use App\Modules\Ai\Enums\AiProvider;

/**
 * The one capability map of the platform (decision #187): AI action × provider →
 * supported or not, with a translatable reason. Derived from AiAction::requires() and
 * AiProvider::capabilities(), so adding an action or a provider needs no second table.
 * Read by the admin settings (provider selects, matrix), the settings request
 * (validation) and AiClientFactory (enforcement).
 */
final class AiCapabilityMap
{
    public static function supports(AiAction $action, AiProvider $provider): bool
    {
        return self::missing($action, $provider) === [];
    }

    /**
     * Capabilities the action needs and the provider lacks: none when the provider covers
     * one of the action's requirement sets (AiAction::requirementSets()), else the missing
     * part of the first (native) set.
     *
     * @return list<AiCapability>
     */
    public static function missing(AiAction $action, AiProvider $provider): array
    {
        $first = null;

        foreach ($action->requirementSets() as $set) {
            $missing = array_values(array_filter($set, static fn (AiCapability $capability): bool => ! $provider->can($capability)));

            if ($missing === []) {
                return [];
            }

            $first ??= $missing;
        }

        return $first ?? [];
    }

    /**
     * The requirement set the provider serves the action with (null = none).
     *
     * @return list<AiCapability>|null
     */
    public static function servedWith(AiAction $action, AiProvider $provider): ?array
    {
        foreach ($action->requirementSets() as $set) {
            if (array_filter($set, static fn (AiCapability $capability): bool => ! $provider->can($capability)) === []) {
                return $set;
            }
        }

        return null;
    }

    /**
     * Why the provider cannot serve the action (null = it can).
     */
    public static function reason(AiAction $action, AiProvider $provider): ?string
    {
        $missing = self::missing($action, $provider);

        return $missing === [] ? null : $missing[0]->missingReason($provider);
    }

    /**
     * Providers able to serve the action (the only ones the admin select offers).
     *
     * @return list<AiProvider>
     */
    public static function providersFor(AiAction $action): array
    {
        return array_values(array_filter(AiProvider::cases(), static fn (AiProvider $provider): bool => self::supports($action, $provider)));
    }

    /**
     * value => label of the providers able to serve the action.
     *
     * @return array<string, string>
     */
    public static function options(AiAction $action): array
    {
        $options = [];

        foreach (self::providersFor($action) as $provider) {
            $options[$provider->value] = $provider->labelFor($action);
        }

        return $options;
    }

    /**
     * The whole matrix for the read-only table of the settings page.
     *
     * @return list<array{action: AiAction, cells: array<string, array{supported: bool, reason: string|null}>}>
     */
    public static function matrix(): array
    {
        $rows = [];

        foreach (AiAction::cases() as $action) {
            $cells = [];

            foreach (AiProvider::cases() as $provider) {
                $cells[$provider->value] = ['supported' => self::supports($action, $provider), 'reason' => self::reason($action, $provider)];
            }

            $rows[] = ['action' => $action, 'cells' => $cells];
        }

        return $rows;
    }
}
