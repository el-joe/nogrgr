<?php

return [
    'powered_by' => 'Powered by :platform',
    'back_home' => 'Back to home',
    'home' => 'Home',
    'try_again' => 'Try again',
    'refresh' => 'Refresh page',
    'sign_in' => 'Sign in',
    'go_back' => 'Go back',
    'code' => 'Error :code',
    '400' => [
        'title' => 'Something was wrong with that request',
        'body' => 'We could not understand it. Go back, check what you entered and try again.',
    ],
    '401' => [
        'title' => 'Please sign in',
        'body' => 'Sign in to your account to open this page.',
    ],
    '405' => [
        'title' => 'That action is not allowed here',
        'body' => 'This address cannot be opened that way. Go back and use the buttons on the page.',
    ],
    '410' => [
        'title' => 'This page is gone',
        'body' => 'It was removed on purpose and will not come back. Browse the store for something similar.',
    ],
    '413' => [
        'title' => 'That upload is too large',
        'body' => 'The file or form you sent is bigger than we accept. Use a smaller file and try again.',
    ],
    '429' => [
        'title' => 'Too many tries',
        'body' => 'You did this too many times in a short time. Wait a moment, then try again.',
        'wait' => 'You did this too many times in a short time. Try again in :seconds seconds.',
    ],
    'generic' => [
        'title' => 'We could not open this page',
        'body' => 'Something about this request did not work. Go back and try again.',
    ],
    '404' => [
        'title' => 'This page doesn’t exist',
        'body' => 'The link may be broken or the page may have moved. Try searching or go back to the home page.',
        'search' => 'Search products',
        'continue' => 'Continue shopping',
        'you_may_like' => 'You may like',
    ],
    '500' => [
        'title' => 'Something went wrong',
        'body' => 'We are fixing it. Please try again in a moment.',
    ],
    '419' => [
        'title' => 'Your session expired',
        'body' => 'For your security the page expired. Refresh and try again.',
    ],
    '403' => [
        'title' => 'You don’t have access to this page',
        'body' => 'This page is private. Sign in with the right account or go back home.',
    ],
    'maintenance' => [
        'title' => 'We’ll be back shortly',
        'body' => 'The store is under scheduled maintenance.',
        'back_at' => 'Expected back by :time.',
    ],
    'suspended' => [
        'title' => 'This store is temporarily unavailable',
        'body' => 'Please check back later. If you placed an order, your order details were sent to your email.',
        'owner' => 'Store owner?',
        'owner_link' => 'Sign in to your dashboard to see details.',
    ],
    'not_launched' => [
        'title' => 'Opening shortly',
        'body' => 'We are getting everything ready. Leave your email and we will tell you when we launch.',
        'email' => 'Email address',
        'notify' => 'Notify me',
        'sending' => 'Sending…',
    ],
];
