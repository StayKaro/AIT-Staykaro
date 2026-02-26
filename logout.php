<?php
require_once __DIR__ . '/includes/init.php';

// Clear JWT auth cookie and remember-me token
clear_auth_cookie();
// Clear remember-me token from DB + cookie
try {
    clear_remember_token(app_pdo());
}
catch (Throwable $e) {
// Ignore DB errors — still clear the cookie
}

set_flash('success', 'You have been logged out successfully.');
redirect('/login');
