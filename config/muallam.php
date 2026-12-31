<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Reserved user slugs
    |--------------------------------------------------------------------------
    |
    | Profile URLs look like /users/{slug}/bio. These words can never be used
    | as a slug, either because they clash with routes or would mislead readers.
    |
    */

    'slug_change_cooldown_days' => 30,

    /*
    | New posts start in this category (it is created by CategorySeeder).
    */
    'default_category_slug' => 'general',

    /*
    | A member counts as online (green dot) when they did something on the site within this many minutes.
    | Their open tab checks in every minute (the notification bell), so 5 minutes allows for a missed check.
    */
    'online_minutes' => 5,

    /*
    | Shown on the contact, privacy and terms pages (same address as the old muallam.com).
    */
    'contact_email' => env('MUALLAM_CONTACT_EMAIL', 'user.muallam@gmail.com'),

    /*
    | Currencies an instructor can price a course in (ISO 4217). One currency per course for now.
    */
    /*
    | Lecture material uploads (private files). The host's PHP upload limits (upload_max_filesize, post_max_size)
    | must be at least this big for large files to arrive.
    */
    'course_material_max_kilobytes' => 20480,
    'course_material_types' => ['pdf', 'doc', 'docx', 'ppt', 'pptx', 'xls', 'xlsx', 'csv', 'txt', 'zip', 'png', 'jpg', 'jpeg'],

    /*
    | Muallam's share of each card payment for a course, in percent. The rest is the instructor's, paid out by hand
    | (Admin > Payments). Stripe's own fees come out of Muallam's account.
    */
    'course_commission_percent' => (float) env('MUALLAM_COURSE_COMMISSION_PERCENT', 0),

    'course_currencies' => ['PKR', 'USD', 'EUR', 'GBP', 'AED', 'SAR', 'QAR', 'CNY', 'INR', 'CAD', 'AUD', 'MYR', 'TRY'],

    /*
    | Free service that turns a visitor's IP into a country code for the view log (Admin > Views).
    | {ip} is replaced with the address; the reply must be JSON with a two-letter "country".
    */
    'country_lookup_url' => env('MUALLAM_COUNTRY_LOOKUP_URL', 'https://api.country.is/{ip}'),

    /*
    | Visitors whose browser name matches this are search engines and other bots: their views are not logged.
    */
    'bot_user_agents' => '/bot|crawl|spider|slurp|facebookexternalhit|whatsapp|telegram|preview|curl|wget|python|headless|monitor|externalagent|chatgpt|perplexity|scrap|axios|go-http|okhttp|httpclient|java\/|node-fetch|undici|phantomjs|selenium|playwright|lighthouse/i',

    'reserved_slugs' => [
        'admin', 'administrator', 'api', 'auth', 'bio', 'blog', 'blogs', 'categories',
        'category', 'contact', 'dashboard', 'edit', 'email', 'help', 'home', 'login',
        'logout', 'me', 'moderator', 'muallam', 'new', 'password', 'post', 'posts',
        'profile', 'register', 'root', 'search', 'settings', 'signin', 'signup',
        'staff', 'support', 'system', 'user', 'users', 'verify', 'www',
    ],

];
