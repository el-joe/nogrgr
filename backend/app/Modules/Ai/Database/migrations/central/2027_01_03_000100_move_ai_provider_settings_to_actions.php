<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Decision #187: the AI settings move from "default / custom / paid translation provider"
 * to one provider per AI action. Saved choices are carried over (custom → product, custom
 * and admin translations; paid → store translation); the three old rows are removed.
 * Model and connection rows keep their keys.
 */
return new class extends Migration
{
    private const MAP = [
        'custom_provider' => ['action_product_translation_provider', 'action_custom_translation_provider', 'action_admin_translation_provider'],
        'paid_provider' => ['action_store_translation_provider'],
    ];

    public function up(): void
    {
        $table = DB::connection($this->getConnection())->table('integration_settings');
        $rows = (clone $table)->where('group', 'ai')->whereIn('key', ['provider', 'custom_provider', 'paid_provider'])->pluck('value', 'key');

        foreach (self::MAP as $old => $targets) {
            $value = $rows[$old] ?? $rows['provider'] ?? null;

            if (! is_string($value)) {
                continue;
            }

            foreach ($targets as $key) {
                if (! (clone $table)->where('group', 'ai')->where('key', $key)->exists()) {
                    (clone $table)->insert(['group' => 'ai', 'key' => $key, 'value' => $value, 'is_secret' => false, 'created_at' => now(), 'updated_at' => now()]);
                }
            }
        }

        (clone $table)->where('group', 'ai')->whereIn('key', ['provider', 'custom_provider', 'paid_provider'])->delete();
    }

    public function down(): void
    {
        DB::connection($this->getConnection())->table('integration_settings')->where('group', 'ai')->where('key', 'like', 'action\_%')->delete();
    }
};
