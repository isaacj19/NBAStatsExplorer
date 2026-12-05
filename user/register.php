<?php
// User management CRUD: Create (self-registration). New accounts always get the "user" role.
require_once __DIR__ . '/../includes/init.php';
require_guest();

$username = '';
$errors = [];

if (is_post()) {
    $username = input_str('username');
    $password = (string) ($_POST['password'] ?? '');
    $confirm = (string) ($_POST['confirm_password'] ?? '');

    if ($err = validate_username($username)) {
        $errors['username'] = $err;
    } elseif (username_taken($username)) {
        $errors['username'] = 'That username is already taken.';
    }
    if ($err = validate_password($password, $confirm)) {
        $errors['password'] = $err;
    }

    if (!$errors) {
        db()->prepare("INSERT INTO users (username, password_hash, role) VALUES (?, ?, 'user')")
            ->execute([$username, password_hash($password, PASSWORD_DEFAULT)]);
        $user = db()->query('SELECT * FROM users WHERE user_id = ' . (int) db()->lastInsertId())->fetch();
        login_user($user);
        flash('success', 'Account created. Welcome to NBA Stats Explorer!');
        redirect('index.php');
    }
}

page_header('Register');
?>
<div class="card narrow">
    <h2>Create an Account</h2>
    <p class="muted">Register to save watchlists, comparisons, scouting notes and reports.</p>
    <form method="post" action="<?= e(url('user/register.php')) ?>" novalidate>
        <?= csrf_field() ?>
        <label for="username">Username</label>
        <input type="text" id="username" name="username" value="<?= e($username) ?>" maxlength="30" autocomplete="username" required>
        <div class="small muted">3 to 30 letters, numbers or underscores.</div>
        <?= field_error($errors, 'username') ?>
        <label for="password">Password</label>
        <input type="password" id="password" name="password" autocomplete="new-password" required>
        <div class="small muted">At least 8 characters, with a letter and a number.</div>
        <?= field_error($errors, 'password') ?>
        <label for="confirm_password">Confirm Password</label>
        <input type="password" id="confirm_password" name="confirm_password" autocomplete="new-password" required>
        <div class="form-actions">
            <button type="submit" class="btn btn-primary">Create Account</button>
            <span class="muted">Have an account? <a href="<?= e(url('user/login.php')) ?>">Log in</a></span>
        </div>
    </form>
</div>
<?php page_footer(); ?>
