<?php

namespace App\Modules\Ai\Enums;

/**
 * Step 2 "Script" of the Ad Studio: the job of each scene — hook, product, benefit,
 * proof, call to action. The ad length decides how many scenes there are.
 */
enum VideoAdSceneRole: string
{
    case Hook = 'hook';
    case Product = 'product';
    case Benefit = 'benefit';
    case Proof = 'proof';
    case Cta = 'cta';

    public function label(): string
    {
        return (string) __('ai::ad_studio.studio.roles.'.$this->value);
    }

    /**
     * Scene plan of an ad length.
     *
     * @return list<self>
     */
    public static function plan(int $duration): array
    {
        return match (true) {
            $duration <= 15 => [self::Hook, self::Product, self::Cta],
            $duration <= 30 => [self::Hook, self::Product, self::Benefit, self::Proof, self::Cta],
            default => [self::Hook, self::Product, self::Benefit, self::Benefit, self::Proof, self::Proof, self::Cta],
        };
    }

    /**
     * Start / end second of each scene of the plan (the hook is short, the rest share the time).
     *
     * @return list<array{0: int, 1: int}>
     */
    public static function timings(int $duration): array
    {
        $count = count(self::plan($duration));
        $hook = $duration <= 15 ? 3 : ($duration <= 30 ? 3 : 5);
        $rest = ($duration - $hook) / max(1, $count - 1);
        $times = [[0, $hook]];

        for ($index = 1; $index < $count; $index++) {
            $times[] = [(int) round($hook + $rest * ($index - 1)), (int) round($hook + $rest * $index)];
        }

        return $times;
    }
}
