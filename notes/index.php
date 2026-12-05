<?php
// Scouting Notes CRUD: Read (notes dashboard with filters).
require_once __DIR__ . '/../includes/init.php';
require_login();
require_once __DIR__ . '/_note.php';

$category = input_str('category', $_GET);
$target = input_str('target', $_GET);
$minRating = input_int('min_rating') ?? 1;

$where = 'n.user_id = :u AND n.rating >= :r';
$params = [':u' => current_user_id(), ':r' => min(5, $minRating)];
if (in_array($category, NOTE_CATEGORIES, true)) {
    $where .= ' AND n.category = :c';
    $params[':c'] = $category;
}
if ($target === 'player') {
    $where .= ' AND n.player_id IS NOT NULL';
} elseif ($target === 'team') {
    $where .= ' AND n.team_id IS NOT NULL';
}

$st = db()->prepare(
    "SELECT n.note_id, n.title, n.category, n.rating, n.body, n.updated_at, n.player_id, n.team_id,
            p.first_name || ' ' || p.last_name AS player_name, pt.abbreviation AS player_team, t.name AS team_name
     FROM scouting_notes n
     LEFT JOIN players p ON p.player_id = n.player_id
     LEFT JOIN teams pt ON pt.team_id = p.team_id
     LEFT JOIN teams t ON t.team_id = n.team_id
     WHERE $where
     ORDER BY n.updated_at DESC"
);
$st->execute($params);
$notes = $st->fetchAll();

page_header('Scouting Notes');
?>
<div class="page-head">
    <h2>My Scouting Notes</h2>
    <a href="<?= e(url('notes/create.php')) ?>" class="btn btn-primary">+ New Note</a>
</div>
<form method="get" action="<?= e(url('notes/index.php')) ?>" class="card actions">
    <select name="category" style="max-width:180px" aria-label="Category">
        <option value="">All categories</option>
        <?php foreach (NOTE_CATEGORIES as $c): ?><option value="<?= e($c) ?>"<?= $category === $c ? ' selected' : '' ?>><?= e($c) ?></option><?php endforeach; ?>
    </select>
    <select name="target" style="max-width:160px" aria-label="About">
        <option value="">Players and teams</option>
        <option value="player"<?= $target === 'player' ? ' selected' : '' ?>>Players only</option>
        <option value="team"<?= $target === 'team' ? ' selected' : '' ?>>Teams only</option>
    </select>
    <select name="min_rating" style="max-width:160px" aria-label="Minimum rating">
        <?php for ($i = 1; $i <= 5; $i++): ?><option value="<?= $i ?>"<?= $minRating === $i ? ' selected' : '' ?>>Rating <?= $i ?>+</option><?php endfor; ?>
    </select>
    <button class="btn btn-primary" type="submit">Filter</button>
    <a class="btn btn-light" href="<?= e(url('notes/index.php')) ?>">Clear</a>
</form>

<?php if (!$notes): ?>
    <div class="card mt"><p>No notes found. <a href="<?= e(url('notes/create.php')) ?>">Write a scouting note</a> about a player or team.</p></div>
<?php else: ?>
<div class="card-grid">
    <?php foreach ($notes as $n): ?>
        <div class="card">
            <div class="card-header">
                <h3 style="margin:0"><a href="<?= e(url('notes/view.php', ['id' => $n['note_id']])) ?>"><?= e($n['title']) ?></a></h3>
                <span class="badge"><?= e($n['category']) ?></span>
            </div>
            <p class="small">About:
                <?= $n['player_id'] ? player_link((int) $n['player_id'], $n['player_name']) . ' <span class="muted">' . e($n['player_team']) . '</span>'
                                    : team_link((int) $n['team_id'], $n['team_name']) ?>
                · <?= stars((int) $n['rating']) ?></p>
            <p><?= e(mb_strimwidth($n['body'], 0, 160, '...')) ?></p>
            <p class="muted small">Updated <?= e(fmt_date($n['updated_at'])) ?></p>
            <div class="actions">
                <a class="btn btn-secondary btn-sm" href="<?= e(url('notes/edit.php', ['id' => $n['note_id']])) ?>">Edit</a>
                <a class="btn btn-danger btn-sm" href="<?= e(url('notes/delete.php', ['id' => $n['note_id']])) ?>">Delete</a>
            </div>
        </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>
<?php page_footer(); ?>
