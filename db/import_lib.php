<?php
// Loads NBA reference data from the CSV files in db/data into the database.
// Used by db/import.php (update NBA data only) and db/setup.php (full rebuild).
//
// Touches ONLY: seasons, teams, players, player_stats, team_stats, import_runs.
// Never touches users or anything users saved (watchlists, comparisons, notes, reports, game rounds).
//
// Files read from db/data:
//   seasons.csv                  required
//   teams.csv                    required
//   players.csv                  required
//   player_stats_<season>.csv    optional, one per season label, e.g. player_stats_2026-27.csv
//                                (the plus_minus column is optional; older files without it load with blanks)
//   team_stats_<season>.csv      optional, one per season label, e.g. team_stats_2026-27.csv
//
// Rules:
//   - Teams and players are updated in place or added; they are never deleted, because saved
//     user content points at them.
//   - A team missing from teams.csv is marked inactive (hidden from team lists and the game).
//   - A player missing from players.csv, or whose team is not an active team, becomes a free agent.
//   - Stats and standings for a season present in the files are replaced with the file's rows.
//   - Everything runs in one transaction: if anything fails, nothing changes.
//   - Every run, success or failure, is logged in import_runs.

const IMPORT_DATA_DIR = __DIR__ . '/data';

const IMPORT_COLUMNS = [
    'seasons'      => ['season_id', 'label', 'start_date', 'end_date', 'is_current'],
    'teams'        => ['team_id', 'name', 'abbreviation', 'city', 'conference', 'division', 'arena'],
    'players'      => ['player_id', 'first_name', 'last_name', 'team_id', 'jersey_number', 'position', 'height', 'weight',
                       'college', 'country', 'draft_year', 'draft_round', 'draft_number'],
    'player_stats' => ['player_id', 'games_played', 'minutes', 'ppg', 'rpg', 'apg', 'spg', 'bpg', 'tov', 'fg_pct', 'fg3_pct', 'ft_pct'],
    'team_stats'   => ['wins', 'losses'], // plus team_id or abbreviation
];

/** Read a CSV into an array of associative rows. Blank cells become null. Throws on a missing file or column. */
function import_read_csv(string $file, array $requiredColumns): array
{
    $path = IMPORT_DATA_DIR . '/' . $file;
    if (!is_readable($path)) {
        throw new RuntimeException("Missing file db/data/$file");
    }
    $fh = fopen($path, 'r');
    $header = fgetcsv($fh, 0, ',', '"', '');
    if (!$header) {
        throw new RuntimeException("db/data/$file is empty");
    }
    $header = array_map(fn($h) => trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $h)), $header); // strip Excel BOM
    $missing = array_diff($requiredColumns, $header);
    if ($missing) {
        throw new RuntimeException("db/data/$file is missing column(s): " . implode(', ', $missing));
    }
    $rows = [];
    $line = 1;
    while (($r = fgetcsv($fh, 0, ',', '"', '')) !== false) {
        $line++;
        if ($r === [null] || (count($r) === 1 && trim((string) $r[0]) === '')) {
            continue; // blank line
        }
        if (count($r) !== count($header)) {
            throw new RuntimeException("db/data/$file line $line has " . count($r) . ' values but the header has ' . count($header));
        }
        $rows[] = array_combine($header, array_map(fn($v) => trim((string) $v) === '' ? null : trim((string) $v), $r));
    }
    fclose($fh);
    return $rows;
}

/** Find per-season files like player_stats_2026-27.csv. Returns [season label => file name]. */
function import_season_files(string $prefix): array
{
    $found = [];
    foreach (glob(IMPORT_DATA_DIR . '/' . $prefix . '_*.csv') as $path) {
        if (preg_match('/^' . preg_quote($prefix, '/') . '_(\d{4}-\d{2})\.csv$/', basename($path), $m)) {
            $found[$m[1]] = basename($path);
        }
    }
    ksort($found);
    return $found;
}

/** Older databases were built before teams had an active flag; add it if needed. */
function import_ensure_schema(PDO $pdo): void
{
    $cols = array_column($pdo->query('PRAGMA table_info(teams)')->fetchAll(PDO::FETCH_ASSOC), 'name');
    if (!in_array('is_active', $cols, true)) {
        $pdo->exec('ALTER TABLE teams ADD COLUMN is_active INTEGER NOT NULL DEFAULT 1');
    }
    $cols = array_column($pdo->query('PRAGMA table_info(player_stats)')->fetchAll(PDO::FETCH_ASSOC), 'name');
    if (!in_array('plus_minus', $cols, true)) {
        $pdo->exec('ALTER TABLE player_stats ADD COLUMN plus_minus REAL');
    }
}

/**
 * Run the import. Returns a summary array. On failure, rolls back, logs a failed run and rethrows.
 */
