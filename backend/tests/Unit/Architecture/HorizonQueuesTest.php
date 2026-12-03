<?php

use Symfony\Component\Finder\Finder;

/*
| RQA-VEN-002: every queue the app dispatches to — onQueue('x'), public $queue = 'x',
| const QUEUE = 'x' — is run by the Horizon supervisor, otherwise those jobs (store
| provisioning, notifications, mail) never run in production. Long jobs (LongQueue) run
| on the redis-long connection whose retry_after is above their timeout.
*/

it('runs every queue used in app/ on the Horizon supervisor', function (): void {
    $root = dirname(__DIR__, 3);
    $config = require $root.'/config/horizon.php';
    $supervised = collect($config['defaults'])->pluck('queue')->flatten()->unique()->all();

    $patterns = [
        '/->onQueue\(\s*[\'"]([\w.-]+)[\'"]\s*\)/',
        '/\$queue\s*=\s*[\'"]([\w.-]+)[\'"]/',
        '/const\s+(?:string\s+)?QUEUE\s*=\s*[\'"]([\w.-]+)[\'"]/',
    ];

    $used = [];

    foreach ((new Finder)->files()->in($root.'/app')->name('*.php') as $file) {
        $contents = $file->getContents();

        foreach ($patterns as $pattern) {
            if (preg_match_all($pattern, $contents, $matches) > 0) {
                foreach ($matches[1] as $queue) {
                    $used[$queue][] = $file->getRelativePathname();
                }
            }
        }
    }

    expect($used)->toHaveKeys(['provisioning', 'notifications', 'mail']);

    $missing = array_diff_key($used, array_flip($supervised));

    expect($missing)->toBe([], 'Queues used in app/ but not run by config/horizon.php: '.json_encode($missing));
});

it('lists the supervisor queues in priority order', function (): void {
    $config = require dirname(__DIR__, 3).'/config/horizon.php';

    expect($config['defaults']['supervisor-1']['queue'])->toBe(['default', 'notifications', 'mail'])
        ->and($config['defaults']['supervisor-long']['queue'])->toBe(['provisioning', 'long'])
        ->and($config['defaults']['supervisor-long']['connection'])->toBe('redis-long');
});

it('never lets Redis hand a running job to a second worker: retry_after above every timeout of its connection', function (): void {
    $root = dirname(__DIR__, 3);
    $horizon = require $root.'/config/horizon.php';
    $connections = (require $root.'/config/queue.php')['connections'];

    foreach ($horizon['defaults'] as $name => $supervisor) {
        expect($connections[$supervisor['connection']]['retry_after'])->toBeGreaterThan($supervisor['timeout'], $name.': retry_after must exceed the supervisor timeout');
    }

    // A job above the short supervisor's 60 s must run on the long connection (LongQueue).
    foreach ((new Finder)->files()->in($root.'/app')->name('*.php') as $file) {
        $contents = $file->getContents();

        if (preg_match('/public\s+int\s+\$timeout\s*=\s*(\d+)/', $contents, $match) !== 1) {
            continue;
        }

        $timeout = (int) $match[1];
        $long = str_contains($contents, 'RunsOnLongQueue');

        expect($timeout)->toBeLessThan($long ? $connections['redis-long']['retry_after'] : $connections['redis']['retry_after'], $file->getRelativePathname());

        if ($timeout > $horizon['defaults']['supervisor-1']['timeout']) {
            expect($long)->toBeTrue($file->getRelativePathname().' runs '.$timeout.' s: use RunsOnLongQueue');
            expect($timeout)->toBeLessThanOrEqual($horizon['defaults']['supervisor-long']['timeout'], $file->getRelativePathname());
        }
    }
});
