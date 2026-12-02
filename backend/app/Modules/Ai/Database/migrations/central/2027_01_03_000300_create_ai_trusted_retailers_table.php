<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Trusted retailers of the AI price finder (decision #187, central): per selling country,
 * the retailer domains the web search is limited to. Admin-editable (Admin › Integrations ›
 * AI › Trusted retailers). A starter list is inserted for the countries that exist.
 */
return new class extends Migration
{
    private const STARTER = [
        'SA' => ['Amazon Saudi Arabia' => 'amazon.sa', 'Noon' => 'noon.com', 'Jarir' => 'jarir.com', 'eXtra' => 'extra.com'],
        'AE' => ['Amazon UAE' => 'amazon.ae', 'Noon' => 'noon.com', 'Sharaf DG' => 'sharafdg.com', 'Carrefour UAE' => 'carrefouruae.com'],
        'EG' => ['Amazon Egypt' => 'amazon.eg', 'Noon' => 'noon.com', 'Jumia Egypt' => 'jumia.com.eg', 'B.TECH' => 'btech.com'],
        'KW' => ['Xcite' => 'xcite.com', 'Noon' => 'noon.com', 'Best Al-Yousifi' => 'best.com.kw'],
        'QA' => ['Jarir Qatar' => 'jarir.com', 'Carrefour Qatar' => 'carrefourqatar.com', 'Lulu Hypermarket' => 'luluhypermarket.com'],
        'US' => ['Amazon' => 'amazon.com', 'Walmart' => 'walmart.com', 'Best Buy' => 'bestbuy.com', 'Target' => 'target.com'],
        'GB' => ['Amazon UK' => 'amazon.co.uk', 'Argos' => 'argos.co.uk', 'Currys' => 'currys.co.uk', 'John Lewis' => 'johnlewis.com'],
    ];

    public function up(): void
    {
        Schema::create('ai_trusted_retailers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('country_id')->constrained('countries')->cascadeOnUpdate()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('domain', 190);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['country_id', 'domain']);
        });

        $countries = DB::table('countries')->whereIn('iso2', array_keys(self::STARTER))->pluck('id', 'iso2');
        $rows = [];

        foreach (self::STARTER as $iso2 => $retailers) {
            foreach (isset($countries[$iso2]) ? $retailers : [] as $name => $domain) {
                $rows[] = ['country_id' => $countries[$iso2], 'name' => $name, 'domain' => $domain, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()];
            }
        }

        if ($rows !== []) {
            DB::table('ai_trusted_retailers')->insert($rows);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_trusted_retailers');
    }
};
