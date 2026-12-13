<?php

use App\Shared\Support\LimitStackTraces;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\ParallelTesting;

/*
| Decision #223: a runaway recursion logged ~50,000 frames (~8 MB) per error and filled the
| disk. The file channels keep the first `logging.max_trace_frames` frames of each trace.
*/

function recurseUntilThrown(int $depth): never
{
    $depth === 0 ? throw new RuntimeException('deep failure') : recurseUntilThrown($depth - 1);
}

it('keeps the first frames and the {main} frame, and summarises the rest', function (): void {
    $parser = LimitStackTraces::parser(3);
    $lines = ['#0 a.php(1): x()', '#1 b.php(2): y()', '#2 c.php(3): z()', '#3 d.php(4): w()', '#4 e.php(5): v()', '#5 {main}', '[previous exception] not a frame'];

    expect(array_values(array_filter(array_map($parser, $lines), fn (?string $line): bool => $line !== null)))->toBe([
        '#0 a.php(1): x()',
        '#1 b.php(2): y()',
        '#2 c.php(3): z()',
        "#3-4 [2 frames omitted]\n#5 {main}",
        '[previous exception] not a frame',
    ])->and($parser('#3 {main}'))->toBe('#3 {main}');
});

it('logs a deep recursion error in a few KB on the file channel', function (): void {
    $path = storage_path('framework/testing/trace-limit-'.(ParallelTesting::token() ?: '0').'.log');
    @unlink($path);
    config([
        'logging.max_trace_frames' => 20,
        'logging.channels.trace-limit' => ['driver' => 'single', 'path' => $path, 'tap' => [LimitStackTraces::class]],
    ]);

    try {
        recurseUntilThrown(5000);
    } catch (RuntimeException $exception) {
        Log::channel('trace-limit')->error($exception->getMessage(), ['exception' => $exception]);
    }

    $logged = (string) file_get_contents($path);
    @unlink($path);

    expect($logged)->toContain('deep failure')
        ->toContain('#19 ')
        ->not->toContain('#20 ')
        ->toMatch('/#20-\d+ \[\d+ frames omitted\]\n#\d+ \{main\}/')
        ->and(strlen($logged))->toBeLessThan(20_000);
});
