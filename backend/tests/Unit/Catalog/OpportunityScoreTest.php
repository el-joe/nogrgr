<?php

use App\Modules\Catalog\Enums\CompetitionLevel;
use App\Modules\Catalog\Enums\OpportunityHeat;
use App\Modules\Catalog\Enums\OpportunityTrend;
use App\Modules\Catalog\Support\OpportunityScore;

/*
| Today's chances card maths (Figma 12:12050): trend from the 0–30 / 30–60 day order
| windows, heat from recent orders, competition from category peers, score, below-market
| band and the profit share of the store's unit price.
*/

it('derives the trend from the two 30-day windows', function (int $recent, int $prior, OpportunityTrend $trend): void {
    expect(OpportunityTrend::of($recent, $prior))->toBe($trend);
})->with([
    [5, 2, OpportunityTrend::Rising],
    [1, 4, OpportunityTrend::Falling],
    [3, 3, OpportunityTrend::Stable],
    [0, 0, OpportunityTrend::Stable],
]);

it('buckets heat by orders in the last 30 days', function (int $recent, OpportunityHeat $heat): void {
    expect(OpportunityHeat::of($recent))->toBe($heat);
})->with([[0, OpportunityHeat::Cool], [1, OpportunityHeat::Warm], [4, OpportunityHeat::Warm], [5, OpportunityHeat::Hot]]);

it('buckets competition by category peers', function (int $peers, CompetitionLevel $level): void {
    expect(CompetitionLevel::of($peers))->toBe($level);
})->with([[0, CompetitionLevel::Low], [1, CompetitionLevel::Low], [2, CompetitionLevel::Medium], [4, CompetitionLevel::Medium], [5, CompetitionLevel::High]]);

it('weights margin, heat and competition into a 0–100 score', function (): void {
    // 0.5 × 60 + 0.3 × 100 + 0.2 × 100 = 80
    expect(OpportunityScore::score(60.0, OpportunityHeat::Hot, CompetitionLevel::Low))->toBe(80)
        // 0.5 × 20 + 0.3 × 20 + 0.2 × 15 = 19
        ->and(OpportunityScore::score(20.0, OpportunityHeat::Cool, CompetitionLevel::High))->toBe(19)
        // margin is clamped to 0–100
        ->and(OpportunityScore::score(250.0, OpportunityHeat::Hot, CompetitionLevel::Low))->toBe(100)
        ->and(OpportunityScore::score(-10.0, OpportunityHeat::Warm, CompetitionLevel::Medium))->toBe(28);
});

it('bands the below-market estimate around the margin', function (): void {
    expect(OpportunityScore::belowMarket(30.0))->toBe(['low' => 25, 'high' => 35])
        ->and(OpportunityScore::belowMarket(90.0))->toBe(['low' => 76, 'high' => 99])
        ->and(OpportunityScore::belowMarket(0.0))->toBeNull();
});

it('computes the profit share of the unit price', function (): void {
    expect(OpportunityScore::profitPercent(2000, 12000))->toBe(16.7)
        ->and(OpportunityScore::profitPercent(100, 0))->toBe(0.0);
});
