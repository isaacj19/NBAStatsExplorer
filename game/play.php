<?php
// Interactive use case 1: Starting Five Challenge board. Each pick is a form POST; the server holds all game state.
// Connects users, game_rounds, round_picks, teams, players, player_stats and seasons.
require_once __DIR__ . '/../includes/init.php';
require_login();
require_once APP_ROOT . '/helper/game.php';

$roundId = input_int('id');
$st = db()->prepare('SELECT * FROM game_rounds WHERE round_id = ? AND user_id = ?');
$st->execute([$roundId ?? 0, current_user_id()]);
$round = $st->fetch();
if (!$round) {
    not_found('Round');
}

if (is_post()) {
    if (input_str('action') === 'give_up') {
        give_up_round($round);
        flash('info', 'Round ended.');
    } else {
        $error = make_pick($round, (int) input_int('pick_no', $_POST), (int) input_int('player_id', $_POST), input_str('slot'));
        if ($error) {
            flash('error', $error);
        }
    }
    redirect('game/play.php', ['id' => $round['round_id']]);
}

if ($note = ensure_playable_pick($round)) {
    flash('info', $note);
    redirect('game/play.php', ['id' => $round['round_id']]);
}

$picks = round_picks($round);
$current = $round['status'] === 'in_progress' ? current_pick($picks) : null;
$chosen = array_filter($picks, fn($p) => $p['player_id'] !== null);
$result = evaluate_lineup($round, $chosen);
$bySlot = [];
foreach ($chosen as $p) {
    $bySlot[$p['slot']] = $p;
}
$open = open_slots($picks);
$left = 5 - count($chosen);

// Current team's eligible players, with the open slots each one fits.
$roster = [];
if ($current !== null) {
    $taken = array_map('intval', array_column($chosen, 'player_id'));
    foreach (game_team_pool((int) $picks[$current]['team_id'], (int) $round['season_id']) as $p) {
        $p['slots'] = array_values(array_filter($open, fn($s) => player_fits($p['position'], slot_type($s))));
        $p['taken'] = in_array((int) $p['player_id'], $taken, true);
        $roster[] = $p;
    }
}

// After the round: the best lineup the dealt teams could have produced.
$best = null;
if ($round['status'] !== 'in_progress') {
    $pools = array_map(fn($p) => game_team_pool((int) $p['team_id'], (int) $round['season_id']), $picks);
    $best = best_lineup($pools);
}

$labels = ['ppg' => 'Points', 'rpg' => 'Rebounds', 'apg' => 'Assists'];

page_header('Starting Five Challenge');
?>
<p><a href="<?= e(url('game/index.php')) ?>">&laquo; Starting Five Challenge</a></p>
<div class="page-head">
    <h2>Round #<?= (int) $round['round_id'] ?> · <?= e(GAME_DIFFICULTY[$round['difficulty']]['label']) ?></h2>
    <?php if ($round['status'] === 'in_progress'): ?>
        <form method="post" action="<?= e(url('game/play.php', ['id' => $round['round_id']])) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="give_up">
            <button type="submit" class="btn btn-light">Give Up</button>
        </form>
    <?php endif; ?>
</div>

<?php if ($round['status'] !== 'in_progress'): ?>
    <div class="alert <?= $round['status'] === 'won' ? 'alert-success' : 'alert-error' ?> result-banner">
        <strong><?= $round['status'] === 'won' ? 'You won! Your starting five hit every target.' : ($left > 0 ? 'Round ended early.' : 'So close. Your lineup missed at least one target.') ?></strong>
    </div>
<?php endif; ?>

<div class="card">
    <table class="data targets">
        <thead><tr><th></th><?php foreach ($labels as $k => $l): ?><th class="num"><?= e($l) ?> / game</th><?php endforeach; ?></tr></thead>
        <tbody>
            <tr><td><strong>Target</strong></td><?php foreach ($labels as $k => $l): ?><td class="num"><strong><?= e(number_format((float) $round['target_' . $k], 1)) ?></strong></td><?php endforeach; ?></tr>
            <tr><td>Your lineup</td><?php foreach ($labels as $k => $l): ?>
                <td class="num <?= $result['hits'][$k] ? 'hit' : ($round['status'] === 'in_progress' ? '' : 'miss') ?>"><?= e(number_format($result['totals'][$k], 1)) ?><?= $result['hits'][$k] ? ' ✓' : '' ?></td><?php endforeach; ?></tr>
            <?php if ($round['status'] === 'in_progress' && $left > 0): ?>
            <tr class="muted"><td>Still needed (<?= $left ?> pick<?= $left === 1 ? '' : 's' ?> left)</td><?php foreach ($labels as $k => $l):
                $need = max(0, (float) $round['target_' . $k] - $result['totals'][$k]); ?>
                <td class="num"><?= $need > 0 ? e(number_format($need, 1)) . ' <span class="small">(' . e(number_format($need / $left, 1)) . ' each)</span>' : '—' ?></td><?php endforeach; ?></tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<h3 class="mt">Your Starting Five</h3>
