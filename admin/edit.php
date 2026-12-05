<?php
// User management CRUD (admin): Update. Change username, role, active status or reset the password.
require_once __DIR__ . '/../includes/init.php';
require_role('admin');
require_once __DIR__ . '/_user.php';

$u = admin_find_user(input_int('id'));
$id = (int) $u['user_id'];
$v = ['username' => $u['username'], 'role' => $u['role'], 'is_active' => (int) $u['is_active']];
$errors = [];

if (is_post()) {
    [$v, $errors] = admin_user_from_post($u);
    if (!$errors) {
        db()->prepare('UPDATE users SET username = ?, role = ?, is_active = ? WHERE user_id = ?')
            ->execute([$v['username'], $v['role'], $v['is_active'], $id]);
        if ($v['password'] !== '') {
            db()->prepare('UPDATE users SET password_hash = ? WHERE user_id = ?')
                ->execute([password_hash($v['password'], PASSWORD_DEFAULT), $id]);
        }
        flash('success', 'User "' . $v['username'] . '" updated.');
        redirect('admin/index.php');
    }
}

page_header('Edit User');
?>
<p><a href="<?= e(url('admin/index.php')) ?>">&laquo; Manage Users</a></p>
<h2>Edit User: <?= e($u['username']) ?></h2>
<?php if ($errors): ?><div class="alert alert-error">Please fix the errors below.</div><?php endif; ?>
<?php render_admin_user_form(url('admin/edit.php', ['id' => $id]), $v, $errors, false, url('admin/index.php')); ?>
<?php page_footer(); ?>
