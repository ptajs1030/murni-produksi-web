<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Nama Aplikasi untuk Backup / Dev Panel / Notifikasi Telegram
    |--------------------------------------------------------------------------
    |
    | Dibaca langsung dari APP_NAME di .env agar tidak tertimpa override
    | config('app.name') dari tabel app_settings.
    |
    */
    'app_name' => env('APP_NAME', 'Laravel'),

    /*
    |--------------------------------------------------------------------------
    | Label Environment untuk Nama File Backup
    |--------------------------------------------------------------------------
    |
    | Contoh: prod / dev. Jika kosong, fallback ke APP_ENV.
    | Pola file: backup_{env_label}_YYYYMMDD_HHMMSS_user{id}.sql.gz
    |
    */
    'env_label' => env('DB_BACKUP_ENV_LABEL', env('APP_ENV', 'local')),

    /*
    |--------------------------------------------------------------------------
    | Driver Dump Database
    |--------------------------------------------------------------------------
    |
    | auto      : prioritas mysqldump jika tersedia & proc_open aktif,
    |             otomatis fallback pure PHP (PDO + gzwrite) jika dibatasi.
    | mysqldump : paksa menggunakan binary mysqldump.
    | php       : paksa menggunakan pure PHP dumper (PDO + gzwrite).
    |
    */
    'driver' => env('DB_BACKUP_DRIVER', 'auto'),

    /*
    |--------------------------------------------------------------------------
    | Binary mysqldump & Batch Insert Pure PHP
    |--------------------------------------------------------------------------
    */
    'mysqldump_binary' => env('DB_BACKUP_MYSQLDUMP_BINARY'),
    'insert_batch_size' => (int) env('DB_BACKUP_INSERT_BATCH_SIZE', 300),
    'dump_timeout' => (int) env('DB_BACKUP_TIMEOUT', 300),

    /*
    |--------------------------------------------------------------------------
    | Penyimpanan Sementara (Private Storage)
    |--------------------------------------------------------------------------
    |
    | File backup hanya disimpan sementara selama proses upload ke Google Drive
    | dan stream download ke browser, lalu dihapus otomatis.
    |
    */
    'temp_path' => storage_path('app/backups'),

    /*
    |--------------------------------------------------------------------------
    | Google Drive OAuth 2.0 (Scope: drive.file)
    |--------------------------------------------------------------------------
    */
    'google_drive' => [
        'enabled' => filter_var(env('GOOGLE_DRIVE_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
        'client_id' => env('GOOGLE_DRIVE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_DRIVE_CLIENT_SECRET'),
        'refresh_token' => env('GOOGLE_DRIVE_REFRESH_TOKEN'),
        'folder_id' => env('GOOGLE_DRIVE_FOLDER_ID'),
        'timeout' => (int) env('GOOGLE_DRIVE_TIMEOUT', 120),
    ],

    /*
    |--------------------------------------------------------------------------
    | Notifikasi Bot Telegram (Channel)
    |--------------------------------------------------------------------------
    */
    'telegram' => [
        'enabled' => filter_var(env('TELEGRAM_BACKUP_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
        'bot_token' => env('TELEGRAM_BOT_TOKEN'),
        'chat_id' => env('TELEGRAM_CHANNEL_ID'),
        'timeout' => (int) env('TELEGRAM_TIMEOUT', 10),
    ],

    /*
    |--------------------------------------------------------------------------
    | Developer Panel (Login & Session Terpisah)
    |--------------------------------------------------------------------------
    */
    'dev_panel' => [
        'enabled' => filter_var(env('DEV_PANEL_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
        'prefix' => trim((string) env('DEV_PANEL_PREFIX', 'dev-panel'), '/'),
        'username' => env('DEV_PANEL_USERNAME'),
        // Disarankan isi hash bcrypt (dibungkus kutip tunggal '...') atau plain text bila darurat
        'password' => env('DEV_PANEL_PASSWORD'),
    ],
];