function run_import(PDO $pdo, string $label = 'Imported NBA data from db/data CSV files.'): array
{
    $started = gmdate('Y-m-d H:i:s');
    $sum = [
        'seasons' => 0, 'teams_added' => 0, 'teams_updated' => 0, 'teams_inactive' => 0,
        'players_added' => 0, 'players_updated' => 0, 'players_to_free_agency' => 0,
        'player_stats' => 0, 'player_stats_skipped' => 0, 'team_stats' => 0, 'warnings' => [],
    ];

    try {
        import_ensure_schema($pdo);
        // Read and check every file before changing anything.
        $seasons = import_read_csv('seasons.csv', IMPORT_COLUMNS['seasons']);
        $teams = import_read_csv('teams.csv', IMPORT_COLUMNS['teams']);
        $players = import_read_csv('players.csv', IMPORT_COLUMNS['players']);
        $statFiles = import_season_files('player_stats');
        $standingFiles = import_season_files('team_stats');
        if (!$seasons || !$teams || !$players) {
            throw new RuntimeException('seasons.csv, teams.csv and players.csv must each have at least one row.');
        }

        $pdo->beginTransaction();

        // ---- Seasons: upsert by season_id ----
        $st = $pdo->prepare(
            'INSERT INTO seasons (season_id, label, start_date, end_date, is_current) VALUES (?, ?, ?, ?, ?)
             ON CONFLICT (season_id) DO UPDATE SET label = excluded.label, start_date = excluded.start_date,
                 end_date = excluded.end_date, is_current = excluded.is_current'
        );
        foreach ($seasons as $s) {
            $st->execute([$s['season_id'], $s['label'], $s['start_date'], $s['end_date'], (int) $s['is_current']]);
            $sum['seasons']++;
        }
        $seasonIds = $pdo->query('SELECT label, season_id FROM seasons')->fetchAll(PDO::FETCH_KEY_PAIR);

        // ---- Teams: upsert; teams missing from the file become inactive ----
        $existingTeams = array_flip($pdo->query('SELECT team_id FROM teams')->fetchAll(PDO::FETCH_COLUMN));
        $st = $pdo->prepare(
            'INSERT INTO teams (team_id, name, abbreviation, city, conference, division, arena, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, 1)
             ON CONFLICT (team_id) DO UPDATE SET name = excluded.name, abbreviation = excluded.abbreviation, city = excluded.city,
                 conference = excluded.conference, division = excluded.division, arena = excluded.arena, is_active = 1'
        );
        $activeTeamIds = [];
        foreach ($teams as $t) {
            $st->execute([$t['team_id'], $t['name'], $t['abbreviation'], $t['city'], $t['conference'], $t['division'], $t['arena']]);
            isset($existingTeams[$t['team_id']]) ? $sum['teams_updated']++ : $sum['teams_added']++;
            $activeTeamIds[(int) $t['team_id']] = true;
        }
        $in = implode(',', array_map('intval', array_keys($activeTeamIds)));
        $sum['teams_inactive'] = $pdo->exec("UPDATE teams SET is_active = 0 WHERE is_active = 1 AND team_id NOT IN ($in)");
        $teamByAbbr = $pdo->query('SELECT abbreviation, team_id FROM teams WHERE is_active = 1')->fetchAll(PDO::FETCH_KEY_PAIR);

        // ---- Players: upsert; anyone missing from the file, or on an unknown/inactive team, is a free agent ----
        $existingPlayers = array_flip($pdo->query('SELECT player_id FROM players')->fetchAll(PDO::FETCH_COLUMN));
        $st = $pdo->prepare(
            'INSERT INTO players (player_id, first_name, last_name, team_id, jersey_number, position, height, weight, college, country,
                                  draft_year, draft_round, draft_number)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
             ON CONFLICT (player_id) DO UPDATE SET first_name = excluded.first_name, last_name = excluded.last_name,
                 team_id = excluded.team_id, jersey_number = excluded.jersey_number, position = excluded.position,
                 height = excluded.height, weight = excluded.weight, college = excluded.college, country = excluded.country,
                 draft_year = excluded.draft_year, draft_round = excluded.draft_round, draft_number = excluded.draft_number'
        );
        $seenPlayers = [];
        foreach ($players as $p) {
            if ($p['player_id'] === null || $p['first_name'] === null || $p['last_name'] === null) {
                throw new RuntimeException('players.csv has a row missing player_id, first_name or last_name.');
            }
            $teamId = $p['team_id'] !== null && isset($activeTeamIds[(int) $p['team_id']]) ? (int) $p['team_id'] : null;
            $st->execute([$p['player_id'], $p['first_name'], $p['last_name'], $teamId, $p['jersey_number'], $p['position'],
                $p['height'], $p['weight'], $p['college'], $p['country'], $p['draft_year'], $p['draft_round'], $p['draft_number']]);
            isset($existingPlayers[$p['player_id']]) ? $sum['players_updated']++ : $sum['players_added']++;
            $seenPlayers[(int) $p['player_id']] = true;
        }
        $in = implode(',', array_map('intval', array_keys($seenPlayers)));
        $sum['players_to_free_agency'] = $pdo->exec("UPDATE players SET team_id = NULL WHERE team_id IS NOT NULL AND player_id NOT IN ($in)");
        $allPlayers = array_flip(array_map('intval', $pdo->query('SELECT player_id FROM players')->fetchAll(PDO::FETCH_COLUMN)));

        // ---- Player stats: replace each season that has a file ----
        $st = $pdo->prepare(
            'INSERT INTO player_stats (player_id, season_id, games_played, minutes, ppg, rpg, apg, spg, bpg, tov, fg_pct, fg3_pct, ft_pct, plus_minus)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ($statFiles as $season => $file) {
            if (!isset($seasonIds[$season])) {
                throw new RuntimeException("$file is for season $season, which is not in seasons.csv.");
            }
            $rows = import_read_csv($file, IMPORT_COLUMNS['player_stats']);
            $pdo->prepare('DELETE FROM player_stats WHERE season_id = ?')->execute([$seasonIds[$season]]);
            foreach ($rows as $r) {
                if (!isset($allPlayers[(int) $r['player_id']])) {
                    $sum['player_stats_skipped']++; // stats for a player not in players.csv
                    continue;
                }
                $st->execute([$r['player_id'], $seasonIds[$season], $r['games_played'], $r['minutes'], $r['ppg'], $r['rpg'], $r['apg'],
                    $r['spg'], $r['bpg'], $r['tov'], $r['fg_pct'], $r['fg3_pct'], $r['ft_pct'], $r['plus_minus'] ?? null]);
                $sum['player_stats']++;
            }
        }
        if ($sum['player_stats_skipped']) {
            $sum['warnings'][] = $sum['player_stats_skipped'] . ' stat rows skipped because the player is not in players.csv.';
        }

        // ---- Team standings: replace each season that has a file. Rows can use team_id or abbreviation. ----
        $st = $pdo->prepare('INSERT INTO team_stats (team_id, season_id, wins, losses) VALUES (?, ?, ?, ?)');
        foreach ($standingFiles as $season => $file) {
            if (!isset($seasonIds[$season])) {
                throw new RuntimeException("$file is for season $season, which is not in seasons.csv.");
            }
            $rows = import_read_csv($file, IMPORT_COLUMNS['team_stats']);
            $pdo->prepare('DELETE FROM team_stats WHERE season_id = ?')->execute([$seasonIds[$season]]);
            foreach ($rows as $r) {
                $teamId = isset($r['team_id']) ? (int) $r['team_id'] : ($teamByAbbr[$r['abbreviation'] ?? ''] ?? null);
                if (!$teamId || !isset($activeTeamIds[$teamId])) {
                    throw new RuntimeException("$file has a team that is not in teams.csv: " . ($r['team_id'] ?? $r['abbreviation'] ?? '?'));
                }
                $st->execute([$teamId, $seasonIds[$season], (int) $r['wins'], (int) $r['losses']]);
                $sum['team_stats']++;
            }
        }

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        // Log the failure; existing data is unchanged.
        try {
            $pdo->prepare("INSERT INTO import_runs (started_at, finished_at, status, rows_updated, message) VALUES (?, ?, 'failed', 0, ?)")
                ->execute([$started, gmdate('Y-m-d H:i:s'), 'Import failed; existing data kept. ' . $e->getMessage()]);
        } catch (Throwable $ignored) {
            // the import_runs table itself may not exist yet
        }
        throw $e;
    }

    $rows = $sum['seasons'] + $sum['teams_added'] + $sum['teams_updated'] + $sum['players_added'] + $sum['players_updated']
          + $sum['player_stats'] + $sum['team_stats'];
    $message = $label . sprintf(' %d players (%d new), %d stat lines, %d standings rows, %d moved to free agency, %d teams inactive.',
        $sum['players_added'] + $sum['players_updated'], $sum['players_added'], $sum['player_stats'], $sum['team_stats'],
        $sum['players_to_free_agency'], $sum['teams_inactive']);
    $pdo->prepare("INSERT INTO import_runs (started_at, finished_at, status, rows_updated, message) VALUES (?, ?, 'success', ?, ?)")
        ->execute([$started, gmdate('Y-m-d H:i:s'), $rows, $message]);
    $sum['rows'] = $rows;
    return $sum;
}
