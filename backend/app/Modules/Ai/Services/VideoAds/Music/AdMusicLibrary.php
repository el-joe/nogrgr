<?php

namespace App\Modules\Ai\Services\VideoAds\Music;

/**
 * Royalty-free music library of the Ad Studio (step 5, design 345:12333): eight original
 * CC0 tracks shipped in `resources/audio/ad-music` (made for Nogrgr, see LICENSE.md
 * there — nothing downloaded). Moods filter the list; the renderer loops a track under
 * the voice-over at the chosen volume.
 */
final class AdMusicLibrary
{
    public const MOODS = ['upbeat', 'chill', 'luxury', 'energetic', 'cinematic'];

    /**
     * @var array<string, array{mood: string, seconds: int}>
     */
    private const TRACKS = [
        'city-lights' => ['mood' => 'upbeat', 'seconds' => 30],
        'sunday-drive' => ['mood' => 'upbeat', 'seconds' => 30],
        'neon-run' => ['mood' => 'upbeat', 'seconds' => 30],
        'soft-morning' => ['mood' => 'chill', 'seconds' => 30],
        'lazy-waves' => ['mood' => 'chill', 'seconds' => 30],
        'velvet-hour' => ['mood' => 'luxury', 'seconds' => 30],
        'fast-lane' => ['mood' => 'energetic', 'seconds' => 30],
        'horizon' => ['mood' => 'cinematic', 'seconds' => 30],
    ];

    public function exists(string $key): bool
    {
        return array_key_exists($key, self::TRACKS) && is_file($this->path($key));
    }

    public function path(string $key): string
    {
        return resource_path('audio/ad-music/'.basename($key).'.mp3');
    }

    public function title(string $key): string
    {
        return (string) __('ai::ad_studio.studio.music.tracks.'.$key.'.title');
    }

    /**
     * Client list of the library (title, style, mood, length, preview URL).
     *
     * @return list<array{key: string, title: string, style: string, mood: string, length: string, url: string}>
     */
    public function tracks(): array
    {
        $tracks = [];

        foreach (self::TRACKS as $key => $track) {
            if (! is_file($this->path($key))) {
                continue;
            }

            $tracks[] = [
                'key' => $key,
                'title' => $this->title($key),
                'style' => (string) __('ai::ad_studio.studio.music.tracks.'.$key.'.style'),
                'mood' => $track['mood'],
                'length' => sprintf('%d:%02d', intdiv($track['seconds'], 60), $track['seconds'] % 60),
                'url' => vendor_route('marketing.ads.music', ['track' => $key]),
            ];
        }

        return $tracks;
    }
}
