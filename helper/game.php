<?php
// Starting Five Challenge: five random teams are dealt, one revealed per pick. From each team the user
// picks one player and places him in an open slot (G, G, F, F, C). Hit the PPG, RPG and APG targets to win.

const GAME_MIN_GAMES = 3; // ignore players with very few games
const GAME_SLOTS = ['G1' => 'G', 'G2' => 'G', 'F1' => 'F', 'F2' => 'F', 'C' => 'C'];
const GAME_STATS = ['ppg', 'rpg', 'apg'];
const GAME_DIFFICULTY = [
    // Targets are this share of the best lineup the dealt teams can produce.
    // Tuned by simulating hundreds of rounds with simulate_round(): the simulated player wins about
    // 85% / 65% / 40%; a typical person, who can't plan as precisely, should win roughly 70% / 40% / 15%.
    'easy'   => ['factor' => 0.80, 'label' => 'Easy'],
    'medium' => ['factor' => 0.88, 'label' => 'Medium'],
    'hard'   => ['factor' => 0.95, 'label' => 'Hard'],
];

/** Slot label for display: G1 → "G". */
function slot_type(string $slot): string
{
    return GAME_SLOTS[$slot];
}

/** Can a player with this position (e.g. "G-F") fill a slot of this type ("G", "F" or "C")? */
function player_fits(?string $position, string $slotType): bool
{
    return in_array($slotType, explode('-', (string) $position), true);
}

/** Eligible players on a team for a season (players JOIN player_stats), best scorers first. */
function game_team_pool(int $teamId, int $seasonId): array
{
    static $cache = [];
    $key = "$teamId-$seasonId";
    if (!isset($cache[$key])) {
        $st = db()->prepare(
            "SELECT p.player_id, p.first_name || ' ' || p.last_name AS name, p.position, p.team_id,
                    s.games_played, s.ppg, s.rpg, s.apg
             FROM players p
             JOIN player_stats s ON s.player_id = p.player_id AND s.season_id = :season
             WHERE p.team_id = :team AND s.games_played >= :min AND p.position IS NOT NULL
             ORDER BY s.ppg DESC"
        );
        $st->execute([':season' => $seasonId, ':team' => $teamId, ':min' => GAME_MIN_GAMES]);
        $cache[$key] = $st->fetchAll();
    }
    return $cache[$key];
}

