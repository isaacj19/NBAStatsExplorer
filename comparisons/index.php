<?php
// Saved Comparisons CRUD: Read (list).
require_once __DIR__ . '/../includes/init.php';
require_login();

$st = db()->prepare(
    "SELECT c.comparison_id, c.title, c.updated_at, s.label AS season,
            (SELECT GROUP_CONCAT(p.first_name || ' ' || p.last_name, ' vs ')
               FROM comparison_players cp JOIN players p ON p.player_id = cp.player_id
              WHERE cp.comparison_id = c.comparison_id) AS players,
            (SELECT COUNT(*) FROM comparison_measures cm WHERE cm.comparison_id = c.comparison_id) AS measure_count
     FROM comparisons c
     JOIN seasons s ON s.season_id = c.season_id
     WHERE c.user_id = ?
     ORDER BY c.updated_at DESC"
);
$st->execute([current_user_id()]);
$rows = $st->fetchAll();

page_header('My Comparisons');
?>
<div class="page-head">
    <h2>My Saved Comparisons</h2>
    <a href="<?= e(url('comparisons/create.php')) ?>" class="btn btn-primary">+ New Comparison</a>
</div>
<?php if (!$rows): ?>
    <div class="card"><p>You haven't saved any comparisons yet. <a href="<?= e(url('comparisons/create.php')) ?>">Create one</a> to compare players side by side.</p></div>
<?php else: ?>
<div class="card table-wrap">
    <table class="data">
        <thead><tr><th>Title</th><th>Players</th><th>Season</th><th class="num">Measures</th><th>Updated</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
            <tr>
                <td><a href="<?= e(url('comparisons/view.php', ['id' => $r['comparison_id']])) ?>"><?= e($r['title']) ?></a></td>
                <td class="small"><?= e($r['players']) ?></td>
                <td><?= e($r['season']) ?></td>
                <td class="num"><?= (int) $r['measure_count'] ?></td>
                <td class="small muted"><?= e(fmt_date($r['updated_at'])) ?></td>
                <td class="actions">
                    <a class="btn btn-secondary btn-sm" href="<?= e(url('comparisons/edit.php', ['id' => $r['comparison_id']])) ?>">Edit</a>
                    <a class="btn btn-danger btn-sm" href="<?= e(url('comparisons/delete.php', ['id' => $r['comparison_id']])) ?>">Delete</a>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>
<?php page_footer(); ?>
