<?php
// Saved Comparisons CRUD: Create.
require_once __DIR__ . '/../includes/init.php';
require_login();
require_once __DIR__ . '/_comparison.php';

$v = ['title' => '', 'season_id' => current_season()['season_id'], 'players' => [], 'measures' => ['ppg', 'rpg', 'apg']];
$errors = [];

if (is_post()) {
    [$v, $errors] = comparison_from_post();
    if (!$errors) {
        $id = save_comparison($v);
        flash('success', 'Comparison "' . $v['title'] . '" saved.');
        redirect('comparisons/view.php', ['id' => $id]);
    }
}

page_header('New Comparison');
?>
<h2>Create a Player Comparison</h2>
<?php if ($errors): ?><div class="alert alert-error">Please fix the errors below.</div><?php endif; ?>
<?php render_comparison_form(url('comparisons/create.php'), $v, $errors, 'Save Comparison', url('comparisons/index.php')); ?>
<?php page_footer(); ?>
