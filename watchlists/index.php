<?php
// Watchlists CRUD: Read (list of the signed-in user's watchlists).
require_once __DIR__ . '/../includes/init.php';
require_login();

$st = db()->prepare(
    "SELECT w.watchlist_id, w.name, w.description, w.updated_at,
            COUNT(wp.player_id) AS player_count,
            GROUP_CONCAT(p.first_name || ' ' || p.last_name, ', ') AS players
     FROM watchlists w
     LEFT JOIN watchlist_players wp ON wp.watchlist_id = w.watchlist_id
     LEFT JOIN players p ON p.player_id = wp.player_id
     WHERE w.user_id = ?
     GROUP BY w.watchlist_id
     ORDER BY w.updated_at DESC"
);
$st->execute([current_user_id()]);
$lists = $st->fetchAll();

page_header('My Watchlists');
?>
<div class="page-head">
    <h2>My Player Watchlists</h2>
    <a href="<?= e(url('watchlists/create.php')) ?>" class="btn btn-primary">+ New Watchlist</a>
</div>
<?php if (!$lists): ?>
    <div class="card"><p>You don't have any watchlists yet. <a href="<?= e(url('watchlists/create.php')) ?>">Create your first watchlist</a> to track players you follow.</p></div>
<?php else: ?>
<div class="card-grid">
    <?php foreach ($lists as $w): ?>
        <div class="card">
            <div class="card-header">
                <h3 style="margin:0"><a href="<?= e(url('watchlists/view.php', ['id' => $w['watchlist_id']])) ?>"><?= e($w['name']) ?></a></h3>
                <span class="badge"><?= (int) $w['player_count'] ?> players</span>
            </div>
            <?php if ($w['description']): ?><p><?= e($w['description']) ?></p><?php endif; ?>
            <p class="small"><strong>Tracked:</strong> <?= e($w['players']) ?></p>
            <p class="muted small">Updated <?= e(fmt_date($w['updated_at'])) ?></p>
            <div class="actions">
                <a href="<?= e(url('watchlists/view.php', ['id' => $w['watchlist_id']])) ?>" class="btn btn-primary btn-sm">View</a>
                <a href="<?= e(url('watchlists/edit.php', ['id' => $w['watchlist_id']])) ?>" class="btn btn-secondary btn-sm">Edit</a>
                <a href="<?= e(url('watchlists/delete.php', ['id' => $w['watchlist_id']])) ?>" class="btn btn-danger btn-sm">Delete</a>
            </div>
        </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>
<?php page_footer(); ?>
