<?php
// Interactive use case 2: Team Analysis Report.
// Connects teams, team_stats, seasons, players and player_stats (plus the user's scouting_notes when signed in).
// The user picks the season, how to sort the roster and the minimum games played; the report is rebuilt each time.
require_once __DIR__ . '/../includes/init.php';

$teamId = input_int('id');
if (!$teamId) {
    error_page(400, 'Choose a team', 'Pick a team from the Teams page.');
}

// ---------- Inputs ----------
$seasons = all_seasons();
$season = current_season();
$seasonId = input_int('season') ?? (int) $season['season_id'];
foreach ($seasons as $s) {
    if ((int) $s['season_id'] === $seasonId) {
        $season = $s;
    }
}
$seasonId = (int) $season['season_id'];

$sortOptions = ['share_pts' => 'Share of team points', 'share_reb' => 'Share of team rebounds', 'share_ast' => 'Share of team assists']
             + array_map(fn($m) => $m['label'], array_intersect_key(MEASURES, array_flip(['ppg', 'rpg', 'apg', 'minutes', 'games_played', 'plus_minus'])));
$sort = input_str('sort', $_GET);
if (!isset($sortOptions[$sort])) {
    $sort = 'share_pts';
}
$minGames = filter_var($_GET['min_games'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 82]]);
$minGames = $minGames === false ? 0 : $minGames;

// ---------- Team and record (teams LEFT JOIN team_stats) ----------
$st = db()->prepare(
    'SELECT t.*, ts.wins, ts.losses FROM teams t
     LEFT JOIN team_stats ts ON ts.team_id = t.team_id AND ts.season_id = ?
     WHERE t.team_id = ?'
);
$st->execute([$seasonId, $teamId]);
$team = $st->fetch();
if (!$team) {
    not_found('Team');
}
$teamGames = (int) $team['wins'] + (int) $team['losses'];
$winPct = $teamGames ? $team['wins'] / $teamGames : null;

// Conference rank by win percentage (team_stats JOIN teams).
$confRank = null;
if ($winPct !== null) {
    $st = db()->prepare(
        'SELECT ts.team_id, CAST(ts.wins AS REAL) / (ts.wins + ts.losses) AS pct, ts.wins
         FROM team_stats ts JOIN teams t ON t.team_id = ts.team_id
         WHERE ts.season_id = ? AND t.conference = ? AND t.is_active = 1 AND ts.wins + ts.losses > 0
         ORDER BY pct DESC, ts.wins DESC'
    );
    $st->execute([$seasonId, $team['conference']]);
    foreach ($st->fetchAll() as $i => $row) {
        if ((int) $row['team_id'] === $teamId) {
            $confRank = $i + 1;
        }
    }
}

// ---------- Roster with stats (players LEFT JOIN player_stats) ----------
$st = db()->prepare(
    "SELECT p.player_id, p.first_name || ' ' || p.last_name AS name, p.position, p.jersey_number,
            s.games_played, s.minutes, s.ppg, s.rpg, s.apg, s.spg, s.bpg, s.tov, s.fg_pct, s.fg3_pct, s.ft_pct, s.plus_minus
     FROM players p
     LEFT JOIN player_stats s ON s.player_id = p.player_id AND s.season_id = ?
     WHERE p.team_id = ?"
);
$st->execute([$seasonId, $teamId]);
$roster = $st->fetchAll();

// Season totals per player (per-game average × games played) and the team's totals.
$totals = ['pts' => 0.0, 'reb' => 0.0, 'ast' => 0.0];
foreach ($roster as &$p) {
    $gp = (int) $p['games_played'];
    $p['tot'] = ['pts' => $gp * (float) $p['ppg'], 'reb' => $gp * (float) $p['rpg'], 'ast' => $gp * (float) $p['apg']];
    foreach ($totals as $k => $v) {
        $totals[$k] += $p['tot'][$k];
    }
}
unset($p);
foreach ($roster as &$p) {
    foreach (['pts', 'reb', 'ast'] as $k) {
        $p['share_' . $k] = $totals[$k] > 0 ? $p['tot'][$k] / $totals[$k] : null;
    }
}
unset($p);
$hasStats = $totals['pts'] > 0;

