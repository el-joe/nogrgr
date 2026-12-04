<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Console;

use App\Modules\Catalog\Support\DemoCatalog\DemoBannerComposer;
use App\Modules\Catalog\Support\DemoCatalog\DemoCatalog;
use App\Shared\Media\BannerSize;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Imagick;
use ImagickPixel;
use RuntimeException;
use SplFixedArray;
use Throwable;
use ZipArchive;

/**
 * Resumable generator of the demo image pack (ComfyUI Z-Image Turbo -> AVIF).
 * Re-running skips every image whose AVIF already exists, so it can be stopped and restarted at any time.
 */
class GenerateDemoImagesCommand extends Command
{
    protected $signature = 'demo:images:generate
        {--only= : categories|brands|parts|banners|products}
        {--limit=0 : Stop after generating this many NEW images}
        {--depth=3 : Prompts kept queued in ComfyUI}
        {--status : Only show progress (done / total per group)}
        {--regenerate= : Delete and redo one group (e.g. categories) or one key (group/key)}
        {--zip : Build backend/database/seed-assets/demo-images.zip from the finished images and exit}
        {--comfy=http://127.0.0.1:8188 : ComfyUI base URL}';

    protected $description = 'Generate the demo image pack (categories, brands, banners, products) with local ComfyUI; resumable.';

    private string $build;

    private string $comfy;

    public function handle(): int
    {
        ini_set('memory_limit', '2G');
        $this->build = storage_path('app/demo-pack-build');
        $this->comfy = rtrim((string) $this->option('comfy'), '/');
        File::ensureDirectoryExists($this->build);
        $catalog = new DemoCatalog;

        if ($this->option('zip')) {
            return $this->zip($catalog);
        }

        $only = $this->option('only') ?: null;

        if ($only !== null && ! in_array($only, ['categories', 'brands', 'parts', 'banners', 'products'], true)) {
            $this->error('--only must be categories, brands, parts, banners or products.');

            return self::FAILURE;
        }

        if ($regen = (string) $this->option('regenerate')) {
            foreach (File::glob($this->build.'/'.(str_contains($regen, '/') ? $regen : $regen.'/*').'.avif') as $f) {
                File::delete($f);
            }
        }

        foreach (File::glob($this->build.'/*/*.{png,tmp}', GLOB_BRACE) as $orphan) {
            File::delete($orphan);
        }

        $todo = [];
        $total = [];
        $done = [];

        foreach ($catalog->imageJobs($only) as $job) {
            $total[$job['group']] = ($total[$job['group']] ?? 0) + 1;

            if (is_file($this->build.'/'.$job['file'])) {
                $done[$job['group']] = ($done[$job['group']] ?? 0) + 1;
            } else {
                $todo[] = $job;
            }
        }

        foreach ($total as $g => $n) {
            $this->line(sprintf('%-11s %d / %d done', $g, $done[$g] ?? 0, $n));
        }

        if ($this->option('status') || $todo === []) {
            $this->info($todo === [] ? 'Everything is generated.' : count($todo).' images still to generate.');

            return self::SUCCESS;
        }

        $limit = (int) $this->option('limit');
        $todo = $limit > 0 ? array_slice($todo, 0, $limit) : $todo;
        $this->info('Generating '.count($todo).' images ...');
        $compose = array_values(array_filter($todo, fn (array $j) => isset($j['compose'])));
        $status = $this->generate(array_values(array_filter($todo, fn (array $j) => ! isset($j['compose']))));

        return $this->composeAll($compose, $catalog) === self::SUCCESS ? $status : self::FAILURE;
    }

    /** @param  list<array<string, mixed>>  $todo */
    private function generate(array $todo): int
    {
        $depth = max(1, (int) $this->option('depth'));
        $started = microtime(true);
        $finished = 0;
        $failed = 0;
        $flight = [];
        $queue = $todo;

        while ($queue !== [] || $flight !== []) {
            while ($queue !== [] && count($flight) < $depth) {
                $job = array_shift($queue);

                try {
                    $flight[] = ['job' => $job, 'id' => $this->submit($job), 'at' => time()];
                } catch (Throwable $e) {
                    $this->error('Submit failed ('.$job['file'].'): '.$e->getMessage());
                    $failed++;
                    sleep(5);
                }
            }

            if ($flight === []) {
                continue;
            }

            $head = $flight[0];
            $out = $this->poll($head['id'], (bool) $head['job']['alpha']);

            if ($out === null) {
                if (time() - $head['at'] > 900) {
                    $this->error('Timed out: '.$head['job']['file']);
                    array_shift($flight);
                    $failed++;
                }
                usleep(400_000);

                continue;
            }

            array_shift($flight);

            try {
                $this->save($head['job'], $out);
                $finished++;
            } catch (Throwable $e) {
                $this->error('Save failed ('.$head['job']['file'].'): '.$e->getMessage());
                $failed++;
            }

            $elapsed = microtime(true) - $started;
            $remaining = count($queue) + count($flight);
            $rate = $finished / max(1, $elapsed);
            $this->line(sprintf('[%s] %d done, %d left, %.2f img/s (%.1fs/img), ETA %s  %s', date('H:i:s'), $finished, $remaining, $rate, $elapsed / max(1, $finished), gmdate('H:i:s', (int) ($remaining / max($rate, 0.001))), $head['job']['file']));
        }

        $this->info("Finished {$finished} images, {$failed} failed. Re-run to retry failures.");

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }

    /** @param  list<array<string, mixed>>  $jobs */
    private function composeAll(array $jobs, DemoCatalog $catalog): int
    {
        $layouts = $catalog->raw()['banner_layouts'];
        $composer = new DemoBannerComposer;
        $failed = 0;

        foreach ($jobs as $job) {
            try {
                $im = $composer->compose($job['compose'], $layouts, $this->build.'/parts');
                $this->assertStandardSize($job['compose'], $im->getImageWidth(), $im->getImageHeight());
                $im->stripImage();
                $im->setImageFormat('avif');
                $im->setImageCompressionQuality(72);
                $target = $this->build.'/'.$job['file'];
                File::ensureDirectoryExists(dirname($target));
                $im->writeImage('avif:'.$target.'.tmp');
                rename($target.'.tmp', $target);
                $this->line('composed '.$job['file']);
            } catch (Throwable $e) {
                $this->error('Compose failed ('.$job['file'].'): '.$e->getMessage());
                $failed++;
            }
        }

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }

    /**
     * Every banner must match App\Shared\Media\BannerSize (decision #214): minimum size and same shape. Coupon art is free-form.
     *
     * @param  array<string, mixed>  $spec
     */
    private function assertStandardSize(array $spec, int $width, int $height): void
    {
        $size = match ($spec['kind']) {
            'hero' => BannerSize::Hero,
            'side' => BannerSize::Side,
            'promo' => BannerSize::Promo,
            'flash' => BannerSize::FlashSale,
            default => null,
        };

        if ($size !== null && ! $size->matches($width, $height, $spec['device'])) {
            throw new RuntimeException("Banner {$spec['key']} is {$width}x{$height}: ".$size->problem($width, $height, $spec['device']));
        }
    }

    /** @param  array<string, mixed>  $job */
    private function submit(array $job): string
    {
        $wf = [
            '1' => ['class_type' => 'UNETLoader', 'inputs' => ['unet_name' => 'z_image_turbo_nvfp4.safetensors', 'weight_dtype' => 'default']],
            '2' => ['class_type' => 'CLIPLoader', 'inputs' => ['clip_name' => 'qwen_3_4b_fp8_mixed.safetensors', 'type' => 'lumina2']],
            '3' => ['class_type' => 'VAELoader', 'inputs' => ['vae_name' => 'ae.safetensors']],
            '4' => ['class_type' => 'CLIPTextEncode', 'inputs' => ['text' => $job['prompt'], 'clip' => ['2', 0]]],
            '5' => ['class_type' => 'CLIPTextEncode', 'inputs' => ['text' => '', 'clip' => ['2', 0]]],
            '6' => ['class_type' => 'EmptySD3LatentImage', 'inputs' => ['width' => $job['w'], 'height' => $job['h'], 'batch_size' => 1]],
            '7' => ['class_type' => 'ModelSamplingAuraFlow', 'inputs' => ['shift' => 3, 'model' => ['1', 0]]],
            '8' => ['class_type' => 'KSampler', 'inputs' => ['seed' => crc32($job['file']), 'steps' => 8, 'cfg' => 1.0, 'sampler_name' => 'res_multistep', 'scheduler' => 'simple', 'denoise' => 1.0, 'model' => ['7', 0], 'positive' => ['4', 0], 'negative' => ['5', 0], 'latent_image' => ['6', 0]]],
            '9' => ['class_type' => 'VAEDecode', 'inputs' => ['samples' => ['8', 0], 'vae' => ['3', 0]]],
            '10' => ['class_type' => 'SaveImage', 'inputs' => ['filename_prefix' => 'nogrgr-demo', 'images' => ['9', 0]]],
        ];

        if ($job['alpha']) {
            $wf['11'] = ['class_type' => 'LoadBackgroundRemovalModel', 'inputs' => ['bg_removal_name' => 'birefnet.safetensors']];
            $wf['12'] = ['class_type' => 'RemoveBackground', 'inputs' => ['bg_removal_model' => ['11', 0], 'image' => ['9', 0]]];
            $wf['13'] = ['class_type' => 'MaskToImage', 'inputs' => ['mask' => ['12', 0]]];
            $wf['14'] = ['class_type' => 'SaveImage', 'inputs' => ['filename_prefix' => 'nogrgr-demo-mask', 'images' => ['13', 0]]];
        }

        return (string) Http::timeout(30)->post($this->comfy.'/prompt', ['prompt' => $wf])->throw()->json('prompt_id');
    }

    /** @return array{0: string, 1: string|null}|null */
    private function poll(string $id, bool $alpha): ?array
    {
        $h = Http::timeout(30)->get($this->comfy.'/history/'.$id)->json($id);

        if (($h['status']['status_str'] ?? '') === 'error') {
            throw new RuntimeException('ComfyUI reported an error for '.$id);
        }

        $img = $h['outputs']['10']['images'][0] ?? null;
        $mask = $h['outputs']['14']['images'][0] ?? null;

        if (! is_array($img) || ($alpha && ! is_array($mask))) {
            return null;
        }

        $fetch = fn (array $i) => Http::timeout(60)->get($this->comfy.'/view', ['filename' => $i['filename'], 'subfolder' => $i['subfolder'] ?? '', 'type' => 'output'])->throw()->body();

        return [$fetch($img), $alpha ? $fetch($mask) : null];
    }

    /**
     * @param  array<string, mixed>  $job
     * @param  array{0: string, 1: string|null}  $out
     */
    private function save(array $job, array $out): void
    {
        $target = $this->build.'/'.$job['file'];
        File::ensureDirectoryExists(dirname($target));
        $png = $this->build.'/'.$job['group'].'/'.$job['key'].'.png';
        File::put($png, $out[0]);

        $im = new Imagick;
        $im->readImageBlob($out[0]);
        $im->setImagePage(0, 0, 0, 0);

        if ($out[1] !== null) {
            $im = $this->cutout($im, $out[1], $job);
        } else {
            $im = $this->fit($im, $job);
        }

        $im->setImageFormat('avif');
        $im->setImageCompressionQuality(! empty($job['tight']) ? 88 : ($job['alpha'] ? 70 : 58));
        $tmp = $target.'.tmp';
        $im->writeImage('avif:'.$tmp);
        $im->clear();
        rename($tmp, $target);
        File::delete($png);
    }

    /** @param  array<string, mixed>  $job */
    private function fit(Imagick $im, array $job): Imagick
    {
        $im->setImageAlphaChannel(Imagick::ALPHACHANNEL_REMOVE);
        $ratio = $job['out_w'] / $job['out_h'];

        // centre crop to the target shape (flash banners are generated taller than they are shown)
        if (abs($im->getImageWidth() / $im->getImageHeight() - $ratio) > 0.01) {
            $h = (int) round($im->getImageWidth() / $ratio);
            $im->cropImage($im->getImageWidth(), $h, 0, (int) (($im->getImageHeight() - $h) / 2));
            $im->setImagePage(0, 0, 0, 0);
        }

        if ($im->getImageWidth() !== $job['out_w']) {
            $im->resizeImage($job['out_w'], $job['out_h'], Imagick::FILTER_LANCZOS, 1);
        }

        $im->stripImage();

        return $im;
    }

    /**
     * Transparent background: BiRefNet mask from ComfyUI, enclosed object interiors filled solid
     * (no semi-opaque holes), soft edge band only, colours de-haloed against the grey backdrop.
     * Categories are centred in a square canvas; banner parts are trimmed tight.
     *
     * @param  array<string, mixed>  $job
     */
    private function cutout(Imagick $im, string $maskBlob, array $job): Imagick
    {
        $size = $im->getImageWidth();
        $mask = new Imagick;
        $mask->readImageBlob($maskBlob);
        $mask->setImageColorspace(Imagick::COLORSPACE_GRAY);
        $mask->resizeImage($size, $size, Imagick::FILTER_LANCZOS, 1);
        $mask->blurImage(0, 0.7);

        $rgb = $im->exportImagePixels(0, 0, $size, $size, 'RGB', Imagick::PIXEL_CHAR);
        $m = $mask->exportImagePixels(0, 0, $size, $size, 'I', Imagick::PIXEL_CHAR);
        $n = $size * $size;

        // backdrop colour = mean of the border pixels the mask calls background
        $sum = [0, 0, 0];
        $cnt = 0;

        for ($k = 0; $k < $size; $k += 4) {
            foreach ([$k, ($size - 1) * $size + $k, $k * $size, $k * $size + $size - 1] as $i) {
                if ($m[$i] < 25) {
                    $sum[0] += $rgb[$i * 3];
                    $sum[1] += $rgb[$i * 3 + 1];
                    $sum[2] += $rgb[$i * 3 + 2];
                    $cnt++;
                }
            }
        }

        $bg = $cnt > 0 ? [$sum[0] / $cnt, $sum[1] / $cnt, $sum[2] / $cnt] : [128, 128, 128];

        // flood the outside from the border over mask < 50 %
        $outside = new SplFixedArray($n);
        $stack = [];

        for ($k = 0; $k < $size; $k++) {
            foreach ([$k, ($size - 1) * $size + $k, $k * $size, $k * $size + $size - 1] as $i) {
                if ($m[$i] < 128 && ! $outside[$i]) {
                    $outside[$i] = 1;
                    $stack[] = $i;
                }
            }
        }

        while ($stack !== []) {
            $i = array_pop($stack);
            $x = $i % $size;

            foreach ([$x > 0 ? $i - 1 : -1, $x < $size - 1 ? $i + 1 : -1, $i - $size, $i + $size] as $j) {
                if ($j >= 0 && $j < $n && ! $outside[$j] && $m[$j] < 128) {
                    $outside[$j] = 1;
                    $stack[] = $j;
                }
            }
        }

        // solid[i] = object pixel: mask >= 50 %, or an enclosed pixel whose colour differs from the backdrop (a hole in the mask)
        $solid = new SplFixedArray($n);

        for ($i = 0; $i < $n; $i++) {
            if ($m[$i] >= 128) {
                $solid[$i] = 1;
            } elseif (! $outside[$i]) {
                $d = abs($rgb[$i * 3] - $bg[0]) + abs($rgb[$i * 3 + 1] - $bg[1]) + abs($rgb[$i * 3 + 2] - $bg[2]);
                $solid[$i] = $d > 70 ? 1 : 0;
            } else {
                $solid[$i] = 0;
            }
        }

        // erode by r px (separable box min) to find the interior that must be fully opaque
        $r = max(2, (int) round($size / 250));
        $tmp = new SplFixedArray($n);

        for ($y = 0; $y < $size; $y++) {
            $row = $y * $size;

            for ($x = 0; $x < $size; $x++) {
                $v = 1;

                for ($k = -$r; $k <= $r && $v; $k++) {
                    $xx = $x + $k;
                    $v = ($xx < 0 || $xx >= $size) ? 0 : $solid[$row + $xx];
                }

                $tmp[$row + $x] = $v;
            }
        }

        $inner = new SplFixedArray($n);

        for ($x = 0; $x < $size; $x++) {
            for ($y = 0; $y < $size; $y++) {
                $v = 1;

                for ($k = -$r; $k <= $r && $v; $k++) {
                    $yy = $y + $k;
                    $v = ($yy < 0 || $yy >= $size) ? 0 : $tmp[$yy * $size + $x];
                }

                $inner[$y * $size + $x] = $v;
            }
        }

        $rgba = [];

        for ($i = 0; $i < $n; $i++) {
            if ($inner[$i]) {
                $alpha = 1.0;
            } else {
                $alpha = ($m[$i] / 255 - 0.2) / 0.6;
                $alpha = $alpha < 0 ? 0.0 : ($alpha > 1 ? 1.0 : $alpha);

                if ($alpha > 0 && $solid[$i] && $alpha < 0.85) {
                    $alpha = max($alpha, 0.85);
                }
            }

            $inv = 1 - $alpha;
            $div = max($alpha, 0.1);

            for ($c = 0; $c < 3; $c++) {
                $v = ($rgb[$i * 3 + $c] - $bg[$c] * $inv) / $div;
                $rgba[] = $v < 0 ? 0 : ($v > 255 ? 255 : (int) $v);
            }

            $rgba[] = (int) round($alpha * 255);
        }

        $out = new Imagick;
        $out->newImage($size, $size, new ImagickPixel('transparent'), 'png');
        $out->setImageAlphaChannel(Imagick::ALPHACHANNEL_ACTIVATE);
        $out->importImagePixels(0, 0, $size, $size, 'RGBA', Imagick::PIXEL_CHAR, $rgba);
        $out->trimImage(0);
        $out->setImagePage(0, 0, 0, 0);

        if (! empty($job['tight'])) {
            $max = (int) $job['out_w'];

            if ($out->getImageWidth() > $max || $out->getImageHeight() > $max) {
                $out->thumbnailImage($max, $max, true);
            }

            return $out;
        }

        $box = (int) round($job['out_w'] * 0.86);
        $out->thumbnailImage($box, $box, true);
        $canvas = new Imagick;
        $canvas->newImage($job['out_w'], $job['out_h'], new ImagickPixel('transparent'), 'png');
        $canvas->setImageAlphaChannel(Imagick::ALPHACHANNEL_ACTIVATE);
        $canvas->compositeImage($out, Imagick::COMPOSITE_OVER, (int) (($job['out_w'] - $out->getImageWidth()) / 2), (int) (($job['out_h'] - $out->getImageHeight()) / 2));

        return $canvas;
    }

    private function zip(DemoCatalog $catalog): int
    {
        $manifest = ['version' => 1, 'generated_at' => now()->toIso8601String(), 'categories' => [], 'brands' => [], 'banners' => [], 'products' => [], 'skus' => []];
        $files = [];
        $missing = 0;
        $exists = function (string $file) use (&$files, &$missing): bool {
            if (is_file($this->build.'/'.$file)) {
                $files[$file] = true;

                return true;
            }
            $missing++;

            return false;
        };

        foreach ($catalog->categories() as $c) {
            if ($exists("categories/{$c['slug']}.avif")) {
                $manifest['categories'][$c['slug']] = "categories/{$c['slug']}.avif";
            }
        }

        foreach ($catalog->brands() as $b) {
            if ($exists("brands/{$b['slug']}.avif")) {
                $manifest['brands'][$b['slug']] = "brands/{$b['slug']}.avif";
            }
        }

        foreach ($catalog->banners() as $b) {
            if ($exists("banners/{$b['key']}.avif")) {
                $probe = new Imagick($this->build."/banners/{$b['key']}.avif");
                $this->assertStandardSize($b, $probe->getImageWidth(), $probe->getImageHeight());
                $manifest['banners'][$b['key']] = ['file' => "banners/{$b['key']}.avif", 'kind' => $b['kind'], 'device' => $b['device']];
            }
        }

        foreach ($catalog->productImages() as $key => $p) {
            if (! $exists("products/{$key}.avif")) {
                continue;
            }

            $gallery = [];

            foreach ($p['gallery'] as $g) {
                if ($exists("products/{$g}.avif")) {
                    $gallery[] = "products/{$g}.avif";
                }
            }

            $manifest['products'][$key] = ['file' => "products/{$key}.avif", 'gallery' => $gallery];
        }

        foreach ($catalog->products() as $p) {
            if (isset($manifest['products'][$p['image']])) {
                $manifest['skus'][$p['sku']] = $p['image'];
            }
        }

        $path = database_path('seed-assets/demo-images.zip');
        File::ensureDirectoryExists(dirname($path));
        @unlink($path);
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE);
        $zip->addFromString('manifest.json', json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));

        foreach (array_keys($files) as $f) {
            $zip->addFile($this->build.'/'.$f, $f);
            $zip->setCompressionName($f, ZipArchive::CM_STORE);
        }

        $zip->close();
        $this->info(sprintf('Wrote %s: %d images, %.1f MB, %d expected images missing.', $path, count($files), filesize($path) / 1048576, $missing));

        return self::SUCCESS;
    }
}