<div class="slots">
    <?php foreach (GAME_SLOTS as $slot => $type): $p = $bySlot[$slot] ?? null; ?>
        <div class="slot<?= $p ? '' : ' open' ?>">
            <div class="slot-label"><?= e($type) ?></div>
            <?php if ($p): ?>
                <div class="slot-name"><?= player_link((int) $p['player_id'], $p['name']) ?></div>
                <div class="muted small"><?= e($p['abbreviation']) ?> · <?= e($p['position']) ?></div>
                <div class="small"><?= e(number_format((float) $p['ppg'], 1)) ?> pts · <?= e(number_format((float) $p['rpg'], 1)) ?> reb · <?= e(number_format((float) $p['apg'], 1)) ?> ast</div>
            <?php else: ?>
                <div class="muted">Open</div>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
</div>

<div class="dealt muted small">
    Teams dealt:
    <?php foreach ($picks as $n => $p): ?>
        <span class="dealt-team<?= $n === $current ? ' now' : '' ?>"><?= $n ?>. <?= ($p['player_id'] !== null || $n === $current || $round['status'] !== 'in_progress') ? e($p['abbreviation']) : '?' ?></span>
    <?php endforeach; ?>
</div>

<?php if ($current !== null): ?>
<div class="card mt table-wrap">
    <h3 style="margin-top:0">Pick <?= $current ?> of 5: <?= team_link((int) $picks[$current]['team_id'], $picks[$current]['team_name']) ?></h3>
    <p class="muted small">Choose one player and the slot to put him in. Only slots he can play are shown. Players with fewer than <?= GAME_MIN_GAMES ?> games are left out.</p>
    <table class="data">
        <thead><tr><th>Player</th><th>Pos</th><th class="num">GP</th><th class="num">PPG</th><th class="num">RPG</th><th class="num">APG</th><th>Place in slot</th></tr></thead>
        <tbody>
        <?php foreach ($roster as $p): ?>
            <tr>
                <td><?= e($p['name']) ?></td>
                <td><?= e($p['position']) ?></td>
                <td class="num"><?= (int) $p['games_played'] ?></td>
                <td class="num"><?= e(number_format((float) $p['ppg'], 1)) ?></td>
                <td class="num"><?= e(number_format((float) $p['rpg'], 1)) ?></td>
                <td class="num"><?= e(number_format((float) $p['apg'], 1)) ?></td>
                <td>
                    <?php if ($p['taken']): ?>
                        <span class="muted small">Already in your lineup</span>
                    <?php elseif (!$p['slots']): ?>
                        <span class="muted small">No open <?= e($p['position']) ?> slot</span>
                    <?php else: ?>
                        <form method="post" action="<?= e(url('game/play.php', ['id' => $round['round_id']])) ?>" class="actions">
                            <?= csrf_field() ?>
                            <input type="hidden" name="pick_no" value="<?= $current ?>">
                            <input type="hidden" name="player_id" value="<?= (int) $p['player_id'] ?>">
                            <?php foreach (array_unique(array_map('slot_type', $p['slots'])) as $type):
                                $slot = current(array_filter($p['slots'], fn($s) => slot_type($s) === $type)); ?>
                                <button type="submit" name="slot" value="<?= e($slot) ?>" class="btn btn-primary btn-sm">→ <?= e($type) ?></button>
                            <?php endforeach; ?>
                        </form>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>

<?php if ($best): $bestTotals = lineup_totals(array_column($best, 'player')); ?>
<div class="card mt table-wrap">
    <h3 style="margin-top:0">Best Possible Lineup From Your Teams</h3>
    <table class="data">
        <thead><tr><th>Pick</th><th>Slot</th><th>Player</th><th>Team</th><th class="num">PPG</th><th class="num">RPG</th><th class="num">APG</th></tr></thead>
        <tbody>
        <?php foreach ($best as $n => $b): $p = $b['player']; ?>
            <tr<?= isset($picks[$n]['player_id']) && (int) $picks[$n]['player_id'] === (int) $p['player_id'] ? ' class="picked"' : '' ?>>
                <td><?= $n ?></td><td><?= e($b['type']) ?></td>
                <td><?= player_link((int) $p['player_id'], $p['name']) ?></td>
                <td><?= e($picks[$n]['abbreviation']) ?></td>
                <td class="num"><?= e(number_format((float) $p['ppg'], 1)) ?></td>
                <td class="num"><?= e(number_format((float) $p['rpg'], 1)) ?></td>
                <td class="num"><?= e(number_format((float) $p['apg'], 1)) ?></td>
            </tr>
        <?php endforeach; ?>
            <tr><td colspan="4"><strong>Total</strong></td>
                <?php foreach (GAME_STATS as $k): ?><td class="num"><strong><?= e(number_format($bestTotals[$k], 1)) ?></strong></td><?php endforeach; ?></tr>
        </tbody>
    </table>
    <p class="muted small">Highlighted rows are picks you also made. Targets were set at <?= round(GAME_DIFFICULTY[$round['difficulty']]['factor'] * 100) ?>% of this lineup.</p>
</div>
<form method="post" action="<?= e(url('game/index.php')) ?>" class="actions mt">
    <?= csrf_field() ?>
    <span>Play again:</span>
    <?php foreach (GAME_DIFFICULTY as $code => $d): ?>
        <button type="submit" name="difficulty" value="<?= e($code) ?>" class="btn btn-secondary btn-sm"><?= e($d['label']) ?></button>
    <?php endforeach; ?>
</form>
<?php endif; ?>
<?php page_footer(); ?>
