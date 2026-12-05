<?php
// Logout: POST only (with CSRF token), then destroy the session completely.
require_once __DIR__ . '/../includes/init.php';

if (!is_post()) {
    redirect('index.php');
}
destroy_session();
start_secure_session();
flash('success', 'You have been logged out.');
redirect('user/login.php');
