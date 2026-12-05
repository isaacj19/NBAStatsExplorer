<?php
// User management CRUD (admin): Delete, with a confirmation page. The user's saved content is removed by ON DELETE CASCADE.
require_once __DIR__ . '/../includes/init.php';
require_role('admin');
require_once __DIR__ . '/_user.php';

$u = admin_find_user(input_int('id'));
$id = (int) $u['user_id'];

if ($id === current_user_id()) {
    error_page(400, 'Cannot delete yourself here', 'To delete your own account, use the Delete Account section on your profile page.');
}
if (is_last_admin($u)) {
    error_page(400, 'Cannot delete the last admin', 'This is the only active admin. Make another user an admin before deleting this account.');
}

$st = db()->prepare(
    'SELECT (SELECT COUNT(*) FROM watchlists WHERE user_id = ?) + (SELECT COUNT(*) FROM comparisons WHERE user_id = ?)
          + (SELECT COUNT(*) FROM scouting_notes WHERE user_id = ?) + (SELECT COUNT(*) FROM reports WHERE user_id = ?)
          + (SELECT COUNT(*) FROM game_rounds WHERE user_id = ?)'
);
$st->execute([$id, $id, $id, $id, $id]);
$itemCount = (int) $st->fetchColumn();

if (is_post()) {
    db()->prepare('DELETE FROM users WHERE user_id = ?')->execute([$id]);
    flash('success', 'User "' . $u['username'] . '" and their saved content were deleted.');
    redirect('admin/index.php');
}

page_header('Delete User');
?>
<div class="card narrow">
    <h2>Delete User?</h2>
    <p>Are you sure you want to delete <strong><?= e($u['username']) ?></strong> (<?= e($u['role']) ?>)?
        Their <?= $itemCount ?> saved items (watchlists, comparisons, notes, reports and game rounds) will be deleted too. NBA data is not affected.</p>
    <p class="muted small">To block access but keep their content, <a href="<?= e(url('admin/edit.php', ['id' => $id])) ?>">deactivate the account</a> instead.</p>
    <form method="post" action="<?= e(url('admin/delete.php', ['id' => $id])) ?>" class="form-actions">
        <?= csrf_field() ?>
        <button type="submit" class="btn btn-danger">Yes, Delete</button>
        <a href="<?= e(url('admin/index.php')) ?>" class="btn btn-light">Cancel</a>
    </form>
</div>
<?php page_footer(); ?>
