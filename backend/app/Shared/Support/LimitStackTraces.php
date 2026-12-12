<?php

namespace App\Shared\Support;

use Closure;
use Illuminate\Log\Logger as LaravelLogger;
use Monolog\Formatter\LineFormatter;
use Monolog\Handler\FormattableHandlerInterface;
use Monolog\Logger;

/**
 * Log channel tap (config/logging.php `tap`): keeps the first `logging.max_trace_frames`
 * frames of every logged stack trace (each previous exception's trace too) and replaces the
 * rest with one "frames omitted" line before the `{main}` frame. A runaway recursion
 * otherwise logs ~50,000 frames (~8 MB) per error and can fill the disk (decision #223).
 */
class LimitStackTraces
{
    public function __invoke(LaravelLogger $logger): void
    {
        $monolog = $logger->getLogger();

        if (! $monolog instanceof Logger) {
            return;
        }

        foreach ($monolog->getHandlers() as $handler) {
            if ($handler instanceof FormattableHandlerInterface && ($formatter = $handler->getFormatter()) instanceof LineFormatter) {
                $formatter->includeStacktraces(true, self::parser(max(1, (int) config('logging.max_trace_frames', 60))));
            }
        }
    }

    /**
     * Per-line trace filter: Monolog drops the lines it returns null for.
     */
    public static function parser(int $maxFrames): Closure
    {
        return static function (string $line) use ($maxFrames): ?string {
            if (preg_match('/^#(\d+) (.*)$/s', $line, $match) !== 1) {
                return $line;
            }

            $frame = (int) $match[1];

            if ($frame < $maxFrames) {
                return $line;
            }

            if ($match[2] !== '{main}') {
                return null;
            }

            return $frame === $maxFrames
                ? $line
                : sprintf('#%d-%d [%d frames omitted]', $maxFrames, $frame - 1, $frame - $maxFrames)."\n".$line;
        };
    }
}
