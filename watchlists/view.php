<?php
// Watchlists CRUD: Read (one watchlist with each player's current stats).
require_once __DIR__ . '/../includes/init.php';
require_login();
require_once __DIR__ . '/_watchlist.php';

$w = owned_watchlist(input_int('id'));
$season = current_season();

$st = db()->prepare(
    "SELECT p.player_id, p.first_name || ' ' || p.last_name AS name, p.position, t.team_id, t.abbreviation,
            s.games_played, s.ppg, s.rpg, s.apg, s.spg, s.bpg, s.fg_pct, s.plus_minus
     FROM watchlist_players wp
     JOIN players p ON p.player_id = wp.player_id
     LEFT JOIN teams t ON t.team_id = p.team_id
     LEFT JOIN player_stats s ON s.player_id = p.player_id AND s.season_id = ?
     WHERE wp.watchlist_id = ?
     ORDER BY s.ppg DESC"
);
$st->execute([$season['season_id'], $w['watchlist_id']]);
$players = $st->fetchAll();
$cols = ['games_played', 'ppg', 'rpg', 'apg', 'spg', 'bpg', 'fg_pct', 'plus_minus'];

page_header($w['name']);
?>
<p><a href="<?= e(url('watchlists/index.php')) ?>">&laquo; My Watchlists</a></p>
<div class="page-head">
    <h2><?= e($w['name']) ?></h2>
    <div class="actions">
        <a href="<?= e(url('watchlists/edit.php', ['id' => $w['watchlist_id']])) ?>" class="btn btn-secondary">Edit</a>
        <a href="<?= e(url('watchlists/delete.php', ['id' => $w['watchlist_id']])) ?>" class="btn btn-danger">Delete</a>
    </div>
</div>
<?php if ($w['description']): ?><p><?= e($w['description']) ?></p><?php endif; ?>
<p class="muted small">Created <?= e(fmt_date($w['created_at'])) ?> · Updated <?= e(fmt_date($w['updated_at'])) ?> · <?= e($season['label']) ?> stats refreshed <?= e(last_refresh()) ?></p>
<div class="card table-wrap">
    <table class="data">
        <thead><tr><th>Player</th><th>Team</th><th>Pos</th>
            <?php foreach ($cols as $c): ?><th class="num"><?= e(MEASURES[$c]['short']) ?></th><?php endforeach; ?></tr></thead>
        <tbody>
        <?php foreach ($players as $p): ?>
            <tr>
                <td><?= player_link((int) $p['player_id'], $p['name']) ?></td>
                <td><?= $p['team_id'] ? team_link((int) $p['team_id'], $p['abbreviation']) : 'FA' ?></td>
                <td><?= e($p['position']) ?></td>
                <?php foreach ($cols as $c): ?><td class="num"><?= fmt_measure($c, $p[$c]) ?></td><?php endforeach; ?>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php page_footer(); ?>
