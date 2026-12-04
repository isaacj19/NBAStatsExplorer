<?php
// Shown when a logged-in user opens a page their role does not allow.
require_once __DIR__ . '/includes/init.php';

http_response_code(403);
page_header('Unauthorized');
?>
<div class="card narrow">
    <h2>403: Not Authorized</h2>
    <p>Your account (<?= e(current_username() ?: 'visitor') ?>, role: <?= e(current_role() ?? 'visitor') ?>) does not have permission to view that page.</p>
    <p class="muted">If you think this is a mistake, contact a site administrator.</p>
    <p><a class="btn btn-primary" href="<?= e(url('index.php')) ?>">Back to Home</a></p>
</div>
<?php page_footer(); ?>
