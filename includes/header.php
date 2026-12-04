<?php
// Shared page header. Navigation depends on the role: visitor, user or admin.
$navLinks = [['index.php', 'Home'], ['players/index.php', 'Players'], ['teams/index.php', 'Teams']];
if (is_logged_in()) {
    $navLinks[] = ['watchlists/index.php', 'Watchlists'];
    $navLinks[] = ['comparisons/index.php', 'Comparisons'];
    $navLinks[] = ['notes/index.php', 'Notes'];
    $navLinks[] = ['reports/index.php', 'Reports'];
    $navLinks[] = ['game/index.php', 'Starting Five'];
    if (is_admin()) {
        $navLinks[] = ['admin/index.php', 'Admin'];
    }
}
$here = substr($_SERVER['SCRIPT_NAME'] ?? '', strlen(base_path()) + 1);
$section = strpos($here, '/') !== false ? strstr($here, '/', true) : $here;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle ?? 'NBA Stats Explorer') ?> | NBA Stats Explorer</title>
    <link rel="stylesheet" href="<?= e(url('css/styles.css')) ?>">
    <script src="<?= e(url('js/app.js')) ?>" defer></script>
</head>
<body>
    <header>
        <div class="nav-container">
            <a href="<?= e(url('index.php')) ?>" class="logo">🏀 NBA Stats Explorer</a>
            <nav>
                <?php foreach ($navLinks as [$path, $label]):
                    $linkSection = strpos($path, '/') !== false ? strstr($path, '/', true) : $path; ?>
                    <a href="<?= e(url($path)) ?>"<?= $linkSection === $section ? ' class="active"' : '' ?>><?= e($label) ?></a>
                <?php endforeach; ?>
                <?php if (is_logged_in()): ?>
                    <a href="<?= e(url('user/profile.php')) ?>"<?= $section === 'user' ? ' class="active"' : '' ?>>
                        <?= e(current_username()) ?><?= is_admin() ? ' (admin)' : '' ?>
                    </a>
                    <form method="post" action="<?= e(url('user/logout.php')) ?>" class="inline-form">
                        <?= csrf_field() ?>
                        <button type="submit" class="link-button logout">Logout</button>
                    </form>
                <?php else: ?>
                    <a href="<?= e(url('user/register.php')) ?>">Register</a>
                    <a href="<?= e(url('user/login.php')) ?>" class="btn btn-primary">Login</a>
                <?php endif; ?>
            </nav>
        </div>
    </header>
    <main class="container">
        <?= render_flashes() ?>
