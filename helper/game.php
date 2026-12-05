<?php
// Starting Five Challenge: a random team, stat targets, and five picks to hit them.

const GAME_MIN_GAMES = 3;     // ignore players with very few games
const GAME_MAX_ATTEMPTS = 3;  // tries per round
const GAME_DIFFICULTY = [
    // factor: targets are this share of a hidden strong lineup's totals.
    // pool:   the hidden lineup is drawn from this top share of all valid lineups.
    'easy'   => ['factor' => 0.85, 'pool' => 0.25, 'label' => 'Easy'],
    'medium' => ['factor' => 0.93, 'pool' => 0.08, 'label' => 'Medium'],
    'hard'   => ['factor' => 0.98, 'pool' => 0.02, 'label' => 'Hard'],
];

/** Eligible players on a team for a season, with their per-game stats (players JOIN player_stats). */
function game_roster(int $teamId, int $seasonId): array
{
    $st = db()->prepare(
        "SELECT p.player_id, p.first_name || ' ' || p.last_name AS name, p.position,
                s.games_played, s.ppg, s.rpg, s.apg
         FROM players p
         JOIN player_stats s ON s.player_id = p.player_id AND s.season_id = :season
         WHERE p.team_id = :team AND s.games_played >= :min
         ORDER BY s.ppg DESC"
    );
    $st->execute([':season' => $seasonId, ':team' => $teamId, ':min' => GAME_MIN_GAMES]);
    return $st->fetchAll();
}

/** A lineup must include a guard, a forward and a center. Dual positions (G-F, F-C) count for both. */
function lineup_positions_ok(array $players): bool
{
    $has = ['G' => false, 'F' => false, 'C' => false];
    foreach ($players as $p) {
        foreach (explode('-', (string) $p['position']) as $pos) {
            if (isset($has[$pos])) {
                $has[$pos] = true;
            }
        }
    }
    return $has['G'] && $has['F'] && $has['C'];
}

function lineup_totals(array $players): array
{
    $t = ['ppg' => 0.0, 'rpg' => 0.0, 'apg' => 0.0];
    foreach ($players as $p) {
        foreach ($t as $k => $v) {
            $t[$k] += (float) $p[$k];
        }
    }
    return array_map(fn($v) => round($v, 1), $t);
}

/** Every 5-player combination of the roster (at most a few thousand for an NBA roster). */
function five_player_combos(array $roster): array
{
    $n = count($roster);
    $out = [];
    for ($a = 0; $a < $n; $a++)
    for ($b = $a + 1; $b < $n; $b++)
    for ($c = $b + 1; $c < $n; $c++)
    for ($d = $c + 1; $d < $n; $d++)
    for ($e = $d + 1; $e < $n; $e++) {
        $out[] = [$roster[$a], $roster[$b], $roster[$c], $roster[$d], $roster[$e]];
    }
    return $out;
}

/**
 * Pick targets that are guaranteed reachable: choose a hidden valid lineup from the top of
 * all valid lineups, then set each target a little below that lineup's totals.
 */
function generate_targets(array $roster, string $difficulty): ?array
{
    if (count($roster) < 5) {
        return null;
    }
    $cfg = GAME_DIFFICULTY[$difficulty];
    $scored = [];
    foreach (five_player_combos($roster) as $combo) {
        if (!lineup_positions_ok($combo)) {
            continue;
        }
        $t = lineup_totals($combo);
        $scored[] = ['score' => $t['ppg'] + 1.5 * $t['rpg'] + 2 * $t['apg'], 'totals' => $t];
    }
    if (!$scored) {
        return null;
    }
    usort($scored, fn($x, $y) => $y['score'] <=> $x['score']);
    $poolSize = max(1, (int) floor(count($scored) * $cfg['pool']));
    $hidden = $scored[mt_rand(0, $poolSize - 1)]['totals'];
    return [
        'ppg' => floor($hidden['ppg'] * $cfg['factor']),
        'rpg' => floor($hidden['rpg'] * $cfg['factor']),
        'apg' => floor($hidden['apg'] * $cfg['factor']),
    ];
}

/** Start a new round for a user on a random team that can produce a valid lineup. */
function start_round(int $userId, string $difficulty): ?int
{
    $season = current_season();
    $teamIds = db()->query('SELECT team_id FROM teams WHERE is_active = 1 ORDER BY RANDOM()')->fetchAll(PDO::FETCH_COLUMN);
    foreach ($teamIds as $teamId) {
        $targets = generate_targets(game_roster((int) $teamId, (int) $season['season_id']), $difficulty);
        if ($targets) {
            $st = db()->prepare(
                'INSERT INTO game_rounds (user_id, team_id, season_id, difficulty, target_ppg, target_rpg, target_apg)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            );
            $st->execute([$userId, $teamId, $season['season_id'], $difficulty, $targets['ppg'], $targets['rpg'], $targets['apg']]);
            return (int) db()->lastInsertId();
        }
    }
    return null;
}

/** Check a lineup against a round's targets. */
function evaluate_lineup(array $round, array $picked): array
{
    $totals = lineup_totals($picked);
    $hits = [
        'ppg' => $totals['ppg'] >= (float) $round['target_ppg'],
        'rpg' => $totals['rpg'] >= (float) $round['target_rpg'],
        'apg' => $totals['apg'] >= (float) $round['target_apg'],
    ];
    return ['totals' => $totals, 'hits' => $hits, 'won' => !in_array(false, $hits, true)];
}
