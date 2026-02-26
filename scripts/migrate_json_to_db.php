<?php

declare(strict_types = 1)
;

/**
 * Migrate existing JSON files to Supabase Postgres.
 *
 * Run this ONCE from your local machine (not Vercel) with DATABASE_URL set.
 * It is idempotent — re-running will not duplicate data.
 *
 * Usage:
 *   DATABASE_URL="postgres://..." php scripts/migrate_json_to_db.php
 */

require_once __DIR__ . '/../lib/db.php';

echo "=== AIT JSON → Supabase Migration ===\n\n";

$pdo = get_pdo();
echo "✓ Connected to Supabase.\n\n";

// ── Helper ────────────────────────────────────────────────────────────────────
function read_json(string $path): ?array
{
    if (!is_file($path)) {
        return null;
    }
    $raw = file_get_contents($path);
    if ($raw === false || trim($raw) === '') {
        return null;
    }
    $data = json_decode($raw, true);
    return is_array($data) ? $data : null;
}

// ── 1) Users from data/users.json ────────────────────────────────────────────
$usersFile = __DIR__ . '/../data/users.json';
$users = read_json($usersFile);

if ($users === null) {
    echo "⚠  data/users.json not found — skipping users migration.\n";
}
else {
    echo "Migrating users (" . count($users) . " found)...\n";
    $stmt = $pdo->prepare(
        'insert into users (username, full_name, password_hash, role, is_active)
         values (:username, :full_name, :password_hash, :role, true)
         on conflict (username) do nothing'
    );

    $count = 0;
    foreach ($users as $u) {
        if (!is_array($u) || empty($u['username'])) {
            continue;
        }
        $stmt->execute([
            ':username' => strtolower(trim((string)$u['username'])),
            ':full_name' => trim((string)($u['name'] ?? $u['username'])),
            ':password_hash' => (string)($u['password'] ?? ''),
            ':role' => in_array($u['role'] ?? '', ['admin', 'client'], true) ? $u['role'] : 'client',
        ]);
        $count += $stmt->rowCount();
    }
    echo "  ✓ Inserted $count new user(s).\n\n";
}

// ── 2) Site content from data/site_content.json ───────────────────────────────
$contentFile = __DIR__ . '/../data/site_content.json';
$content = read_json($contentFile);

if ($content === null) {
    echo "⚠  data/site_content.json not found — skipping site content migration.\n";
}
else {
    // Site settings
    $settings = $content['settings'] ?? [];
    if (!empty($settings)) {
        echo "Migrating site settings...\n";
        $stmt = $pdo->prepare(
            'insert into site_settings (key, value)
             values (:key, :value)
             on conflict (key) do nothing'
        );
        $keys = ['site_title', 'primary_color', 'secondary_color', 'accent_color'];
        foreach ($keys as $k) {
            if (isset($settings[$k])) {
                $stmt->execute([':key' => $k, ':value' => (string)$settings[$k]]);
            }
        }
        echo "  ✓ Site settings upserted.\n\n";
    }

    // Pages
    $pages = $content['pages'] ?? [];
    if (!empty($pages)) {
        echo "Migrating pages and page content...\n";
        $insertPage = $pdo->prepare(
            'insert into pages (slug, title, is_published)
             values (:slug, :title, true)
             on conflict (slug) do nothing
             returning id'
        );
        $selectPage = $pdo->prepare('select id from pages where slug = :slug limit 1');
        $upsertContent = $pdo->prepare(
            'insert into page_content (page_id, heading, subheading, content, highlight)
             values (:page_id, :heading, :subheading, :content, :highlight)
             on conflict (page_id) do nothing'
        );

        $titles = ['home' => 'Home', 'about' => 'About', 'service' => 'Our Services'];
        foreach ($pages as $slug => $fields) {
            if (!is_array($fields)) {
                continue;
            }

            $insertPage->execute([':slug' => $slug, ':title' => $titles[$slug] ?? ucfirst($slug)]);
            $selectPage->execute([':slug' => $slug]);
            $row = $selectPage->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                echo "  ✗ Could not find/create page: $slug\n";
                continue;
            }
            $upsertContent->execute([
                ':page_id' => $row['id'],
                ':heading' => $fields['heading'] ?? null,
                ':subheading' => $fields['subheading'] ?? null,
                ':content' => $fields['content'] ?? null,
                ':highlight' => $fields['highlight'] ?? null,
            ]);
            echo "  ✓ Page '$slug' migrated.\n";
        }
        echo "\n";
    }
}

echo "=== Migration complete. ===\n";
