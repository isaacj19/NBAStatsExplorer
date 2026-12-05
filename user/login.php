<?php
require_once __DIR__ . '/../includes/init.php';
require_guest();

$username = '';
$error = '';
$next = input_str('next', $_GET) ?: input_str('next');

if (is_post()) {
    $username = input_str('username');
    $password = $_POST['password'] ?? '';
    $locked = login_locked_seconds();

    if ($locked > 0) {
        $error = "Too many failed attempts. Try again in $locked seconds.";
    } elseif ($username === '' || !is_string($password) || $password === '') {
        $error = 'Enter your username and password.';
    } elseif ($user = attempt_login($username, $password)) {
        login_user($user);
        flash('success', 'Welcome back, ' . $user['username'] . '!');
        header('Location: ' . safe_next($next));
        exit;
    } else {
        record_login_failure();
        $error = 'Invalid username or password.'; // same message either way, so usernames can't be probed
    }
}

page_header('Login');
?>
<div class="card narrow">
    <h2>Sign In</h2>
    <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
    <form method="post" action="<?= e(url('user/login.php')) ?>" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="next" value="<?= e($next) ?>">
        <label for="username">Username</label>
        <input type="text" id="username" name="username" value="<?= e($username) ?>" maxlength="30" autocomplete="username" required autofocus>
        <label for="password">Password</label>
        <input type="password" id="password" name="password" autocomplete="current-password" required>
        <div class="form-actions">
            <button type="submit" class="btn btn-primary">Log In</button>
            <span class="muted">New here? <a href="<?= e(url('user/register.php')) ?>">Create an account</a></span>
        </div>
    </form>
</div>
<?php page_footer(); ?>
