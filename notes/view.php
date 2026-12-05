<?php
// Scouting Notes CRUD: Read (one note).
require_once __DIR__ . '/../includes/init.php';
require_login();
require_once __DIR__ . '/_note.php';

$n = owned_note(input_int('id'));

page_header($n['title']);
?>
<p><a href="<?= e(url('notes/index.php')) ?>">&laquo; My Scouting Notes</a></p>
<div class="card">
    <div class="card-header">
        <div>
            <h2 style="margin:0"><?= e($n['title']) ?></h2>
            <p class="muted small">Created <?= e(fmt_date($n['created_at'])) ?> · Updated <?= e(fmt_date($n['updated_at'])) ?></p>
        </div>
        <div class="actions">
            <a class="btn btn-secondary" href="<?= e(url('notes/edit.php', ['id' => $n['note_id']])) ?>">Edit</a>
            <a class="btn btn-danger" href="<?= e(url('notes/delete.php', ['id' => $n['note_id']])) ?>">Delete</a>
        </div>
    </div>
    <p><strong>About:</strong> <?= $n['player_id'] ? player_link((int) $n['player_id'], $n['player_name']) : team_link((int) $n['team_id'], $n['team_name']) ?>
        · <strong>Category:</strong> <span class="badge"><?= e($n['category']) ?></span>
        · <strong>Impact:</strong> <?= stars((int) $n['rating']) ?></p>
    <p style="white-space: pre-line"><?= e($n['body']) ?></p>
</div>
<?php page_footer(); ?>
