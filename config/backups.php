<?php

return [
    // Where `php artisan backups:run` stores the encrypted backups. In production: 'bunny_backups', a private
    // Bunny storage zone with no pull zone (never the public media zone).
    'disk' => env('BACKUP_DISK', 'local_backups'),

    // Days of backups to keep.
    'keep_days' => (int) env('BACKUP_KEEP_DAYS', 14),

    // 32 random bytes, base64 (`php artisan backups:key`). Keep a copy offline: without it no backup can be restored.
    'key' => env('BACKUP_KEY'),
];
