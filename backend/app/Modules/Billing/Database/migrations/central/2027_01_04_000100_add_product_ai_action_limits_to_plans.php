<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Product AI actions (decision #218): every existing plan gets the client's starting values
 * for the new quotas — 20 social post runs and 30 price data runs a month, social history
 * kept 90 days and price history 30 days. A plan that already sets a key keeps its value;
 * the admin edits them like every other plan limit.
 */
return new class extends Migration
{
    /** @var array<string, int> */
    private const DEFAULTS = [
        'ai_social_runs' => 20,
        'ai_price_runs' => 30,
        'ai_social_history_days' => 90,
        'ai_price_history_days' => 30,
    ];

    public function up(): void
    {
        DB::table('plans')->orderBy('id')->each(function (object $plan): void {
            $limits = json_decode((string) ($plan->limits ?? ''), true);
            $limits = is_array($limits) ? $limits : [];

            foreach (self::DEFAULTS as $key => $value) {
                if (! array_key_exists($key, $limits)) {
                    $limits[$key] = $value;
                }
            }

            DB::table('plans')->where('id', $plan->id)->update(['limits' => json_encode($limits)]);
        });
    }

    public function down(): void
    {
        DB::table('plans')->orderBy('id')->each(function (object $plan): void {
            $limits = json_decode((string) ($plan->limits ?? ''), true);

            if (! is_array($limits)) {
                return;
            }

            DB::table('plans')->where('id', $plan->id)->update(['limits' => json_encode(array_diff_key($limits, self::DEFAULTS))]);
        });
    }
};
