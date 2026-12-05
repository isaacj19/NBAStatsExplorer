<?php
// Session management: secure cookie settings, idle timeout and full session destroy.

const SESSION_IDLE_SECONDS = 1800; // 30 minutes of inactivity logs the user out

function start_secure_session(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_name('nbastats_sid');
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
            'httponly' => true,     // not readable from JavaScript
            'samesite' => 'Lax',
        ]);
        session_start();
    }

    // Check session: expire a logged-in session after a period of inactivity.
    if (isset($_SESSION['user_id'], $_SESSION['last_activity'])
        && time() - $_SESSION['last_activity'] > SESSION_IDLE_SECONDS) {
        destroy_session();
        session_start();
        flash('info', 'Your session expired. Please log in again.');
    }
    $_SESSION['last_activity'] = time();
}

/** Clear session data, delete the session cookie and destroy the session. */
function destroy_session(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}
