<?php

/* Bazaning kunlik nusxasi (php artisan backup:database, har kuni 03:00) */
return [
    // Nusxalar papkasi. Boshqa disk yoki tarmoq papkasi bo'lsa yaxshi: server diski buzilsa ham nusxa qoladi
    'path' => env('BACKUP_PATH') ?: storage_path('app/backups'),

    // Shuncha kundan eski nusxalar o'chiriladi (oxirgi 3 tasi har doim qoladi)
    'keep_days' => (int) env('BACKUP_KEEP_DAYS', 14),
];
