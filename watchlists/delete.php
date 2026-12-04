<?php
// Watchlists CRUD: Delete, with a confirmation page. Player records are not affected.
require_once __DIR__ . '/../includes/init.php';
require_login();
require_once __DIR__ . '/_watchlist.php';

$w = owned_watchlist(input_int('id'));

if (is_post()) {
    db()->prepare('DELETE FROM watchlists WHERE watchlist_id = ? AND user_id = ?')->execute([$w['watchlist_id'], current_user_id()]);
    flash('success', 'Watchlist "' . $w['name'] . '" deleted.');
    redirect('watchlists/index.php');
}

page_header('Delete Watchlist');
?>
<div class="card narrow">
    <h2>Delete Watchlist?</h2>
    <p>Are you sure you want to delete <strong><?= e($w['name']) ?></strong>? Its <?= count(watchlist_player_ids((int) $w['watchlist_id'])) ?> player selections will be removed. The players themselves stay in the database.</p>
    <form method="post" action="<?= e(url('watchlists/delete.php', ['id' => $w['watchlist_id']])) ?>" class="form-actions">
        <?= csrf_field() ?>
        <button type="submit" class="btn btn-danger">Yes, Delete</button>
        <a href="<?= e(url('watchlists/view.php', ['id' => $w['watchlist_id']])) ?>" class="btn btn-light">Cancel</a>
    </form>
</div>
<?php page_footer(); ?>
