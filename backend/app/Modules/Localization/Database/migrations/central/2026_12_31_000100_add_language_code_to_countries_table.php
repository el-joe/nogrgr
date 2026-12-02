<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Main language of each country (ISO 639-1, points to `languages.code`): a first storefront
 * visit from that country opens in it when the store has the language on (decision #179).
 * Existing rows are filled from Database/Data/countries.json.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('countries', function (Blueprint $table): void {
            $table->string('language_code', 8)->nullable()->after('currency_code');
        });

        $file = __DIR__.'/../../Data/countries.json';
        /** @var list<array{iso2: string, language_code?: string|null}> $countries */
        $countries = is_file($file) ? (array) json_decode((string) file_get_contents($file), true) : [];
        $byLanguage = [];

        foreach ($countries as $country) {
            if (isset($country['language_code'])) {
                $byLanguage[$country['language_code']][] = $country['iso2'];
            }
        }

        foreach ($byLanguage as $language => $iso2) {
            DB::table('countries')->whereIn('iso2', $iso2)->update(['language_code' => $language]);
        }
    }

    public function down(): void
    {
        Schema::table('countries', function (Blueprint $table): void {
            $table->dropColumn('language_code');
        });
    }
};
