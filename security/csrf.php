<?php
// CSRF protection: every POST form carries a per-session token that is checked on submit.

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

/** Called for every POST request (see includes/init.php). */
function verify_csrf(): void
{
    $sent = $_POST['csrf_token'] ?? '';
    if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) {
        error_page(400, 'Form expired', 'Your form session expired or the request was not valid. Go back, refresh the page and try again.');
    }
}
