<?php
// Scouting Notes CRUD: Create. Can be pre-filled from a player or team page (?player_id= or ?team_id=).
require_once __DIR__ . '/../includes/init.php';
require_login();
require_once __DIR__ . '/_note.php';

$teamId = input_int('team_id');
$v = [
    'title' => '', 'target_type' => $teamId ? 'team' : 'player',
    'player_id' => input_int('player_id'), 'team_id' => $teamId,
    'category' => '', 'rating' => null, 'body' => '',
];
$errors = [];

if (is_post()) {
    [$v, $errors] = note_from_post();
    if (!$errors) {
        $id = save_note($v);
        flash('success', 'Scouting note "' . $v['title'] . '" saved.');
        redirect('notes/view.php', ['id' => $id]);
    }
}

page_header('New Scouting Note');
?>
<h2>New Scouting Note</h2>
<?php if ($errors): ?><div class="alert alert-error">Your note was not saved. Please fix the errors below.</div><?php endif; ?>
<?php render_note_form(url('notes/create.php'), $v, $errors, 'Save Note', url('notes/index.php')); ?>
<?php page_footer(); ?>
