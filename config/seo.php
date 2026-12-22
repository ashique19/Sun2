<?php

return [

    'site_name' => 'Sundoritoma',

    'default_title' => 'Sundoritoma — High-Quality Handmade Jewellery',

    'default_description' => 'High-quality handmade jewellery from Sundoritoma — German silver, brass, beads, and handcrafted collections. Cash on delivery and home delivery all over Bangladesh.',

    'default_image' => '/img/settings/logo.png',

    'twitter_card' => 'summary_large_image',

    'og_locale' => 'bn_BD',

    'organization' => [
        'email' => 'info@sundoritoma.com',
        'telephone' => '+8801880001255',
        'whatsapp' => '8801880001255',
        'address_locality' => 'Dhaka',
        'address_country' => 'BD',
    ],

    'whatsapp_url' => 'https://wa.me/8801880001255',
    'whatsapp_display' => '01880001255',

    'same_as' => array_values(array_filter([
        'https://www.facebook.com/sundoritoma.com.bd',
        env('SEO_INSTAGRAM_URL'),
        env('SEO_PINTEREST_URL'),
        env('SEO_YOUTUBE_URL'),
        env('SEO_TIKTOK_URL'),
    ])),

    'pinterest_domain_verify' => env('PINTEREST_DOMAIN_VERIFY', ''),

    /*
    |--------------------------------------------------------------------------
    | Routes that should not be indexed
    |--------------------------------------------------------------------------
    */
    'noindex_route_names' => [
        'cart',
        'checkout',
        'checkout.confirmation',
        'login',
        'register',
        'password.request',
        'password.reset',
        'account',
        'account.profile',
        'account.password',
        'account.orders',
        'account.orders.show',
        'account.wishlist',
        'search',
        'share.products',
        'share.cart',
        'share.investor-pitch',
    ],

];
