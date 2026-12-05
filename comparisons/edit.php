<?php
// Saved Comparisons CRUD: Update. Changes the saved definition only; imported stats are never modified.
require_once __DIR__ . '/../includes/init.php';
require_login();
require_once __DIR__ . '/_comparison.php';

$c = owned_comparison(input_int('id'));
$id = (int) $c['comparison_id'];
[$players, $measures] = comparison_selections($id);
$v = ['title' => $c['title'], 'season_id' => (int) $c['season_id'], 'players' => $players, 'measures' => $measures];
$errors = [];

if (is_post()) {
    [$v, $errors] = comparison_from_post();
    if (!$errors) {
        save_comparison($v, $id);
        flash('success', 'Comparison "' . $v['title'] . '" updated.');
        redirect('comparisons/view.php', ['id' => $id]);
    }
}

page_header('Edit Comparison');
?>
<h2>Edit Comparison</h2>
<?php if ($errors): ?><div class="alert alert-error">Please fix the errors below.</div><?php endif; ?>
<?php render_comparison_form(url('comparisons/edit.php', ['id' => $id]), $v, $errors, 'Update Comparison', url('comparisons/view.php', ['id' => $id])); ?>
<?php page_footer(); ?>
