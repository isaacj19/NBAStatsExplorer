<?php
// Custom Reports CRUD: Create.
require_once __DIR__ . '/../includes/init.php';
require_login();
require_once __DIR__ . '/_report.php';

$v = [
    'name' => '', 'season_id' => (int) current_season()['season_id'], 'scope_type' => 'league',
    'columns' => ['ppg', 'rpg', 'apg'], 'sort_measure' => 'ppg', 'sort_dir' => 'desc', 'min_games' => 5, 'row_limit' => 25,
    'scope_team' => null, 'scope_position' => '', 'scope_watchlist' => null,
];
$errors = [];

if (is_post()) {
    [$v, $errors] = report_from_post();
    if (!$errors) {
        $id = save_report($v);
        flash('success', 'Report "' . $v['name'] . '" saved.');
        redirect('reports/view.php', ['id' => $id]);
    }
}

page_header('New Report');
?>
<h2>Build a Custom Report</h2>
<?php if ($errors): ?><div class="alert alert-error">Your report was not saved. Please fix the errors below.</div><?php endif; ?>
<?php render_report_form(url('reports/create.php'), $v, $errors, 'Save Report', url('reports/index.php')); ?>
<?php page_footer(); ?>
