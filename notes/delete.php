<?php
// Scouting Notes CRUD: Delete, with a confirmation page. Player and team records are not affected.
require_once __DIR__ . '/../includes/init.php';
require_login();
require_once __DIR__ . '/_note.php';

$n = owned_note(input_int('id'));

if (is_post()) {
    db()->prepare('DELETE FROM scouting_notes WHERE note_id = ? AND user_id = ?')->execute([$n['note_id'], current_user_id()]);
    flash('success', 'Scouting note "' . $n['title'] . '" deleted.');
    redirect('notes/index.php');
}

page_header('Delete Scouting Note');
?>
<div class="card narrow">
    <h2>Delete Scouting Note?</h2>
    <p>Are you sure you want to delete <strong><?= e($n['title']) ?></strong>
        (about <?= e($n['player_id'] ? $n['player_name'] : $n['team_name']) ?>)? This cannot be undone.</p>
    <form method="post" action="<?= e(url('notes/delete.php', ['id' => $n['note_id']])) ?>" class="form-actions">
        <?= csrf_field() ?>
        <button type="submit" class="btn btn-danger">Yes, Delete</button>
        <a href="<?= e(url('notes/view.php', ['id' => $n['note_id']])) ?>" class="btn btn-light">Cancel</a>
    </form>
</div>
<?php page_footer(); ?>
