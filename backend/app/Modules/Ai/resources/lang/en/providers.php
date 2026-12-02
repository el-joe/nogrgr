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
        'price_finder' => 'Market prices of a product from trusted retailers, with sources.',
        'image_search' => 'Storefront and panel search by photo (image understanding + index).',
    ],
    'missing' => [
        'chat' => ':provider cannot generate text.',
        'vision' => ':provider cannot read images.',
        'web_search' => ':provider has no web search tool.',
        'image_generation' => ':provider cannot generate images.',
        'speech' => ':provider cannot generate speech.',
        'embeddings' => ':provider has no embeddings.',
    ],
    'unavailable' => [
        'not_configured' => 'This AI tool is not available yet: the platform has not connected its AI provider.',
        'connection_failed' => 'This AI tool is paused: the platform\'s AI provider failed its last connection test.',
        'voice_over' => 'Voice-over is not available right now, so the ad will be made without it.',
    ],
];
