<?php

use App\Modules\Ai\Contracts\TranslationClient;
use App\Modules\Ai\Enums\AiAction;
use App\Modules\Ai\Enums\AiErrorType;
use App\Modules\Ai\Enums\AiProvider;
use App\Modules\Ai\Exceptions\AiRequestException;
use App\Modules\Ai\Services\Providers\AiClientFactory;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

/*
| Ai\Contracts\TranslationClient over one OpenAI-compatible HTTP client (decision #187):
| provider resolution per AI action, capability enforcement, model per task, request
| shape, glossary, key order, retries, adaptive sampling parameters and typed errors.
*/

beforeEach(function (): void {
    Sleep::fake();
    config([
        'ai.actions' => [AiAction::StoreTranslation->value => 'openai', AiAction::CustomTranslation->value => 'freellmapi'],
        'ai.providers.openai' => ['base_url' => 'https://api.openai.test/v1', 'api_key' => 'sk-test-key', 'model' => 'gpt-text', 'translation_model' => 'gpt-4.1-mini', 'image_model' => 'img-test'],
        'ai.providers.freellmapi' => ['base_url' => 'http://llm.local:3001/v1', 'api_key' => null, 'model' => 'auto'],
    ]);
});

function translationCompletion(array $translations): array
{
    return ['choices' => [['message' => ['role' => 'assistant', 'content' => json_encode(['translations' => $translations], JSON_UNESCAPED_UNICODE)]]]];
}

it('resolves the provider and the model of each AI action', function (): void {
    $factory = app(AiClientFactory::class);

    expect(app(TranslationClient::class)->provider())->toBe(AiProvider::FreeLlmApi)
        ->and($factory->translation(AiAction::CustomTranslation)->provider())->toBe(AiProvider::FreeLlmApi)
        ->and($factory->translation(AiAction::StoreTranslation)->provider())->toBe(AiProvider::OpenAi)
        ->and($factory->config(AiAction::StoreTranslation)->model)->toBe('gpt-4.1-mini')
        ->and($factory->config(AiAction::SocialCaption)->model)->toBe('gpt-text')
        ->and($factory->config(AiAction::AiLogo)->model)->toBe('img-test')
        ->and($factory->config(AiAction::CustomTranslation)->model)->toBe('auto');

    config([AiAction::CustomTranslation->configPath() => 'openai']);
    expect($factory->providerFor(AiAction::CustomTranslation))->toBe(AiProvider::OpenAi);
});

it('never uses a provider for an action it cannot do', function (): void {
    // A stale or hand-edited setting cannot route image generation to the text-only gateway.
    config([AiAction::AiLogo->configPath() => 'freellmapi', AiAction::PriceSearch->configPath() => 'freellmapi']);
    $factory = app(AiClientFactory::class);

    expect($factory->providerFor(AiAction::AiLogo))->toBe(AiProvider::OpenAi)
        ->and($factory->providerFor(AiAction::PriceSearch))->toBe(AiProvider::OpenAi);
});

it('reports an action as unavailable, with the reason, while its provider has no key', function (): void {
    config(['ai.providers.openai.api_key' => null]);
    $state = app(AiClientFactory::class)->availability(AiAction::PriceSearch);

    expect($state->available)->toBeFalse()
        ->and($state->reason)->toBe(__('ai::providers.unavailable.not_configured'))
        ->and(app(AiClientFactory::class)->availability(AiAction::CustomTranslation)->available)->toBeTrue();
});

it('repeats a call without a sampling parameter the model rejects', function (): void {
    Http::fake(['api.openai.test/*' => Http::sequence()
        ->push(['error' => ['message' => 'Unsupported parameter', 'param' => 'temperature', 'code' => 'unsupported_parameter']], 400)
        ->push(translationCompletion(['a' => 'ب']))]);

    expect(app(AiClientFactory::class)->translation(AiAction::StoreTranslation)->translate(['a' => 'b'], 'en', 'ar'))->toBe(['a' => 'ب']);

    $sent = Http::recorded();
    expect($sent)->toHaveCount(2)
        ->and($sent[0][0]->data())->toHaveKey('temperature')
        ->and($sent[1][0]->data())->not->toHaveKey('temperature');
});

it('translates texts keeping keys and sending the glossary', function (): void {
    Http::fake(['api.openai.test/v1/chat/completions' => Http::response(translationCompletion(['title' => 'حذاء جري', 'body' => 'مرحبا {{ name }}']))]);

    $result = app(AiClientFactory::class)->translation(AiAction::StoreTranslation)
        ->translate(['title' => 'Running shoe', 'body' => 'Hello {{ name }}', 'empty' => ''], 'en', 'ar', ['Nogrgr' => '']);

    expect($result)->toBe(['title' => 'حذاء جري', 'body' => 'مرحبا {{ name }}', 'empty' => '']);

    Http::assertSent(function (HttpRequest $request): bool {
        $messages = $request['messages'];

        return $request->hasHeader('Authorization', 'Bearer sk-test-key')
            && $request['model'] === 'gpt-4.1-mini'
            && $request['response_format'] === ['type' => 'json_object']
            && str_contains($messages[0]['content'], '"Nogrgr" → keep unchanged')
            && json_decode($messages[1]['content'], true) === ['texts' => ['title' => 'Running shoe', 'body' => 'Hello {{ name }}']];
    });
});

it('calls a FreeLLMAPI gateway without an API key', function (): void {
    Http::fake(['llm.local:3001/v1/chat/completions' => Http::response(translationCompletion(['0' => 'Bonjour']))]);

    expect(app(TranslationClient::class)->translate(['Hello'], 'en', 'fr'))->toBe([0 => 'Bonjour']);

    Http::assertSent(fn (HttpRequest $request): bool => ! $request->hasHeader('Authorization') && $request['model'] === 'auto');
});

it('retries rate-limited calls and then succeeds', function (): void {
    Http::fake(['api.openai.test/*' => Http::sequence()
        ->push(['error' => ['message' => 'slow down']], 429)
        ->push(translationCompletion(['a' => 'ب']))]);

    expect(app(AiClientFactory::class)->translation(AiAction::StoreTranslation)->translate(['a' => 'b'], 'en', 'ar'))->toBe(['a' => 'ب']);
    Http::assertSentCount(2);
});

it('maps provider failures to typed errors', function (int $status, array $body, AiErrorType $type): void {
    Http::fake(['api.openai.test/*' => Http::response($body, $status)]);

    try {
        app(AiClientFactory::class)->translation(AiAction::StoreTranslation)->translate(['a' => 'b'], 'en', 'ar');
        $this->fail('Expected AiRequestException');
    } catch (AiRequestException $exception) {
        expect($exception->type)->toBe($type)
            ->and($exception->getCode())->toBe($type->httpStatus());
    }
})->with([
    'bad key' => [401, ['error' => ['message' => 'Incorrect API key']], AiErrorType::AuthFailed],
    'quota' => [429, ['error' => ['code' => 'insufficient_quota', 'message' => 'quota']], AiErrorType::QuotaExhausted],
    'down' => [503, ['error' => ['message' => 'down']], AiErrorType::Unavailable],
    'missing keys' => [200, translationCompletion(['other' => 'x']), AiErrorType::InvalidResponse],
]);

it('refuses to call OpenAI without an API key', function (): void {
    config(['ai.providers.openai.api_key' => null]);
    Http::fake();

    expect(fn () => app(AiClientFactory::class)->translation(AiAction::StoreTranslation)->translate(['a'], 'en', 'ar'))
        ->toThrow(AiRequestException::class);
    Http::assertNothingSent();
});
