<?php
// api/index.php - Front controller for the whole website on Vercel

$uriPath = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '/';

// Normalize
$uriPath = rtrim($uriPath, '/');
if ($uriPath === '') $uriPath = '/';

// Security: block path traversal
if (str_contains($uriPath, '..')) {
  http_response_code(400);
  echo "Bad request";
  exit;
}

// Map clean routes to files
$map = [
  '/'         => '/index.php',
  '/about'    => '/about.php',
  '/service'  => '/service.php',
  '/gallery'  => '/gallery.php',
  '/contact'  => '/contact.php',
  '/login'    => '/login.php',
  '/logout'   => '/logout.php',
];

// If explicit mapping exists, use it
if (isset($map[$uriPath])) {
  require __DIR__ . '/..' . $map[$uriPath];
  exit;
}

// Otherwise try direct PHP file match (supports /admin/dashboard, /client/dashboard, etc.)
$candidates = [
  $uriPath . '.php',
  $uriPath . '/index.php',
];

foreach ($candidates as $rel) {
  $full = realpath(__DIR__ . '/..' . $rel);
  $base = realpath(__DIR__ . '/..');

  // Ensure file is inside project root
  if ($full && str_starts_with($full, $base) && is_file($full)) {
    require $full;
    exit;
  }
}

http_response_code(404);
echo "404 Not Found";
