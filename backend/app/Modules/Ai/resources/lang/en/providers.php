<?php

return [
    'actions' => [
        'product_translation' => '"Translate with AI" on a product: preview, regenerate, apply.',
        'custom_translation' => 'Per-field translate buttons, single static texts and text suggestions.',
        'store_translation' => 'Translation run of a store (whole store or selected parts) and weekly updates.',
        'admin_translation' => 'Catalogue and static-text runs when the admin generates a language.',
        'social_caption' => 'Captions and hashtags per platform and language.',
        'social_image' => 'Optional AI image of a social post.',
        'ad_script' => 'Hook, scenes, voice-over text and caption of a video ad.',
        'ad_images' => 'Scene images of a video ad.',
        'ad_voice_over' => 'Spoken voice-over of a video ad.',
        'ai_logo' => 'Logo options in Appearance.',
        'price_finder' => 'Picks the scraped offers that are this exact product (used when the search source is the Python scraper; text-only providers work).',
        'price_search' => 'Where market prices come from: OpenAI web search (searches and matches in one call) or the Python scraper on the trusted retailers.',
        'image_search' => 'Storefront and panel search by photo (image understanding + index).',
    ],
    'missing' => [
        'chat' => ':provider cannot generate text.',
        'vision' => ':provider cannot read images.',
        'web_search' => ':provider has no web search tool.',
        'image_generation' => ':provider cannot generate images.',
        'speech' => ':provider cannot generate speech.',
        'embeddings' => ':provider has no embeddings.',
        'scraping' => ':provider cannot search retailer pages.',
        'image_embeddings' => ':provider cannot embed images.',
    ],
    'local_labels' => [
        'social_image' => 'Local (ComfyUI)',
        'ad_images' => 'Local (ComfyUI)',
        'ai_logo' => 'Local (ComfyUI)',
        'ad_voice_over' => 'Local TTS (Piper)',
        'image_search' => 'Local embeddings (CLIP)',
        'price_search' => 'Python scraper',
    ],
    'worker' => [
        'not_configured' => 'The Python AI worker is not connected yet: add its URL and shared secret in Integrations › AI.',
        'unreachable' => 'This AI tool is paused: the platform\'s Python AI worker is not answering.',
        'missing' => [
            'scraping' => 'This AI tool is paused: the Python AI worker\'s price scraper is not installed.',
            'speech' => 'This AI tool is paused: the Python AI worker has no Piper voice installed.',
            'image_embeddings' => 'This AI tool is paused: the Python AI worker has not loaded its CLIP model.',
            'image_generation' => 'This AI tool is paused: the local ComfyUI image generator is not reachable.',
        ],
        'capabilities' => [
            'scraper' => 'Price data scraper',
            'tts' => 'Voice-over (Piper)',
            'image_embeddings' => 'Image search (CLIP)',
            'image_generation' => 'Image generation (ComfyUI)',
        ],
    ],
    'unavailable' => [
        'not_configured' => 'This AI tool is not available yet: the platform has not connected its AI provider.',
        'connection_failed' => 'This AI tool is paused: the platform\'s AI provider failed its last connection test.',
        'voice_over' => 'Voice-over is not available right now, so the ad will be made without it.',
    ],
];
