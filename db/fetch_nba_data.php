<?php
// Downloads current NBA data from stats.nba.com and writes CSV files in the same format as db/data:
//   players.csv, player_stats_<season>.csv, team_stats_<season>.csv
// Then load them with:  php db/import.php
//
// IMPORTANT: run this on your own computer, not in Codespaces. stats.nba.com does not answer
// requests from cloud servers (Codespaces runs on Azure), so the request just times out there.
//
// Usage:
//   php fetch_nba_data.php                      season 2026-27, writes to db/data if found, else ./nba-data
//   php fetch_nba_data.php --season=2026-27 --out=some/folder
//
// Based on the original DB/import-players.php. teams.csv and seasons.csv are maintained by hand
// (arena, conference and division are not in these endpoints), so this script does not write them.
// Be polite to NBA.com: this makes 3 requests with a pause between them. Don't run it in a tight loop.

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Run this script from the command line.');
}

// For testing against a local copy of the API; normally unset.
$base = rtrim(getenv('NBA_STATS_BASE') ?: 'https://stats.nba.com', '/');

$opts = getopt('', ['season::', 'out::']);
$season = $opts['season'] ?? '2026-27';
if (!preg_match('/^\d{4}-\d{2}$/', $season)) {
    exit("Season must look like 2026-27\n");
}
$out = $opts['out'] ?? (is_dir(__DIR__ . '/data') ? __DIR__ . '/data' : getcwd() . '/nba-data');
if (!is_dir($out) && !mkdir($out, 0777, true)) {
    exit("Could not create output folder $out\n");
}

/** Get one stats.nba.com endpoint and return its first result table as associative rows. */
function nba_get(string $url): array
{
    if (stripos($url, 'https://') === 0 && !extension_loaded('openssl')) {
        exit("PHP's openssl extension is not enabled, so it cannot make https requests.\n"
            . "Enable it in php.ini (remove the ; before extension=openssl and extension_dir = \"ext\"), then try again.\n");
    }
    // NBA.com only answers requests that look like they came from a browser on nba.com.
    $context = stream_context_create(['http' => [
        'method'        => 'GET',
        'timeout'       => 60,
        'ignore_errors' => true,
        'header'        => "User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0 Safari/537.36\r\n"
            . "Referer: https://www.nba.com/\r\n"
            . "Origin: https://www.nba.com\r\n"
            . "Accept: application/json, text/plain, */*\r\n"
            . "Accept-Language: en-US,en;q=0.9\r\n"
            . "x-nba-stats-origin: stats\r\n"
            . "x-nba-stats-token: true\r\n"
            . "Connection: close\r\n",
    ]]);
    echo "  GET " . strtok($url, '?') . " ... ";
    $started = microtime(true);
    $body = @file_get_contents($url, false, $context);
    if ($body === false) {
        $err = error_get_last()['message'] ?? 'no error message';
        exit(sprintf("\nCould not reach stats.nba.com after %.0f seconds.\nPHP said: %s\n"
            . "If it waited about 60 seconds, NBA.com is ignoring this network (cloud servers and some campus networks are blocked).\n",
            microtime(true) - $started, $err));
    }
    // PHP 8.4+ replaces $http_response_header with http_get_last_response_headers()
    $responseHeaders = function_exists('http_get_last_response_headers') ? (http_get_last_response_headers() ?? []) : ($http_response_header ?? []);
    $status = $responseHeaders[0] ?? '';
    if (strpos($status, '200') === false) {
        exit("\nstats.nba.com answered: $status\n");
    }
    $data = json_decode($body, true);
    if (!isset($data['resultSets'][0]['headers'], $data['resultSets'][0]['rowSet'])) {
        exit("\nUnexpected response format from " . strtok($url, '?') . "\n");
    }
    $headers = $data['resultSets'][0]['headers'];
    $rows = [];
    foreach ($data['resultSets'][0]['rowSet'] as $r) {
        $rows[] = array_combine($headers, $r);
    }
    echo count($rows) . " rows\n";
    sleep(2); // pause between requests
    return $rows;
}

/** Stop with a clear message if NBA.com renamed a field this script relies on. */
function require_fields(array $rows, array $fields, string $what): void
{
    $missing = $rows ? array_diff($fields, array_keys($rows[0])) : $fields;
    if ($missing) {
        exit("NBA.com $what data is missing field(s): " . implode(', ', $missing) . ". The API may have changed.\n");
    }
}

/** Write rows to a CSV atomically (temp file, then rename), so a failure never leaves a half-written file. */
function write_csv(string $path, array $header, array $rows): void
{
    $tmp = $path . '.tmp';
    $fh = fopen($tmp, 'w');
    fputcsv($fh, $header, ',', '"', '');
    foreach ($rows as $r) {
        fputcsv($fh, $r, ',', '"', '');
    }
    fclose($fh);
    rename($tmp, $path);
    echo "  Wrote " . count($rows) . " rows to $path\n";
}

echo "Fetching $season data from stats.nba.com\n";

