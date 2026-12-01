<?php

use App\Modules\Billing\Enums\PlanLimit;
use App\Modules\Billing\Models\Plan;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Services\CategoryService;
use App\Modules\Platform\Models\Tenant;
use Illuminate\Support\Facades\Queue;

require_once __DIR__.'/RegistrationParityHelpers.php';

/*
| B-REG (decision #160): the store step offers the active top-level categories that hold
| published products, at most the plan's PlanLimit::Categories (null or 0 = unlimited,
| the old rule), and accepts a default profit of 0–1000 %.
*/

/**
 * @return list<Category> top-level categories, each with one published product
 */
function stockedCategories(int $count): array
{
    $categories = [];

    for ($i = 0; $i < $count; $i++) {
        $category = Category::factory()->create();
        Product::factory()->inCategory($category)->create();
        $categories[] = $category;
    }

    return $categories;
}

function categoryPlan(?int $limit): Plan
{
    return Plan::factory()->create(['limits' => [PlanLimit::Categories->value => $limit]]);
}

it('caps the categories at the plan limit', function (): void {
    Queue::fake();
    [$a, $b, $c] = stockedCategories(3);
    [$registration, $token] = parityStoreStep(categoryPlan(2));

    $this->get(parityLink($token))
        ->assertOk()
        ->assertSee('data-maximum-selection-length="2"', false)
        ->assertSee(__('platform::register.store.categories_hint_limit', ['count' => 2]));

    $this->post(route('central.register.complete.store'), parityStorePayload($token, ['category_ids' => [$a->id, $b->id, $c->id]]))
        ->assertSessionHasErrors('category_ids');

    $this->post(route('central.register.complete.store'), parityStorePayload($token, ['category_ids' => [$a->id, $b->id]]))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect(Tenant::query()->findOrFail($registration->fresh()->tenant_id)->selling_category_ids)->toBe([$a->id, $b->id]);
});

it('has no cap on an unlimited plan', function (): void {
    Queue::fake();
    $categories = stockedCategories(3);
    [, $token] = parityStoreStep(categoryPlan(null));

    $this->get(parityLink($token))->assertOk()->assertDontSee('data-maximum-selection-length', false);

    $this->post(route('central.register.complete.store'), parityStorePayload($token, ['category_ids' => array_map(fn (Category $category): int => $category->id, $categories)]))
        ->assertRedirect()
        ->assertSessionHasNoErrors();
});

it('treats a zero category quota as unlimited', function (): void {
    Queue::fake();
    $categories = stockedCategories(3);
    [$registration, $token] = parityStoreStep(categoryPlan(0));
    $ids = array_map(fn (Category $category): int => $category->id, $categories);

    $this->get(parityLink($token))
        ->assertOk()
        ->assertSee('name="category_ids[]"', false)
        ->assertDontSee('data-maximum-selection-length', false)
        ->assertSee(__('platform::register.store.categories_hint'));

    $this->post(route('central.register.complete.store'), parityStorePayload($token, ['category_ids' => $ids]))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect(Tenant::query()->findOrFail($registration->fresh()->tenant_id)->selling_category_ids)->toBe($ids);
});

it('hides categories without published products', function (): void {
    [$stocked] = stockedCategories(1);
    $empty = Category::factory()->create();
    $draftOnly = Category::factory()->create();
    Product::factory()->draft()->inCategory($draftOnly)->create();
    $parent = Category::factory()->create();
    Product::factory()->inCategory(Category::factory()->childOf($parent)->create())->create();

    $options = app(CategoryService::class)->registrationOptions();

    expect(array_keys($options))->toContain($stocked->id, $parent->id)
        ->not->toContain($empty->id, $draftOnly->id);
});

it('rejects an empty category the picker does not offer', function (): void {
    Queue::fake();
    [$stocked] = stockedCategories(1);
    $empty = Category::factory()->create();
    [, $token] = parityStoreStep(categoryPlan(null));

    $this->post(route('central.register.complete.store'), parityStorePayload($token, ['category_ids' => [$stocked->id, $empty->id]]))
        ->assertSessionHasErrors('category_ids.1');
});

it('accepts a default profit of up to 1000 percent', function (): void {
    Queue::fake();
    [$registration, $token] = parityStoreStep(categoryPlan(0));

    $this->post(route('central.register.complete.store'), parityStorePayload($token, ['profit_percent' => '1000.01']))
        ->assertSessionHasErrors('profit_percent');

    $this->post(route('central.register.complete.store'), parityStorePayload($token, ['profit_percent' => '1000']))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($registration->fresh()->profit_percent_bps)->toBe(100000);
});
