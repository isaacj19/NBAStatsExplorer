<?php
// Loaded first by every page: database, helpers, session, CSRF check and current user.

declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));
date_default_timezone_set('America/Denver');

require_once APP_ROOT . '/db/connection.php';
require_once APP_ROOT . '/helper/functions.php';
require_once APP_ROOT . '/helper/stats.php';
require_once APP_ROOT . '/security/session.php';
require_once APP_ROOT . '/security/csrf.php';
require_once APP_ROOT . '/security/auth.php';

start_secure_session();
refresh_current_user();

if (is_post()) {
    verify_csrf();
}
