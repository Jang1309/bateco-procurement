<?php

return [
    // Public Nuxt origin. No fallback to APP_URL: an Excel link must not point at Laravel.
    'frontend_url' => env('PROCUREMENT_URL'),

    'import' => [
        'max_kilobytes' => (int) env('INVENTORY_IMPORT_MAX_KB', 20480),
        'preview_hours' => 24,
    ],

    'template' => dirname(base_path()).DIRECTORY_SEPARATOR.'docs'.DIRECTORY_SEPARATOR.'inventory'.DIRECTORY_SEPARATOR.'references'.DIRECTORY_SEPARATOR.'Biểu mẫu kiểm kê 2026(2).xlsx',

    'attachments' => [
        'disk' => 'local',
        'max_kilobytes' => (int) env('INVENTORY_ATTACHMENT_MAX_KB', 10240),
        'max_files' => (int) env('INVENTORY_ATTACHMENT_MAX_FILES', 10),
        'max_width' => 8000,
        'max_height' => 8000,
        'extensions' => ['jpg', 'jpeg', 'png', 'webp'],
        'mimes' => ['image/jpeg', 'image/png', 'image/webp'],
    ],
];
