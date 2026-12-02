<?php

namespace App\Modules\Storefront\Console;

use App\Modules\Platform\Models\Tenant;
use App\Modules\Storefront\Services\Catalog\ProductIndex;
use App\Shared\Support\StoreLayoutCache;
use App\Shared\Tenancy\TenantResolverCache;
use GuzzleHttp\Client;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Psr\Http\Message\ResponseInterface;

/**
 * Dev-only storefront measurement (decision #190): requests home, category listing, search,
 * a product page and the cart of each store against a running server and prints the server
 * time and query count per connection from the `Server-Timing` header
 * (App\Shared\Performance\ServerTiming, on with APP_ENV=local + APP_DEBUG).
 *
 *   php artisan storefront:perf --stores=vendor,elora,souqify --port=8000 --cold
 *   php artisan storefront:perf --email=… --password=…   (signed-in shopper with one cart line)
 *
 * `--cold` drops the store's storefront caches (product index, layout data, tenant resolver)
 * before the first request of each page; the next `--runs` requests are warm.
 */
class StorefrontPerfCommand extends Command
{
    protected $signature = 'storefront:perf
        {--stores=vendor,elora,souqify : Store slugs (sub-domains)}
        {--domain=localhost : Base domain, stores are slug.domain}
        {--port=8000 : Server port}
        {--locale=en : en or ar}
        {--runs=3 : Warm requests per page (the median is reported)}
        {--cold : Drop the store caches before the first request of every page}
        {--email= : Sign in as this shopper first (adds one product to the cart)}
        {--password= : Password of --email}
        {--log : Send X-Perf-Log so storage/logs/server-timing.log gets the repeated statements}';

    protected $description = 'Measure storefront server time and query counts (dev only)';

    public function handle(): int
    {
        if (app()->isProduction()) {
            $this->error('Development machines only.');

            return self::FAILURE;
        }

        $rows = [];

        foreach (array_filter(array_map('trim', explode(',', (string) $this->option('stores')))) as $slug) {
            $tenant = Tenant::query()->where('slug', $slug)->first();

            if ($tenant === null) {
                $this->warn("Unknown store {$slug}");

                continue;
            }

            $base = 'http://'.$slug.'.'.$this->option('domain').':'.$this->option('port');
            $jar = new CookieJar;
            $client = new Client(['base_uri' => $base, 'cookies' => $jar, 'http_errors' => false, 'allow_redirects' => false, 'timeout' => 60]);
            $client->get('/?lang='.$this->option('locale'));

            if ($this->option('email')) {
                $this->signIn($client, $tenant);
            }

            foreach ($this->pages($tenant) as $page => $path) {
                $cold = null;

                if ($this->option('cold')) {
                    $this->dropStoreCaches($tenant);
                    $cold = $this->measure($client, $path);
                }

                $warm = [];

                for ($i = 0; $i < max(1, (int) $this->option('runs')); $i++) {
                    $warm[] = $this->measure($client, $path);
                }

                usort($warm, static fn (array $a, array $b): int => $a['total'] <=> $b['total']);
                $median = $warm[intdiv(count($warm), 2)];
                $rows[] = [
                    $slug, $page, $median['status'],
                    $cold !== null ? $cold['total'].' / '.$cold['queries'] : '-',
                    $median['total'].' / '.$median['queries'],
                    $median['wall'],
                ];
            }
        }

        $this->table(['store', 'page', 'status', 'cold ms / queries', 'warm ms / queries', 'warm wall ms'], $rows);

        return self::SUCCESS;
    }

    /**
     * @return array<string, string>
     */
    private function pages(Tenant $tenant): array
    {
        $product = tenancy()->find($tenant->getTenantKey())?->run(static fn (): ?object => DB::connection('tenant')->table('store_products')
            ->where('is_active', true)->whereNotNull('central_product_id')->orderBy('id')->first(['id', 'slug']));

        $productPath = $product !== null ? '/products/'.$product->id.($product->slug ? '/'.$product->slug : '') : '/';
        $location = (new Client(['base_uri' => 'http://'.$tenant->slug.'.'.$this->option('domain').':'.$this->option('port'), 'http_errors' => false, 'allow_redirects' => false]))
            ->get($productPath)->getHeaderLine('Location');

        if ($location !== '') {
            $productPath = (string) parse_url($location, PHP_URL_PATH);
        }

        return [
            'home' => '/',
            'listing' => '/category',
            'search' => '/search?q=a',
            'product' => $productPath,
            'cart' => '/cart',
        ];
    }

    /**
     * @return array{status: int, total: string, queries: string, wall: string}
     */
    private function measure(Client $client, string $path): array
    {
        $started = microtime(true);
        $response = $client->get($path, ['headers' => $this->option('log') ? ['X-Perf-Log' => '1'] : []]);
        $wall = (microtime(true) - $started) * 1000;

        return [
            'status' => $response->getStatusCode(),
            'total' => $this->metric($response, 'total') ?? '?',
            'queries' => $response->getHeaderLine('X-Debug-Queries') ?: '?',
            'wall' => sprintf('%.0f', $wall),
        ];
    }

    private function metric(ResponseInterface $response, string $name): ?string
    {
        return preg_match('/(?:^|,\s*)'.preg_quote($name, '/').';dur=([\d.]+)/', $response->getHeaderLine('Server-Timing'), $match) === 1
            ? sprintf('%.0f', (float) $match[1])
            : null;
    }

    private function signIn(Client $client, Tenant $tenant): void
    {
        $token = $this->csrf((string) $client->get('/account/login')->getBody());
        $response = $client->post('/account/login', ['form_params' => [
            '_token' => $token,
            'email' => (string) $this->option('email'),
            'password' => (string) $this->option('password'),
        ]]);

        if ($response->getStatusCode() !== 302) {
            $this->warn('Sign-in did not redirect (status '.$response->getStatusCode().').');
        }

        $page = $this->pages($tenant)['product'];
        $id = (int) explode('/', trim($page, '/'))[1];
        $token = $this->csrf((string) $client->get('/cart')->getBody());
        $client->post('/store-api/v1/cart/items', [
            'headers' => ['X-CSRF-TOKEN' => $token, 'Accept' => 'application/json'],
            'json' => ['store_product_id' => $id, 'quantity' => 1],
        ]);
    }

    /**
     * Cold start of one store: layout data, product index and host → store lookup.
     */
    private function dropStoreCaches(Tenant $tenant): void
    {
        StoreLayoutCache::bump($tenant->getTenantKey());
        ProductIndex::bump((int) $tenant->getTenantKey());
        TenantResolverCache::forgetTenant($tenant);
    }

    private function csrf(string $html): string
    {
        return preg_match('/name="csrf-token" content="([^"]+)"|name="_token" value="([^"]+)"/', $html, $match) === 1
            ? ($match[1] !== '' ? $match[1] : $match[2])
            : '';
    }
}
