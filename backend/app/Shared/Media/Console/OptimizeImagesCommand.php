<?php

namespace App\Shared\Media\Console;

use App\Shared\Media\ImageOptimizer;
use App\Shared\Media\ImagePlacement;
use App\Shared\Media\StoredImage;
use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Stancl\Tenancy\Contracts\Tenant;
use Throwable;

/**
 * Backfill for decision #171: converts every image already stored (central DB +
 * every tenant DB) into the ImageOptimizer output of its placement (AVIF main +
 * sized copies) and repoints every DB reference.
 *
 *  - Column targets: one path column per row (+ companion columns such as
 *    `catalog_media.avif_path` / `webp_path` / size, banner width / height).
 *  - Setting targets: a path stored as a JSON string in a key / value settings table.
 *  - Text targets: paths or URLs inside JSON / text (page-builder layouts, product
 *    overrides, order line image snapshots) are rewritten to the converted file; for
 *    targets with a placement, files found there are converted too.
 *
 * Idempotent (already-optimized references are skipped, a reference whose original is
 * gone but whose converted file exists is just repointed), chunked by id, and the
 * original file is deleted only after its reference was updated. Missing or
 * undecodable files are counted and left alone. `--shard=i/n` splits the rows by id so
 * several processes can share a run.
 */
class OptimizeImagesCommand extends Command
{
    protected $signature = 'images:optimize-avif
        {--dry-run : Count what would change, write nothing}
        {--tenant=* : Only these tenant ids (central is skipped unless --central is also given)}
        {--central : Only the central database (or central + the --tenant ids)}
        {--chunk=100 : Rows per chunk}
        {--shard= : i/n - only rows whose id % n = i (run n processes in parallel)}';

    protected $description = 'Convert stored images (central + tenants) to AVIF in their placement sizes and update every DB reference';

    /** Runtime disk on the central `public` root, for central files referenced from tenant DBs. */
    private const CENTRAL_DISK = 'images_central_public';

    private const TOKEN = '~(?<path>(?:[A-Za-z0-9_\-.]+(?:\\\\?/))+[A-Za-z0-9_\-.]+)\.(?<ext>jpe?g|png|webp)(?=["\'?\s)\\\\]|$)~i';

    /** @var array<string, array{converted: int, repointed: int, optimized: int, missing: int, skipped: int, before: int, after: int}> */
    private array $report = [];

    /** @var array<string, string> disk:path => converted path, within this run */
    private array $moved = [];

    public function handle(ImageOptimizer $optimizer): int
    {
        config(['filesystems.disks.'.self::CENTRAL_DISK => config('filesystems.disks.public')]);
        $tenantIds = array_values(array_filter(array_map('strval', (array) $this->option('tenant'))));
        $dryRun = (bool) $this->option('dry-run');

        if ($dryRun) {
            $this->components->warn('Dry run: nothing is written.');
        }

        if ($tenantIds === [] || $this->option('central')) {
            $this->components->info('Central database');
            $this->scope('central', $optimizer, $dryRun);
        }

        if ($this->option('central') && $tenantIds === []) {
            return $this->summary();
        }

        $query = tenancy()->query()->orderBy('id');

        if ($tenantIds !== []) {
            $query->whereIn('id', $tenantIds);
        }

        foreach ($query->cursor() as $tenant) {
            /** @var Tenant $tenant */
            $this->components->info('Tenant '.$tenant->getTenantKey());
            $this->moved = [];

            try {
                $tenant->run(fn () => $this->scope('tenant '.$tenant->getTenantKey(), $optimizer, $dryRun));
            } catch (Throwable $exception) {
                $this->components->error('Tenant '.$tenant->getTenantKey().' skipped: '.$exception->getMessage());
            }
        }

        return $this->summary();
    }