// 1. Players: name, team, jersey, position, height, weight, college, country, draft
$players = nba_get($base . '/stats/playerindex?LeagueID=00&Historical=0&Season=' . $season);
require_fields($players, ['PERSON_ID', 'PLAYER_FIRST_NAME', 'PLAYER_LAST_NAME', 'TEAM_ID', 'TEAM_ABBREVIATION', 'JERSEY_NUMBER',
    'POSITION', 'HEIGHT', 'WEIGHT', 'COLLEGE', 'COUNTRY', 'DRAFT_YEAR', 'DRAFT_ROUND', 'DRAFT_NUMBER'], 'player');

// 2. Per-game stats for everyone who has played this season
$stats = nba_get($base . '/stats/leaguedashplayerstats'
    . '?Season=' . $season
    . '&SeasonType=Regular+Season&PerMode=PerGame&MeasureType=Base&LeagueID=00'
    . '&LastNGames=0&Month=0&OpponentTeamID=0&PaceAdjust=N&Period=0&PlusMinus=N&Rank=N'
    . '&DateFrom=&DateTo=&Conference=&Division=&GameScope=&GameSegment=&Location=&Outcome='
    . '&PORound=0&PlayerExperience=&PlayerPosition=&SeasonSegment=&ShotClockRange='
    . '&StarterBench=&TeamID=0&TwoWay=0&VsConference=&VsDivision=');
require_fields($stats, ['PLAYER_ID', 'GP', 'MIN', 'PTS', 'REB', 'AST', 'STL', 'BLK', 'TOV', 'FG_PCT', 'FG3_PCT', 'FT_PCT'], 'stats');
// Plus/minus is optional: if NBA.com stops sending it, the column is left blank instead of failing.
$hasPlusMinus = $stats && array_key_exists('PLUS_MINUS', $stats[0]);
if (!$hasPlusMinus) {
    echo "  Warning: NBA.com did not send PLUS_MINUS; the plus_minus column will be blank.\n";
}

// 3. Standings (wins and losses)
$standings = nba_get($base . '/stats/leaguestandingsv3?LeagueID=00&SeasonType=Regular+Season&Season=' . $season);
require_fields($standings, ['TeamID', 'WINS', 'LOSSES'], 'standings');

// Sanity checks before overwriting anything
if (count($players) < 300 || count($standings) < 30) {
    exit('Got ' . count($players) . ' players and ' . count($standings) . " teams; that looks incomplete, so no files were written.\n");
}

$blank = fn($v) => ($v === null || $v === '' || $v === 'Undrafted') ? '' : $v;

// players.csv: same columns as db/data/players.csv. Team id 0 means no team, so it is left blank.
$playerRows = [];
$abbrByTeamId = [];
foreach ($players as $p) {
    $teamId = (int) $p['TEAM_ID'];
    if ($teamId) {
        $abbrByTeamId[$teamId] = $p['TEAM_ABBREVIATION'];
    }
    $playerRows[] = [$p['PERSON_ID'], $p['PLAYER_FIRST_NAME'], $p['PLAYER_LAST_NAME'], $teamId ?: '', $blank($p['JERSEY_NUMBER']),
        $blank($p['POSITION']), $blank($p['HEIGHT']), $blank($p['WEIGHT']), $blank($p['COLLEGE']), $blank($p['COUNTRY']),
        $blank($p['DRAFT_YEAR']), $blank($p['DRAFT_ROUND']), $blank($p['DRAFT_NUMBER'])];
}

// player_stats_<season>.csv: same columns as db/data/player_stats_2026-27.csv
$statRows = [];
foreach ($stats as $s) {
    $statRows[] = [$s['PLAYER_ID'], $s['GP'], $s['MIN'], $s['PTS'], $s['REB'], $s['AST'], $s['STL'], $s['BLK'], $s['TOV'],
        $s['FG_PCT'], $s['FG3_PCT'], $s['FT_PCT'], $hasPlusMinus ? $s['PLUS_MINUS'] : ''];
}

// team_stats_<season>.csv: same columns as db/data/team_stats_2026-27.csv (abbreviation, wins, losses)
$standingRows = [];
foreach ($standings as $t) {
    $abbr = $abbrByTeamId[(int) $t['TeamID']] ?? null;
    if (!$abbr) {
        exit("No players found for team id {$t['TeamID']}, so its abbreviation is unknown. No files were written.\n");
    }
    $standingRows[] = [$abbr, $t['WINS'], $t['LOSSES']];
}
usort($standingRows, fn($a, $b) => [$b[1], $a[2]] <=> [$a[1], $b[2]]); // best record first

write_csv("$out/players.csv", ['player_id', 'first_name', 'last_name', 'team_id', 'jersey_number', 'position', 'height', 'weight',
    'college', 'country', 'draft_year', 'draft_round', 'draft_number'], $playerRows);
write_csv("$out/player_stats_$season.csv", ['player_id', 'games_played', 'minutes', 'ppg', 'rpg', 'apg', 'spg', 'bpg', 'tov',
    'fg_pct', 'fg3_pct', 'ft_pct', 'plus_minus'], $statRows);
write_csv("$out/team_stats_$season.csv", ['abbreviation', 'wins', 'losses'], $standingRows);

echo "\nDone. Put these files in db/data (if they are not there already), then run:  php db/import.php\n";