// Team leaders (minimum 5 games) before filtering.
$leaders = [];
foreach (['ppg', 'rpg', 'apg'] as $m) {
    foreach ($roster as $p) {
        if ((int) $p['games_played'] >= 5 && (!isset($leaders[$m]) || $p[$m] > $leaders[$m][$m])) {
            $leaders[$m] = $p;
        }
    }
}
$teamPpg = ($hasStats && $teamGames) ? $totals['pts'] / $teamGames : null;

// Apply the user's filter and sort, highest first (players without stats sink to the bottom).
$shown = array_values(array_filter($roster, fn($p) => (int) $p['games_played'] >= $minGames));
usort($shown, function ($a, $b) use ($sort) {
    if (($a[$sort] === null) !== ($b[$sort] === null)) {
        return $a[$sort] === null ? 1 : -1;
    }
    return $b[$sort] <=> $a[$sort];
});
$maxShare = [];
foreach (['pts', 'reb', 'ast'] as $k) {
    $maxShare[$k] = max(array_merge([0.0001], array_map(fn($p) => (float) $p['share_' . $k], $roster)));
}

// The signed-in user's notes about this team (scouting_notes).
$notes = [];
if (is_logged_in()) {
    $st = db()->prepare('SELECT note_id, title, category, rating FROM scouting_notes WHERE user_id = ? AND team_id = ? ORDER BY updated_at DESC');
    $st->execute([current_user_id(), $teamId]);
    $notes = $st->fetchAll();
}

$pct = fn(?float $x) => $x === null ? '—' : number_format($x * 100, 1) . '%';

page_header($team['name']);
?>
<p><a href="<?= e(url('teams/index.php', ['season' => $seasonId])) ?>">&laquo; All Teams</a></p>
<?php if (!(int) $team['is_active']): ?>
    <div class="alert alert-info">This team is no longer active in the league data. It is kept for saved notes and game history.</div>
<?php endif; ?>

<div class="card">
    <div class="card-header">
        <div>
            <h2 style="margin:0"><?= e($team['name']) ?></h2>
            <p class="muted" style="margin:0.25rem 0 0"><?= e($team['city']) ?> · <?= e($team['arena']) ?> · <?= e($team['conference']) ?>ern Conference, <?= e($team['division']) ?> Division</p>
        </div>
        <div style="text-align:right">
            <?php if ($winPct !== null): ?>
                <div class="stat-tile" style="padding:0.5rem 1rem">
                    <div class="value"><?= (int) $team['wins'] ?>-<?= (int) $team['losses'] ?></div>
                    <div class="label"><?= e(ltrim(number_format($winPct, 3), '0')) ?> · <?= $confRank ? e(ordinal($confRank)) . ' in the ' . e($team['conference']) : '' ?></div>
                </div>
            <?php else: ?>
                <span class="muted">No record for <?= e($season['label']) ?></span>
            <?php endif; ?>
        </div>
    </div>

    <form method="get" action="<?= e(url('teams/view.php')) ?>" class="actions report-controls">
        <input type="hidden" name="id" value="<?= $teamId ?>">
        <label>Season
            <select name="season">
                <?php foreach ($seasons as $s): ?>
                    <option value="<?= (int) $s['season_id'] ?>"<?= (int) $s['season_id'] === $seasonId ? ' selected' : '' ?>><?= e($s['label']) ?></option>
                <?php endforeach; ?>
            </select></label>
        <label>Sort roster by
            <select name="sort">
                <?php foreach ($sortOptions as $code => $label): ?>
                    <option value="<?= e($code) ?>"<?= $sort === $code ? ' selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select></label>
        <label>Min. games
            <input type="number" name="min_games" min="0" max="82" value="<?= (int) $minGames ?>" style="width:90px"></label>
        <button type="submit" class="btn btn-primary">Update Report</button>
    </form>
</div>

<?php if (!$hasStats): ?>
    <div class="card mt"><p>No player stats are available for the <?= e($team['name']) ?> in <?= e($season['label']) ?>. Try the current season.</p></div>