    private function scope(string $scope, ImageOptimizer $optimizer, bool $dryRun): void
    {
        $tenant = str_starts_with($scope, 'tenant');

        foreach ($tenant ? $this->tenantColumns() : $this->centralColumns() as $target) {
            $this->column($scope, $target, $optimizer, $dryRun);
        }

        foreach ($tenant ? $this->tenantSettings() : $this->centralSettings() as $target) {
            $this->setting($scope, $target, $optimizer, $dryRun);
        }

        foreach ($tenant ? $this->tenantTexts() : [] as $target) {
            $this->text($scope, $target, $optimizer, $dryRun);
        }
    }

    /**
     * @param  array{table: string, column: string, placement: ImagePlacement, where?: callable, companions?: callable, previous?: list<string>}  $target
     */
    private function column(string $scope, array $target, ImageOptimizer $optimizer, bool $dryRun): void
    {
        ['table' => $table, 'column' => $column, 'placement' => $placement] = $target;

        if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
            return;
        }

        $key = $scope.' · '.$table.'.'.$column;
        $extension = $placement->format()->extension();
        $query = DB::table($table)->whereNotNull($column)->where($column, '!=', '')->where($column, 'not like', '%.'.$extension);

        if (isset($target['where'])) {
            ($target['where'])($query);
        }

        $this->shard($query);
        $total = (clone $query)->count();
        $this->line("  {$table}.{$column}: {$total} to convert");

        if ($total === 0 || $dryRun) {
            $this->tally($key, 'skipped', 0);

            return;
        }

        $bar = $this->output->createProgressBar($total);

        $query->chunkById((int) $this->option('chunk'), function ($rows) use ($target, $placement, $optimizer, $key, $table, $column, $bar): void {
            foreach ($rows as $row) {
                $disk = isset($row->disk) && is_string($row->disk) ? $row->disk : 'public';
                $path = (string) $row->{$column};
                $result = $this->convert($disk, $path, $placement, $optimizer, $key);
                $bar->advance();

                if ($result === null) {
                    continue;
                }

                [$newPath, $stored] = $result;
                $updates = [$column => $newPath, ...(isset($target['companions']) ? ($target['companions'])($newPath, $stored) : [])];
                DB::table($table)->where('id', $row->id)->update($updates);

                $old = [$path];

                foreach ($target['previous'] ?? [] as $previous) {
                    $old[] = $row->{$previous} ?? null;
                }

                $this->discard($disk, $old, $newPath, $placement, $optimizer);
            }
        });

