<?php

namespace App\Modules\Ai\Services\VideoAds;

use App\Modules\Ai\Enums\AiErrorType;
use App\Modules\Ai\Enums\VideoAdAspect;
use App\Modules\Ai\Enums\VideoAdFormat;
use App\Modules\Ai\Enums\VideoAdGoal;
use App\Modules\Ai\Enums\VideoAdPlacement;
use App\Modules\Ai\Enums\VideoAdSceneRole;
use App\Modules\Ai\Exceptions\AiRequestException;
use App\Modules\Ai\Services\Product\ProductAiTranslationService;
use App\Modules\Ai\Services\Providers\AiActionRunner;
use App\Modules\Ai\Support\OpenAiCompatibleClient;
use App\Modules\Catalog\DTOs\Vendor\StoreProductView;

/**
 * Writes the Ad Studio script (step 2, design 345:11875) with the `ad_script` text
 * provider (OpenAI or FreeLLMAPI, decision #187): one scene per role of the length's plan
 * (hook, product, benefit, proof, call to action), each = a voice-over line + an on-screen
 * text of at most 32 characters, inside the word budget (≈ 2.8 words / second); plus a
 * headline, the social caption and hashtags for sharing. Also the offline template used
 * when no script provider is available (the vendor writes the lines).
 */
class AdScriptWriter
{
    public const WORDS_PER_SECOND = 2.8;

    public const MAX_TEXT = 32;

    public function __construct(private readonly ProductAiTranslationService $languages) {}

    public static function wordBudget(int $duration): int
    {
        return (int) floor($duration * self::WORDS_PER_SECOND);
    }

    /**
     * @param  list<string>  $placements
     * @return array{headline: string, scenes: list<array{role: string, voice: string, text: string, visual: string}>, caption: string, hashtags: list<string>}
     */
    public function write(OpenAiCompatibleClient $client, VideoAdFormat $format, int $duration, string $locale, ?VideoAdGoal $goal, array $placements, StoreProductView $view, ?string $notes = null): array
    {
        $plan = VideoAdSceneRole::plan($format === VideoAdFormat::Image ? 15 : $duration);
        $language = $this->languages->storeLanguages()[$locale] ?? $locale;
        $networks = implode(', ', array_map(static fn (string $value): string => VideoAdPlacement::tryFrom($value)?->label() ?? $value, $placements)) ?: 'social media';
        $roles = implode(', ', array_map(static fn (VideoAdSceneRole $role): string => $role->value, $plan));

        $answer = AiActionRunner::json($client, [
            ['role' => 'system', 'content' => 'You are a senior performance-marketing copywriter writing short social video ads for an online store. '
                .'Answer ONLY with a JSON object {"headline": string, "scenes": [{"role": string, "voice": string, "text": string, "visual": string}], "caption": string, "hashtags": [string]}. '
                .'Exactly '.count($plan).' scenes, in this order of roles: '.$roles.'. '
                .($format === VideoAdFormat::Image ? 'This is a still image ad: "voice" may stay short. ' : 'The ad lasts '.$duration.' seconds; all "voice" lines together have at most '.self::wordBudget($duration).' words. ')
                .'Write headline, voice, text and caption in '.$language.' ('.$locale.'); write every "visual" in English. '
                .'"voice" = the spoken voice-over line of the scene. "text" = short on-screen text, at most '.self::MAX_TEXT.' characters. "visual" = one photographic shot description, never text in the image. '
                .'The hook stops the scroll in the first seconds; the cta scene asks the viewer to act. Runs on: '.$networks.'. '
                .($goal?->prompt() ?? '').' At most 8 hashtags without spaces. Never invent prices, discounts, ratings, guarantees or facts that are not given.'],
            ['role' => 'user', 'content' => json_encode(array_filter([
                'store' => (string) (tenant()?->name ?? ''),
                'product' => $view->name,
                'summary' => $view->summary !== null ? mb_substr(strip_tags($view->summary), 0, 400) : null,
                'description' => $view->description !== null ? mb_substr(strip_tags($view->description), 0, 900) : null,
                'notes' => $notes,
            ], static fn (mixed $value): bool => $value !== null && $value !== ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)],
        ], 0.8);

        $scenes = [];
        $given = is_array($answer['scenes'] ?? null) ? array_values($answer['scenes']) : [];

        foreach ($plan as $index => $role) {
            $scene = is_array($given[$index] ?? null) ? $given[$index] : [];
            $scenes[] = [
                'role' => $role->value,
                'voice' => mb_substr(trim((string) ($scene['voice'] ?? '')), 0, 300),
                'text' => mb_substr(trim((string) ($scene['text'] ?? '')), 0, self::MAX_TEXT),
                'visual' => mb_substr(trim((string) ($scene['visual'] ?? '')), 0, 600),
            ];
        }

        $headline = trim((string) ($answer['headline'] ?? ''));

        if ($headline === '' || count(array_filter($scenes, static fn (array $scene): bool => $scene['voice'] !== '' || $scene['text'] !== '')) < 2) {
            throw new AiRequestException(AiErrorType::InvalidResponse, 'Ad script incomplete.');
        }

        return [
            'headline' => mb_substr($headline, 0, 255),
            'scenes' => $scenes,
            'caption' => mb_substr(trim((string) ($answer['caption'] ?? $headline)), 0, 2200),
            'hashtags' => self::hashtags(is_array($answer['hashtags'] ?? null) ? $answer['hashtags'] : []),
        ];
    }

    /**
     * Starting script when no script provider can run: product name as hook, its summary,
     * the goal's call to action — the vendor edits every line.
     *
     * @return list<array{role: string, voice: string, text: string}>
     */
    public static function template(string $product, ?string $summary, int $duration, VideoAdGoal $goal): array
    {
        $summary = trim(strip_tags((string) $summary));
        $scenes = [];

        foreach (VideoAdSceneRole::plan($duration) as $role) {
            [$voice, $text] = match ($role) {
                VideoAdSceneRole::Hook => [(string) __('ai::ad_studio.studio.template.hook_voice', ['product' => $product]), mb_substr($product, 0, self::MAX_TEXT)],
                VideoAdSceneRole::Product => [$summary !== '' ? mb_substr($summary, 0, 160) : $product, ''],
                VideoAdSceneRole::Cta => [(string) __('ai::ad_studio.studio.template.cta_voice', ['cta' => $goal->cta()]), mb_substr($goal->cta(), 0, self::MAX_TEXT)],
                default => ['', ''],
            };
            $scenes[] = ['role' => $role->value, 'voice' => $voice, 'text' => $text];
        }

        return $scenes;
    }

    /**
     * @param  array<int, mixed>  $tags
     * @return list<string>
     */
    public static function hashtags(array $tags): array
    {
        return collect($tags)
            ->map(static fn (mixed $tag): string => '#'.ltrim(preg_replace('/\s+/u', '', (string) $tag) ?? '', '#'))
            ->filter(static fn (string $tag): bool => mb_strlen($tag) > 1 && mb_strlen($tag) <= 60)
            ->unique()
            ->take(8)
            ->values()
            ->all();
    }

    public static function scenePrompt(string $product, string $visual, VideoAdAspect $aspect, bool $withReference): string
    {
        return 'Advertising photo ('.$aspect->value.') for "'.$product.'". Shot: '.$visual.' '
            .($withReference ? 'The product must look exactly like the product in the reference photo (shape, colours, materials). ' : '')
            .'Photorealistic, high-end commercial photography, natural light, sharp focus. No text, letters, captions, logos or watermarks.';
    }
}
