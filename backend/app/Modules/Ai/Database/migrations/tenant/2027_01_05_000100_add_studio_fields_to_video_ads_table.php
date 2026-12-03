<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Create your Ad" Ad Studio (approved design 345:11453, tenant DB): the six editable
 * steps of an ad are stored on its row — format (video / image ad set), goal, placements,
 * the edited script (scenes keep their voice line + on-screen text), the engine voice and
 * speed, the ordered scene images the vendor picked (gallery, upload, AI), the music track
 * and its volume under the voice — plus versions ("Edit & re-render": parent + number).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('video_ads', function (Blueprint $table): void {
            $table->string('format', 10)->default('video')->after('platform');
            $table->string('goal', 20)->nullable()->after('format');
            $table->json('placements')->nullable()->after('goal');
            $table->boolean('script_edited')->default(false)->after('scenes');
            $table->string('voice_id', 40)->nullable()->after('voice');
            $table->string('voice_locale', 10)->nullable()->after('voice_id');
            $table->decimal('voice_speed', 3, 2)->default(1)->after('voice_locale');
            $table->json('images')->nullable()->after('frames');
            $table->string('music_track', 40)->nullable()->after('images');
            $table->unsignedTinyInteger('music_volume')->default(30)->after('music_track');
            $table->unsignedBigInteger('parent_id')->nullable()->after('id');
            $table->unsignedSmallInteger('version')->default(1)->after('parent_id');
            $table->json('exports')->nullable()->after('poster_path');
            $table->index('parent_id');
            $table->index(['store_product_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('video_ads', function (Blueprint $table): void {
            $table->dropIndex(['parent_id']);
            $table->dropIndex(['store_product_id', 'created_at']);
            $table->dropColumn(['format', 'goal', 'placements', 'script_edited', 'voice_id', 'voice_locale', 'voice_speed', 'images', 'music_track', 'music_volume', 'parent_id', 'version', 'exports']);
        });
    }
};
