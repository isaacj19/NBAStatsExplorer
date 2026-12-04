<?php
// Watchlists CRUD: Update. Removing a player from the list never deletes the player record.
require_once __DIR__ . '/../includes/init.php';
require_login();
require_once __DIR__ . '/_watchlist.php';

$w = owned_watchlist(input_int('id'));
$id = (int) $w['watchlist_id'];
$v = ['name' => $w['name'], 'description' => (string) $w['description'], 'players' => watchlist_player_ids($id)];
$errors = [];

if (is_post()) {
    [$v, $errors] = watchlist_from_post($id);
    if (!$errors) {
        save_watchlist($v, $id);
        flash('success', 'Watchlist "' . $v['name'] . '" updated.');
        redirect('watchlists/view.php', ['id' => $id]);
    }
}

page_header('Edit Watchlist');
?>
<h2>Edit Watchlist</h2>
<?php if ($errors): ?><div class="alert alert-error">Please fix the errors below.</div><?php endif; ?>
<?php render_watchlist_form(url('watchlists/edit.php', ['id' => $id]), $v, $errors, 'Update Watchlist', url('watchlists/view.php', ['id' => $id])); ?>
<?php page_footer(); ?>