<?php else: ?>
<div class="stat-tiles mt">
    <?php foreach (['ppg' => 'Points', 'rpg' => 'Rebounds', 'apg' => 'Assists'] as $m => $label): $l = $leaders[$m] ?? null; ?>
        <div class="stat-tile">
            <div class="value"><?= $l ? e(number_format((float) $l[$m], 1)) : '—' ?></div>
            <div class="label">Leader in <?= e($label) ?><?= $l ? ': ' . player_link((int) $l['player_id'], $l['name']) : '' ?></div>
        </div>
    <?php endforeach; ?>
    <div class="stat-tile">
        <div class="value"><?= $teamPpg !== null ? e(number_format($teamPpg, 1)) : '—' ?></div>
        <div class="label">Team points per game<br><span class="small">(from player stats)</span></div>
    </div>
    <div class="stat-tile">
        <div class="value"><?= count($roster) ?></div>
        <div class="label">Players on roster</div>
    </div>
</div>

<div class="card mt table-wrap">
    <h3 style="margin-top:0">Roster Breakdown</h3>
    <?php if (!$shown): ?>
        <p>No players have played at least <?= (int) $minGames ?> games. Lower the minimum games.</p>
    <?php else: ?>
    <table class="data">
        <thead><tr>
            <th>Player</th><th>Pos</th>
            <?php foreach (['games_played', 'minutes', 'ppg', 'rpg', 'apg', 'plus_minus'] as $c): ?>
                <th class="num<?= $sort === $c ? ' sorted' : '' ?>"><?= e(MEASURES[$c]['short']) ?></th>
            <?php endforeach; ?>
            <th class="<?= $sort === 'share_pts' ? 'sorted' : '' ?>">% of Points</th>
            <th class="<?= $sort === 'share_reb' ? 'sorted' : '' ?>">% of Rebounds</th>
            <th class="<?= $sort === 'share_ast' ? 'sorted' : '' ?>">% of Assists</th>
        </tr></thead>
        <tbody>
        <?php foreach ($shown as $p): ?>
            <tr>
                <td><?= player_link((int) $p['player_id'], $p['name']) ?><?= $p['jersey_number'] !== null ? ' <span class="muted small">#' . e($p['jersey_number']) . '</span>' : '' ?></td>
                <td><?= e($p['position']) ?></td>
                <?php if ($p['games_played'] === null): ?>
                    <td colspan="9" class="muted">No stats this season</td>
                <?php else: ?>
                <?php foreach (['games_played', 'minutes', 'ppg', 'rpg', 'apg', 'plus_minus'] as $c): ?>
                    <td class="num<?= $sort === $c ? ' sorted' : '' ?>"><?= fmt_measure($c, $p[$c]) ?></td>
                <?php endforeach; ?>
                <?php foreach (['pts', 'reb', 'ast'] as $k): $share = (float) $p['share_' . $k]; ?>
                    <td class="share<?= $sort === 'share_' . $k ? ' sorted' : '' ?>">
                        <?= e($pct($share)) ?>
                        <div class="bar"><span style="width: <?= round($share / $maxShare[$k] * 100) ?>%"></span></div>
                    </td>
                <?php endforeach; ?>
                <?php endif; ?>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>
    <p class="muted small">Share = the player's season total (per-game average × games played) divided by the whole roster's total.
        Players traded during the season count all of their season stats toward their current team, so their share can be overstated.</p>
</div>
<?php endif; ?>

<?php if (is_logged_in()): ?>
<div class="card mt">
    <div class="card-header"><h3 style="margin:0">My Scouting Notes on the <?= e($team['name']) ?></h3>
        <a class="btn btn-primary btn-sm" href="<?= e(url('notes/create.php', ['team_id' => $teamId])) ?>">+ Add Team Note</a></div>
    <?php if (!$notes): ?><p class="muted">You have no notes on this team yet.</p><?php endif; ?>
    <?php foreach ($notes as $n): ?>
        <p><a href="<?= e(url('notes/view.php', ['id' => $n['note_id']])) ?>"><?= e($n['title']) ?></a>
            <span class="badge"><?= e($n['category']) ?></span> <span class="rating"><?= str_repeat('★', (int) $n['rating']) ?></span></p>
    <?php endforeach; ?>
</div>
<?php endif; ?>
<?php page_footer(); ?>
