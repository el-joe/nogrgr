<?php

namespace App\Modules\Ai\Enums;

/**
 * Step 1 "Goal" of the Ad Studio: what the ad asks the viewer to do — sets the call to
 * action of the last scene and the script direction.
 */
enum VideoAdGoal: string
{
    case Sales = 'sales';
    case Traffic = 'traffic';
    case Awareness = 'awareness';
    case Launch = 'launch';
    case Offer = 'offer';

    public function label(): string
    {
        return (string) __('ai::ad_studio.studio.goals.'.$this->value, ['cta' => $this->cta()]);
    }

    /** Call-to-action text in the current locale. */
    public function cta(): string
    {
        return (string) __('ai::ad_studio.studio.ctas.'.$this->value);
    }

    public function prompt(): string
    {
        return match ($this) {
            self::Sales => 'Goal: drive sales; the last scene asks to shop now.',
            self::Traffic => 'Goal: send viewers to the store; the last scene asks to visit the store and learn more.',
            self::Awareness => 'Goal: brand and product awareness; the last scene invites to discover the product.',
            self::Launch => 'Goal: announce a new arrival; the last scene says it is new and available now.',
            self::Offer => 'Goal: promote a limited-time offer without inventing a discount; the last scene creates urgency to order soon.',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
