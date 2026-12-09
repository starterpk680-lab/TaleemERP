<?php

return [

    /*
    | Display timezone for dates shown to users. Data is stored in UTC.
    */
    'timezone' => env('TALEEM_TIMEZONE', 'Asia/Karachi'),

    'currency' => 'PKR',

    /*
    | Slugs that can never be used by an institution because they collide
    | with platform routes or could be confusing.
    */
    'reserved_slugs' => [
        'admin', 'api', 'app', 'apps', 'login', 'logout', 'register', 'signup', 'auth',
        'dashboard', 'account', 'settings', 'billing', 'support', 'help', 'docs',
        'www', 'mail', 'email', 'ftp', 'static', 'assets', 'build', 'storage',
        'files', 'public', 'up', 'status', 'taleem', 'taleemerp', 'super', 'root',
        'system', 'portal', 'pricing', 'features', 'about', 'contact', 'terms', 'privacy',
    ],

    'subscription' => [
        'trial_days' => (int) env('TALEEM_TRIAL_DAYS', 7),
        'grace_days' => (int) env('TALEEM_GRACE_DAYS', 3),
        'expiring_warning_days' => 7,
    ],

    'uploads' => [
        // purpose => [allowed extensions, max kilobytes]
        'image' => ['extensions' => ['jpg', 'jpeg', 'png', 'webp'], 'max_kb' => 2048],
        'document' => ['extensions' => ['pdf', 'jpg', 'jpeg', 'png'], 'max_kb' => 5120],
        'import' => ['extensions' => ['csv', 'xlsx'], 'max_kb' => 10240],
        'logo' => ['extensions' => ['png', 'jpg', 'jpeg', 'webp'], 'max_kb' => 1024],
    ],

    /*
    | Bootstrap Super Admin (used once by SuperAdminSeeder). Never hardcode
    | real credentials: set these in the server's .env only.
    */
    'super_admin' => [
        'name' => env('SUPER_ADMIN_NAME', 'Super Admin'),
        'email' => env('SUPER_ADMIN_EMAIL'),
        'password' => env('SUPER_ADMIN_PASSWORD'),
    ],

];
