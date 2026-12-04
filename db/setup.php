<?php
// Rebuilds db/nba.db from scratch: schema, NBA reference data (CSV files in db/data) and demo user content.
// Run from the project root:  php db/setup.php
// WARNING: this deletes all existing users, watchlists, comparisons, notes, reports and game rounds.

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Run this script from the command line.');
}

define('APP_ROOT', dirname(__DIR__));
date_default_timezone_set('America/Denver');
$dbFile = __DIR__ . '/nba.db';
if (file_exists($dbFile)) {
    unlink($dbFile);
}
require_once APP_ROOT . '/db/connection.php';
require_once APP_ROOT . '/helper/functions.php';
require_once APP_ROOT . '/helper/stats.php';
require_once APP_ROOT . '/helper/game.php';

$pdo = db();
$pdo->exec(file_get_contents(__DIR__ . '/schema.sql'));
mt_srand(6465); // same demo data on every run

function read_csv(string $file): array
{
    $rows = array_map('str_getcsv', file(__DIR__ . '/data/' . $file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES));
    $head = array_shift($rows);
    return array_map(fn($r) => array_combine($head, array_map(fn($v) => $v === '' ? null : $v, $r)), $rows);
}

function insert_rows(PDO $pdo, string $table, array $rows): int
{
    if (!$rows) {
        return 0;
    }
    $cols = array_keys($rows[0]);
    $st = $pdo->prepare("INSERT INTO $table (" . implode(',', $cols) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')');
    foreach ($rows as $r) {
        $st->execute(array_values($r));
    }
    return count($rows);
}

function ago(int $maxDays): string
{
    return gmdate('Y-m-d H:i:s', time() - mt_rand(3600, $maxDays * 86400));
}

$pdo->beginTransaction();

// ---------- Reference data (the "import") ----------
$started = gmdate('Y-m-d H:i:s');
$count = 0;
$count += insert_rows($pdo, 'teams', read_csv('teams.csv'));
$count += insert_rows($pdo, 'seasons', [
    ['season_id' => 1, 'label' => '2024-25', 'start_date' => '2024-10-22', 'end_date' => '2025-04-13', 'is_current' => 0],
    ['season_id' => 2, 'label' => '2025-26', 'start_date' => '2025-10-21', 'end_date' => '2026-04-12', 'is_current' => 0],
    ['season_id' => 3, 'label' => '2026-27', 'start_date' => '2026-10-20', 'end_date' => '2027-04-11', 'is_current' => 1],
]);
$count += insert_rows($pdo, 'players', read_csv('players.csv'));
$stats = array_map(fn($r) => ['season_id' => 3] + $r, read_csv('player_stats_2026-27.csv'));
$count += insert_rows($pdo, 'player_stats', $stats);
$teamIds = $pdo->query('SELECT abbreviation, team_id FROM teams')->fetchAll(PDO::FETCH_KEY_PAIR);
$teamStats = array_map(fn($r) => ['team_id' => $teamIds[$r['abbreviation']], 'season_id' => 3, 'wins' => $r['wins'], 'losses' => $r['losses']], read_csv('team_stats_2026-27.csv'));
$count += insert_rows($pdo, 'team_stats', $teamStats);

$runs = [
    ['2026-11-13 09:00:00', 'success', 512, 'Players and per-game stats refreshed from NBA.com.'],
    ['2026-11-20 09:00:00', 'failed', 0, 'NBA.com request timed out; existing data kept.'],
    ['2026-11-20 09:30:00', 'success', 518, 'Retry succeeded.'],
    ['2026-11-27 09:00:00', 'success', 1015, 'Players, per-game stats and standings refreshed.'],
];
$st = $pdo->prepare('INSERT INTO import_runs (started_at, finished_at, status, rows_updated, message) VALUES (?, ?, ?, ?, ?)');
foreach ($runs as [$t, $status, $rows, $msg]) {
    $st->execute([$t, date('Y-m-d H:i:s', strtotime($t) + 240), $status, $rows, $msg]);
}
$st->execute([$started, gmdate('Y-m-d H:i:s'), 'success', $count, 'Database rebuilt by db/setup.php from db/data CSV files.']);

// ---------- Users ----------
$admins = ['admin', 'commissioner'];
$users = ['hoopsfan23', 'statgeek', 'fantasy_guru', 'courtvision', 'buckets_bri', 'dimes_dan', 'glassclean', 'rim_protector',
    'nightly_dub', 'boxscore_bea', 'pickandroll', 'fastbreak_fin', 'corner_three', 'sixth_man', 'triple_dbl', 'zone_defense',
    'paint_beast', 'clutch_kay'];
