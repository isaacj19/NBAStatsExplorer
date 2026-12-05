<?php
// Custom Reports CRUD: Read (list of the signed-in user's saved report definitions).
require_once __DIR__ . '/../includes/init.php';
require_login();
require_once __DIR__ . '/_report.php';

$st = db()->prepare(
    'SELECT r.*, s.label AS season_label,
            (SELECT GROUP_CONCAT(rc.measure_code) FROM (SELECT measure_code FROM report_columns
                WHERE report_id = r.report_id ORDER BY sort_order) rc) AS columns
     FROM reports r JOIN seasons s ON s.season_id = r.season_id
     WHERE r.user_id = ?
     ORDER BY r.updated_at DESC'
);
$st->execute([current_user_id()]);
$reports = $st->fetchAll();

page_header('My Reports');
?>
<div class="page-head">
    <h2>My Custom Reports</h2>
    <a href="<?= e(url('reports/create.php')) ?>" class="btn btn-primary">+ New Report</a>
</div>
<?php if (!$reports): ?>
    <div class="card"><p>You haven't built any reports yet. <a href="<?= e(url('reports/create.php')) ?>">Create a report</a> to rank players by the stats you care about.</p></div>
<?php else: ?>
<div class="card table-wrap">
    <table class="data">
        <thead><tr><th>Report</th><th>Includes</th><th>Columns</th><th>Sorted by</th><th>Season</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($reports as $r):
            $scope = report_scope_label($r);
            $cols = array_map(fn($c) => MEASURES[$c]['short'] ?? $c, array_filter(explode(',', (string) $r['columns']))); ?>
            <tr>
                <td><a href="<?= e(url('reports/view.php', ['id' => $r['report_id']])) ?>"><?= e($r['name']) ?></a></td>
                <td class="small"><?= $scope === null ? '<span class="muted">Watchlist deleted</span>' : e($scope) ?></td>
                <td class="small"><?= e(implode(', ', $cols)) ?></td>
                <td class="small"><?= e(MEASURES[$r['sort_measure']]['short'] ?? $r['sort_measure']) ?> <?= $r['sort_dir'] === 'asc' ? '↑' : '↓' ?></td>
                <td class="small"><?= e($r['season_label']) ?></td>
                <td class="actions">
                    <a class="btn btn-primary btn-sm" href="<?= e(url('reports/view.php', ['id' => $r['report_id']])) ?>">Run</a>
                    <a class="btn btn-secondary btn-sm" href="<?= e(url('reports/edit.php', ['id' => $r['report_id']])) ?>">Edit</a>
                    <a class="btn btn-danger btn-sm" href="<?= e(url('reports/delete.php', ['id' => $r['report_id']])) ?>">Delete</a>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>
<?php page_footer(); ?>
