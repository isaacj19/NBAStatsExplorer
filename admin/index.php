<?php
// User management CRUD (admin): Read. Every user with their saved-content counts.
require_once __DIR__ . '/../includes/init.php';
require_role('admin');

$st = db()->query(
    "SELECT u.user_id, u.username, u.role, u.is_active, u.created_at, u.last_login_at,
            COUNT(DISTINCT w.watchlist_id) AS watchlists,
            COUNT(DISTINCT c.comparison_id) AS comparisons,
            COUNT(DISTINCT n.note_id) AS notes,
            COUNT(DISTINCT r.report_id) AS reports
     FROM users u
     LEFT JOIN watchlists w ON w.user_id = u.user_id
     LEFT JOIN comparisons c ON c.user_id = u.user_id
     LEFT JOIN scouting_notes n ON n.user_id = u.user_id
     LEFT JOIN reports r ON r.user_id = u.user_id
     GROUP BY u.user_id
     ORDER BY u.role, u.username"
);
$users = $st->fetchAll();

page_header('Manage Users');
?>
<div class="page-head">
    <h2>Manage Users</h2>
    <a href="<?= e(url('admin/create.php')) ?>" class="btn btn-primary">+ Add User</a>
</div>
<p class="muted small"><?= count($users) ?> accounts · <?= admin_count() ?> active admin(s)</p>
<div class="card table-wrap">
    <table class="data">
        <thead>
            <tr><th>Username</th><th>Role</th><th>Status</th><th>Created</th><th>Last Login</th>
                <th class="num">Watchlists</th><th class="num">Comparisons</th><th class="num">Notes</th><th class="num">Reports</th><th></th></tr>
        </thead>
        <tbody>
        <?php foreach ($users as $u): ?>
            <tr>
                <td><?= e($u['username']) ?><?= (int) $u['user_id'] === current_user_id() ? ' <span class="muted small">(you)</span>' : '' ?></td>
                <td><span class="badge<?= $u['role'] === 'admin' ? ' badge-admin' : '' ?>"><?= e($u['role']) ?></span></td>
                <td><?= (int) $u['is_active'] ? 'Active' : '<span class="muted">Inactive</span>' ?></td>
                <td><?= e(fmt_date($u['created_at'])) ?></td>
                <td><?= e(fmt_date($u['last_login_at'])) ?: '<span class="muted">Never</span>' ?></td>
                <td class="num"><?= (int) $u['watchlists'] ?></td>
                <td class="num"><?= (int) $u['comparisons'] ?></td>
                <td class="num"><?= (int) $u['notes'] ?></td>
                <td class="num"><?= (int) $u['reports'] ?></td>
                <td class="actions">
                    <a href="<?= e(url('admin/edit.php', ['id' => $u['user_id']])) ?>" class="btn btn-secondary btn-sm">Edit</a>
                    <?php if ((int) $u['user_id'] !== current_user_id()): ?>
                        <a href="<?= e(url('admin/delete.php', ['id' => $u['user_id']])) ?>" class="btn btn-danger btn-sm">Delete</a>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php page_footer(); ?>
