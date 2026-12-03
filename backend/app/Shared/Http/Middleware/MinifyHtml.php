<?php

namespace App\Shared\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Drops the Blade indentation from storefront and central-website HTML pages (decision #191):
 * every run of spaces / tabs right after a line break is removed and blank lines collapse into
 * one line break. Rendering is unchanged — a line break is still whitespace, and leading
 * spaces collapse in normal flow and in `white-space: pre-line` — while `<pre>`, `<textarea>`,
 * `<script>` (JSON-LD / JSON islands) and `<style>` blocks are left byte for byte. A store home
 * with ~150 product cards loses ~13 % of its HTML. Panels, JSON, files and streams are untouched.
 */
final class MinifyHtml
{
    /** Route-name prefixes of the public pages that are minified. */
    private const ROUTE_PREFIXES = ['storefront.', 'central.'];

    private const PROTECTED_BLOCKS = '#<(pre|textarea|script|style)\b[^>]*>.*?</\1>#is';

    public function handle(Request $request, Closure $next): SymfonyResponse
    {
        $response = $next($request);

        if (! $this->applies($request, $response)) {
            return $response;
        }

        /** @var Response $response */
        $html = $response->getContent();

        if (! is_string($html) || $html === '') {
            return $response;
        }

        $response->setContent(self::minify($html));

        return $response;
    }

    public static function minify(string $html): string
    {
        $blocks = [];
        $masked = preg_replace_callback(self::PROTECTED_BLOCKS, static function (array $match) use (&$blocks): string {
            $blocks[] = $match[0];

            return "\x1A".(count($blocks) - 1)."\x1A";
        }, $html);

        if (! is_string($masked)) {
            return $html;
        }

        $minified = preg_replace(['/\n[ \t]+/', '/[ \t]+\n/', '/\n{2,}/'], ["\n", "\n", "\n"], $masked);

        if (! is_string($minified)) {
            return $html;
        }

        $restored = preg_replace_callback("/\x1A(\\d+)\x1A/", static fn (array $match): string => $blocks[(int) $match[1]], $minified);

        return is_string($restored) ? $restored : $html;
    }

    private function applies(Request $request, SymfonyResponse $response): bool
    {
        if (! $request->isMethod('GET') || ! $response instanceof Response || $response->getStatusCode() >= 300 && $response->getStatusCode() < 400) {
            return false;
        }

        if (! str_contains((string) $response->headers->get('Content-Type', 'text/html'), 'text/html')) {
            return false;
        }

        $name = $request->route()?->getName();

        if ($name === null) {
            return false;
        }

        foreach (self::ROUTE_PREFIXES as $prefix) {
            if (str_starts_with($name, $prefix)) {
                return true;
            }
        }

        return false;
    }
}
