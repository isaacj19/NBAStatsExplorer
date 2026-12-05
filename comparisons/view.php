<?php
// Saved Comparisons CRUD: Read (one comparison). Values are pulled live, not frozen at save time.
require_once __DIR__ . '/../includes/init.php';
require_login();
require_once __DIR__ . '/_comparison.php';

$c = owned_comparison(input_int('id'));
[, $measures] = comparison_selections((int) $c['comparison_id']);
$players = comparison_results((int) $c['comparison_id'], (int) $c['season_id']);

page_header($c['title']);
?>
<p><a href="<?= e(url('comparisons/index.php')) ?>">&laquo; My Comparisons</a></p>
<div class="page-head">
    <h2><?= e($c['title']) ?></h2>
    <div class="actions">
        <a href="<?= e(url('comparisons/edit.php', ['id' => $c['comparison_id']])) ?>" class="btn btn-secondary">Edit</a>
        <a href="<?= e(url('comparisons/delete.php', ['id' => $c['comparison_id']])) ?>" class="btn btn-danger">Delete</a>
    </div>
</div>
<p class="muted small">Season <?= e($c['season_label']) ?> · Data refreshed <?= e(last_refresh()) ?> · Saved <?= e(fmt_date($c['updated_at'])) ?></p>
<div class="card table-wrap">
    <table class="data">
        <thead>
            <tr><th>Measure</th>
                <?php foreach ($players as $p): ?><th><?= player_link((int) $p['player_id'], $p['name']) ?> <span class="muted"><?= e($p['abbreviation']) ?></span></th><?php endforeach; ?>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($measures as $m):
            $values = array_filter(array_map(fn($p) => $p[$m], $players), fn($x) => $x !== null);
            $max = $values ? max($values) : 0;
            $best = ($m === 'tov') ? ($values ? min($values) : null) : $max; ?>
            <tr>
                <td><strong><?= e(MEASURES[$m]['label']) ?></strong></td>
                <?php foreach ($players as $p):
                    $isLeader = $p[$m] !== null && (float) $p[$m] === (float) $best && count($values) > 1; ?>
                    <td<?= $isLeader ? ' class="leader"' : '' ?>>
                        <span class="value"><?= fmt_measure($m, $p[$m]) ?></span>
                        <?php if ($isLeader): ?><span class="leader-badge">★ Leader</span><?php endif; ?>
                        <?php if ($p[$m] !== null && $max > 0): ?>
                            <div class="bar"><span style="width: <?= round((float) $p[$m] / $max * 100) ?>%"></span></div>
                        <?php endif; ?>
                    </td>
                <?php endforeach; ?>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <p class="muted small">The leader in each row is marked ★ Leader (lowest wins for turnovers). Missing stats show as Unavailable, not zero.</p>
</div>
<?php page_footer(); ?>
