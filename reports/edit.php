<?php
// Custom Reports CRUD: Update the saved definition. Results always come from the latest data.
require_once __DIR__ . '/../includes/init.php';
require_login();
require_once __DIR__ . '/_report.php';

$r = owned_report(input_int('id'));
$id = (int) $r['report_id'];
$v = report_values($r);
$errors = [];

if (is_post()) {
    [$v, $errors] = report_from_post();
    if (!$errors) {
        save_report($v, $id);
        flash('success', 'Report "' . $v['name'] . '" updated.');
        redirect('reports/view.php', ['id' => $id]);
    }
}

page_header('Edit Report');
?>
<h2>Edit Report</h2>
<?php if ($errors): ?><div class="alert alert-error">Your changes were not saved. Please fix the errors below.</div><?php endif; ?>
<?php render_report_form(url('reports/edit.php', ['id' => $id]), $v, $errors, 'Update Report', url('reports/view.php', ['id' => $id])); ?>
<?php page_footer(); ?>
