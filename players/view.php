<?php
// Public player profile: bio, team, current season stats, and the signed-in user's notes and watchlists.
require_once __DIR__ . '/../includes/init.php';

$playerId = input_int('id') ?? input_int('player_id');
if (!$playerId) {
    error_page(400, 'Choose a player', 'Pick a player from the player search.');
}
$season = current_season();

$st = db()->prepare(
    'SELECT p.*, t.name AS team_name, t.abbreviation, s.games_played, s.minutes, s.ppg, s.rpg, s.apg, s.spg, s.bpg, s.tov, s.fg_pct, s.fg3_pct, s.ft_pct, s.plus_minus
     FROM players p
     LEFT JOIN teams t ON t.team_id = p.team_id
     LEFT JOIN player_stats s ON s.player_id = p.player_id AND s.season_id = ?
     WHERE p.player_id = ?'
);
$st->execute([$season['season_id'], $playerId]);
$player = $st->fetch();
if (!$player) {
    not_found('Player');
}
$name = $player['first_name'] . ' ' . $player['last_name'];

$myNotes = $myLists = [];
if (is_logged_in()) {
    $st = db()->prepare('SELECT note_id, title, category, rating, updated_at FROM scouting_notes WHERE user_id = ? AND player_id = ? ORDER BY updated_at DESC');
    $st->execute([current_user_id(), $playerId]);
    $myNotes = $st->fetchAll();
    $st = db()->prepare('SELECT w.watchlist_id, w.name FROM watchlists w JOIN watchlist_players wp ON wp.watchlist_id = w.watchlist_id
                         WHERE w.user_id = ? AND wp.player_id = ? ORDER BY w.name');
    $st->execute([current_user_id(), $playerId]);
    $myLists = $st->fetchAll();
}

if ($player['draft_year'] && $player['draft_round']) {
    $draft = $player['draft_year'] . ', round ' . $player['draft_round'] . ', pick ' . $player['draft_number'];
} elseif ($player['draft_year']) {
    $draft = $player['draft_year'] . ' (undrafted)';
} else {
    $draft = 'Undrafted';
}

page_header($name);
?>
<p><a href="<?= e(url('players/index.php')) ?>">&laquo; Back to Player Search</a></p>
<div class="card profile">
    <div>
        <img class="headshot" src="https://cdn.nba.com/headshots/nba/latest/1040x760/<?= (int) $playerId ?>.png"
             alt="<?= e($name) ?>" onerror="this.style.display='none'">
    </div>
    <div>
        <h2 style="margin-top:0"><?= e($name) ?></h2>
        <p>
            <strong>Team:</strong> <?= $player['team_id'] ? team_link((int) $player['team_id'], $player['team_name']) : 'Free agent' ?>
            <?php if ($player['jersey_number'] !== null): ?> · <strong>#</strong><?= e($player['jersey_number']) ?><?php endif; ?>
            · <strong>Position:</strong> <?= e($player['position'] ?: 'n/a') ?>
        </p>
        <p><strong>Height:</strong> <?= e($player['height'] ?: 'n/a') ?> · <strong>Weight:</strong> <?= $player['weight'] ? e($player['weight']) . ' lbs' : 'n/a' ?></p>
        <p><strong>College/Last team:</strong> <?= e($player['college'] ?: 'n/a') ?> · <strong>Country:</strong> <?= e($player['country'] ?: 'n/a') ?></p>
        <p><strong>Draft:</strong> <?= e($draft) ?></p>
    </div>
</div>

<div class="card mt">
    <h3><?= e($season['label']) ?> Season Stats</h3>
    <?php if ($player['games_played'] === null): ?>
        <p class="muted">No stats are available for this player this season.</p>
    <?php else: ?>
        <div class="stat-tiles">
            <?php foreach (MEASURES as $code => $m): ?>
                <div class="stat-tile"><div class="value"><?= fmt_measure($code, $player[$code]) ?></div><div class="label"><?= e($m['label']) ?></div></div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<?php if (is_logged_in()): ?>
<div class="card-grid">
    <div class="card">
        <div class="card-header"><h3 style="margin:0">My Scouting Notes</h3>
            <a class="btn btn-primary btn-sm" href="<?= e(url('notes/create.php', ['player_id' => $playerId])) ?>">+ Add Note</a></div>
        <?php if (!$myNotes): ?><p class="muted">You have no notes on this player yet.</p><?php endif; ?>
        <?php foreach ($myNotes as $n): ?>
            <p><a href="<?= e(url('notes/view.php', ['id' => $n['note_id']])) ?>"><?= e($n['title']) ?></a>
                <span class="badge"><?= e($n['category']) ?></span> <span class="rating"><?= str_repeat('★', (int) $n['rating']) ?></span></p>
        <?php endforeach; ?>
    </div>
    <div class="card">
        <h3 style="margin-top:0">On My Watchlists</h3>
        <?php if (!$myLists): ?><p class="muted">This player is not on any of your watchlists.</p><?php endif; ?>
        <?php foreach ($myLists as $w): ?>
            <p><a href="<?= e(url('watchlists/view.php', ['id' => $w['watchlist_id']])) ?>"><?= e($w['name']) ?></a></p>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>
<?php page_footer(); ?>
