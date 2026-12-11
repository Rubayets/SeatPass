<?php

declare(strict_types=1);

return [
    'app_name' => 'SeatPass',
    'root_path' => dirname(__DIR__),
    'upload_dir' => dirname(__DIR__) . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'uploads',
    'max_banner_bytes' => 2 * 1024 * 1024, // 2 MB
    'allowed_banner_mimes' => [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
    ],
    'events_per_page' => 10,
];
