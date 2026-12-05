<?php
// Custom Reports CRUD: Read (run a saved report against the latest data). Add ?format=csv to download it.
require_once __DIR__ . '/../includes/init.php';
require_login();
require_once __DIR__ . '/_report.php';

$r = owned_report(input_int('id'));
$columns = report_columns((int) $r['report_id']);
$rows = run_report($r, $columns);
$scope = report_scope_label($r);

// ---------- CSV export ----------
if (($_GET['format'] ?? '') === 'csv' && $rows !== null) {
    $filename = preg_replace('/[^A-Za-z0-9_-]+/', '-', $r['name']) . '-' . $r['season_label'] . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    // Text cells starting with = + - @ could run as formulas in Excel, so they are prefixed with '
    $safe = fn($v) => is_string($v) && preg_match('/^[=+\-@]/', $v) ? "'" . $v : $v;
    $out = fopen('php://output', 'w');
    fputcsv($out, array_merge(['Rank', 'Player', 'Team', 'Position'], array_map(fn($c) => MEASURES[$c]['label'], $columns)), ',', '"', '');
    foreach ($rows as $i => $row) {
        $line = [$i + 1, $safe($row['name']), $row['abbreviation'] ?? 'FA', $safe((string) $row['position'])];
        foreach ($columns as $c) {
            $line[] = fmt_measure_plain($c, $row[$c]);
        }
        fputcsv($out, $line, ',', '"', '');
    }
    fclose($out);
    exit;
}

page_header($r['name']);
?>
<p><a href="<?= e(url('reports/index.php')) ?>">&laquo; My Reports</a></p>
<div class="page-head">
    <h2><?= e($r['name']) ?></h2>
    <div class="actions">
        <?php if ($rows): ?>
            <a href="<?= e(url('reports/view.php', ['id' => $r['report_id'], 'format' => 'csv'])) ?>" class="btn btn-primary">Download CSV</a>
        <?php endif; ?>
        <a href="<?= e(url('reports/edit.php', ['id' => $r['report_id']])) ?>" class="btn btn-secondary">Edit</a>
        <a href="<?= e(url('reports/delete.php', ['id' => $r['report_id']])) ?>" class="btn btn-danger">Delete</a>
    </div>
</div>
<p class="muted small">
    <?= e($scope ?? 'Watchlist deleted') ?> · <?= e($r['season_label']) ?> ·
    Sorted by <?= e(MEASURES[$r['sort_measure']]['label'] ?? $r['sort_measure']) ?> (<?= $r['sort_dir'] === 'asc' ? 'lowest' : 'highest' ?> first) ·
    Minimum <?= (int) $r['min_games'] ?> games · Top <?= (int) $r['row_limit'] ?> · Data refreshed <?= e(last_refresh()) ?>
</p>

<?php if ($rows === null): ?>
    <div class="card"><p>The watchlist this report used has been deleted. <a href="<?= e(url('reports/edit.php', ['id' => $r['report_id']])) ?>">Edit the report</a> to choose who it includes.</p></div>
<?php elseif (!$rows): ?>
    <div class="card"><p>No players match this report for <?= e($r['season_label']) ?>. Try a lower minimum games played, or a different season.</p></div>
<?php else: ?>
<div class="card table-wrap">
    <table class="data">
        <thead><tr><th class="num">#</th><th>Player</th><th>Team</th><th>Pos</th>
            <?php foreach ($columns as $c): ?>
                <th class="num<?= $c === $r['sort_measure'] ? ' sorted' : '' ?>" title="<?= e(MEASURES[$c]['label']) ?>"><?= e(MEASURES[$c]['short']) ?></th>
            <?php endforeach; ?></tr></thead>
        <tbody>
        <?php foreach ($rows as $i => $row): ?>
            <tr>
                <td class="num muted"><?= $i + 1 ?></td>
                <td><?= player_link((int) $row['player_id'], $row['name']) ?></td>
                <td><?= $row['team_id'] ? team_link((int) $row['team_id'], $row['abbreviation']) : '<span class="muted">FA</span>' ?></td>
                <td><?= e($row['position']) ?></td>
                <?php foreach ($columns as $c): ?>
                    <td class="num<?= $c === $r['sort_measure'] ? ' sorted' : '' ?>"><?= fmt_measure($c, $row[$c]) ?></td>
                <?php endforeach; ?>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>
<?php page_footer(); ?>
