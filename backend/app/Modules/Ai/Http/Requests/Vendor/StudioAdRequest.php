<?php

namespace App\Modules\Ai\Http\Requests\Vendor;

use App\Modules\Ai\DTOs\StudioAdData;
use App\Modules\Ai\Enums\VideoAdAspect;
use App\Modules\Ai\Enums\VideoAdFormat;
use App\Modules\Ai\Enums\VideoAdGoal;
use App\Modules\Ai\Enums\VideoAdPlacement;
use App\Modules\Ai\Enums\VideoAdSceneRole;
use App\Modules\Ai\Services\Product\ProductAiTranslationService;
use App\Modules\Ai\Services\VideoAds\AdScriptWriter;
use App\Modules\Ai\Services\VideoAds\AdStudioAssets;
use App\Modules\Ai\Services\VideoAds\Music\AdMusicLibrary;
use App\Modules\Ai\Services\VideoAds\Voice\VoiceOverEngine;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Ad Studio "Generate ad" (design 345:12436): every step of the modal. Required: format +
 * language (step 1), a script with at least one line, at least one image (three for a
 * video). On-screen texts ≤ 32 characters; the word budget is only a warning in the UI.
 */
class StudioAdRequest extends FormRequest
{
    public const DURATIONS = [15, 30, 60];

    public const VIDEO_ASPECTS = ['9:16', '1:1', '16:9'];

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $languages = array_keys(app(ProductAiTranslationService::class)->storeLanguages());
        $video = $this->input('format') !== VideoAdFormat::Image->value;

        return [
            'product_id' => ['required', 'integer', 'min:1'],
            'format' => ['required', Rule::enum(VideoAdFormat::class)],
            'aspect' => [Rule::requiredIf($video), 'nullable', Rule::in(self::VIDEO_ASPECTS)],
            'duration' => ['required', 'integer', Rule::in(self::DURATIONS)],
            'locale' => ['required', 'string', Rule::in($languages)],
            'goal' => ['required', Rule::enum(VideoAdGoal::class)],
            'placements' => ['required', 'array', 'min:1', 'max:5'],
            'placements.*' => ['distinct', Rule::enum(VideoAdPlacement::class)],
            'scenes' => ['required', 'array', 'min:1', 'max:8'],
            'scenes.*.role' => ['required', Rule::enum(VideoAdSceneRole::class)],
            'scenes.*.voice' => ['nullable', 'string', 'max:300'],
            'scenes.*.text' => ['nullable', 'string', 'max:'.AdScriptWriter::MAX_TEXT],
            'script_edited' => ['sometimes', 'boolean'],
            'headline' => ['nullable', 'string', 'max:255'],
            'caption' => ['nullable', 'string', 'max:2200'],
            'hashtags' => ['nullable', 'array', 'max:8'],
            'hashtags.*' => ['string', 'max:60'],
            'voice' => ['nullable', 'string', 'max:40'],
            'voice_locale' => ['nullable', 'string', Rule::in($languages)],
            'voice_speed' => ['nullable', 'numeric', 'between:0.8,1.2'],
            'images' => ['required', 'array', 'min:'.($video ? 3 : 1), 'max:'.AdStudioAssets::MAX_GALLERY],
            'images.*' => ['distinct', 'string', 'max:60', static function (string $attribute, mixed $value, Closure $fail): void {
                if (! is_string($value) || ! AdStudioAssets::isRef($value)) {
                    $fail(__('ai::ad_studio.studio.errors.image'));
                }
            }],
            'music' => ['nullable', 'string', 'max:40'],
            'music_volume' => ['nullable', 'integer', 'between:0,100'],
            'parent_id' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $scenes = (array) $this->input('scenes', []);
                $filled = array_filter($scenes, static fn (mixed $scene): bool => is_array($scene) && (trim((string) ($scene['voice'] ?? '')) !== '' || trim((string) ($scene['text'] ?? '')) !== ''));

                if ($filled === []) {
                    $validator->errors()->add('scenes', (string) __('ai::ad_studio.studio.errors.script'));
                }

                $voice = $this->voiceId();

                if ($voice !== null && ! app(VoiceOverEngine::class)->hasVoice($voice)) {
                    $validator->errors()->add('voice', (string) __('ai::ad_studio.studio.errors.voice'));
                }

                $music = $this->musicTrack();

                if ($music !== null && ! app(AdMusicLibrary::class)->exists($music)) {
                    $validator->errors()->add('music', (string) __('ai::ad_studio.studio.errors.music'));
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'product_id' => (string) __('ai::ad_studio.fields.product'),
            'format' => (string) __('ai::ad_studio.studio.steps.format'),
            'aspect' => (string) __('ai::ad_studio.studio.steps.format'),
            'duration' => (string) __('ai::ad_studio.studio.format.length'),
            'locale' => (string) __('ai::ad_studio.studio.format.language'),
            'goal' => (string) __('ai::ad_studio.studio.format.goal'),
            'placements' => (string) __('ai::ad_studio.studio.format.placements'),
            'scenes' => (string) __('ai::ad_studio.studio.steps.script'),
            'scenes.*.voice' => (string) __('ai::ad_studio.studio.script.voice_line'),
            'scenes.*.text' => (string) __('ai::ad_studio.studio.script.on_screen'),
            'voice' => (string) __('ai::ad_studio.studio.steps.voice'),
            'voice_speed' => (string) __('ai::ad_studio.studio.voice.speed'),
            'images' => (string) __('ai::ad_studio.studio.steps.images'),
            'music' => (string) __('ai::ad_studio.studio.steps.music'),
            'music_volume' => (string) __('ai::ad_studio.studio.music.volume_label'),
        ];
    }

