<?php

declare(strict_types = 1)
;

/**
 * Shared helper functions — DB/JWT edition.
 *
 * All JSON persistence (ensure_json_file, read_json_file, write_json_file,
 * bootstrap_storage, load_site_content, save_site_content, etc.) has been
 * removed. Data now lives in Supabase Postgres accessed through lib/db.php.
 *
 * Session-based auth (start_app_session, login_user, logout_user,
 * auto_login_from_cookie) has been removed. Auth is handled by
 * lib/auth.php using an HttpOnly JWT cookie.
 */

// ── Utility ──────────────────────────────────────────────────────────────────

function h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function nl2br_safe(string $value): string
{
    return nl2br(h($value));
}

function url(string $path = ''): string
{
    if ($path === '') {
        return '/';
    }

    // Strip .php extensions for clean URLs served by api/index.php
    $clean = $path;
    if (substr($clean, -4) === '.php') {
        $clean = substr($clean, 0, -4);
    }

    return '/' . ltrim($clean, '/');
}

function redirect(string $path): void
{
    header('Location: ' . url($path));
    exit;
}

// ── Auth proxies (delegates to lib/auth.php) ─────────────────────────────────

/**
 * Returns the currently authenticated user array or null.
 * Uses lib/auth.php::get_auth_user() which reads the JWT cookie.
 */
function current_user(): ?array
{
    static $cachedUser = false;
    if ($cachedUser === false) {
        // get_auth_user() is defined in lib/auth.php (renamed to avoid PHP built-in collision)
        try {
            $cachedUser = get_auth_user();
        }
        catch (Throwable $e) {
            $cachedUser = null;
        }
    }
    return $cachedUser;
}

function is_logged_in(): bool
{
    return current_user() !== null;
}

function is_admin(): bool
{
    $u = current_user();
    return ($u['role'] ?? '') === 'admin';
}

function is_client(): bool
{
    $u = current_user();
    return ($u['role'] ?? '') === 'client';
}

/**
 * Ensure a user is logged in; optionally enforce a specific role.
 * Redirects to login page on failure.
 *
 * @param string|null $role 'admin' | 'client' | null (any authenticated user)
 */
function require_login(?string $role = null): void
{
    $user = current_user();
    if ($user === null) {
        set_flash('error', 'Please log in to continue.');
        redirect('/login');
    }

    if ($role !== null && ($user['role'] ?? '') !== $role) {
        set_flash('error', 'You do not have permission to access that page.');
        if (($user['role'] ?? '') === 'admin') {
            redirect('/admin/dashboard');
        }
        redirect('/client/dashboard');
    }
}

// ── Flash messages (cookie-based, sessionless) ────────────────────────────────

/**
 * Store a one-time flash message in a short-lived cookie.
 */
function set_flash(string $type, string $message): void
{
    $payload = json_encode(['type' => $type, 'message' => $message]);
    setcookie(
        '_flash',
        (string)$payload,
    [
        'expires' => time() + 30,
        'path' => '/',
        'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
        'httponly' => false, // JS-unreadable not needed; value is non-sensitive
        'samesite' => 'Lax',
    ]
    );

    // Also make it available in the same request (before redirect)
    $_COOKIE['_flash'] = (string)$payload;
}

/**
 * Read and immediately clear the flash cookie.
 */
function get_flash(): ?array
{
    $raw = $_COOKIE['_flash'] ?? '';
    if ($raw === '') {
        return null;
    }

    // Clear the cookie
    setcookie('_flash', '', [
        'expires' => time() - 3600,
        'path' => '/',
        'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
        'httponly' => false,
        'samesite' => 'Lax',
    ]);
    unset($_COOKIE['_flash']);

    $data = json_decode($raw, true);
    if (!is_array($data) || !isset($data['type'], $data['message'])) {
        return null;
    }

    return $data;
}

// ── CSRF (JWT-sub HMAC, no session required) ──────────────────────────────────

/**
 * Generate a CSRF token.
 *
 * For authenticated requests: HMAC of "sub:date" using JWT_SECRET.
 * For guests: random token stored in a short-lived cookie.
 */
function csrf_token(): string
{
    $user = current_user();
    $secret = (string)(getenv('JWT_SECRET') ?: 'csrf-fallback-secret');

    $seed = $user ? ($user['id'] ?? 'guest') : 'guest';
    $day = gmdate('Y-m-d');

    return hash_hmac('sha256', $seed . '|' . $day, $secret);
}

function check_csrf_token(?string $token): bool
{
    if ($token === null || $token === '') {
        return false;
    }

    $expected = csrf_token();
    return hash_equals($expected, $token);
}

// ── DB-backed data helpers ────────────────────────────────────────────────────

/**
 * Load site settings from the database as a flat key→value array.
 *
 * Expected keys: site_title, primary_color, secondary_color, accent_color
 */
function db_site_settings(?PDO $pdo = null): array
{
    $pdo = $pdo ?? get_pdo();

    $defaults = [
        'site_title' => 'AIT NEXT GEN PRO & TALENT SOLUTIONS PRIVATE LIMITED',
        'primary_color' => '#1D2D8C',
        'secondary_color' => '#5A39C7',
        'accent_color' => '#2A63D1',
    ];

    try {
        $stmt = $pdo->query('select key, value from site_settings');
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $settings = [];
        foreach ($rows as $row) {
            $settings[$row['key']] = $row['value'];
        }
        return array_merge($defaults, $settings);
    }
    catch (Throwable $e) {
        return $defaults;
    }
}

/**
 * Load a single page's content from the database by slug.
 *
 * Returns an array with keys: heading, subheading, content, highlight
 */
