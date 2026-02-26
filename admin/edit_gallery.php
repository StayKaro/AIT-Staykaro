<?php
require_once __DIR__ . '/../includes/init.php';
require_login('admin');

$admin = current_user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!check_csrf_token($_POST['csrf_token'] ?? null)) {
        set_flash('error', 'Invalid request token. Please try again.');
        redirect('/admin/edit_gallery');
    }

    $action = (string)($_POST['action'] ?? '');

    if ($action === 'upload') {
        try {
            require_once __DIR__ . '/../lib/cloudinary.php';

            $fileData = $_FILES['gallery_image'] ?? [];
            $uploaded = cloudinary_upload_image($fileData);

            $imageTitle = trim((string)($_POST['image_title'] ?? ''));
            $caption = trim((string)($_POST['image_caption'] ?? ''));

            $pdo = app_pdo();
            $stmt = $pdo->prepare(
                'insert into gallery_images
                    (public_id, secure_url, format, bytes, width, height, title, caption, uploaded_by)
                 values
                    (:public_id, :secure_url, :format, :bytes, :width, :height, :title, :caption, :uploaded_by)'
            );
            $stmt->execute([
                ':public_id' => $uploaded['public_id'],
                ':secure_url' => $uploaded['secure_url'],
                ':format' => $uploaded['format'] ?? null,
                ':bytes' => $uploaded['bytes'] ?? null,
                ':width' => $uploaded['width'] ?? null,
                ':height' => $uploaded['height'] ?? null,
                ':title' => $imageTitle !== '' ? $imageTitle : null,
                ':caption' => $caption !== '' ? $caption : null,
                ':uploaded_by' => $admin['id'] ?? null,
            ]);

            set_flash('success', 'Image uploaded to Cloudinary and saved to gallery.');
        }
        catch (Throwable $e) {
            set_flash('error', 'Upload failed: ' . $e->getMessage());
        }
        redirect('/admin/edit_gallery');
    }

    if ($action === 'remove') {
        $imageId = trim((string)($_POST['image_id'] ?? ''));
        if ($imageId !== '') {
            try {
                $pdo = app_pdo();
                $stmt = $pdo->prepare(
                    'update gallery_images
                     set deleted_at = now(), is_visible = false
                     where id = :id'
                );
                $stmt->execute([':id' => $imageId]);
                set_flash('success', 'Image removed from gallery.');
            }
            catch (Throwable $e) {
                set_flash('error', 'Unable to remove image. Please try again.');
            }
        }
        redirect('/admin/edit_gallery');
    }

    set_flash('error', 'Unknown action requested.');
    redirect('/admin/edit_gallery');
}

$pageTitle = 'Edit Gallery';
$activeNav = '';
$images = db_gallery_images(app_pdo());

require_once __DIR__ . '/../includes/header.php';
?>

<section class="container">
    <section class="card">
        <h2>Gallery Manager</h2>
        <p class="notice">Upload new photos to Cloudinary or remove existing ones from the live gallery page.</p>

        <form method="post" action="<?php echo h(url('/admin/edit_gallery')); ?>"
              enctype="multipart/form-data" class="mt-1">
            <input type="hidden" name="csrf_token" value="<?php echo h(csrf_token()); ?>">
            <input type="hidden" name="action"     value="upload">

            <div class="form-grid">
                <div class="form-group form-group-full">
                    <label for="gallery_image">Select Image (JPG, PNG, WEBP, GIF | max 5MB)</label>
                    <input id="gallery_image" name="gallery_image" type="file" accept="image/*" required>
                </div>
                <div class="form-group">
                    <label for="image_title">Image Title (optional)</label>
                    <input id="image_title" name="image_title" type="text">
                </div>
                <div class="form-group">
                    <label for="image_caption">Caption (optional)</label>
                    <input id="image_caption" name="image_caption" type="text">
                </div>
            </div>

            <div class="actions">
                <button class="btn" type="submit">Upload to Cloudinary</button>
                <a class="btn btn-outline" href="<?php echo h(url('/admin/dashboard')); ?>">Back to Dashboard</a>
            </div>
        </form>
    </section>

    <section class="card mt-1">
        <h3>Current Gallery Images</h3>

        <?php if ($images === []): ?>
            <p class="mb-0">No images available yet.</p>
        <?php
else: ?>
            <div class="gallery-grid">
                <?php foreach ($images as $image): ?>
                    <article class="gallery-item">
                        <img src="<?php echo h((string)$image['secure_url']); ?>"
                             alt="<?php echo h((string)($image['title'] ?? 'Gallery Image')); ?>"
                             loading="lazy">
                        <div class="meta">
                            <p style="margin-top:0; margin-bottom:0.55rem;">
                                <?php echo h((string)($image['title'] ?? $image['public_id'])); ?>
                            </p>
                            <form method="post" action="<?php echo h(url('/admin/edit_gallery')); ?>">
                                <input type="hidden" name="csrf_token" value="<?php echo h(csrf_token()); ?>">
                                <input type="hidden" name="action"   value="remove">
                                <input type="hidden" name="image_id" value="<?php echo h((string)$image['id']); ?>">
                                <button class="btn btn-outline btn-small" type="submit">Remove</button>
                            </form>
                        </div>
                    </article>
                <?php
    endforeach; ?>
            </div>
        <?php
endif; ?>
    </section>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
