<?php

namespace App\Shared\Seeding\Demo;

use App\Modules\Catalog\Support\DemoCatalog\DemoCatalog;
use Faker\Factory;
use Faker\Generator;
use Illuminate\Console\Command;
use Symfony\Component\Console\Helper\ProgressBar;

/**
 * Shared state of one demo seeding run: options, the blueprint, the image pack, the
 * seeded faker (deterministic: same data on every run) and console progress bars.
 */
final class DemoContext
{
    public const SEED = 20261203;

    public readonly Generator $faker;

    /** @var array<string, int|float|string> */
    public array $stats = [];

    private ?ProgressBar $bar = null;

    /**
     * @param  list<string>  $tenantSlugs
     */
    public function __construct(
        public readonly DemoCatalog $catalog,
        public readonly DemoImagePack $pack,
        public readonly DemoMediaImporter $media,
        public readonly array $tenantSlugs,
        public readonly ?int $productLimit = null,
        public readonly bool $platformDemo = false,
        public readonly ?Command $command = null,
    ) {
        $this->faker = Factory::create('en_US');
        $this->faker->seed(self::SEED);
    }

    public function info(string $message): void
    {
        $this->command?->info($message);
    }

    public function warn(string $message): void
    {
        $this->command?->warn($message);
    }

    public function start(string $label, int $total): void
    {
        $this->finish();

        if ($this->command === null) {
            return;
        }

        $this->command->newLine();
        $this->command->line("<fg=cyan>{$label}</>");
        $this->bar = $this->command->getOutput()->createProgressBar(max(1, $total));
        $this->bar->setFormat(' %current%/%max% [%bar%] %percent:3s%% %elapsed:6s%');
        $this->bar->start();
    }

    public function advance(int $steps = 1): void
    {
        $this->bar?->advance($steps);
    }

    public function finish(): void
    {
        if ($this->bar !== null) {
            $this->bar->finish();
            $this->command?->newLine();
            $this->bar = null;
        }
    }

    public function stat(string $key, int|float|string $value): void
    {
        $this->stats[$key] = $value;
    }
}
