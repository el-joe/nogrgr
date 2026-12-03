<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Decision #203 amendment: store setup quick-pick positions are unique and contiguous (1..N).
 * Data only: renumbers the existing quick picks by their current order, then English name (then id);
 * a quick pick without a position goes last.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            $rows = DB::table('countries')
                ->where('is_quick_pick', true)
                ->lockForUpdate()
                ->get(['id', 'name', 'quick_pick_order'])
                ->sort(function (object $a, object $b): int {
                    $orderA = $a->quick_pick_order ?? PHP_INT_MAX;
                    $orderB = $b->quick_pick_order ?? PHP_INT_MAX;

                    return [$orderA, $this->englishName($a->name), $a->id] <=> [$orderB, $this->englishName($b->name), $b->id];
                })
                ->values();

            foreach ($rows as $index => $row) {
                if ((int) $row->quick_pick_order !== $index + 1) {
                    DB::table('countries')->where('id', $row->id)->update(['quick_pick_order' => $index + 1]);
                }
            }

            DB::table('countries')->where('is_quick_pick', false)->whereNotNull('quick_pick_order')->update(['quick_pick_order' => null]);
        });
    }

    public function down(): void
    {
        // Data normalisation only: nothing to undo.
    }

    private function englishName(mixed $name): string
    {
        $decoded = is_string($name) ? json_decode($name, true) : null;

        return mb_strtolower(is_array($decoded) ? (string) ($decoded['en'] ?? reset($decoded)) : (string) $name);
    }
};
