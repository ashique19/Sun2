<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Automated Daily Backup Toggle & Schedule
    |--------------------------------------------------------------------------
    */
    'enabled' => (bool) env('DB_BACKUP_ENABLED', false),

    'schedule_time' => (string) env('DB_BACKUP_SCHEDULE_TIME', '03:00'),

    /*
    |--------------------------------------------------------------------------
    | Retention & Naming
    |--------------------------------------------------------------------------
    */
    'keep_count' => max(1, (int) env('DB_BACKUP_KEEP_COUNT', 10)),

    'local_keep_count' => max(0, (int) env('DB_BACKUP_LOCAL_KEEP_COUNT', 2)),

    'filename_prefix' => (string) env('DB_BACKUP_PREFIX', 'all-databases'),

    'local_directory' => storage_path('app/private/backups'),

    /*
    |--------------------------------------------------------------------------
    | Database Discovery
    |--------------------------------------------------------------------------
    | Leave DB_BACKUP_DATABASES empty to auto-discover every non-system
    | database visible to the configured DB user via SHOW DATABASES.
    */
    'databases' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('DB_BACKUP_DATABASES', '')),
    ))),

    'excluded_databases' => [
        'information_schema',
        'performance_schema',
        'mysql',
        'sys',
    ],

    'mysqldump_binary' => (string) env('MYSQLDUMP_BINARY', 'mysqldump'),

    /*
    |--------------------------------------------------------------------------
    | Dropbox Destination (OAuth2 Refresh Token or Access Token)
    |--------------------------------------------------------------------------
    */
    'dropbox' => [
        'app_key' => env('DROPBOX_APP_KEY'),
        'app_secret' => env('DROPBOX_APP_SECRET'),
        'refresh_token' => env('DROPBOX_REFRESH_TOKEN'),
        'access_token' => env('DROPBOX_ACCESS_TOKEN'),
        'folder' => '/'.trim((string) env('DROPBOX_BACKUP_FOLDER', '/db-backups'), '/'),
        'chunk_size_bytes' => 8 * 1024 * 1024,
    ],

];
