<?php

return [
    'database' => [
        /*
        |--------------------------------------------------------------------------
        | Database Backup Folder
        |--------------------------------------------------------------------------
        |
        | The default keeps backup files outside the Laravel/public project so the
        | files are safer and are not exposed directly through the browser.
        |
        */
        'path' => env('DATABASE_BACKUP_PATH', env('BACKUP_PATH', PHP_OS_FAMILY === 'Windows' ? 'C:\\POS_BACKUP\\projectt' : storage_path('app/backups/database'))),

        /*
        |--------------------------------------------------------------------------
        | Retention
        |--------------------------------------------------------------------------
        |
        | Old .sql.gz backup files older than this many days are deleted after a
        | successful backup run.
        |
        */
        'keep_days' => (int) env('DATABASE_BACKUP_KEEP_DAYS', env('BACKUP_KEEP_DAYS', 30)),

        /*
        |--------------------------------------------------------------------------
        | Daily Schedule Time
        |--------------------------------------------------------------------------
        |
        | Laravel's scheduler will run backup:database at this time when Windows
        | Task Scheduler is configured to run "php artisan schedule:run".
        |
        */
        'daily_time' => env('DATABASE_BACKUP_DAILY_TIME', '23:59'),

        /*
        |--------------------------------------------------------------------------
        | mysqldump
        |--------------------------------------------------------------------------
        |
        | Leave empty to auto-detect Laragon's mysqldump.exe or use mysqldump
        | from the system PATH. Fill this if your MySQL path is custom.
        |
        */
        'mysqldump_path' => env('DATABASE_BACKUP_MYSQLDUMP_PATH'),
        'timeout' => (int) env('DATABASE_BACKUP_TIMEOUT', 900),
    ],
];
