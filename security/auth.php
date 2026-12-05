<?php
// Authentication and authorization: login, logout, current user, login and role guards.

const ROLES = ['admin', 'user'];
const MAX_LOGIN_FAILURES = 5;
const LOCKOUT_SECONDS = 60;

function is_logged_in(): bool
{
    return isset($_SESSION['user_id']);
}

function current_user_id(): ?int
{
    return isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
}

function current_username(): string
{
    return $_SESSION['username'] ?? '';
}

function current_role(): ?string
{
    return $_SESSION['role'] ?? null;
}

function is_admin(): bool
{
    return current_role() === 'admin';
}

/**
 * Re-check the logged-in user against the database on every request,
 * so a deleted or deactivated account loses access and role changes apply at once.
 */
function refresh_current_user(): void
{
    if (!is_logged_in()) {
        return;
    }
    $st = db()->prepare('SELECT user_id, username, role, is_active FROM users WHERE user_id = ?');
    $st->execute([current_user_id()]);
    $u = $st->fetch();
    if (!$u || !(int) $u['is_active']) {
        destroy_session();
        session_start();
        flash('info', 'Your account is no longer active.');
        return;
    }
    $_SESSION['username'] = $u['username'];
    $_SESSION['role'] = $u['role'];
}

/**
 * Check a username and password. Returns the user row or null.
 * Uses password_verify() against the stored hash; never compares plain text.
 */
function attempt_login(string $username, string $password): ?array
{
    $st = db()->prepare('SELECT * FROM users WHERE username = ?');
    $st->execute([$username]);
    $u = $st->fetch();
    if (!$u || !password_verify($password, $u['password_hash']) || !(int) $u['is_active']) {
        return null;
    }
    if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) {
        db()->prepare('UPDATE users SET password_hash = ? WHERE user_id = ?')
            ->execute([password_hash($password, PASSWORD_DEFAULT), $u['user_id']]);
    }
    db()->prepare("UPDATE users SET last_login_at = datetime('now') WHERE user_id = ?")->execute([$u['user_id']]);
    return $u;
}

/** Start an authenticated session. A new session id prevents session fixation. */
function login_user(array $user): void
{
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int) $user['user_id'];
    $_SESSION['username'] = $user['username'];
    $_SESSION['role'] = $user['role'];
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    unset($_SESSION['login_failures'], $_SESSION['login_locked_until']);
}

function login_locked_seconds(): int
{
    return max(0, ($_SESSION['login_locked_until'] ?? 0) - time());
}

function record_login_failure(): void
{
    $_SESSION['login_failures'] = ($_SESSION['login_failures'] ?? 0) + 1;
    if ($_SESSION['login_failures'] >= MAX_LOGIN_FAILURES) {
        $_SESSION['login_locked_until'] = time() + LOCKOUT_SECONDS;
        $_SESSION['login_failures'] = 0;
    }
}

/** Guard: the page needs a logged-in user. Visitors go to the login page. */
function require_login(): void
{
    if (!is_logged_in()) {
        flash('info', 'Please log in to continue.');
        $next = $_SERVER['REQUEST_URI'] ?? '';
        redirect('user/login.php', $next ? ['next' => $next] : []);
    }
}

/** Guard: the page needs a specific role. Logged-in users without it see the unauthorized page. */
function require_role(string $role): void
{
    require_login();
    if (current_role() !== $role) {
        redirect('unauthorized.php');
    }
}

/** Guard: only visitors (e.g. login and register pages). */
function require_guest(): void
{
    if (is_logged_in()) {
        redirect('index.php');
    }
}

/** Only allow redirects back into this app after login. */
function safe_next(string $next): string
{
    $base = base_path() . '/';
    if ($next !== '' && strpos($next, $base) === 0 && strpos($next, '//') === false) {
        return $next;
    }
    return url('index.php');
}

// ---------- Validation shared by registration, admin user forms and password change ----------

function validate_username(string $username): ?string
{
    if ($username === '') {
        return 'Username is required.';
    }
    if (!preg_match('/^[A-Za-z0-9_]{3,30}$/', $username)) {
        return 'Use 3 to 30 letters, numbers or underscores.';
    }
    return null;
}

function validate_password(string $password, string $confirm): ?string
{
    if (strlen($password) < 8) {
        return 'Password must be at least 8 characters.';
    }
    if (strlen($password) > 72) {
        return 'Password must be 72 characters or fewer.';
    }
    if (!preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
        return 'Password must include at least one letter and one number.';
    }
    if ($password !== $confirm) {
        return 'Passwords do not match.';
    }
    return null;
}

function username_taken(string $username, int $exceptUserId = 0): bool
{
    $st = db()->prepare('SELECT 1 FROM users WHERE username = ? AND user_id <> ?');
    $st->execute([$username, $exceptUserId]);
    return (bool) $st->fetchColumn();
}

function admin_count(): int
{
    return (int) db()->query("SELECT COUNT(*) FROM users WHERE role = 'admin' AND is_active = 1")->fetchColumn();
}
