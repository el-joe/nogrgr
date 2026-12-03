<?php

namespace App\Modules\Ai\DTOs\Worker;

use App\Modules\Ai\Enums\AiCapability;
use App\Shared\DTOs\BaseDTO;

/**
 * The Python AI worker's /health report (decision #215): reachable or not, and per
 * capability whether it can run now (Piper voices present, CLIP loaded, ComfyUI reachable
 * with the Z-Image Turbo model, scraper installed) with its engine details.
 */
final class WorkerHealthData extends BaseDTO
{
    /**
     * @param  array<string, array<string, mixed>>  $capabilities  worker key => report
     */
    public function __construct(
        public readonly bool $reachable,
        public readonly ?string $version = null,
        public readonly array $capabilities = [],
        public readonly ?string $error = null,
        public readonly ?string $checkedAt = null,
    ) {}

    /**
     * @param  array<string, mixed>  $json
     */
    public static function fromResponse(array $json): self
    {
        $capabilities = [];

        foreach ((array) ($json['capabilities'] ?? []) as $key => $report) {
            if (is_string($key) && is_array($report)) {
                $capabilities[$key] = $report;
            }
        }

        return new self(true, is_string($json['version'] ?? null) ? $json['version'] : null, $capabilities, null, now()->toIso8601String());
    }

    public static function unreachable(string $error): self
    {
        return new self(false, null, [], mb_substr($error, 0, 300), now()->toIso8601String());
    }

    public function can(AiCapability $capability): bool
    {
        $key = $capability->workerKey();

        return $this->reachable && $key !== null && (bool) ($this->capabilities[$key]['available'] ?? false);
    }

    /**
     * One line per capability for the admin card / test detail.
     *
     * @return list<array{key: string, available: bool, detail: string}>
     */
    public function lines(): array
    {
        $lines = [];

        foreach (['scraper', 'tts', 'image_embeddings', 'image_generation'] as $key) {
            $report = $this->capabilities[$key] ?? [];
            $detail = match ($key) {
                'scraper' => (string) ($report['engine'] ?? ''),
                'tts' => implode(', ', array_map(static fn (string $language, string $voice): string => $language.': '.$voice, array_keys((array) ($report['voices'] ?? [])), array_values((array) ($report['voices'] ?? [])))),
                'image_embeddings' => trim((string) ($report['model'] ?? '').(isset($report['dims']) ? ' · '.$report['dims'].' dims' : '').(! empty($report['error']) ? ' · '.$report['error'] : '')),
                'image_generation' => trim((string) ($report['url'] ?? '').' · '.(string) ($report['model'] ?? '').(! empty($report['error']) ? ' · '.$report['error'] : ''), ' ·'),
            };
            $lines[] = ['key' => $key, 'available' => $this->reachable && (bool) ($report['available'] ?? false), 'detail' => $detail];
        }

        return $lines;
    }

    /**
     * @return array<string, mixed>
     */
    public function toStored(): array
    {
        return ['reachable' => $this->reachable, 'version' => $this->version, 'capabilities' => $this->capabilities, 'error' => $this->error, 'checked_at' => $this->checkedAt];
    }

    /**
     * @param  array<string, mixed>  $stored
     */
    public static function fromStored(array $stored): self
    {
        return new self((bool) ($stored['reachable'] ?? false), $stored['version'] ?? null, (array) ($stored['capabilities'] ?? []), $stored['error'] ?? null, $stored['checked_at'] ?? null);
    }
}
