<?php
// Shared watchlist logic: ownership lookup, validation, save and the form.

/** Load a watchlist only if it belongs to the signed-in user; otherwise show 404. */
function owned_watchlist(?int $id): array
{
    if (!$id) {
        not_found('Watchlist');
    }
    $st = db()->prepare('SELECT * FROM watchlists WHERE watchlist_id = ? AND user_id = ?');
    $st->execute([$id, current_user_id()]);
    $w = $st->fetch();
    if (!$w) {
        not_found('Watchlist');
    }
    return $w;
}

function watchlist_player_ids(int $id): array
{
    $st = db()->prepare('SELECT player_id FROM watchlist_players WHERE watchlist_id = ?');
    $st->execute([$id]);
    return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
}

/** Read and validate the submitted form. Returns [values, errors]. */
function watchlist_from_post(int $exceptId = 0): array
{
    $v = [
        'name'        => input_str('name'),
        'description' => input_str('description'),
        'players'     => input_int_list('players'),
    ];
    $errors = [];
    if ($v['name'] === '') {
        $errors['name'] = 'Name is required.';
    } elseif (str_len($v['name']) > 100) {
        $errors['name'] = 'Name must be 100 characters or fewer.';
    } else {
        $st = db()->prepare('SELECT 1 FROM watchlists WHERE user_id = ? AND name = ? COLLATE NOCASE AND watchlist_id <> ?');
        $st->execute([current_user_id(), $v['name'], $exceptId]);
        if ($st->fetchColumn()) {
            $errors['name'] = 'You already have a watchlist with this name.';
        }
    }
    if (str_len($v['description']) > 500) {
        $errors['description'] = 'Description must be 500 characters or fewer.';
    }
    if (has_duplicates('players')) {
        $errors['players'] = 'The same player was selected more than once.';
    } elseif (!$v['players']) {
        $errors['players'] = 'Select at least one player.';
    } elseif (count(existing_player_ids($v['players'])) !== count($v['players'])) {
        $errors['players'] = 'One or more selected players could not be found.';
    } elseif (count($v['players']) > 30) {
        $errors['players'] = 'A watchlist can hold up to 30 players.';
    }
    return [$v, $errors];
}

/** Insert or update a watchlist and replace its player memberships, in one transaction. */
function save_watchlist(array $v, ?int $id = null): int
{
    $pdo = db();
    $pdo->beginTransaction();
    if ($id === null) {
        $pdo->prepare('INSERT INTO watchlists (user_id, name, description) VALUES (?, ?, ?)')
            ->execute([current_user_id(), $v['name'], $v['description'] ?: null]);
        $id = (int) $pdo->lastInsertId();
    } else {
        $pdo->prepare("UPDATE watchlists SET name = ?, description = ?, updated_at = datetime('now') WHERE watchlist_id = ? AND user_id = ?")
            ->execute([$v['name'], $v['description'] ?: null, $id, current_user_id()]);
        $pdo->prepare('DELETE FROM watchlist_players WHERE watchlist_id = ?')->execute([$id]);
    }
    $ins = $pdo->prepare('INSERT INTO watchlist_players (watchlist_id, player_id) VALUES (?, ?)');
    foreach ($v['players'] as $pid) {
        $ins->execute([$id, $pid]);
    }
    $pdo->commit();
    return $id;
}

function render_watchlist_form(string $action, array $v, array $errors, string $submitLabel, string $cancelUrl): void
{
    ?>
    <form method="post" action="<?= e($action) ?>" class="card" novalidate>
        <?= csrf_field() ?>
        <label for="name">Watchlist Name *</label>
        <input type="text" id="name" name="name" value="<?= e($v['name']) ?>" maxlength="100" required>
        <?= field_error($errors, 'name') ?>
        <label for="description">Description (optional)</label>
        <textarea id="description" name="description" rows="3" maxlength="500"><?= e($v['description']) ?></textarea>
        <?= field_error($errors, 'description') ?>
        <label>Players to Track * <span class="muted small">(at least one)</span></label>
        <?php render_player_picker('players', $v['players']); ?>
        <?= field_error($errors, 'players') ?>
        <div class="form-actions">
            <button type="submit" class="btn btn-primary"><?= e($submitLabel) ?></button>
            <a href="<?= e($cancelUrl) ?>" class="btn btn-light">Cancel</a>
        </div>
    </form>
    <?php
}
