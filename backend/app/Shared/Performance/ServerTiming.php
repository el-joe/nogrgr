<?php

namespace App\Shared\Performance;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Routing\Events\PreparingResponse;
use Illuminate\Routing\Events\ResponsePrepared;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Support\Facades\Event;

/**
 * Dev-only request measurement (decision #188). When `app.server_timing` is on (default:
 * APP_ENV=local + APP_DEBUG) and the app is not in production, every HTTP response gets
 *
 *   Server-Timing: total;dur=123.4, db-central;dur=12.1;desc="14 q", db-tenant;dur=3.2;desc="6 q"
 *   X-Debug-Queries: central=14,tenant=6
 *
 * A request sent with `X-Perf-Log: 1` also appends one JSON line (URL, timings, every
 * statement run more than once with its count) to storage/logs/server-timing.log, which
 * is how N+1 patterns are found. Nothing is recorded or sent when the flag is off.
 */
final class ServerTiming
{
    /** @var array<string, array{count: int, ms: float}> */
    private array $connections = [];

    /** @var array<string, int> normalized SQL => executions */
    private array $statements = [];

    /** @var array<string, float> phase marks (microtime) */
    private array $marks = [];

    public function __construct(private readonly string $logPath) {}

    public static function enabled(Application $app): bool
    {
        return ! $app->isProduction() && (bool) config('app.server_timing', false) && ! $app->runningInConsole();
    }

    public static function register(Application $app): void
    {
        if (! self::enabled($app)) {
            return;
        }

        $recorder = new self(storage_path('logs/server-timing.log'));
        $app->instance(self::class, $recorder);

        Event::listen(QueryExecuted::class, static function (QueryExecuted $query) use ($recorder): void {
            $recorder->recordQuery($query->connectionName, (float) $query->time, $query->sql);
        });

        Event::listen(RouteMatched::class, static function () use ($recorder): void {
            $recorder->marks['route'] ??= microtime(true);
        });

        Event::listen(PreparingResponse::class, static function (PreparingResponse $event) use ($recorder): void {
            if ($event->response instanceof View) {
                $recorder->marks['render'] ??= microtime(true);
            }
        });

        Event::listen(ResponsePrepared::class, static function () use ($recorder): void {
            if (isset($recorder->marks['render'])) {
                $recorder->marks['rendered'] ??= microtime(true);
            }
        });

        Event::listen(RequestHandled::class, static function (RequestHandled $event) use ($recorder): void {
            $recorder->attach($event);
        });
    }

    public function recordQuery(string $connection, float $ms, string $sql): void
    {
        $this->connections[$connection] ??= ['count' => 0, 'ms' => 0.0];
        $this->connections[$connection]['count']++;
        $this->connections[$connection]['ms'] += $ms;

        $normalized = (string) preg_replace(['/\s+/', '/\b\d+\b/', "/'[^']*'/"], [' ', '?', '?'], $sql);
        $this->statements[$normalized] = ($this->statements[$normalized] ?? 0) + 1;
    }

    private function attach(RequestHandled $event): void
    {
        $start = defined('LARAVEL_START') ? (float) LARAVEL_START : (float) $event->request->server('REQUEST_TIME_FLOAT', microtime(true));
        $total = (microtime(true) - $start) * 1000;
        $metrics = [sprintf('total;dur=%.1f', $total)];

        if (isset($this->marks['route'])) {
            $metrics[] = sprintf('boot;dur=%.1f;desc="to route matched"', ($this->marks['route'] - $start) * 1000);
        }

        if (isset($this->marks['render'], $this->marks['rendered'])) {
            $metrics[] = sprintf('view;dur=%.1f;desc="Blade render"', ($this->marks['rendered'] - $this->marks['render']) * 1000);
        }
        $counts = [];

        foreach ($this->connections as $name => $stats) {
            $metrics[] = sprintf('db-%s;dur=%.1f;desc="%d q"', $name, $stats['ms'], $stats['count']);
            $counts[] = $name.'='.$stats['count'];
        }

        $event->response->headers->set('Server-Timing', implode(', ', $metrics));
        $event->response->headers->set('X-Debug-Queries', $counts === [] ? 'none' : implode(',', $counts));

        if ($event->request->headers->get('X-Perf-Log') !== '1') {
            return;
        }

        $repeated = array_filter($this->statements, static fn (int $count): bool => $count > 1);
        arsort($repeated);

        @file_put_contents($this->logPath, json_encode([
            'url' => $event->request->fullUrl(),
            'status' => $event->response->getStatusCode(),
            'total_ms' => round($total, 1),
            'connections' => $this->connections,
            'repeated' => $repeated,
            'statements' => array_keys($this->statements),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE).PHP_EOL, FILE_APPEND | LOCK_EX);
    }
}