/** How valuable a player is overall; used to find the best lineup. */
function game_player_score(array $p): float
{
    return (float) $p['ppg'] + 1.5 * (float) $p['rpg'] + 2 * (float) $p['apg'];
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

/** All distinct orders of the slot types G, G, F, F, C (30 of them). */
function slot_orders(): array
{
    static $orders = null;
    if ($orders === null) {
        $orders = [];
        $permute = function (array $left, array $done) use (&$permute, &$orders) {
            if (!$left) {
                $orders[implode('', $done)] = $done;
                return;
            }
            foreach (array_unique($left) as $i => $type) {
                $rest = $left;
                unset($rest[array_search($type, $rest, true)]);
                $permute(array_values($rest), array_merge($done, [$type]));
            }
        };
        $permute(['G', 'G', 'F', 'F', 'C'], []);
        $orders = array_values($orders);
    }
    return $orders;
}

/**
 * The best lineup the dealt teams can produce: one player per pick, each in a slot he fits,
 * no player twice. $pools is [pick_no => eligible players of that pick's team].
 * Returns [pick_no => ['player' => row, 'type' => 'G'|'F'|'C']] or null if no valid lineup exists.
 */
function best_lineup(array $pools): ?array
{
    $best = null;
    $bestScore = -1;
    foreach (slot_orders() as $order) {
        // Top 4 candidates per pick for this slot order keeps the search small but effectively exact.
        $cands = [];
        foreach (array_values($pools) as $i => $pool) {
            $fit = array_values(array_filter($pool, fn($p) => player_fits($p['position'], $order[$i])));
            usort($fit, fn($a, $b) => game_player_score($b) <=> game_player_score($a));
            if (!$fit) {
                continue 2;
            }
            $cands[$i] = array_slice($fit, 0, 4);
        }
        $search = function (int $i, array $chosen, float $score) use (&$search, $cands, $order, &$best, &$bestScore) {
            if ($i === 5) {
                if ($score > $bestScore) {
                    $bestScore = $score;
                    $best = array_map(fn($p, $type) => ['player' => $p, 'type' => $type], $chosen, $order);
                }
                return;
            }
            foreach ($cands[$i] as $p) {
                if (!in_array($p['player_id'], array_column($chosen, 'player_id'), true)) {
                    $search($i + 1, array_merge($chosen, [$p]), $score + game_player_score($p));
                }
            }
        };
        $search(0, [], 0.0);
    }
    return $best === null ? null : array_combine(array_keys($pools), $best);
}

/** Deal 5 random active teams (repeats allowed) that together can field a valid lineup. */
function deal_teams(int $seasonId): ?array
{
    $teamIds = array_map('intval', db()->query('SELECT team_id FROM teams WHERE is_active = 1')->fetchAll(PDO::FETCH_COLUMN));
    for ($try = 0; $try < 50 && $teamIds; $try++) {
        $dealt = [];
        for ($n = 1; $n <= 5; $n++) {
            $dealt[$n] = $teamIds[mt_rand(0, count($teamIds) - 1)];
        }
        $pools = array_map(fn($t) => game_team_pool($t, $seasonId), $dealt);
        if ($best = best_lineup($pools)) {
            return ['teams' => $dealt, 'best' => $best];
        }
    }
    return null;
}

/** Start a round: deal the teams, set targets below the best possible lineup, save everything. */
function start_round(int $userId, string $difficulty): ?int
{
    $seasonId = (int) current_season()['season_id'];
    $deal = deal_teams($seasonId);
    if (!$deal) {
        return null;
    }
    $best = lineup_totals(array_column($deal['best'], 'player'));
    $f = GAME_DIFFICULTY[$difficulty]['factor'];
    $pdo = db();
    $pdo->beginTransaction();
    $pdo->prepare('INSERT INTO game_rounds (user_id, season_id, difficulty, target_ppg, target_rpg, target_apg) VALUES (?, ?, ?, ?, ?, ?)')
        ->execute([$userId, $seasonId, $difficulty, floor($best['ppg'] * $f), floor($best['rpg'] * $f), floor($best['apg'] * $f)]);
    $roundId = (int) $pdo->lastInsertId();
    $ins = $pdo->prepare('INSERT INTO round_picks (round_id, pick_no, team_id) VALUES (?, ?, ?)');
    foreach ($deal['teams'] as $n => $teamId) {
        $ins->execute([$roundId, $n, $teamId]);
    }
    $pdo->commit();
    return $roundId;
}

/** A round's picks with team and (once picked) player details: round_picks JOIN teams LEFT JOIN players/player_stats. */
function round_picks(array $round): array
{
    $st = db()->prepare(
        "SELECT rp.pick_no, rp.team_id, rp.player_id, rp.slot, t.name AS team_name, t.abbreviation,
                p.first_name || ' ' || p.last_name AS name, p.position, s.ppg, s.rpg, s.apg
         FROM round_picks rp
         JOIN teams t ON t.team_id = rp.team_id
         LEFT JOIN players p ON p.player_id = rp.player_id
         LEFT JOIN player_stats s ON s.player_id = rp.player_id AND s.season_id = ?
         WHERE rp.round_id = ?
         ORDER BY rp.pick_no"
    );
    $st->execute([$round['season_id'], $round['round_id']]);
    $out = [];
    foreach ($st->fetchAll() as $r) {
        $out[(int) $r['pick_no']] = $r;
    }
    return $out;
}

/** The next unpicked pick number, or null when all five are done. */
function current_pick(array $picks): ?int
{
    foreach ($picks as $n => $p) {
        if ($p['player_id'] === null) {
            return $n;
        }
    }
    return null;
}

/** Slots still open, e.g. ['G2', 'F1', 'C']. */
function open_slots(array $picks): array
{
    return array_values(array_diff(array_keys(GAME_SLOTS), array_filter(array_column($picks, 'slot'))));
}

/**
 * Validate and save one pick. Returns an error message, or null on success.
 * Everything is re-checked against the database; nothing from the browser is trusted.
 */
function make_pick(array $round, int $pickNo, int $playerId, string $slot): ?string
{
    if ($round['status'] !== 'in_progress') {
        return 'This round is already over.';
    }
    $picks = round_picks($round);
    if (current_pick($picks) !== $pickNo) {
        return "That isn't the current pick. The board has been refreshed.";
    }
    if (!isset(GAME_SLOTS[$slot])) {
        return 'Choose one of the open slots.';
    }
    if (!in_array($slot, open_slots($picks), true)) {
        return 'That slot is already filled.';
    }
    $pool = game_team_pool((int) $picks[$pickNo]['team_id'], (int) $round['season_id']);
    $player = null;
    foreach ($pool as $p) {
        if ((int) $p['player_id'] === $playerId) {
            $player = $p;
        }
    }
    if (!$player) {
        return 'Pick a player from the ' . $picks[$pickNo]['team_name'] . '.';
    }
    if (!player_fits($player['position'], slot_type($slot))) {
        return $player['name'] . ' (' . $player['position'] . ') cannot play the ' . slot_type($slot) . ' slot.';
    }
    if (in_array($playerId, array_map('intval', array_filter(array_column($picks, 'player_id'))), true)) {
        return $player['name'] . ' is already in your lineup.';
    }

    db()->prepare("UPDATE round_picks SET player_id = ?, slot = ?, picked_at = datetime('now') WHERE round_id = ? AND pick_no = ? AND player_id IS NULL")
        ->execute([$playerId, $slot, $round['round_id'], $pickNo]);

    // After the fifth pick, total the lineup from the database and decide the round.
    $picks = round_picks($round);
    if (current_pick($picks) === null) {
        $result = evaluate_lineup($round, $picks);
        db()->prepare("UPDATE game_rounds SET total_ppg = ?, total_rpg = ?, total_apg = ?, status = ?, completed_at = datetime('now') WHERE round_id = ?")
            ->execute([$result['totals']['ppg'], $result['totals']['rpg'], $result['totals']['apg'], $result['won'] ? 'won' : 'lost', $round['round_id']]);
    }
    return null;
}

/** Compare a lineup's totals with the round's targets. */
function evaluate_lineup(array $round, array $players): array
{
    $totals = lineup_totals($players);
    $hits = [];
    foreach (GAME_STATS as $k) {
        $hits[$k] = $totals[$k] >= (float) $round['target_' . $k];
    }
    return ['totals' => $totals, 'hits' => $hits, 'won' => !in_array(false, $hits, true)];
}

/** End a round early as a loss. */
function give_up_round(array $round): void
{
    $totals = lineup_totals(array_filter(round_picks($round), fn($p) => $p['player_id'] !== null));
    db()->prepare("UPDATE game_rounds SET total_ppg = ?, total_rpg = ?, total_apg = ?, status = 'lost', completed_at = datetime('now')
                   WHERE round_id = ? AND status = 'in_progress'")
        ->execute([$totals['ppg'], $totals['rpg'], $totals['apg'], $round['round_id']]);
}

/**
 * A simple simulated player, used to tune difficulty and to create demo rounds:
 * at each pick, take the player who best covers what is still needed, in the slot he fits that
 * leaves the most flexibility (G/F/C slot that is scarcest last).
 */
function simulated_pick(array $round, array $picks, int $pickNo): ?array
{
    $open = open_slots($picks);
    $chosen = array_filter($picks, fn($p) => $p['player_id'] !== null);
    $totals = lineup_totals($chosen);
    $left = 5 - count($chosen);
    $taken = array_map('intval', array_column($chosen, 'player_id'));
    $best = null;
    foreach (game_team_pool((int) $picks[$pickNo]['team_id'], (int) $round['season_id']) as $p) {
        if (in_array((int) $p['player_id'], $taken, true)) {
            continue;
        }
        foreach ($open as $slot) {
            if (!player_fits($p['position'], slot_type($slot))) {
                continue;
            }
            // Must still be able to fill the remaining slots? Keep a C slot for last only if needed.
            $value = 0;
            foreach (GAME_STATS as $k) {
                $need = max(0, (float) $round['target_' . $k] - $totals[$k]);
                $value += min((float) $p[$k], $need / max(1, $left) * 1.6) / max(1, (float) $round['target_' . $k]);
            }
            $types = array_count_values(array_map('slot_type', $open));
            $value += 0.01 * ($types[slot_type($slot)] ?? 0); // prefer filling the slot type with more openings
            if ($best === null || $value > $best['value']) {
                $best = ['player_id' => (int) $p['player_id'], 'slot' => $slot, 'value' => $value];
            }
        }
    }
    return $best;
}

/**
 * If the team dealt for the current pick has nobody who fits an open slot (it can happen after
 * earlier choices), swap in a random team that does. Returns a message for the user, or null.
 */
function ensure_playable_pick(array $round): ?string
{
    if ($round['status'] !== 'in_progress') {
        return null;
    }
    $picks = round_picks($round);
    $n = current_pick($picks);
    if ($n === null) {
        return null;
    }
    $openTypes = array_unique(array_map('slot_type', open_slots($picks)));
    $taken = array_map('intval', array_filter(array_column($picks, 'player_id')));
    $playable = function (int $teamId) use ($round, $openTypes, $taken): bool {
        foreach (game_team_pool($teamId, (int) $round['season_id']) as $p) {
            foreach ($openTypes as $type) {
                if (player_fits($p['position'], $type) && !in_array((int) $p['player_id'], $taken, true)) {
                    return true;
                }
            }
        }
        return false;
    };
    if ($playable((int) $picks[$n]['team_id'])) {
        return null;
    }
    $teamIds = array_map('intval', db()->query('SELECT team_id FROM teams WHERE is_active = 1 ORDER BY RANDOM()')->fetchAll(PDO::FETCH_COLUMN));
    foreach ($teamIds as $teamId) {
        if ($playable($teamId)) {
            db()->prepare('UPDATE round_picks SET team_id = ? WHERE round_id = ? AND pick_no = ? AND player_id IS NULL')
                ->execute([$teamId, $round['round_id'], $n]);
            return 'The ' . $picks[$n]['team_name'] . ' had nobody who fits your open slots, so you got a free reroll.';
        }
    }
    return null;
}

/** Play a whole round with the simulated player. Returns true if it won. */
function simulate_round(int $roundId): bool
{
    $round = db()->query('SELECT * FROM game_rounds WHERE round_id = ' . (int) $roundId)->fetch();
    for ($i = 0; $i < 5; $i++) {
        ensure_playable_pick($round);
        $picks = round_picks($round);
        $n = current_pick($picks);
        if ($n === null) {
            break;
        }
        $pick = simulated_pick($round, $picks, $n);
        if ($pick === null || make_pick($round, $n, $pick['player_id'], $pick['slot']) !== null) {
            break;
        }
    }
    return db()->query('SELECT status FROM game_rounds WHERE round_id = ' . (int) $roundId)->fetchColumn() === 'won';
}
