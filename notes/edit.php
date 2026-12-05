<?php
// Scouting Notes CRUD: Update. Same validation as create; only the owner can edit.
require_once __DIR__ . '/../includes/init.php';
require_login();
require_once __DIR__ . '/_note.php';

$n = owned_note(input_int('id'));
$id = (int) $n['note_id'];
$v = [
    'title' => $n['title'], 'target_type' => $n['team_id'] ? 'team' : 'player',
    'player_id' => $n['player_id'] ? (int) $n['player_id'] : null, 'team_id' => $n['team_id'] ? (int) $n['team_id'] : null,
    'category' => $n['category'], 'rating' => (int) $n['rating'], 'body' => $n['body'],
];
$errors = [];

if (is_post()) {
    [$v, $errors] = note_from_post();
    if (!$errors) {
        save_note($v, $id);
        flash('success', 'Scouting note "' . $v['title'] . '" updated.');
        redirect('notes/view.php', ['id' => $id]);
    }
}

page_header('Edit Scouting Note');
?>
<h2>Edit Scouting Note</h2>
<?php if ($errors): ?><div class="alert alert-error">Your changes were not saved. Please fix the errors below.</div><?php endif; ?>
<?php render_note_form(url('notes/edit.php', ['id' => $id]), $v, $errors, 'Update Note', url('notes/view.php', ['id' => $id])); ?>
<?php page_footer(); ?>
