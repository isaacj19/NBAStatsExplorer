<?php
// Custom Reports CRUD: Delete the saved definition, with confirmation. No player data is affected.
require_once __DIR__ . '/../includes/init.php';
require_login();
require_once __DIR__ . '/_report.php';

$r = owned_report(input_int('id'));

if (is_post()) {
    db()->prepare('DELETE FROM reports WHERE report_id = ? AND user_id = ?')->execute([$r['report_id'], current_user_id()]);
    flash('success', 'Report "' . $r['name'] . '" deleted.');
    redirect('reports/index.php');
}

page_header('Delete Report');
?>
<div class="card narrow">
    <h2>Delete Report?</h2>
    <p>Are you sure you want to delete <strong><?= e($r['name']) ?></strong>? Only the saved report definition is removed; player stats are not affected.</p>
    <form method="post" action="<?= e(url('reports/delete.php', ['id' => $r['report_id']])) ?>" class="form-actions">
        <?= csrf_field() ?>
        <button type="submit" class="btn btn-danger">Yes, Delete</button>
        <a href="<?= e(url('reports/view.php', ['id' => $r['report_id']])) ?>" class="btn btn-light">Cancel</a>
    </form>
</div>
<?php page_footer(); ?>
