<?php
// Pulls this season's player info and player stats from stats.nba.com and saves them in SQLite.
// Run it from your own computer: php import-player-stats.php

$season = '2026-27';

// Gets one stats.nba.com page and returns the first table as an array of rows
function getNbaData($url)
{
    // NBA.com only answers requests that look like they came from a browser on nba.com
    $options = [
        'http' => [
            'method' => 'GET',
            'header' => "User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0 Safari/537.36\r\n"
                . "Referer: https://www.nba.com/\r\n"
                . "Origin: https://www.nba.com\r\n"
                . "Accept: application/json\r\n",
            'timeout' => 30
        ]
    ];
    $context = stream_context_create($options);

    $response = file_get_contents($url, false, $context);
    if ($response === false) {
        exit("Could not reach stats.nba.com\n");
    }

    $data = json_decode($response, true);
    $headers = $data['resultSets'][0]['headers'];
    $rows = [];
    foreach ($data['resultSets'][0]['rowSet'] as $row) {
        $rows[] = array_combine($headers, $row);
    }
    return $rows;
}

// Player info: name, team, jersey, position, height, weight, college, country, draft
$players = getNbaData('https://stats.nba.com/stats/playerindex?LeagueID=00&Historical=0&Season=' . $season);

// Player stats: per game averages for everyone who has played this season
$stats = getNbaData('https://stats.nba.com/stats/leaguedashplayerstats'
    . '?Season=' . $season
    . '&SeasonType=Regular+Season&PerMode=PerGame&MeasureType=Base&LeagueID=00'
    . '&LastNGames=0&Month=0&OpponentTeamID=0&PaceAdjust=N&Period=0&PlusMinus=N&Rank=N'
    . '&DateFrom=&DateTo=&Conference=&Division=&GameScope=&GameSegment=&Location=&Outcome='
    . '&PORound=0&PlayerExperience=&PlayerPosition=&SeasonSegment=&ShotClockRange='
    . '&StarterBench=&TeamID=0&TwoWay=0&VsConference=&VsDivision=');

$pdo = new PDO('sqlite:' . __DIR__ . '/nba.db');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$pdo->exec('CREATE TABLE IF NOT EXISTS players (
    player_id INTEGER PRIMARY KEY,
    first_name TEXT NOT NULL,
    last_name TEXT NOT NULL,
    team_id INTEGER,
    team_name TEXT,
    team_abbreviation TEXT,
    jersey_number TEXT,
    position TEXT,
    height TEXT,
    weight TEXT,
    college TEXT,
    country TEXT,
    draft_year INTEGER,
    draft_round INTEGER,
    draft_number INTEGER
)');

$pdo->exec('CREATE TABLE IF NOT EXISTS player_stats (
    player_id INTEGER PRIMARY KEY,
    games_played INTEGER,
    minutes REAL,
    ppg REAL,
    rpg REAL,
    apg REAL,
    spg REAL,
    bpg REAL,
    tov REAL,
    fg_pct REAL,
    fg3_pct REAL,
    ft_pct REAL,
    FOREIGN KEY (player_id) REFERENCES players (player_id)
)');

// Clear out old data so the script can be re-run to refresh everything
$pdo->exec('DELETE FROM player_stats');
$pdo->exec('DELETE FROM players');

$sql = 'INSERT INTO players VALUES (:player_id, :first_name, :last_name, :team_id, :team_name,
    :team_abbreviation, :jersey_number, :position, :height, :weight, :college, :country,
    :draft_year, :draft_round, :draft_number)';
$stmt = $pdo->prepare($sql);

foreach ($players as $player) {
    $stmt->execute([
        ':player_id' => $player['PERSON_ID'],
        ':first_name' => $player['PLAYER_FIRST_NAME'],
        ':last_name' => $player['PLAYER_LAST_NAME'],
        ':team_id' => $player['TEAM_ID'],
        ':team_name' => $player['TEAM_CITY'] . ' ' . $player['TEAM_NAME'],
        ':team_abbreviation' => $player['TEAM_ABBREVIATION'],
        ':jersey_number' => $player['JERSEY_NUMBER'],
        ':position' => $player['POSITION'],
        ':height' => $player['HEIGHT'],
        ':weight' => $player['WEIGHT'],
        ':college' => $player['COLLEGE'],
        ':country' => $player['COUNTRY'],
        ':draft_year' => $player['DRAFT_YEAR'],
        ':draft_round' => $player['DRAFT_ROUND'],
        ':draft_number' => $player['DRAFT_NUMBER']
    ]);
}

$sql = 'INSERT INTO player_stats VALUES (:player_id, :games_played, :minutes, :ppg, :rpg,
    :apg, :spg, :bpg, :tov, :fg_pct, :fg3_pct, :ft_pct)';
$stmt = $pdo->prepare($sql);

foreach ($stats as $stat) {
    $stmt->execute([
        ':player_id' => $stat['PLAYER_ID'],
        ':games_played' => $stat['GP'],
        ':minutes' => $stat['MIN'],
        ':ppg' => $stat['PTS'],
        ':rpg' => $stat['REB'],
        ':apg' => $stat['AST'],
        ':spg' => $stat['STL'],
        ':bpg' => $stat['BLK'],
        ':tov' => $stat['TOV'],
        ':fg_pct' => $stat['FG_PCT'],
        ':fg3_pct' => $stat['FG3_PCT'],
        ':ft_pct' => $stat['FT_PCT']
    ]);
}

echo 'Saved ' . count($players) . ' players and ' . count($stats) . " stat lines to nba.db\n";
