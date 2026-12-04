<?php
// Watchlists CRUD: Create.
require_once __DIR__ . '/../includes/init.php';
require_login();
require_once __DIR__ . '/_watchlist.php';

$v = ['name' => '', 'description' => '', 'players' => []];
$errors = [];

if (is_post()) {
    [$v, $errors] = watchlist_from_post();
    if (!$errors) {
        $id = save_watchlist($v);
        flash('success', 'Watchlist "' . $v['name'] . '" created.');
        redirect('watchlists/view.php', ['id' => $id]);
    }
}

page_header('New Watchlist');
?>
<h2>Create a New Watchlist</h2>
<?php if ($errors): ?><div class="alert alert-error">Please fix the errors below.</div><?php endif; ?>
<?php render_watchlist_form(url('watchlists/create.php'), $v, $errors, 'Save Watchlist', url('watchlists/index.php')); ?>
<?php page_footer(); ?>
