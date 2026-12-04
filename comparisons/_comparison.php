<?php
// Shared comparison logic: ownership lookup, validation, save, results and the form.

function owned_comparison(?int $id): array
{
    if (!$id) {
        not_found('Comparison');
    }
    $st = db()->prepare(
        'SELECT c.*, s.label AS season_label FROM comparisons c JOIN seasons s ON s.season_id = c.season_id
         WHERE c.comparison_id = ? AND c.user_id = ?'
    );
    $st->execute([$id, current_user_id()]);
    $c = $st->fetch();
    if (!$c) {
        not_found('Comparison');
    }
    return $c;
}

function comparison_selections(int $id): array
{
    $st = db()->prepare('SELECT player_id FROM comparison_players WHERE comparison_id = ?');
    $st->execute([$id]);
    $players = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
    $st = db()->prepare('SELECT measure_code FROM comparison_measures WHERE comparison_id = ?');
    $st->execute([$id]);
    $saved = $st->fetchAll(PDO::FETCH_COLUMN);
    $measures = array_values(array_filter(measure_codes(), fn($m) => in_array($m, $saved, true))); // display in standard order
    return [$players, $measures];
}

function comparison_from_post(): array
{
    $v = [
        'title'     => input_str('title'),
        'season_id' => input_int('season_id', $_POST),
        'players'   => input_int_list('players'),
        'measures'  => input_allowed_list('measures', measure_codes()),
    ];
    $errors = [];
    if ($v['title'] === '') {
        $errors['title'] = 'Title is required.';
    } elseif (str_len($v['title']) > 100) {
        $errors['title'] = 'Title must be 100 characters or fewer.';
    }
    if (!season_exists($v['season_id'])) {
        $errors['season_id'] = 'Choose a season.';
    }
    if (has_duplicates('players')) {
        $errors['players'] = 'The same player was selected more than once.';
    } elseif (count($v['players']) < 2) {
        $errors['players'] = 'Choose at least two different players.';
    } elseif (count($v['players']) > 6) {
        $errors['players'] = 'Compare at most six players at a time.';
    } elseif (count(existing_player_ids($v['players'])) !== count($v['players'])) {
        $errors['players'] = 'One or more selected players could not be found.';
    }
    $rawMeasures = $_POST['measures'] ?? [];
    if (has_duplicates('measures')) {
        $errors['measures'] = 'The same measure was selected more than once.';
    } elseif (!$v['measures']) {
        $errors['measures'] = 'Choose at least one measure.';
    } elseif (is_array($rawMeasures) && count($rawMeasures) !== count($v['measures'])) {
        $errors['measures'] = 'Choose measures from the list only.';
    }
    return [$v, $errors];
}

function save_comparison(array $v, ?int $id = null): int
{
    $pdo = db();
    $pdo->beginTransaction();
    if ($id === null) {
        $pdo->prepare('INSERT INTO comparisons (user_id, season_id, title) VALUES (?, ?, ?)')
            ->execute([current_user_id(), $v['season_id'], $v['title']]);
        $id = (int) $pdo->lastInsertId();
    } else {
        $pdo->prepare("UPDATE comparisons SET season_id = ?, title = ?, updated_at = datetime('now') WHERE comparison_id = ? AND user_id = ?")
            ->execute([$v['season_id'], $v['title'], $id, current_user_id()]);
        $pdo->prepare('DELETE FROM comparison_players WHERE comparison_id = ?')->execute([$id]);
        $pdo->prepare('DELETE FROM comparison_measures WHERE comparison_id = ?')->execute([$id]);
    }
    $ip = $pdo->prepare('INSERT INTO comparison_players (comparison_id, player_id) VALUES (?, ?)');
    foreach ($v['players'] as $pid) {
        $ip->execute([$id, $pid]);
    }
    $im = $pdo->prepare('INSERT INTO comparison_measures (comparison_id, measure_code) VALUES (?, ?)');
    foreach ($v['measures'] as $m) {
        $im->execute([$id, $m]);
    }
    $pdo->commit();
    return $id;
}

/** Latest imported stats for the chosen players and season (comparison_players JOIN players LEFT JOIN player_stats). */
function comparison_results(int $id, int $seasonId): array
{
    $cols = implode(', ', array_map(fn($m) => 's.' . $m, measure_codes()));
    $st = db()->prepare(
        "SELECT p.player_id, p.first_name || ' ' || p.last_name AS name, t.abbreviation, $cols
         FROM comparison_players cp
         JOIN players p ON p.player_id = cp.player_id
         LEFT JOIN teams t ON t.team_id = p.team_id
         LEFT JOIN player_stats s ON s.player_id = p.player_id AND s.season_id = ?
         WHERE cp.comparison_id = ?
         ORDER BY p.last_name"
    );
    $st->execute([$seasonId, $id]);
    return $st->fetchAll();
}

function render_comparison_form(string $action, array $v, array $errors, string $submitLabel, string $cancelUrl): void
{
    ?>
    <form method="post" action="<?= e($action) ?>" class="card" novalidate>
        <?= csrf_field() ?>
        <label for="title">Comparison Title *</label>
        <input type="text" id="title" name="title" value="<?= e($v['title']) ?>" maxlength="100" required>
        <?= field_error($errors, 'title') ?>
        <label for="season_id">Season *</label>
        <select id="season_id" name="season_id" required>
            <?php foreach (all_seasons() as $s): ?>
                <option value="<?= (int) $s['season_id'] ?>"<?= (int) $v['season_id'] === (int) $s['season_id'] ? ' selected' : '' ?>>
                    <?= e($s['label']) ?><?= $s['is_current'] ? ' (current)' : '' ?></option>
            <?php endforeach; ?>
        </select>
        <?= field_error($errors, 'season_id') ?>
        <label>Players * <span class="muted small">(choose 2 to 6)</span></label>
        <?php render_player_picker('players', $v['players']); ?>
        <?= field_error($errors, 'players') ?>
        <fieldset>
            <legend>Measures * <span class="muted small">(at least one)</span></legend>
            <div class="check-grid">
                <?php foreach (MEASURES as $code => $m): ?>
                    <label><input type="checkbox" name="measures[]" value="<?= e($code) ?>"<?= in_array($code, $v['measures'], true) ? ' checked' : '' ?>> <?= e($m['label']) ?></label>
                <?php endforeach; ?>
            </div>
        </fieldset>
        <?= field_error($errors, 'measures') ?>
        <div class="form-actions">
            <button type="submit" class="btn btn-primary"><?= e($submitLabel) ?></button>
            <a href="<?= e($cancelUrl) ?>" class="btn btn-light">Cancel</a>
        </div>
    </form>
    <?php
}
