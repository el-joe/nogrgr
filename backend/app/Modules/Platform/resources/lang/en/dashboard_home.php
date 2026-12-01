<?php

/*
| Vendor dashboard home (Figma 12:11267 / mobile 12:18171): hero health copy and chips,
| "Complete your store now", pay banner, Build your brand, Order a product, performance
| top lists and the per-widget loading / error states.
*/
return [
    'hero' => [
        'title' => 'Your store is full of products, and daily opportunities are simply smart choices from them.',
        'body' => 'Browse the entire catalog, search, filter, and adjust the appearance of any product in the homepage, Flash Sale, or Trending section.',
        'active_products' => '{0} No active products yet|{1} 1 active product|[2,*] :count active products',
        'auto_inventory' => 'Automatic inventory update',
        'direct_prices' => 'Direct source prices',
        'view_products' => 'View all products',
        'all_categories' => 'All Categories',
        'complete_now' => 'Complete your store now',
        'chips' => [
            'domain' => 'Domain',
            'payment' => 'Payment',
            'inventory' => 'Inventory',
            'profit' => 'Profit',
        ],
        'states' => [
            'ready' => 'Ready',
            'todo' => 'To do',
            'low' => ':count low',
            'healthy' => 'Healthy',
        ],
    ],
    'pay' => [
        'title' => '{1} 1 order waits to pay|[2,*] :count orders wait to pay',
        'body' => 'Pay :amount to the platform so these orders can be shipped to your customers.',
    ],
    'brand' => [
        'title' => 'Ready to turn some of your products into a genuine brand?',
        'body' => "All your shipments automatically carry your store's identity. And if you want to take it a step further, we can create custom products featuring your brand on both the product itself and its packaging.",
        'pick' => 'Select one of below and start your brand',
        'exclusive' => 'Exclusive to your store',
        'network' => 'Available through the merchant network',
        'cta' => 'Start building your Brand',
        'steps' => ['1' => 'Choose the product', '2' => 'Personalize the identity', '3' => 'We produce and package'],
        'art' => 'A branded product box',
    ],
    'order' => [
        'title' => 'Did you find a product and want it in your store?',
        'body' => "Just send the name or link. We'll check the source, price, and shipping, then add it to your catalog when it's suitable.",
        'ticks' => ['follow' => 'Clear follow-up', 'cost' => 'Cost calculation', 'source' => 'Source review'],
        'cta' => 'Order a product now',
        'list' => 'Your product requests',
        'track' => [
            'ordered' => 'Order product',
            'progress' => '{0} In progress|[1,*] In progress (:count)',
            'added' => '{0} Added successfully|[1,*] Added successfully (:count)',
        ],
    ],
    'top' => [
        'customers' => 'Top customers',
        'customers_sub' => 'Your best customers by lifetime spend.',
        'products' => 'Top products',
        'products_sub' => 'Best sellers by revenue in this period.',
        'orders' => '{1} 1 order|[2,*] :count orders',
        'units' => '{1} 1 unit|[2,*] :count units',
        'margin' => 'Margin :value',
        'empty_customers' => 'No customers yet',
        'empty_products' => 'No products sold in this period',
        'empty_body' => 'They appear here after your first paid orders.',
    ],
    'partner' => [
        'badge' => 'NO GRGR Partner Program',
        'title' => 'Participate in NO GRGR and win with us',
        'body' => 'Introduce traders to the platform, earn :commission of their first payment, and track your referrals and rewards from a single dashboard.',
        'invite' => 'Invite a merchant',
        'share_title' => 'Open your store on NO GRGR',
        'visits' => 'Link visits',
        'delta' => ':value this month',
        'traders' => 'Registered traders',
        'active' => '{0} No active traders yet|{1} 1 active trader|[2,*] :count active traders',
        'reward' => 'Available reward',
        'ready' => 'Ready to use',
        'not_ready' => 'Below the minimum',
        'withdraw' => 'Withdraw',
    ],
    'loading' => 'Loading…',
    'load_error' => 'The figures for this period could not load.',
    'retry' => 'Try again',
    'trending_saved' => 'Added to trending.',
];