        $bar->finish();
        $this->newLine();
    }

    /**
     * @param  array{table: string, where: array<string, string>, placement: ImagePlacement}  $target
     */
    private function setting(string $scope, array $target, ImageOptimizer $optimizer, bool $dryRun): void
    {
        if (! Schema::hasTable($target['table'])) {
            return;
        }

        $row = DB::table($target['table'])->where($target['where'])->first();
        $raw = $row->value ?? null;
        $path = is_string($raw) ? json_decode($raw, true) : null;
        $path = is_string($path) ? $path : (is_string($raw) && ! str_starts_with($raw, '"') ? $raw : null);
        $extension = $target['placement']->format()->extension();

        if ($row === null || $path === null || $path === '' || str_ends_with(strtolower($path), '.'.$extension)) {
            return;
        }

        $key = $scope.' · '.$target['table'].'['.implode('.', $target['where']).']';
        $this->line("  {$key}: 1 to convert");

        if ($dryRun) {
            return;
        }

        $result = $this->convert('public', $path, $target['placement'], $optimizer, $key);

        if ($result === null) {
            return;
        }

        DB::table($target['table'])->where('id', $row->id)->update(['value' => json_encode($result[0], JSON_UNESCAPED_SLASHES)]);
        $this->discard('public', [$path], $result[0], $target['placement'], $optimizer);
    }

    /**
     * @param  array{table: string, columns: list<string>, placement: ImagePlacement|null}  $target
     */
    private function text(string $scope, array $target, ImageOptimizer $optimizer, bool $dryRun): void
    {
        $table = $target['table'];

        if (! Schema::hasTable($table)) {
            return;
        }

        $columns = array_values(array_filter($target['columns'], static fn (string $column): bool => Schema::hasColumn($table, $column)));

        if ($columns === []) {
            return;
        }

        $key = $scope.' · '.$table.' ('.implode(', ', $columns).')';
        $query = DB::table($table)->select(['id', ...$columns])->where(function ($query) use ($columns): void {
            foreach ($columns as $column) {
                $query->orWhereRaw('`'.$column.'` regexp ?', ['\\.(jpe?g|png|webp)']);
            }
        });
        $this->shard($query);
        $total = (clone $query)->count();
        $this->line("  {$table}: {$total} rows with raster references");

        if ($total === 0 || $dryRun) {
            return;
        }

        $query->chunkById((int) $this->option('chunk'), function ($rows) use ($table, $columns, $target, $optimizer, $key): void {
            foreach ($rows as $row) {
                $updates = [];
                $discard = [];

                foreach ($columns as $column) {
                    $value = $row->{$column};

                    if (! is_string($value) || $value === '') {
                        continue;
                    }

                    $rewritten = preg_replace_callback(self::TOKEN, function (array $match) use ($target, $optimizer, $key, &$discard): string {
                        $escaped = str_contains($match['path'], '\\/');
                        $path = str_replace('\\/', '/', $match[0]);
                        [$diskName, $relative] = $this->locate($path);
                        $disk = Storage::disk($diskName);
                        $base = substr($relative, 0, -strlen($match['ext']) - 1);

                        if (isset($this->moved[$diskName.':'.$relative])) {
                            $new = $this->moved[$diskName.':'.$relative];
                        } elseif (! $disk->exists($relative) && $disk->exists($base.'.avif')) {
                            $new = $base.'.avif';
                        } elseif ($target['placement'] !== null && $diskName === 'public' && $disk->exists($relative)) {
                            $result = $this->convert($diskName, $relative, $target['placement'], $optimizer, $key);

                            if ($result === null) {
                                return $match[0];
                            }

                            $new = $result[0];
                            $discard[] = [$relative, $new, $target['placement']];
                        } else {
                            return $match[0];
                        }

                        $this->tally($key, 'repointed', 1);
                        $replaced = substr($path, 0, strlen($path) - strlen($relative)).$new;

                        return $escaped ? str_replace('/', '\\/', $replaced) : $replaced;
                    }, $value);

                    if (is_string($rewritten) && $rewritten !== $value) {
                        $updates[$column] = $rewritten;
                    }
                }

                if ($updates !== []) {
                    DB::table($table)->where('id', $row->id)->update($updates);
                }

                foreach ($discard as [$old, $new, $placement]) {
                    $this->discard('public', [$old], $new, $placement, $optimizer);
                }
            }
        });
    }

    /**
     * Converts one referenced file. Returns [new path, stored image | null], or null
     * when the reference must stay as it is (missing / undecodable file).
     *
     * @return array{0: string, 1: StoredImage|null}|null
     */
    private function convert(string $disk, string $path, ImagePlacement $placement, ImageOptimizer $optimizer, string $key): ?array
    {
        if (isset($this->moved[$disk.':'.$path])) {
            $this->tally($key, 'repointed', 1);

            return [$this->moved[$disk.':'.$path], null];
        }

        $storage = Storage::disk($disk);
        $candidate = (preg_replace('/\.[^.\/]+$/', '', $path) ?? $path).'.'.$placement->format()->extension();

        if (! $storage->exists($path)) {
            if ($optimizer->isOptimized($disk, $candidate, $placement)) {
                $this->tally($key, 'repointed', 1);

                return [$candidate, null];
            }

            $this->tally($key, 'missing', 1);

            return null;
        }

        $before = (int) $storage->size($path);

        try {
            $stored = $optimizer->convertStored($disk, $path, $placement);
        } catch (Throwable $exception) {
            $this->tally($key, 'skipped', 1);
            $this->components->warn("{$path}: {$exception->getMessage()}");

            return null;
        }

        if ($stored === null) {
            $this->tally($key, 'skipped', 1);

            return null;
        }

        $this->moved[$disk.':'.$path] = $stored->path;
        $this->tally($key, 'converted', 1);
        $this->tally($key, 'before', $before);
        $this->tally($key, 'after', $stored->size);

        return [$stored->path, $stored];
    }

    /**
     * Deletes the replaced files (original + old derivatives) once the reference points
     * at the new file; never one of the new files.
     *
     * @param  list<string|null>  $old
     */
    private function discard(string $disk, array $old, string $new, ImagePlacement $placement, ImageOptimizer $optimizer): void
    {
        $keep = [$new, ...array_values($optimizer->copyPaths($new, $placement))];
        $delete = array_values(array_diff(array_unique(array_filter($old, static fn (?string $path): bool => is_string($path) && $path !== '')), $keep));

        if ($delete !== []) {
            Storage::disk($disk)->delete($delete);
        }
    }

    /**
     * Disk + disk-relative path of a stored-file reference: `…/storage/x` = the central
     * `public` disk (also when read from a tenant DB), `…/tenancy/assets/x` or a bare
     * path = the current `public` disk.
     *
     * @return array{0: string, 1: string}
     */
    private function locate(string $path): array
    {
        if (($position = strrpos($path, '/tenancy/assets/')) !== false) {
            return ['public', substr($path, $position + strlen('/tenancy/assets/'))];
        }

        if (($position = strrpos($path, '/storage/')) !== false) {
            return [tenancy()->initialized ? self::CENTRAL_DISK : 'public', substr($path, $position + strlen('/storage/'))];
        }

        return ['public', ltrim($path, '/')];
    }

    private function shard(Builder $query): void
    {
        $shard = (string) $this->option('shard');

        if (preg_match('~^(\d+)/(\d+)$~', $shard, $match) === 1 && (int) $match[2] > 1) {
            $query->whereRaw('id % ? = ?', [(int) $match[2], (int) $match[1]]);
        }
    }

    private function tally(string $key, string $field, int $amount): void
    {
        $this->report[$key] ??= ['converted' => 0, 'repointed' => 0, 'optimized' => 0, 'missing' => 0, 'skipped' => 0, 'before' => 0, 'after' => 0];
        $this->report[$key][$field] += $amount;
    }

    private function summary(): int
    {
        $rows = [];
        $before = $after = 0;

        foreach ($this->report as $key => $counts) {
            if (array_sum($counts) === 0) {
                continue;
            }

            $rows[] = [$key, $counts['converted'], $counts['repointed'], $counts['missing'], $counts['skipped'], $this->bytes($counts['before']).' → '.$this->bytes($counts['after'])];
            $before += $counts['before'];
            $after += $counts['after'];
        }

        if ($rows !== []) {
            $this->table(['Target', 'Converted', 'Repointed', 'Missing', 'Skipped', 'Size'], $rows);
        }

        $this->components->info('Done. Converted originals: '.$this->bytes($before).' → '.$this->bytes($after).' (main files).');

        return self::SUCCESS;
    }

    private function bytes(int $bytes): string
    {
        return $bytes >= 1048576 ? round($bytes / 1048576, 1).' MB' : round($bytes / 1024).' KB';
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function centralColumns(): array
    {
        return [
            ...$this->mediaColumns(),
            ['table' => 'product_variants', 'column' => 'image_path', 'placement' => ImagePlacement::ProductVariant],
            ['table' => 'categories', 'column' => 'thumbnail_path', 'placement' => ImagePlacement::Category, 'previous' => ['thumbnail_webp_path', 'thumbnail_avif_path'],
                'companions' => static fn (string $path): array => ['thumbnail_avif_path' => $path, 'thumbnail_webp_path' => null]],
            ...$this->bannerColumns('banners'),
            ['table' => 'flash_sales', 'column' => 'banner_path', 'placement' => ImagePlacement::FlashSale],
            ['table' => 'blog_posts', 'column' => 'cover_path', 'placement' => ImagePlacement::BlogCover, 'previous' => ['cover_webp_path', 'cover_avif_path'],
                'companions' => static fn (string $path): array => ['cover_avif_path' => $path, 'cover_webp_path' => null]],
            ['table' => 'themes', 'column' => 'preview_path', 'placement' => ImagePlacement::ThemePreview],
            ['table' => 'theme_parts', 'column' => 'preview_path', 'placement' => ImagePlacement::ThemePreview],
            ['table' => 'shipping_companies', 'column' => 'logo_path', 'placement' => ImagePlacement::SmallLogo],
            ['table' => 'admins', 'column' => 'avatar_path', 'placement' => ImagePlacement::Avatar],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function tenantColumns(): array
    {
        return [
            ...$this->mediaColumns(),
            ['table' => 'store_categories', 'column' => 'image_path', 'placement' => ImagePlacement::Category],
            ...$this->bannerColumns('store_banners'),
            ['table' => 'store_flash_sales', 'column' => 'banner_path', 'placement' => ImagePlacement::FlashSale],
            ['table' => 'video_ads', 'column' => 'poster_path', 'placement' => ImagePlacement::Poster],
        ];
    }

    /**
     * Gallery images (path = the AVIF, no WebP derivative any more) and video posters.
     *
     * @return list<array<string, mixed>>
     */
    private function mediaColumns(): array
    {
        return [
            [
                'table' => 'catalog_media', 'column' => 'path', 'placement' => ImagePlacement::Product,
                'where' => static fn ($query) => $query->where('type', 'image'),
                'previous' => ['webp_path', 'avif_path'],
                'companions' => static fn (string $path, ?StoredImage $stored): array => [
                    'avif_path' => $path,
                    'webp_path' => null,
                    'conversion_status' => 'done',
                    ...($stored !== null ? ['width' => $stored->width, 'height' => $stored->height, 'size' => $stored->size, 'mime_type' => $stored->mime] : ['mime_type' => 'image/avif']),
                ],
            ],
            ['table' => 'catalog_media', 'column' => 'poster_path', 'placement' => ImagePlacement::Poster],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function bannerColumns(string $table): array
    {
        return [
            ['table' => $table, 'column' => 'image_path', 'placement' => ImagePlacement::Banner,
                'companions' => static fn (string $path, ?StoredImage $stored): array => $stored !== null ? ['image_width' => $stored->width, 'image_height' => $stored->height] : []],
            ['table' => $table, 'column' => 'mobile_image_path', 'placement' => ImagePlacement::BannerMobile],
        ];
    }

    /**
     * @return list<array{table: string, where: array<string, string>, placement: ImagePlacement}>
     */
    private function centralSettings(): array
    {
        return [
            ['table' => 'integration_settings', 'where' => ['group' => 'general', 'key' => 'logo_light'], 'placement' => ImagePlacement::Logo],
            ['table' => 'integration_settings', 'where' => ['group' => 'general', 'key' => 'logo_dark'], 'placement' => ImagePlacement::Logo],
            ['table' => 'integration_settings', 'where' => ['group' => 'general', 'key' => 'favicon'], 'placement' => ImagePlacement::Favicon],
            ['table' => 'integration_settings', 'where' => ['group' => 'email_layout', 'key' => 'logo'], 'placement' => ImagePlacement::MailLogo],
        ];
    }

    /**
     * @return list<array{table: string, where: array<string, string>, placement: ImagePlacement}>
     */
    private function tenantSettings(): array
    {
        return [
            ['table' => 'store_settings', 'where' => ['key' => 'logo_path'], 'placement' => ImagePlacement::Logo],
        ];
    }

    /**
     * @return list<array{table: string, columns: list<string>, placement: ImagePlacement|null}>
     */
    private function tenantTexts(): array
    {
        return [
            ['table' => 'store_layouts', 'columns' => ['draft', 'published'], 'placement' => ImagePlacement::PageBuilder],
            ['table' => 'store_layout_versions', 'columns' => ['sections'], 'placement' => ImagePlacement::PageBuilder],
            ['table' => 'product_overrides', 'columns' => ['images'], 'placement' => ImagePlacement::Product],
            ['table' => 'variant_overrides', 'columns' => ['images'], 'placement' => ImagePlacement::Product],
            // Order snapshots only follow files converted above (central product images).
            ['table' => 'order_items', 'columns' => ['image_url'], 'placement' => null],
        ];
    }
}
