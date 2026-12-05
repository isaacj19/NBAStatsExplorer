<?php
require_once __DIR__ . '/includes/init.php';

$season = current_season();

// League leaders for the current season (players JOIN player_stats JOIN teams).
$leaders = [];
foreach (['ppg', 'rpg', 'apg', 'plus_minus'] as $m) {
    $st = db()->prepare(
        "SELECT p.player_id, p.first_name || ' ' || p.last_name AS name, t.abbreviation, s.$m AS value
         FROM player_stats s
         JOIN players p ON p.player_id = s.player_id
         LEFT JOIN teams t ON t.team_id = p.team_id
         WHERE s.season_id = ? AND s.games_played >= 5 AND s.$m IS NOT NULL
         ORDER BY s.$m DESC LIMIT 5"
    );
    $st->execute([$season['season_id']]);
    $leaders[$m] = $st->fetchAll();
}
$leaders = array_filter($leaders); // e.g. no +/- card until +/- data has been imported

$mine = null;
if (is_logged_in()) {
    $st = db()->prepare(
        'SELECT (SELECT COUNT(*) FROM watchlists WHERE user_id = :u) AS watchlists,
                (SELECT COUNT(*) FROM comparisons WHERE user_id = :u) AS comparisons,
                (SELECT COUNT(*) FROM scouting_notes WHERE user_id = :u) AS notes,
                (SELECT COUNT(*) FROM reports WHERE user_id = :u) AS reports'
    );
    $st->execute([':u' => current_user_id()]);
    $mine = $st->fetch();
}

page_header('Home');
?>
<section class="hero">
    <h1>NBA Stats Explorer</h1>
    <p>Search players and teams, track the players you follow, and compare stats for the <?= e($season['label']) ?> season.</p>
    <div class="actions" style="justify-content:center">
        <?php if (!is_logged_in()): ?>
            <a href="<?= e(url('user/login.php')) ?>" class="btn btn-primary">Sign In to Get Started</a>
            <a href="<?= e(url('user/register.php')) ?>" class="btn btn-secondary">Create an Account</a>
        <?php else: ?>
            <a href="<?= e(url('game/index.php')) ?>" class="btn btn-primary">Play the Starting Five Challenge</a>
            <a href="<?= e(url('players/index.php')) ?>" class="btn btn-secondary">Search Players</a>
        <?php endif; ?>
    </div>
</section>

<?php if ($mine): ?>
<div class="stat-tiles">
    <a class="stat-tile" href="<?= e(url('watchlists/index.php')) ?>"><div class="value"><?= (int) $mine['watchlists'] ?></div><div class="label">My Watchlists</div></a>
    <a class="stat-tile" href="<?= e(url('comparisons/index.php')) ?>"><div class="value"><?= (int) $mine['comparisons'] ?></div><div class="label">My Comparisons</div></a>
    <a class="stat-tile" href="<?= e(url('notes/index.php')) ?>"><div class="value"><?= (int) $mine['notes'] ?></div><div class="label">My Scouting Notes</div></a>
    <a class="stat-tile" href="<?= e(url('reports/index.php')) ?>"><div class="value"><?= (int) $mine['reports'] ?></div><div class="label">My Reports</div></a>
</div>
<?php endif; ?>

<h2 class="mt"><?= e($season['label']) ?> League Leaders</h2>
<p class="muted small">Minimum 5 games played. Data refreshed <?= e(last_refresh()) ?>.</p>
<div class="card-grid">
    <?php foreach ($leaders as $m => $rows): ?>
        <div class="card">
            <h3><?= e(MEASURES[$m]['label']) ?></h3>
            <table class="data">
                <?php foreach ($rows as $i => $r): ?>
                    <tr>
                        <td><?= $i + 1 ?>. <?= player_link((int) $r['player_id'], $r['name']) ?> <span class="muted small"><?= e($r['abbreviation']) ?></span></td>
                        <td class="num"><?= fmt_measure($m, $r['value']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </table>
        </div>
    <?php endforeach; ?>
</div>
<?php page_footer(); ?>
