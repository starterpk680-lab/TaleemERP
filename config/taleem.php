<?php

return [

    /*
    | Display timezone for dates shown to users. Data is stored in UTC.
    */
    'timezone' => env('TALEEM_TIMEZONE', 'Asia/Karachi'),

    // Phone notifications to big audiences go out in waves of this many people per minute,
    // so a whole school does not open the app in the same second (urgent notices skip this).
    'push_wave_per_minute' => (int) env('PUSH_WAVE_PER_MINUTE', 1000),

    // Repeat app opens: answer "nothing changed" without rebuilding, and reuse a screen for 30 s.
    'api_cache' => (bool) env('API_CACHE', true),
    'api_cache_store' => env('API_CACHE_STORE', 'api'),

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

    /*
    | Public contact details shown on the website. Leave empty to hide them;
    | the site never shows invented contact information.
    */
    'contact' => [
        'email' => env('CONTACT_EMAIL'),
        'phone' => env('CONTACT_PHONE'),         // e.g. 0300-1234567
        'whatsapp' => env('CONTACT_WHATSAPP'),   // e.g. 03001234567
        'address' => env('CONTACT_ADDRESS'),
    ],

    // Short line at the top right of every email (Super Admin → Emails). Empty hides it.
    'email_tagline' => env('EMAIL_TAGLINE', 'School management, made simple.'),

    'social' => [
        'facebook' => env('SOCIAL_FACEBOOK'),
        'instagram' => env('SOCIAL_INSTAGRAM'),
        'linkedin' => env('SOCIAL_LINKEDIN'),
        'youtube' => env('SOCIAL_YOUTUBE'),
    ],

    'subscription' => [
        'trial_days' => (int) env('TALEEM_TRIAL_DAYS', 7),
        'grace_days' => (int) env('TALEEM_GRACE_DAYS', 3),
        'expiring_warning_days' => 7,
    ],

    // Where schools download the TaleemERP SMS Phone app (APK), e.g. https://taleemerp.store/downloads/taleem-sms.apk
    'sms_app_url' => env('SMS_APP_URL'),

    'uploads' => [
        // purpose => [allowed extensions, max kilobytes]
        'image' => ['extensions' => ['jpg', 'jpeg', 'png', 'webp'], 'max_kb' => 2048],
        'document' => ['extensions' => ['pdf', 'jpg', 'jpeg', 'png'], 'max_kb' => 5120],
        // Homework hand-ins from parents/students (photos are re-encoded and resized on upload)
        'submission' => ['extensions' => ['pdf', 'jpg', 'jpeg', 'png', 'webp'], 'max_kb' => 8192],
        'import' => ['extensions' => ['csv', 'xlsx'], 'max_kb' => 10240],
        'logo' => ['extensions' => ['png', 'jpg', 'jpeg', 'webp'], 'max_kb' => 1024],
        // Public website (served from /media/{uuid}, platform files only)
        'cms' => ['extensions' => ['jpg', 'jpeg', 'png', 'webp'], 'max_kb' => 3072],
        'brand' => ['extensions' => ['png', 'webp', 'jpg', 'jpeg'], 'max_kb' => 1024],
        'font' => ['extensions' => ['woff2'], 'max_kb' => 1024],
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

    /*
    | Operations: nightly backups kept, and the token for the external
    | health check (GET /health/{token}). Leave HEALTH_TOKEN empty to disable.
    */
    'backup_keep' => (int) env('BACKUP_KEEP', 14),
    // Largest encrypted backup sent by email (MB). Email adds about a third, and most
    // mailboxes refuse messages over 25 MB, so 15 MB is the safe limit.
    'backup_email_max_mb' => (int) env('BACKUP_EMAIL_MAX_MB', 15),
    'health_token' => env('HEALTH_TOKEN'),

];
