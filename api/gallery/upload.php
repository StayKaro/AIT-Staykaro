<?php

declare(strict_types = 1)
;

require_once __DIR__ . '/../../lib/db.php';
require_once __DIR__ . '/../../lib/auth.php';
require_once __DIR__ . '/../../lib/cloudinary.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(false, null, 'Method not allowed', 405);
    exit;
}

try {
    $pdo = get_pdo();
    $user = require_admin($pdo);

    // Validate that a file was provided
    if (!isset($_FILES['image']) || !is_array($_FILES['image'])) {
        json_response(false, null, 'No image file provided', 400);
        exit;
    }

    // Upload to Cloudinary
    $uploaded = cloudinary_upload_image($_FILES['image'], 'ait/gallery');

    // Optional metadata from POST body
    $title = trim((string)($_POST['title'] ?? ''));
    $caption = trim((string)($_POST['caption'] ?? ''));

    // Persist to gallery_images
    $stmt = $pdo->prepare(
        'insert into gallery_images
            (public_id, secure_url, format, bytes, width, height, title, caption, uploaded_by)
         values
            (:public_id, :secure_url, :format, :bytes, :width, :height, :title, :caption, :uploaded_by)
         returning id, uploaded_at'
    );
    $stmt->execute([
        ':public_id' => $uploaded['public_id'],
        ':secure_url' => $uploaded['secure_url'],
        ':format' => $uploaded['format'] ?? null,
        ':bytes' => $uploaded['bytes'] ?? null,
        ':width' => $uploaded['width'] ?? null,
        ':height' => $uploaded['height'] ?? null,
        ':title' => $title !== '' ? $title : null,
        ':caption' => $caption !== '' ? $caption : null,
        ':uploaded_by' => $user['id'],
    ]);

    $row = $stmt->fetch();

    json_response(true, [
        'id' => $row['id'] ?? null,
        'secure_url' => $uploaded['secure_url'],
        'public_id' => $uploaded['public_id'],
        'title' => $title !== '' ? $title : null,
        'caption' => $caption !== '' ? $caption : null,
        'uploaded_at' => $row['uploaded_at'] ?? null,
    ], null, 201);

}
catch (Throwable $e) {
    json_response(false, null, $e->getMessage(), 500);
}
