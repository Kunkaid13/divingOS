<?php

declare(strict_types=1);

use DivingOS\Core\Support\Env;

return [
    'max_upload_mb' => (int) Env::get('MEDIA_MAX_UPLOAD_MB', 25),
    'thumbnail_max_px' => 400,
    'allowed_mime_types' => [
        'image/jpeg' => 'image',
        'image/png' => 'image',
        'image/gif' => 'image',
        'image/webp' => 'image',
        'video/mp4' => 'video',
        'video/quicktime' => 'video',
        'video/webm' => 'video',
        'application/pdf' => 'document',
    ],
];
