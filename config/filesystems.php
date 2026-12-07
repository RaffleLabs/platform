<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Filesystem Disk
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default filesystem disk that should be used
    | by the framework. The "local" disk, as well as a variety of cloud
    | based disks are available to your application for file storage.
    |
    */

    'default' => env('FILESYSTEM_DISK', 'local'),

    /*
    |--------------------------------------------------------------------------
    | Filesystem Disks
    |--------------------------------------------------------------------------
    |
    | Below you may configure as many filesystem disks as necessary, and you
    | may even configure multiple disks for the same driver. Examples for
    | most supported storage drivers are configured here for reference.
    |
    | Supported drivers: "local", "ftp", "sftp", "s3"
    |
    */

    'disks' => [

        'local' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            'serve' => true,
            'throw' => false,
        ],

        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => env('APP_URL').'/storage',
            'visibility' => 'public',
            'throw' => false,
        ],

        // Operators' images in production: Bunny Storage, served through a Bunny pull zone (CDN).
        // Set PLATFORM_MEDIA_DISK=bunny to use it.
        'bunny' => [
            'driver' => 'bunny',
            'storage_zone' => env('BUNNY_STORAGE_ZONE'),
            'api_key' => env('BUNNY_STORAGE_API_KEY'),
            'region' => env('BUNNY_STORAGE_REGION', 'uk'),
            'pull_zone_url' => env('BUNNY_PULL_ZONE_URL'),
            'root' => env('BUNNY_STORAGE_ROOT', ''),
            'throw' => false,
        ],

        // Encrypted database backups (config/backups.php). In production a private Bunny storage zone with no
        // pull zone, so the files can't be fetched from the web.
        'bunny_backups' => [
            'driver' => 'bunny',
            'storage_zone' => env('BACKUP_BUNNY_STORAGE_ZONE'),
            'api_key' => env('BACKUP_BUNNY_STORAGE_API_KEY'),
            'region' => env('BACKUP_BUNNY_STORAGE_REGION', 'uk'),
            'root' => 'backups',
            'throw' => true,
        ],

        'local_backups' => [
            'driver' => 'local',
            'root' => storage_path('app/private/backups'),
            'throw' => true,
        ],

        's3' => [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION'),
            'bucket' => env('AWS_BUCKET'),
            'url' => env('AWS_URL'),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'throw' => false,
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Symbolic Links
    |--------------------------------------------------------------------------
    |
    | Here you may configure the symbolic links that will be created when the
    | `storage:link` Artisan command is executed. The array keys should be
    | the locations of the links and the values should be their targets.
    |
    */

    'links' => [
        public_path('storage') => storage_path('app/public'),
    ],

];
