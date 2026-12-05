<?php
// Interactive use case 1: Starting Five Challenge. Start page: how to play, new round, history and leaderboard.
require_once __DIR__ . '/../includes/init.php';
require_login();
require_once APP_ROOT . '/helper/game.php';

$uid = current_user_id();

// Start a new round. Any unfinished round is ended as a loss first, so there is only one at a time.
if (is_post()) {
    $difficulty = input_str('difficulty');
    if (!isset(GAME_DIFFICULTY[$difficulty])) {
        flash('error', 'Choose a difficulty.');
        redirect('game/index.php');
    }
    $st = db()->prepare("SELECT * FROM game_rounds WHERE user_id = ? AND status = 'in_progress'");
    $st->execute([$uid]);
    foreach ($st->fetchAll() as $old) {
        give_up_round($old);
    }
    $roundId = start_round($uid, $difficulty);
    if (!$roundId) {
        flash('error', 'Could not start a round: no player stats are available for the current season.');
        redirect('game/index.php');
    }
    redirect('game/play.php', ['id' => $roundId]);
}

$st = db()->prepare("SELECT round_id, difficulty FROM game_rounds WHERE user_id = ? AND status = 'in_progress' ORDER BY created_at DESC LIMIT 1");
$st->execute([$uid]);
$open = $st->fetch();

// My recent rounds, with the teams dealt (game_rounds JOIN round_picks JOIN teams).
$st = db()->prepare(
    "SELECT g.*, GROUP_CONCAT(t.abbreviation, ' · ') AS teams
     FROM game_rounds g
     JOIN (SELECT rp.round_id, rp.team_id FROM round_picks rp ORDER BY rp.pick_no) rp ON rp.round_id = g.round_id
     JOIN teams t ON t.team_id = rp.team_id
     WHERE g.user_id = ? AND g.status <> 'in_progress'
     GROUP BY g.round_id
     ORDER BY g.completed_at DESC
     LIMIT 10"
);
$st->execute([$uid]);
$history = $st->fetchAll();

$st = db()->prepare("SELECT COUNT(*) AS played, SUM(status = 'won') AS won FROM game_rounds WHERE user_id = ? AND status <> 'in_progress'");
$st->execute([$uid]);
$mine = $st->fetch();

// Leaderboard (users JOIN game_rounds).
$leaders = db()->query(
    "SELECT u.username, COUNT(*) AS played, SUM(g.status = 'won') AS won,
            SUM(g.status = 'won' AND g.difficulty = 'hard') AS hard_wins
     FROM game_rounds g JOIN users u ON u.user_id = g.user_id
     WHERE g.status <> 'in_progress' AND u.is_active = 1
     GROUP BY u.user_id
     HAVING won > 0
     ORDER BY hard_wins DESC, won DESC, played ASC
     LIMIT 10"
)->fetchAll();

page_header('Starting Five Challenge');
?>
<div class="page-head"><h2>Starting Five Challenge</h2></div>

<div class="card-grid" style="grid-template-columns: 3fr 2fr">
    <div class="card">
        <h3 style="margin-top:0">How to play</h3>
        <ol>
            <li>Pick a difficulty. You get three targets: <strong>points, rebounds and assists per game</strong>.</li>
            <li>A random NBA team is dealt. Choose <strong>one player</strong> from it and place him in an open slot: <strong>G, G, F, F or C</strong>.
                Dual positions fit either (a G-F can play G or F).</li>
            <li>A new team is dealt for each pick. Five picks, five slots. Picks are final.</li>
            <li>When your lineup's combined stats <strong>meet all three targets</strong>, you win.</li>
        </ol>
        <p class="muted small">Every target is reachable: it is set below the best lineup your dealt teams could make. You only see one team at a time, so plan ahead.</p>
    </div>
    <div class="card">
        <h3 style="margin-top:0">New round</h3>
        <?php if ($open): ?>
            <p><a class="btn btn-primary" href="<?= e(url('game/play.php', ['id' => $open['round_id']])) ?>">Resume your <?= e(GAME_DIFFICULTY[$open['difficulty']]['label']) ?> round</a></p>
            <p class="muted small">Starting a new round ends the unfinished one as a loss.</p>
        <?php endif; ?>
        <form method="post" action="<?= e(url('game/index.php')) ?>" class="actions">
            <?= csrf_field() ?>
            <?php foreach (GAME_DIFFICULTY as $code => $d): ?>
                <button type="submit" name="difficulty" value="<?= e($code) ?>" class="btn <?= $code === 'hard' ? 'btn-danger' : ($code === 'medium' ? 'btn-primary' : 'btn-secondary') ?>"><?= e($d['label']) ?></button>
            <?php endforeach; ?>
        </form>
        <p class="mt"><strong>Your record:</strong> <?= (int) $mine['won'] ?> won of <?= (int) $mine['played'] ?> played</p>
    </div>
</div>

<div class="card-grid">
    <div class="card table-wrap">
        <h3 style="margin-top:0">My Recent Rounds</h3>
        <?php if (!$history): ?>
            <p class="muted">No finished rounds yet. Pick a difficulty to play your first one.</p>
        <?php else: ?>
        <table class="data">
            <thead><tr><th>Date</th><th>Level</th><th>Teams Dealt</th><th>Result</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($history as $h): ?>
                <tr>
                    <td class="small"><?= e(fmt_date($h['completed_at'])) ?></td>
                    <td><?= e(GAME_DIFFICULTY[$h['difficulty']]['label']) ?></td>
                    <td class="small"><?= e($h['teams']) ?></td>
                    <td><span class="badge badge-<?= e($h['status']) ?>"><?= $h['status'] === 'won' ? 'Won' : 'Lost' ?></span></td>
                    <td><a class="btn btn-light btn-sm" href="<?= e(url('game/play.php', ['id' => $h['round_id']])) ?>">View</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>
    <div class="card table-wrap">
        <h3 style="margin-top:0">Leaderboard</h3>
        <table class="data">
            <thead><tr><th>#</th><th>User</th><th class="num">Won</th><th class="num">Played</th><th class="num">Win %</th><th class="num">Hard Wins</th></tr></thead>
            <tbody>
            <?php foreach ($leaders as $i => $l): ?>
                <tr<?= $l['username'] === current_username() ? ' class="picked"' : '' ?>>
                    <td class="muted"><?= $i + 1 ?></td>
                    <td><?= e($l['username']) ?></td>
                    <td class="num"><?= (int) $l['won'] ?></td>
                    <td class="num"><?= (int) $l['played'] ?></td>
                    <td class="num"><?= round($l['won'] / $l['played'] * 100) ?>%</td>
                    <td class="num"><?= (int) $l['hard_wins'] ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$leaders): ?><tr><td colspan="6" class="muted">No wins yet.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php page_footer(); ?>