    public function toData(): StudioAdData
    {
        $format = VideoAdFormat::from((string) $this->validated('format'));
        $scenes = array_values(array_map(static fn (array $scene): array => [
            'role' => (string) $scene['role'],
            'voice' => trim((string) ($scene['voice'] ?? '')),
            'text' => trim((string) ($scene['text'] ?? '')),
        ], (array) $this->validated('scenes')));
        $locale = (string) $this->validated('locale');
        $text = static fn (string $key): ?string => ($value = trim((string) $key)) !== '' ? $value : null;

        return new StudioAdData(
            productId: (int) $this->validated('product_id'),
            format: $format,
            aspect: $format === VideoAdFormat::Image ? VideoAdAspect::Square : VideoAdAspect::from((string) $this->validated('aspect')),
            duration: (int) $this->validated('duration'),
            locale: $locale,
            goal: VideoAdGoal::from((string) $this->validated('goal')),
            placements: array_values(array_map('strval', (array) $this->validated('placements'))),
            scenes: $scenes,
            scriptEdited: (bool) $this->validated('script_edited', false),
            headline: $text((string) $this->validated('headline')),
            caption: $text((string) $this->validated('caption')),
            hashtags: AdScriptWriter::hashtags((array) $this->validated('hashtags', [])),
            voiceId: $format === VideoAdFormat::Image ? null : $this->voiceId(),
            voiceLocale: (string) ($this->validated('voice_locale') ?: $locale),
            voiceSpeed: round((float) ($this->validated('voice_speed') ?? 1), 2),
            images: array_values(array_map('strval', (array) $this->validated('images'))),
            musicTrack: $format === VideoAdFormat::Image ? null : $this->musicTrack(),
            musicVolume: (int) ($this->validated('music_volume') ?? 30),
            parentId: $this->validated('parent_id') !== null ? (int) $this->validated('parent_id') : null,
        );
    }

    private function voiceId(): ?string
    {
        $voice = trim((string) $this->input('voice'));

        return $voice === '' || $voice === 'none' ? null : $voice;
    }

    private function musicTrack(): ?string
    {
        $music = trim((string) $this->input('music'));

        return $music === '' || $music === 'none' ? null : $music;
    }
}
