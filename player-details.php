<?php
require_once 'DB/player-db.php';

$playerId = filter_input(INPUT_GET, 'player_id', FILTER_VALIDATE_INT);

if ($playerId === false || $playerId === null) {
    http_response_code(400);
    exit('Choose a valid player.');
}

// Player info and this season's stats (stats can be empty if he hasn't played yet)
$stmt = $pdo->prepare('SELECT players.*, player_stats.games_played, player_stats.ppg, player_stats.rpg, player_stats.apg
    FROM players
    LEFT JOIN player_stats ON players.player_id = player_stats.player_id
    WHERE players.player_id = :player_id');
$stmt->execute(['player_id' => $playerId]);
$player = $stmt->fetch();

if ($player === false) {
    http_response_code(404);
    exit('Player not found.');
}

$name = $player['first_name'] . ' ' . $player['last_name'];

require_once 'header.php';
?>

<a href="player-list.php">Back to Player Search</a>

<div class="card">
    <h2><?php echo htmlspecialchars($name, ENT_QUOTES, 'UTF-8'); ?></h2>

    <!-- NBA.com has a headshot for every player at this link, using the player ID -->
    <img src="https://cdn.nba.com/headshots/nba/latest/1040x760/<?php echo $playerId; ?>.png" alt="<?php echo htmlspecialchars($name, ENT_QUOTES, 'UTF-8'); ?>" width="260">

    <h3>Player Info</h3>
    <p><strong>Team:</strong> <?php echo htmlspecialchars($player['team_name'] ?? '', ENT_QUOTES, 'UTF-8'); ?></p>
    <p><strong>Jersey:</strong> <?php echo htmlspecialchars($player['jersey_number'] ?? '', ENT_QUOTES, 'UTF-8'); ?></p>
    <p><strong>Position:</strong> <?php echo htmlspecialchars($player['position'] ?? '', ENT_QUOTES, 'UTF-8'); ?></p>
    <p><strong>Height:</strong> <?php echo htmlspecialchars($player['height'] ?? '', ENT_QUOTES, 'UTF-8'); ?></p>
    <p><strong>Weight:</strong> <?php echo htmlspecialchars($player['weight'] ?? '', ENT_QUOTES, 'UTF-8'); ?> lbs</p>
    <p><strong>College:</strong> <?php echo htmlspecialchars($player['college'] ?? '', ENT_QUOTES, 'UTF-8'); ?></p>
    <p><strong>Country:</strong> <?php echo htmlspecialchars($player['country'] ?? '', ENT_QUOTES, 'UTF-8'); ?></p>
    <p><strong>Draft:</strong> <?php echo htmlspecialchars($player['draft_year'] . ' Round ' . $player['draft_round'] . ', Pick ' . $player['draft_number'], ENT_QUOTES, 'UTF-8'); ?></p>

    <h3>Season Stats</h3>
    <p><strong>Games:</strong> <?php echo $player['games_played'] ?? 0; ?></p>
    <p><strong>PPG:</strong> <?php echo $player['ppg'] ?? 0; ?> | <strong>RPG:</strong> <?php echo $player['rpg'] ?? 0; ?> | <strong>APG:</strong> <?php echo $player['apg'] ?? 0; ?></p>
</div>

<?php require_once 'footer.php'; ?>
