<?php
// User management CRUD (admin): Create. Admins can add a user and choose the role.
require_once __DIR__ . '/../includes/init.php';
require_role('admin');
require_once __DIR__ . '/_user.php';

$v = ['username' => '', 'role' => 'user', 'is_active' => 1];
$errors = [];

if (is_post()) {
    [$v, $errors] = admin_user_from_post();
    if (!$errors) {
        db()->prepare('INSERT INTO users (username, password_hash, role, is_active) VALUES (?, ?, ?, ?)')
            ->execute([$v['username'], password_hash($v['password'], PASSWORD_DEFAULT), $v['role'], $v['is_active']]);
        flash('success', 'User "' . $v['username'] . '" added as ' . $v['role'] . '.');
        redirect('admin/index.php');
    }
}

page_header('Add User');
?>
<p><a href="<?= e(url('admin/index.php')) ?>">&laquo; Manage Users</a></p>
<h2>Add a User</h2>
<?php if ($errors): ?><div class="alert alert-error">Please fix the errors below.</div><?php endif; ?>
<?php render_admin_user_form(url('admin/create.php'), $v, $errors, true, url('admin/index.php')); ?>
<?php page_footer(); ?>
