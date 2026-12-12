<?php

use App\Modules\Storefront\Services\Catalog\ProductIndex;
use Illuminate\Contracts\Cache\Repository;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

require_once __DIR__.'/../Commerce/StoreApiHelpers.php';

/*
| Decision #223: a cold product index is built by one request under the build lock. A request
| whose wait for that lock runs out answers 503 + Retry-After instead of building the whole
| catalog beside the running build (the stampede that saturated every PHP worker).
*/

/**
 * Runs $callback in the store. $request() gives a fresh index service (one per simulated request)
 * and its cache key; $cache is the store the index reads, shared by every request of the run.
 *
 * @template T
 *
 * @param  Closure(Closure(): array{0: ProductIndex, 1: string}, Repository): T  $callback
 * @return T
 */
function inStoreIndex(object $shop, Closure $callback): mixed
{
    return $shop->tenant->run(function () use ($callback): mixed {
        $request = function (): array {
            app()->forgetScopedInstances();
            $index = app(ProductIndex::class);

            return [$index, (fn (): string => $this->key())->call($index)];
        };

        return $callback($request, app('cache')->store());
    });
}

/**
 * Runs $read while another request holds the build lock of $key; returns its result or the 503.
 */
function whileBuildLocked(Repository $cache, string $key, Closure $read): mixed
{
    $running = $cache->lock($key.':build', 300);
    expect($running->get())->toBeTrue();

    try {
        return $read();
    } catch (ServiceUnavailableHttpException $exception) {
        return $exception;
    } finally {
        $running->release();
    }
}

beforeEach(function (): void {
    config(['storefront.index.build_wait_seconds' => 0, 'storefront.index.retry_after_seconds' => 7]);
});

it('answers 503 with Retry-After instead of building beside a running build', function (): void {
    [$result, $built] = inStoreIndex(shopSetup(), function (Closure $request, Repository $cache): array {
        [$index, $key] = $request();

        return [whileBuildLocked($cache, $key, fn (): array => $index->entries()), $cache->has($key.':meta')];
    });

    expect($result)->toBeInstanceOf(ServiceUnavailableHttpException::class)
        ->and($result->getStatusCode())->toBe(503)
        ->and($result->getHeaders())->toBe(['Retry-After' => 7])
        ->and($built)->toBeFalse();
});

it('serves the finished build to the next request even while the lock is held', function (): void {
    [$first, $second] = inStoreIndex(shopSetup(), function (Closure $request, Repository $cache): array {
        [$index] = $request();
        $first = array_keys($index->entries());
        [$next, $key] = $request();

        return [$first, whileBuildLocked($cache, $key, fn (): array => array_keys($next->entries()))];
    });

    expect($first)->not->toBe([])
        ->and($second)->toBe($first);
});

it('rebuilds an evicted slice under the lock, not beside a running build', function (): void {
    [$result, $restored] = inStoreIndex(shopSetup(), function (Closure $request, Repository $cache): array {
        [$index] = $request();
        $index->entries();
        [$next, $key] = $request();
        $cache->forget($key.':c0');

        return [whileBuildLocked($cache, $key, fn (): array => $next->entries()), $cache->has($key.':c0')];
    });

    expect($result)->toBeInstanceOf(ServiceUnavailableHttpException::class)
        ->and($restored)->toBeFalse();
});

it('rebuilds an evicted slice when no other build is running', function (): void {
    [$before, $after] = inStoreIndex(shopSetup(), function (Closure $request, Repository $cache): array {
        [$index] = $request();
        $before = array_keys($index->entries());
        [$next, $key] = $request();
        $cache->forget($key.':c0');

        return [$before, array_keys($next->entries())];
    });

    expect($after)->toBe($before);
});
