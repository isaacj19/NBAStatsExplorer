<?php
// Shared scouting-note logic: ownership lookup, validation, save and the form.

const NOTE_BODY_MAX = 1000;

function owned_note(?int $id): array
{
    if (!$id) {
        not_found('Note');
    }
    $st = db()->prepare(
        "SELECT n.*, p.first_name || ' ' || p.last_name AS player_name, t.name AS team_name
         FROM scouting_notes n
         LEFT JOIN players p ON p.player_id = n.player_id
         LEFT JOIN teams t ON t.team_id = n.team_id
         WHERE n.note_id = ? AND n.user_id = ?"
    );
    $st->execute([$id, current_user_id()]);
    $n = $st->fetch();
    if (!$n) {
        not_found('Note');
    }
    return $n;
}

function note_from_post(): array
{
    $v = [
        'title'       => input_str('title'),
        'target_type' => input_str('target_type') === 'team' ? 'team' : 'player',
        'player_id'   => input_int('player_id', $_POST),
        'team_id'     => input_int('team_id', $_POST),
        'category'    => input_str('category'),
        'rating'      => filter_var($_POST['rating'] ?? null, FILTER_VALIDATE_INT),
        'body'        => input_str('body'),
    ];
    $errors = [];
    if ($v['title'] === '') {
        $errors['title'] = 'Title is required.';
    } elseif (str_len($v['title']) > 100) {
        $errors['title'] = 'Title must be 100 characters or fewer.';
    }
    if ($v['target_type'] === 'player') {
        $v['team_id'] = null;
        if (!$v['player_id'] || !existing_player_ids([$v['player_id']])) {
            $errors['target'] = 'Choose the player this note is about.';
        }
    } else {
        $v['player_id'] = null;
        if (!team_exists($v['team_id'])) {
            $errors['target'] = 'Choose the team this note is about.';
        }
    }
    if (!in_array($v['category'], NOTE_CATEGORIES, true)) {
        $errors['category'] = 'Choose a category.';
    }
    if ($v['rating'] === false || $v['rating'] < 1 || $v['rating'] > 5) {
        $errors['rating'] = 'Impact rating must be between 1 and 5.';
        $v['rating'] = null;
    }
    if ($v['body'] === '') {
        $errors['body'] = 'Write your analysis.';
    } elseif (str_len($v['body']) > NOTE_BODY_MAX) {
        $errors['body'] = 'Analysis must be ' . NOTE_BODY_MAX . ' characters or fewer (currently ' . str_len($v['body']) . ').';
    }
    return [$v, $errors];
}

function save_note(array $v, ?int $id = null): int
{
    $data = [$v['player_id'], $v['team_id'], $v['title'], $v['category'], $v['rating'], $v['body']];
    if ($id === null) {
        db()->prepare('INSERT INTO scouting_notes (player_id, team_id, title, category, rating, body, user_id) VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute(array_merge($data, [current_user_id()]));
        return (int) db()->lastInsertId();
    }
    db()->prepare("UPDATE scouting_notes SET player_id = ?, team_id = ?, title = ?, category = ?, rating = ?, body = ?, updated_at = datetime('now')
                   WHERE note_id = ? AND user_id = ?")
        ->execute(array_merge($data, [$id, current_user_id()]));
    return $id;
}

function stars(int $n): string
{
    return '<span class="rating" title="Impact ' . $n . ' of 5">' . str_repeat('★', $n) . '<span class="muted">' . str_repeat('☆', 5 - $n) . '</span></span>';
}

function render_note_form(string $action, array $v, array $errors, string $submitLabel, string $cancelUrl): void
{
    ?>
    <form method="post" action="<?= e($action) ?>" class="card" novalidate>
        <?= csrf_field() ?>
        <label for="title">Title *</label>
        <input type="text" id="title" name="title" value="<?= e($v['title']) ?>" maxlength="100" required>
        <?= field_error($errors, 'title') ?>

        <label>This note is about *</label>
        <div class="radio-row">
            <label><input type="radio" name="target_type" value="player" data-target-toggle<?= $v['target_type'] === 'player' ? ' checked' : '' ?>> A player</label>
            <label><input type="radio" name="target_type" value="team" data-target-toggle<?= $v['target_type'] === 'team' ? ' checked' : '' ?>> A team</label>
        </div>
        <div data-target-panel="player">
            <?php render_player_picker('player_id', $v['player_id'] ? [$v['player_id']] : [], false); ?>
        </div>
        <div data-target-panel="team">
            <select name="team_id" aria-label="Team">
                <option value="">Choose a team</option>
                <?php foreach (all_teams() as $t): ?>
                    <option value="<?= (int) $t['team_id'] ?>"<?= (int) $v['team_id'] === (int) $t['team_id'] ? ' selected' : '' ?>><?= e($t['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <?= field_error($errors, 'target') ?>

        <div class="check-grid" style="grid-template-columns: 1fr 1fr">
            <div>
                <label for="category">Category *</label>
                <select id="category" name="category">
                    <option value="">Choose a category</option>
                    <?php foreach (NOTE_CATEGORIES as $c): ?>
                        <option value="<?= e($c) ?>"<?= $v['category'] === $c ? ' selected' : '' ?>><?= e($c) ?></option>
                    <?php endforeach; ?>
                </select>
                <?= field_error($errors, 'category') ?>
            </div>
            <div>
                <label for="rating">Impact Rating (1 to 5) *</label>
                <select id="rating" name="rating">
                    <option value="">Choose a rating</option>
                    <?php for ($i = 1; $i <= 5; $i++): ?>
                        <option value="<?= $i ?>"<?= (int) $v['rating'] === $i ? ' selected' : '' ?>><?= $i ?> <?= str_repeat('★', $i) ?></option>
                    <?php endfor; ?>
                </select>
                <?= field_error($errors, 'rating') ?>
            </div>
        </div>

        <label for="body">Analysis * <span class="muted small">(up to <?= NOTE_BODY_MAX ?> characters)</span></label>
        <textarea id="body" name="body" rows="6" maxlength="<?= NOTE_BODY_MAX ?>"><?= e($v['body']) ?></textarea>
        <?= field_error($errors, 'body') ?>
        <div class="form-actions">
            <button type="submit" class="btn btn-primary"><?= e($submitLabel) ?></button>
            <a href="<?= e($cancelUrl) ?>" class="btn btn-light">Cancel</a>
        </div>
    </form>
    <?php
}
