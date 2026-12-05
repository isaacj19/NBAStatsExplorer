<?php
// Public Teams page: standings by conference (teams JOIN team_stats), with roster size and top scorer.
require_once __DIR__ . '/../includes/init.php';

$seasons = all_seasons();
$season = current_season();
$seasonId = input_int('season') ?? (int) $season['season_id'];
foreach ($seasons as $s) {
    if ((int) $s['season_id'] === $seasonId) {
        $season = $s;
    }
}
$seasonId = (int) $season['season_id'];

// Teams with their record for the season (LEFT JOIN: a season without standings still lists the teams).
$st = db()->prepare(
    'SELECT t.team_id, t.name, t.abbreviation, t.conference, t.division, ts.wins, ts.losses
     FROM teams t
     LEFT JOIN team_stats ts ON ts.team_id = t.team_id AND ts.season_id = ?
     WHERE t.is_active = 1
     ORDER BY t.name'
);
$st->execute([$seasonId]);
$teams = $st->fetchAll();

// Roster sizes and each team's top scorer (players JOIN player_stats), minimum 5 games.
$st = db()->prepare(
    "SELECT p.team_id, p.player_id, p.first_name || ' ' || p.last_name AS name, s.ppg, s.games_played
     FROM players p
     LEFT JOIN player_stats s ON s.player_id = p.player_id AND s.season_id = ?
     WHERE p.team_id IS NOT NULL"
);
$st->execute([$seasonId]);
$rosterSize = $topScorer = [];
foreach ($st->fetchAll() as $p) {
    $tid = (int) $p['team_id'];
    $rosterSize[$tid] = ($rosterSize[$tid] ?? 0) + 1;
    if ((int) $p['games_played'] >= 5 && (!isset($topScorer[$tid]) || $p['ppg'] > $topScorer[$tid]['ppg'])) {
        $topScorer[$tid] = $p;
    }
}

// Group by conference, rank by win percentage, and work out games back from the conference leader.
$conferences = ['East' => [], 'West' => []];
foreach ($teams as $t) {
    $games = (int) $t['wins'] + (int) $t['losses'];
    $t['pct'] = $games ? $t['wins'] / $games : null;
    $conferences[$t['conference']][] = $t;
}
$hasStandings = false;
foreach ($conferences as &$list) {
    usort($list, fn($a, $b) => [$b['pct'] ?? -1, $b['wins']] <=> [$a['pct'] ?? -1, $a['wins']]);
    $leader = $list[0] ?? null;
    foreach ($list as &$t) {
        $t['gb'] = ($leader && $t['pct'] !== null)
            ? (($leader['wins'] - $t['wins']) + ($t['losses'] - $leader['losses'])) / 2 : null;
        $hasStandings = $hasStandings || $t['pct'] !== null;
    }
    unset($t);
}
unset($list);

page_header('Teams');
?>
<div class="page-head">
    <h2>Teams</h2>
    <form method="get" action="<?= e(url('teams/index.php')) ?>" class="actions">
        <label for="season" style="margin:0">Season</label>
        <select id="season" name="season" style="width:auto" onchange="this.form.submit()">
            <?php foreach ($seasons as $s): ?>
                <option value="<?= (int) $s['season_id'] ?>"<?= (int) $s['season_id'] === $seasonId ? ' selected' : '' ?>><?= e($s['label']) ?></option>
            <?php endforeach; ?>
        </select>
        <noscript><button class="btn btn-primary btn-sm" type="submit">Go</button></noscript>
    </form>
</div>
<p class="muted small"><?= e($season['label']) ?> standings · Click a team for its analysis report · Data refreshed <?= e(last_refresh()) ?></p>
<?php if (!$hasStandings): ?>
    <div class="alert alert-info">No standings are available for <?= e($season['label']) ?>. Teams are listed alphabetically.</div>
<?php endif; ?>

<div class="card-grid" style="grid-template-columns: repeat(auto-fit, minmax(480px, 1fr))">
    <?php foreach ($conferences as $conf => $list): ?>
        <div class="card table-wrap">
            <h3 style="margin-top:0"><?= e($conf) ?>ern Conference</h3>
            <table class="data">
                <thead><tr><th class="num">#</th><th>Team</th><th class="num">W</th><th class="num">L</th><th class="num">Pct</th><th class="num">GB</th><th>Top Scorer</th></tr></thead>
                <tbody>
                <?php foreach ($list as $i => $t): $top = $topScorer[(int) $t['team_id']] ?? null; ?>
                    <tr>
                        <td class="num muted"><?= $t['pct'] === null ? '' : $i + 1 ?></td>
                        <td><?= team_link((int) $t['team_id'], $t['name']) ?>
                            <div class="muted small"><?= e($t['division']) ?> · <?= (int) ($rosterSize[(int) $t['team_id']] ?? 0) ?> players</div></td>
                        <?php if ($t['pct'] === null): ?>
                            <td class="num muted" colspan="4">No record</td>
                        <?php else: ?>
                            <td class="num"><?= (int) $t['wins'] ?></td>
                            <td class="num"><?= (int) $t['losses'] ?></td>
                            <td class="num"><?= e(ltrim(number_format($t['pct'], 3), '0')) ?></td>
                            <td class="num"><?= $t['gb'] == 0 ? '—' : e(rtrim(rtrim(number_format($t['gb'], 1), '0'), '.')) ?></td>
                        <?php endif; ?>
                        <td class="small"><?= $top ? player_link((int) $top['player_id'], $top['name']) . ' <span class="muted">' . e(number_format((float) $top['ppg'], 1)) . '</span>' : '<span class="muted">n/a</span>' ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endforeach; ?>
</div>
<?php page_footer(); ?>
