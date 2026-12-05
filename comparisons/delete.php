<?php
// Saved Comparisons CRUD: Delete, with confirmation. Player and stat records are not affected.
require_once __DIR__ . '/../includes/init.php';
require_login();
require_once __DIR__ . '/_comparison.php';

$c = owned_comparison(input_int('id'));

if (is_post()) {
    db()->prepare('DELETE FROM comparisons WHERE comparison_id = ? AND user_id = ?')->execute([$c['comparison_id'], current_user_id()]);
    flash('success', 'Comparison "' . $c['title'] . '" deleted.');
    redirect('comparisons/index.php');
}

page_header('Delete Comparison');
?>
<div class="card narrow">
    <h2>Delete Comparison?</h2>
    <p>Are you sure you want to delete <strong><?= e($c['title']) ?></strong>? Its player and measure selections will be removed. NBA records stay unchanged.</p>
    <form method="post" action="<?= e(url('comparisons/delete.php', ['id' => $c['comparison_id']])) ?>" class="form-actions">
        <?= csrf_field() ?>
        <button type="submit" class="btn btn-danger">Yes, Delete</button>
        <a href="<?= e(url('comparisons/view.php', ['id' => $c['comparison_id']])) ?>" class="btn btn-light">Cancel</a>
    </form>
</div>
<?php page_footer(); ?>
