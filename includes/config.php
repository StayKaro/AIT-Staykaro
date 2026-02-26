<?php

return [
    // Set to '/folder-name' if the app is hosted in a subdirectory.
    'base_path' => '',

    // Cookie names (for reference; actual names are in lib/auth.php constants)
    'auth_cookie' => 'auth_token',
    'remember_cookie' => 'remember_token',

    // Maximum gallery upload size (used by cloudinary helper)
    'max_upload_size' => 5 * 1024 * 1024,

    // Allowed image MIME types for gallery upload validation
    'allowed_image_types' => [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
    ],
];
