<?php
// User management CRUD for the signed-in user: Read (profile), Update (password), Delete (own account).
require_once __DIR__ . '/../includes/init.php';
require_login();

$uid = current_user_id();
$errors = [];

if (is_post()) {
    $action = input_str('action');
    $current = (string) ($_POST['current_password'] ?? '');
    $st = db()->prepare('SELECT password_hash FROM users WHERE user_id = ?');
    $st->execute([$uid]);
    $hash = (string) $st->fetchColumn();

    if (!password_verify($current, $hash)) {
        $errors[$action === 'delete' ? 'delete' : 'current_password'] = 'Current password is incorrect.';
    } elseif ($action === 'password') {
        $new = (string) ($_POST['new_password'] ?? '');
        if ($err = validate_password($new, (string) ($_POST['confirm_password'] ?? ''))) {
            $errors['new_password'] = $err;
        } else {
            db()->prepare('UPDATE users SET password_hash = ? WHERE user_id = ?')->execute([password_hash($new, PASSWORD_DEFAULT), $uid]);
            session_regenerate_id(true);
            flash('success', 'Password updated.');
            redirect('user/profile.php');
        }
    } elseif ($action === 'delete') {
        if (is_admin() && admin_count() <= 1) {
            $errors['delete'] = 'You are the only admin. Make another user an admin before deleting this account.';
        } else {
            db()->prepare('DELETE FROM users WHERE user_id = ?')->execute([$uid]); // saved content cascades
            destroy_session();
            start_secure_session();
            flash('success', 'Your account and saved content were deleted.');
            redirect('index.php');
        }
    }
}

$st = db()->prepare(
    'SELECT u.*,
        (SELECT COUNT(*) FROM watchlists w WHERE w.user_id = u.user_id) AS watchlists,
        (SELECT COUNT(*) FROM comparisons c WHERE c.user_id = u.user_id) AS comparisons,
        (SELECT COUNT(*) FROM scouting_notes n WHERE n.user_id = u.user_id) AS notes,
        (SELECT COUNT(*) FROM reports r WHERE r.user_id = u.user_id) AS reports,
        (SELECT COUNT(*) FROM game_rounds g WHERE g.user_id = u.user_id AND g.status = \'won\') AS wins
     FROM users u WHERE u.user_id = ?'
);
$st->execute([$uid]);
$me = $st->fetch();

page_header('My Account');
?>
<div class="page-head"><h2>My Account</h2></div>
<div class="card">
    <h3><?= e($me['username']) ?> <span class="badge<?= $me['role'] === 'admin' ? ' badge-admin' : '' ?>"><?= e($me['role']) ?></span></h3>
    <p class="muted">Member since <?= e(fmt_date($me['created_at'])) ?> · Last login <?= e(fmt_date($me['last_login_at'])) ?: 'now' ?></p>
    <div class="stat-tiles">
        <div class="stat-tile"><div class="value"><?= (int) $me['watchlists'] ?></div><div class="label">Watchlists</div></div>
        <div class="stat-tile"><div class="value"><?= (int) $me['comparisons'] ?></div><div class="label">Comparisons</div></div>
        <div class="stat-tile"><div class="value"><?= (int) $me['notes'] ?></div><div class="label">Scouting Notes</div></div>
        <div class="stat-tile"><div class="value"><?= (int) $me['reports'] ?></div><div class="label">Reports</div></div>
        <div class="stat-tile"><div class="value"><?= (int) $me['wins'] ?></div><div class="label">Challenge Wins</div></div>
    </div>
</div>

<div class="card-grid">
    <div class="card">
        <h3>Change Password</h3>
        <form method="post" action="<?= e(url('user/profile.php')) ?>" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="password">
            <label for="current_password">Current Password</label>
            <input type="password" id="current_password" name="current_password" autocomplete="current-password" required>
            <?= field_error($errors, 'current_password') ?>
            <label for="new_password">New Password</label>
            <input type="password" id="new_password" name="new_password" autocomplete="new-password" required>
            <?= field_error($errors, 'new_password') ?>
            <label for="confirm_password">Confirm New Password</label>
            <input type="password" id="confirm_password" name="confirm_password" autocomplete="new-password" required>
            <div class="form-actions"><button type="submit" class="btn btn-primary">Update Password</button></div>
        </form>
    </div>
    <div class="card">
        <h3>Delete Account</h3>
        <p>This permanently deletes your account and all your watchlists, comparisons, notes, reports and game history. NBA data is not affected.</p>
        <form method="post" action="<?= e(url('user/profile.php')) ?>" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="delete">
            <label for="delete_password">Enter your password to confirm</label>
            <input type="password" id="delete_password" name="current_password" autocomplete="current-password" required>
            <?= field_error($errors, 'delete') ?>
            <div class="form-actions"><button type="submit" class="btn btn-danger">Delete My Account</button></div>
        </form>
    </div>
</div>
<?php page_footer(); ?>
