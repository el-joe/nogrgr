<?php

/*
|--------------------------------------------------------------------------
| AI providers and actions (decisions #69 / #185)
|--------------------------------------------------------------------------
|
| Every AI action (Ai\Enums\AiAction) runs on the provider the admin chose for it:
| OpenAI or a self-hosted OpenAI-compatible FreeLLMAPI gateway (chat text only).
| Values come only from Admin › Integrations › AI (IntegrationConfigOverlay):
| `actions.<action>` = provider, `providers.<provider>` = connection + one model per
| task. This file holds safe defaults only — without an API key OpenAI reports "not
| configured". Model defaults: Ai\Enums\AiTask::defaultModel().
|
*/

return [
    'timeout' => 60,

    // action value => provider value; empty = AiAction::defaultProvider().
    'actions' => [],

    'providers' => [
        'openai' => [
            'base_url' => 'https://api.openai.com/v1',
            'api_key' => null,
            'model' => null,
            'translation_model' => null,
            'vision_model' => null,
            'search_model' => null,
            'image_model' => null,
            'tts_model' => null,
            'embedding_model' => null,
        ],
        'freellmapi' => [
            'base_url' => 'http://localhost:3001/v1',
            'api_key' => null,
            'model' => null,
        ],
    ],

    /*
    | AI price finder: listings kept need at least this match confidence (0..1), and the
    | saved result is shown as "fresh" for this many days.
    */
    'price_finder' => [
        'min_confidence' => 0.6,
        'fresh_days' => 7,
        'max_sources' => 12,
    ],

    /*
    | AI Advertising Studio (VEN-010c): server binary used to assemble the MP4 (null =
    | looked up on PATH; when missing the studio produces an animated slideshow instead)
    | and how long one render may take.
    */
    'video_ads' => [
        'ffmpeg' => null,
        'render_timeout' => 300,
    ],
];