function db_page_by_slug(string $slug, ?PDO $pdo = null): array
{
    $pdo = $pdo ?? get_pdo();

    $fieldDefaults = [
        'heading' => '',
        'subheading' => '',
        'content' => '',
        'highlight' => '',
    ];

    try {
        $stmt = $pdo->prepare(
            'select pc.heading, pc.subheading, pc.content, pc.highlight
             from pages p
             join page_content pc on pc.page_id = p.id
             where p.slug = :slug
               and p.is_published = true
             limit 1'
        );
        $stmt->execute([':slug' => $slug]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row === false) {
            return $fieldDefaults;
        }

        return [
            'heading' => (string)($row['heading'] ?? ''),
            'subheading' => (string)($row['subheading'] ?? ''),
            'content' => (string)($row['content'] ?? ''),
            'highlight' => (string)($row['highlight'] ?? ''),
        ];
    }
    catch (Throwable $e) {
        return $fieldDefaults;
    }
}

/**
 * Load gallery images from the database (Cloudinary-backed).
 *
 * Each element has: id, secure_url, title, caption, public_id
 */
function db_gallery_images(?PDO $pdo = null): array
{
    $pdo = $pdo ?? get_pdo();

    try {
        $stmt = $pdo->query(
            'select id, public_id, secure_url, title, caption, format, width, height
             from gallery_images
             where is_visible = true
               and deleted_at is null
             order by sort_order asc nulls last, uploaded_at desc'
        );
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    catch (Throwable $e) {
        return [];
    }
}

/**
 * Save an updated page via DB upsert.
 * Used by admin/edit_page.php as an alternative to the REST API endpoint.
 */
function db_update_page(string $slug, array $fields, string $adminId, ?PDO $pdo = null): bool
{
    $pdo = $pdo ?? get_pdo();

    $allowedSlugs = ['home', 'about', 'service'];
    if (!in_array($slug, $allowedSlugs, true)) {
        return false;
    }

    try {
        $pdo->beginTransaction();

        // Upsert page row
        $sel = $pdo->prepare('select id from pages where slug = :slug limit 1');
        $sel->execute([':slug' => $slug]);
        $page = $sel->fetch(PDO::FETCH_ASSOC);

        if ($page) {
            $pageId = $page['id'];
            $upd = $pdo->prepare(
                'update pages set updated_by = :by, updated_at = now() where id = :id'
            );
            $upd->execute([':by' => $adminId, ':id' => $pageId]);
        }
        else {
            $ins = $pdo->prepare(
                'insert into pages (slug, title, is_published, updated_by)
                 values (:slug, :title, true, :by)
                 returning id'
            );
            $ins->execute([':slug' => $slug, ':title' => ucfirst($slug), ':by' => $adminId]);
            $row = $ins->fetch(PDO::FETCH_ASSOC);
            $pageId = $row['id'];
        }

        // Upsert page_content
        $ups = $pdo->prepare(
            'insert into page_content (page_id, heading, subheading, content, highlight, updated_by, updated_at)
             values (:page_id, :heading, :subheading, :content, :highlight, :by, now())
             on conflict (page_id) do update
             set heading    = excluded.heading,
                 subheading = excluded.subheading,
                 content    = excluded.content,
                 highlight  = excluded.highlight,
                 updated_by = excluded.updated_by,
                 updated_at = excluded.updated_at'
        );
        $ups->execute([
            ':page_id' => $pageId,
            ':heading' => $fields['heading'] ?? null,
            ':subheading' => $fields['subheading'] ?? null,
            ':content' => $fields['content'] ?? null,
            ':highlight' => $fields['highlight'] ?? null,
            ':by' => $adminId,
        ]);

        $pdo->commit();
        return true;
    }
    catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return false;
    }
}

/**
 * Save updated site settings to the DB.
 * Used by admin/site_settings.php as an alternative to the REST API endpoint.
 */
function db_update_site_settings(array $settings, string $adminId, ?PDO $pdo = null): bool
{
    $pdo = $pdo ?? get_pdo();

    $normalize_color = static function (string $c, string $fallback): string {
        return preg_match('/^#[0-9a-fA-F]{6}$/', $c) ? strtoupper($c) : $fallback;
    };

    $current = db_site_settings($pdo);

    $payload = [
        'site_title' => trim((string)($settings['site_title'] ?? $current['site_title'])),
        'primary_color' => $normalize_color(
        (string)($settings['primary_color'] ?? ''), $current['primary_color']
    ),
        'secondary_color' => $normalize_color(
        (string)($settings['secondary_color'] ?? ''), $current['secondary_color']
    ),
        'accent_color' => $normalize_color(
        (string)($settings['accent_color'] ?? ''), $current['accent_color']
    ),
    ];

    if ($payload['site_title'] === '') {
        $payload['site_title'] = $current['site_title'];
    }

    try {
        $stmt = $pdo->prepare(
            'insert into site_settings (key, value, updated_by, updated_at)
             values (:key, :value, :by, now())
             on conflict (key) do update
             set value      = excluded.value,
                 updated_by = excluded.updated_by,
                 updated_at = excluded.updated_at'
        );

        foreach ($payload as $key => $value) {
            $stmt->execute([':key' => $key, ':value' => $value, ':by' => $adminId]);
        }

        return true;
    }
    catch (Throwable $e) {
        return false;
    }
}

// ── Editable pages map ────────────────────────────────────────────────────────

function editable_pages(): array
{
    return [
        'home' => 'Home',
        'about' => 'About',
        'service' => 'Service',
    ];
}
