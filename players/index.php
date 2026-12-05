<?php
// Public player search (players JOIN teams LEFT JOIN player_stats).
require_once __DIR__ . '/../includes/init.php';

const PLAYERS_PER_PAGE = 50;

$search = mb_substr(input_str('search', $_GET), 0, 60);
$teamId = input_int('team');
$position = input_str('position', $_GET);
$positions = ['G' => 'Guards', 'F' => 'Forwards', 'C' => 'Centers'];
if (!isset($positions[$position])) {
    $position = '';
}
$page = input_int('page') ?? 1;
$season = current_season();

$where = ['1 = 1'];
$params = [':season' => $season['season_id']];
if ($search !== '') {
    // Escape LIKE wildcards so % and _ are matched literally.
    $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%';
    $where[] = "(p.first_name || ' ' || p.last_name LIKE :search ESCAPE '\\' OR t.name LIKE :search ESCAPE '\\')";
    $params[':search'] = $like;
}
if ($teamId) {
    $where[] = 'p.team_id = :team';
    $params[':team'] = $teamId;
}
if ($position !== '') {
    $where[] = "('-' || p.position || '-') LIKE :pos";
    $params[':pos'] = '%-' . $position . '-%';
}
$whereSql = implode(' AND ', $where);

$countSt = db()->prepare("SELECT COUNT(*) FROM players p LEFT JOIN teams t ON t.team_id = p.team_id WHERE $whereSql");
$countSt->execute(array_diff_key($params, [':season' => 1]));
$total = (int) $countSt->fetchColumn();
$pages = max(1, (int) ceil($total / PLAYERS_PER_PAGE));
$page = min($page, $pages);

$st = db()->prepare(
    "SELECT p.player_id, p.first_name || ' ' || p.last_name AS name, p.position, t.team_id, t.name AS team, t.abbreviation,
            s.games_played, s.ppg, s.rpg, s.apg
     FROM players p
     LEFT JOIN teams t ON t.team_id = p.team_id
     LEFT JOIN player_stats s ON s.player_id = p.player_id AND s.season_id = :season
     WHERE $whereSql
     ORDER BY p.last_name, p.first_name
     LIMIT " . PLAYERS_PER_PAGE . ' OFFSET ' . (($page - 1) * PLAYERS_PER_PAGE)
);
$st->execute($params);
$players = $st->fetchAll();

$query = array_filter(['search' => $search, 'team' => $teamId, 'position' => $position]);

page_header('Players');
?>
<div class="page-head"><h2>Player Search</h2><span class="muted"><?= $total ?> players · <?= e($season['label']) ?> stats</span></div>
<form method="get" action="<?= e(url('players/index.php')) ?>" class="card">
    <div class="check-grid" style="grid-template-columns: 2fr 1fr 1fr auto; align-items:end">
        <div>
            <label for="search" style="margin-top:0">Name or team</label>
            <input type="text" id="search" name="search" value="<?= e($search) ?>" placeholder="e.g. Curry" maxlength="60">
        </div>
        <div>
            <label for="team" style="margin-top:0">Team</label>
            <select id="team" name="team">
                <option value="">All teams</option>
                <?php foreach (all_teams() as $t): ?>
                    <option value="<?= (int) $t['team_id'] ?>"<?= $teamId === (int) $t['team_id'] ? ' selected' : '' ?>><?= e($t['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label for="position" style="margin-top:0">Position</label>
            <select id="position" name="position">
                <option value="">All positions</option>
                <?php foreach ($positions as $code => $label): ?>
                    <option value="<?= e($code) ?>"<?= $position === $code ? ' selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="actions"><button type="submit" class="btn btn-primary">Search</button>
            <a class="btn btn-light" href="<?= e(url('players/index.php')) ?>">Clear</a></div>
    </div>
</form>

<div class="card mt table-wrap">
    <?php if (!$players): ?>
        <p>No players match your search. Try a different name or clear the filters.</p>
    <?php else: ?>
    <table class="data">
        <thead><tr><th>Name</th><th>Team</th><th>Pos</th><th class="num">GP</th><th class="num">PPG</th><th class="num">RPG</th><th class="num">APG</th></tr></thead>
        <tbody>
        <?php foreach ($players as $p): ?>
            <tr>
                <td><?= player_link((int) $p['player_id'], $p['name']) ?></td>
                <td><?= $p['team_id'] ? team_link((int) $p['team_id'], $p['team']) : '<span class="muted">Free agent</span>' ?></td>
                <td><?= e($p['position']) ?></td>
                <td class="num"><?= fmt_measure('games_played', $p['games_played']) ?></td>
                <td class="num"><?= fmt_measure('ppg', $p['ppg']) ?></td>
                <td class="num"><?= fmt_measure('rpg', $p['rpg']) ?></td>
                <td class="num"><?= fmt_measure('apg', $p['apg']) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>
    <?php if ($pages > 1): ?>
        <div class="actions mt">
            <?php if ($page > 1): ?><a class="btn btn-light btn-sm" href="<?= e(url('players/index.php', $query + ['page' => $page - 1])) ?>">&laquo; Previous</a><?php endif; ?>
            <span class="muted">Page <?= $page ?> of <?= $pages ?></span>
            <?php if ($page < $pages): ?><a class="btn btn-light btn-sm" href="<?= e(url('players/index.php', $query + ['page' => $page + 1])) ?>">Next &raquo;</a><?php endif; ?>
        </div>
    <?php endif; ?>
</div>
<?php page_footer(); ?>
