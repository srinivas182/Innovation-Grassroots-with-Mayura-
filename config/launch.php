<?php

/*
 * S11.3 Go-live: health check, backups and the launch check.
 */
return [
    // Uptime monitors call /health?token=... for the detailed checks; without it they get ok or not.
    'health_token' => env('HEALTH_TOKEN'),

    // S18.1 A partner takes a role (or an API partner goes live) only after its licence is checked on the
    // regulator's register, its contract is signed and a test transaction passed. On by default in production.
    'partner_checks' => (bool) env('PARTNER_CHECKS_REQUIRED', env('APP_ENV') === 'production'),

    // QA WEB-003 Values the privacy notice and terms need. Each falls back to plain wording that stays true when unset.
    'legal' => [
        'support_email' => env('LEGAL_SUPPORT_EMAIL', env('MAIL_FROM_ADDRESS')),
        'information_officer_email' => env('LEGAL_INFORMATION_OFFICER_EMAIL', env('LEGAL_SUPPORT_EMAIL', env('MAIL_FROM_ADDRESS'))),
        'hosting_region' => env('LEGAL_HOSTING_REGION'),
        'id_retention' => env('LEGAL_ID_RETENTION'),
    ],

    'backup' => [
        // Production: a bucket in a different region from the servers (for example an S3 disk in af-south-1's pair).
        'disk' => env('BACKUP_DISK', 'local'),
        'path' => env('BACKUP_PATH', 'backups'),
        'keep_days' => (int) env('BACKUP_KEEP_DAYS', 14),
        // When set, archives are encrypted with AES-256. Keep it in the password manager, not only on the server.
        'password' => env('BACKUP_PASSWORD'),
        // Folders on the local disk holding uploads, copied into each backup.
        'folders' => ['private', 'public'],
        // An empty database the restore test may overwrite (MySQL or PostgreSQL). SQLite is restored to a temporary file.
        'verify_connection' => env('BACKUP_VERIFY_CONNECTION'),
        // Alert when the newest good backup is older than this.
        'max_age_hours' => 26,
    ],
];
