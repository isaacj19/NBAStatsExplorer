<?php
require_once 'DB/player-db.php';
require_once 'header.php';

// Search box on this page sends ?search=name
$search = trim($_GET['search'] ?? '');

$stmt = $pdo->prepare('SELECT player_id, first_name, last_name, team_abbreviation, position
    FROM players
    WHERE first_name || \' \' || last_name LIKE :search
    ORDER BY last_name, first_name');
$stmt->execute(['search' => '%' . $search . '%']);
$players = $stmt->fetchAll();
?>

<h2>Player Search</h2>

<form method="get" action="player-list.php">
    <label for="search">Player Name</label>
    <input type="text" id="search" name="search" value="<?php echo htmlspecialchars($search, ENT_QUOTES, 'UTF-8'); ?>" placeholder="e.g., Curry">
    <button type="submit" class="btn btn-primary">Search</button>
</form>

<div class="card">
    <table>
        <tr>
            <th>Name</th>
            <th>Team</th>
            <th>Position</th>
        </tr>
        <?php foreach ($players as $player) { ?>
            <tr>
                <td>
                    <a href="player-details.php?player_id=<?php echo $player['player_id']; ?>">
                        <?php echo htmlspecialchars($player['first_name'] . ' ' . $player['last_name'], ENT_QUOTES, 'UTF-8'); ?>
                    </a>
                </td>
                <td><?php echo htmlspecialchars($player['team_abbreviation'] ?? '', ENT_QUOTES, 'UTF-8'); ?></td>
                <td><?php echo htmlspecialchars($player['position'] ?? '', ENT_QUOTES, 'UTF-8'); ?></td>
            </tr>
        <?php } ?>
    </table>
</div>

<?php require_once 'footer.php'; ?>