$userIds = [];
$st = $pdo->prepare('INSERT INTO users (username, password_hash, role, is_active, created_at, last_login_at) VALUES (?, ?, ?, ?, ?, ?)');
foreach ($admins as $u) {
    $st->execute([$u, password_hash('AdminPass123', PASSWORD_DEFAULT), 'admin', 1, ago(60), ago(3)]);
}
foreach ($users as $i => $u) {
    $active = $i === count($users) - 1 ? 0 : 1; // one deactivated account to demo admin tools
    $st->execute([$u, password_hash('Password123', PASSWORD_DEFAULT), 'user', $active, ago(50), ago(10)]);
    $userIds[] = (int) $pdo->lastInsertId();
}
$activeUsers = array_slice($userIds, 0, -1);

// Players with current stats, best first, so demo content features real rotation players.
$good = $pdo->query('SELECT p.player_id, p.team_id, p.first_name || \' \' || p.last_name AS name FROM players p JOIN player_stats s USING (player_id)
                     WHERE s.games_played >= 5 ORDER BY s.ppg DESC LIMIT 200')->fetchAll();
function pick_players(array $pool, int $n): array
{
    $keys = (array) array_rand($pool, $n);
    return array_map(fn($k) => (int) $pool[$k]['player_id'], $keys);
}

// ---------- Watchlists ----------
$wlNames = ['Fantasy Keepers', 'Trade Targets', 'Rookies to Watch', 'All-Star Ballot', 'Sleepers', 'Breakout Candidates',
    'Bench Scoring', 'Rim Protectors', 'Three-Point Specialists', 'MVP Race', 'Defensive Anchors', 'Waiver Wire Adds',
    'Playmakers', 'Glass Cleaners', 'Contract Year Players', 'Injury Returns', 'Hometown Heroes', 'Dynasty Core',
    'Must-Watch Players', 'Second-Year Leaps', 'Veteran Leaders', 'Sixth Man Race'];
$wl = $pdo->prepare('INSERT INTO watchlists (user_id, name, description, created_at, updated_at) VALUES (?, ?, ?, ?, ?)');
$wlp = $pdo->prepare('INSERT INTO watchlist_players (watchlist_id, player_id) VALUES (?, ?)');
foreach ($wlNames as $i => $name) {
    $created = ago(40);
    $wl->execute([$activeUsers[$i % count($activeUsers)], $name, "Players I'm tracking for " . strtolower($name) . '.', $created, $created]);
    $id = (int) $pdo->lastInsertId();
    foreach (pick_players($good, mt_rand(3, 6)) as $pid) {
        $wlp->execute([$id, $pid]);
    }
}

// ---------- Comparisons ----------
$cmpTitles = ['MVP Candidates Head-to-Head', 'Best Point Guards', 'Big Man Battle', 'Rookie Showdown', 'Wing Scorers',
    'Defensive Player of the Year Race', 'Sixth Man Debate', 'Fantasy Draft Tiebreaker', 'Shooting Splits', 'Playmaking Duel',
    'Rebounding Kings', 'Two-Way Wings', 'Trade Deadline Targets', 'Old Guard vs New', 'Rim Protection', 'Scoring Title Race',
    'Free Throw Masters', 'Floor Generals', 'Glass and Blocks', 'Efficiency Check'];
$measureSets = [['ppg', 'rpg', 'apg'], ['ppg', 'fg_pct', 'fg3_pct', 'ft_pct'], ['rpg', 'bpg', 'spg'], ['apg', 'tov', 'minutes'], ['ppg', 'apg', 'spg', 'games_played']];
$c = $pdo->prepare('INSERT INTO comparisons (user_id, season_id, title, created_at, updated_at) VALUES (?, ?, ?, ?, ?)');
$cp = $pdo->prepare('INSERT INTO comparison_players (comparison_id, player_id) VALUES (?, ?)');
$cm = $pdo->prepare('INSERT INTO comparison_measures (comparison_id, measure_code) VALUES (?, ?)');
foreach ($cmpTitles as $i => $title) {
    $created = ago(35);
    $c->execute([$activeUsers[($i * 3) % count($activeUsers)], $i % 7 === 6 ? 2 : 3, $title, $created, $created]);
    $id = (int) $pdo->lastInsertId();
    foreach (pick_players(array_slice($good, 0, 80), mt_rand(2, 4)) as $pid) {
        $cp->execute([$id, $pid]);
    }
    foreach ($measureSets[$i % count($measureSets)] as $m) {
        $cm->execute([$id, $m]);
    }
}

// ---------- Scouting notes ----------
$noteText = [
    'Strength' => ['Elite at creating separation off the dribble.', 'Consistently wins the rebounding battle on both ends.', 'Reads help defense early and finds the open shooter.'],
    'Weakness' => ['Struggles to finish through contact at the rim.', 'Turnover-prone when trapped in the pick-and-roll.', 'Gets lost off the ball on defense.'],
    'Trend'    => ['Usage and scoring are up over the last two weeks.', 'Three-point volume climbing; shot selection improving.', 'Minutes trending down as the rotation tightens.'],
    'Injury'   => ['Listed day-to-day; monitor before setting lineups.', 'Returned from a minutes restriction and looks healthy.', 'Played through a sore ankle and lost some burst.'],
    'Matchup'  => ['Thrives against switching defenses.', 'Has trouble with long, physical defenders.', 'Feasts against drop coverage.'],
    'Fantasy'  => ['Strong buy-low candidate this week.', 'Sell high while the shooting is hot.', 'Safe weekly floor in points leagues.'],
    'Other'    => ['Worth watching in clutch minutes.', 'Leadership and communication stand out on film.', 'Role could grow after the trade deadline.'],
];
$n = $pdo->prepare('INSERT INTO scouting_notes (user_id, player_id, team_id, title, category, rating, body, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
$teamList = array_values($teamIds);
for ($i = 0; $i < 26; $i++) {
    $cat = NOTE_CATEGORIES[$i % count(NOTE_CATEGORIES)];
    $body = $noteText[$cat][mt_rand(0, 2)] . ' ' . $noteText[$cat][mt_rand(0, 2)];
    $created = ago(30);
    if ($i % 4 === 3) {
        $tid = (int) $teamList[array_rand($teamList)];
        $n->execute([$activeUsers[$i % count($activeUsers)], null, $tid, "$cat: team outlook", $cat, mt_rand(1, 5), $body, $created, $created]);
    } else {
        $p = $good[mt_rand(0, 120)];
        $n->execute([$activeUsers[$i % count($activeUsers)], $p['player_id'], null, "$cat: {$p['name']}", $cat, mt_rand(1, 5), $body, $created, $created]);
    }
}

// ---------- Report definitions ----------
$reportDefs = [
    ['League Scoring Leaders', 'league', null, 'ppg', ['ppg', 'fg_pct', 'minutes', 'games_played'], 10],
    ['Top Rebounders', 'league', null, 'rpg', ['rpg', 'bpg', 'minutes'], 15],
    ['Assist Leaders', 'league', null, 'apg', ['apg', 'tov', 'ppg'], 15],
    ['Centers by Blocks', 'position', 'C', 'bpg', ['bpg', 'rpg', 'fg_pct'], 15],
    ['Guards by Steals', 'position', 'G', 'spg', ['spg', 'apg', 'ppg'], 20],
    ['Forwards Scoring', 'position', 'F', 'ppg', ['ppg', 'rpg', 'fg3_pct'], 20],
    ['Best Free Throw Shooters', 'league', null, 'ft_pct', ['ft_pct', 'ppg', 'games_played'], 20],
    ['Three-Point Snipers', 'league', null, 'fg3_pct', ['fg3_pct', 'ppg', 'minutes'], 20],
    ['Lakers Roster', 'team', 'LAL', 'ppg', ['ppg', 'rpg', 'apg', 'minutes'], 25],
    ['Celtics Roster', 'team', 'BOS', 'ppg', ['ppg', 'rpg', 'apg', 'fg_pct'], 25],
    ['Thunder Depth Chart', 'team', 'OKC', 'minutes', ['minutes', 'ppg', 'rpg', 'apg'], 25],
    ['Spurs Efficiency', 'team', 'SAS', 'fg_pct', ['fg_pct', 'fg3_pct', 'ft_pct'], 25],
    ['Nuggets Playmaking', 'team', 'DEN', 'apg', ['apg', 'tov', 'ppg'], 25],
    ['Low Turnover Guards', 'position', 'G', 'tov', ['tov', 'apg', 'minutes'], 15],
    ['Ironmen (Games Played)', 'league', null, 'games_played', ['games_played', 'minutes', 'ppg'], 25],
    ['Knicks Scoring', 'team', 'NYK', 'ppg', ['ppg', 'fg_pct', 'fg3_pct'], 25],
    ['Rockets Rebounding', 'team', 'HOU', 'rpg', ['rpg', 'bpg', 'minutes'], 25],
    ['Stocks Leaders (Steals)', 'league', null, 'spg', ['spg', 'bpg', 'minutes'], 15],
    ['Warriors Shooting', 'team', 'GSW', 'fg3_pct', ['fg3_pct', 'ppg', 'minutes'], 25],
    ['Forwards Rebounding', 'position', 'F', 'rpg', ['rpg', 'ppg', 'bpg'], 20],
];
$r = $pdo->prepare('INSERT INTO reports (user_id, season_id, name, scope_type, scope_value, sort_measure, sort_dir, min_games, row_limit, created_at, updated_at)
                    VALUES (?, 3, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
$rc = $pdo->prepare('INSERT INTO report_columns (report_id, measure_code, sort_order) VALUES (?, ?, ?)');
foreach ($reportDefs as $i => [$name, $scope, $value, $sort, $cols, $limit]) {
    $created = ago(30);
    $scopeValue = $scope === 'team' ? (string) $teamIds[$value] : $value;
    $r->execute([$activeUsers[($i * 5) % count($activeUsers)], $name, $scope, $scopeValue, $sort, $sort === 'tov' ? 'asc' : 'desc',
        in_array($sort, ['fg_pct', 'fg3_pct', 'ft_pct'], true) ? 10 : 5, $limit, $created, $created]);
    $id = (int) $pdo->lastInsertId();
    foreach ($cols as $k => $m) {
        $rc->execute([$id, $m, $k]);
    }
}
// One watchlist-scoped report, pointing at the first user's first watchlist.
$wlId = (int) $pdo->query('SELECT watchlist_id FROM watchlists WHERE user_id = ' . $activeUsers[0] . ' ORDER BY watchlist_id LIMIT 1')->fetchColumn();
$r->execute([$activeUsers[0], 'My Fantasy Keepers Report', 'watchlist', (string) $wlId, 'ppg', 'desc', 0, 25, ago(20), ago(5)]);
$id = (int) $pdo->lastInsertId();
foreach (['ppg', 'rpg', 'apg', 'spg', 'bpg'] as $k => $m) {
    $rc->execute([$id, $m, $k]);
}

// ---------- Starting Five Challenge rounds (played by simulated users) ----------
$diffs = array_keys(GAME_DIFFICULTY);
$upd = $pdo->prepare('UPDATE game_rounds SET total_ppg = ?, total_rpg = ?, total_apg = ?, attempts = ?, status = ?, created_at = ?, completed_at = ? WHERE round_id = ?');
$rp = $pdo->prepare('INSERT INTO round_players (round_id, player_id) VALUES (?, ?)');
for ($i = 0; $i < 30; $i++) {
    $roundId = start_round($activeUsers[$i % count($activeUsers)], $diffs[$i % 3]);
    $round = $pdo->query("SELECT * FROM game_rounds WHERE round_id = $roundId")->fetch();
    $roster = game_roster((int) $round['team_id'], (int) $round['season_id']);
    // The simulated player tries the top scorers first, then a random valid lineup.
    $best = null;
    $attempts = 0;
    $tries = [array_slice($roster, 0, 5)];
    for ($k = 0; $k < 2; $k++) {
        shuffle($roster);
        $tries[] = array_slice($roster, 0, 5);
    }
    foreach ($tries as $lineup) {
        $attempts++;
        $best = $lineup;
        if (evaluate_lineup($round, $lineup)['won']) {
            break;
        }
    }
    $res = evaluate_lineup($round, $best);
    $created = ago(25);
    $upd->execute([$res['totals']['ppg'], $res['totals']['rpg'], $res['totals']['apg'], $attempts, $res['won'] ? 'won' : 'lost', $created, $created, $roundId]);
    foreach ($best as $p) {
        $rp->execute([$roundId, $p['player_id']]);
    }
}

$pdo->commit();

foreach ($pdo->query("SELECT name FROM sqlite_master WHERE type = 'table' ORDER BY name")->fetchAll(PDO::FETCH_COLUMN) as $t) {
    printf("%-22s %5d rows\n", $t, $pdo->query("SELECT COUNT(*) FROM $t")->fetchColumn());
}
echo "\nDemo logins: admin / AdminPass123 (admin), hoopsfan23 / Password123 (user)\n";
