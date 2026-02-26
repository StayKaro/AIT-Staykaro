<?php

/**
 * Application bootstrap — DB/JWT edition.
 *
 * Replaces the old JSON + PHP-session init flow.
 * No file_put_contents, no session_start, no bootstrap_storage.
 */

declare(strict_types = 1)
;

// Core library files
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/jwt.php';
require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/validators.php';

// Shared helper functions (URL helpers, h(), flash, csrf, DB wrappers)
require_once __DIR__ . '/functions.php';

// ── Current user via JWT cookie (stateless) ──────────────────────────────────
// get_auth_user() lives in lib/auth.php and reads the HttpOnly JWT cookie.
// It returns null when no valid token is present.
// We expose a lazily-connected PDO for pages that need it.
$_app_pdo = null;

function app_pdo(): PDO
{
    global $_app_pdo;
    if (!$_app_pdo instanceof PDO) {
        $_app_pdo = get_pdo();
    }
    return $_app_pdo;
}

// Load site settings from DB (used by header.php)
try {
    $siteSettings = db_site_settings(app_pdo());
}
catch (Throwable $e) {
    // Graceful degradation — default colours/title if DB is unreachable
    $siteSettings = [
        'site_title' => 'AIT Next Gen Pro',
        'primary_color' => '#1D2D8C',
        'secondary_color' => '#5A39C7',
        'accent_color' => '#2A63D1',
    ];
}

// Expose current user to all pages via the familiar global variable
$user = get_auth_user(app_pdo());
