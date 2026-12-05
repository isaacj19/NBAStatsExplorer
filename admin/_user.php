<?php
// Shared admin user logic: load a user, last-admin checks and the add/edit form.

/** Load any user by id for the admin pages; otherwise show 404. */
function admin_find_user(?int $id): array
{
    if (!$id) {
        not_found('User');
    }
    $st = db()->prepare('SELECT * FROM users WHERE user_id = ?');
    $st->execute([$id]);
    $u = $st->fetch();
    if (!$u) {
        not_found('User');
    }
    return $u;
}

/** True if this user is the only active admin left. */
function is_last_admin(array $u): bool
{
    return $u['role'] === 'admin' && (int) $u['is_active'] === 1 && admin_count() <= 1;
}

/**
 * Read and validate the add/edit form. Returns [values, errors].
 * On edit ($existing given) the password is optional and only changes when filled in.
 */
function admin_user_from_post(?array $existing = null): array
{
    $v = [
        'username'  => input_str('username'),
        'role'      => input_str('role'),
        'is_active' => isset($_POST['is_active']) ? 1 : 0,
    ];
    $password = (string) ($_POST['password'] ?? '');
    $confirm = (string) ($_POST['confirm_password'] ?? '');
    $errors = [];

    if ($err = validate_username($v['username'])) {
        $errors['username'] = $err;
    } elseif (username_taken($v['username'], $existing ? (int) $existing['user_id'] : 0)) {
        $errors['username'] = 'That username is already taken.';
    }
    if (!in_array($v['role'], ROLES, true)) {
        $errors['role'] = 'Choose a valid role.';
    }
    if ($existing === null || $password !== '' || $confirm !== '') {
        if ($err = validate_password($password, $confirm)) {
            $errors['password'] = $err;
        }
    }

    if ($existing !== null) {
        $isSelf = (int) $existing['user_id'] === current_user_id();
        $losesAdmin = $v['role'] !== 'admin' || $v['is_active'] === 0;
        if ($isSelf && $losesAdmin) {
            $errors['role'] = 'You cannot remove your own admin role or deactivate yourself.';
        } elseif ($losesAdmin && is_last_admin($existing)) {
            $errors['role'] = 'This is the only active admin. Make another user an admin first.';
        }
    }

    $v['password'] = $password;
    return [$v, $errors];
}

function render_admin_user_form(string $action, array $v, array $errors, bool $isNew, string $cancelUrl): void
{
    ?>
    <form method="post" action="<?= e($action) ?>" class="card narrow" novalidate>
        <?= csrf_field() ?>
        <label for="username">Username *</label>
        <input type="text" id="username" name="username" value="<?= e($v['username']) ?>" maxlength="30" autocomplete="off" required>
        <div class="small muted">3 to 30 letters, numbers or underscores.</div>
        <?= field_error($errors, 'username') ?>

        <label for="role">Role *</label>
        <select id="role" name="role">
            <?php foreach (ROLES as $r): ?>
                <option value="<?= e($r) ?>"<?= $v['role'] === $r ? ' selected' : '' ?>><?= e(ucfirst($r)) ?></option>
            <?php endforeach; ?>
        </select>
        <?= field_error($errors, 'role') ?>

        <label class="mt"><input type="checkbox" name="is_active" value="1"<?= $v['is_active'] ? ' checked' : '' ?>> Account is active</label>
        <div class="small muted">Inactive users cannot log in. Their saved content is kept.</div>

        <label for="password"><?= $isNew ? 'Password *' : 'New Password' ?></label>
        <input type="password" id="password" name="password" autocomplete="new-password"<?= $isNew ? ' required' : '' ?>>
        <div class="small muted"><?= $isNew ? 'At least 8 characters, with a letter and a number.' : 'Leave blank to keep the current password.' ?></div>
        <?= field_error($errors, 'password') ?>
        <label for="confirm_password">Confirm Password</label>
        <input type="password" id="confirm_password" name="confirm_password" autocomplete="new-password">

        <div class="form-actions">
            <button type="submit" class="btn btn-primary"><?= $isNew ? 'Add User' : 'Save Changes' ?></button>
            <a href="<?= e($cancelUrl) ?>" class="btn btn-light">Cancel</a>
        </div>
    </form>
    <?php
}
