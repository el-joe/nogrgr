<?php

namespace App\Modules\Ai\Services\VideoAds\Voice;

use App\Modules\Ai\Enums\AiAction;
use App\Modules\Ai\Enums\AiErrorType;
use App\Modules\Ai\Enums\VideoAdVoice;
use App\Modules\Ai\Exceptions\AiRequestException;
use App\Modules\Ai\Services\Providers\AiClientFactory;
use App\Modules\Ai\Services\VideoAds\VideoAdRenderer;
use Illuminate\Support\Facades\Process;
use Throwable;

/**
 * Voice-over through OpenAI's speech endpoint (`/v1/audio/speech`), provider and model of
 * the `ad_voice_over` action (Admin › Integrations › AI; default gpt-4o-mini-tts, decision
 * #215 j). gpt-4o-mini-tts takes delivery instructions and the newest voices (marin /
 * cedar …); `tts-1*` only the original voices. The speed is applied with ffmpeg `atempo`
 * (pitch kept) because gpt-4o-mini-tts ignores the API `speed` field.
 * Shutdown of every speech-endpoint model: 6 January 2027 → replace via VoiceOverEngine.
 */
class OpenAiSpeechVoiceOver implements VoiceOverEngine
{
    /**
     * id => [gender, style key, newest models only]
     *
     * @var array<string, array{0: VideoAdVoice, 1: string, 2: bool}>
     */
    private const VOICES = [
        'marin' => [VideoAdVoice::Female, 'warm', true],
        'cedar' => [VideoAdVoice::Male, 'calm', true],
        'nova' => [VideoAdVoice::Female, 'bright', false],
        'onyx' => [VideoAdVoice::Male, 'deep', false],
        'shimmer' => [VideoAdVoice::Female, 'soft', false],
        'echo' => [VideoAdVoice::Male, 'clear', false],
        'fable' => [VideoAdVoice::Female, 'storyteller', false],
    ];

    public function __construct(
        private readonly AiClientFactory $clients,
        private readonly VideoAdRenderer $renderer,
    ) {}

    public function unavailableReason(): ?string
    {
        $availability = $this->clients->availability(AiAction::AdVoiceOver);

        return $availability->available ? null : ($availability->reason ?? (string) __('ai::providers.unavailable.voice_over'));
    }

    public function label(): string
    {
        return (string) __('ai::ad_studio.studio.voice.engine', ['model' => $this->model()]);
    }

    public function voices(): array
    {
        $legacy = $this->legacy();
        $voices = [];

        foreach (self::VOICES as $id => [$gender, $style, $newest]) {
            if ($legacy && $newest) {
                continue;
            }

            $voices[] = new VoiceOption($id, $gender, (string) __('ai::ad_studio.studio.voice.styles.'.$style));
        }

        return $voices;
    }

    public function hasVoice(string $id): bool
    {
        return in_array($id, array_map(static fn (VoiceOption $voice): string => $voice->id, $this->voices()), true);
    }

    public function speak(VoiceOverRequest $request): string
    {
        if (! $this->hasVoice($request->voice)) {
            throw new AiRequestException(AiErrorType::InvalidResponse, 'Unknown voice.');
        }

        $client = $this->clients->client(AiAction::AdVoiceOver, 120);
        $model = $client->config()->model;
        $instructions = $this->legacy() ? null : trim('Speak naturally in '.$request->language.' ('.$request->locale.'), like a social media ad voice-over. '.($request->direction ?? ''));
        $audio = $client->speech($request->text, $request->voice, $model, $instructions);

        return abs($request->speed - 1.0) < 0.01 ? $audio : $this->tempo($audio, $request->speed);
    }

    private function model(): string
    {
        try {
            return $this->clients->config(AiAction::AdVoiceOver)->model;
        } catch (Throwable) {
            return 'gpt-4o-mini-tts';
        }
    }

    private function legacy(): bool
    {
        return str_starts_with($this->model(), 'tts-1');
    }

    /** Speed change with ffmpeg atempo (pitch kept); the original audio when ffmpeg is missing. */
    private function tempo(string $audio, float $speed): string
    {
        $binary = $this->renderer->binary();

        if ($binary === null) {
            return $audio;
        }

        $input = tempnam(sys_get_temp_dir(), 'vo-in');
        $output = tempnam(sys_get_temp_dir(), 'vo-out').'.mp3';

        try {
            file_put_contents((string) $input, $audio);
            $result = Process::timeout(60)->run([$binary, '-y', '-hide_banner', '-loglevel', 'error', '-f', 'mp3', '-i', (string) $input, '-filter:a', 'atempo='.number_format(max(0.5, min(2.0, $speed)), 2, '.', ''), $output]);

            return $result->successful() && is_file($output) && filesize($output) > 0 ? (string) file_get_contents($output) : $audio;
        } finally {
            @unlink((string) $input);
            @unlink($output);
        }
    }
}
