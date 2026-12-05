<?php
// Shared custom-report logic: ownership lookup, validation, save, running the report and the form.

const REPORT_SCOPES = ['league' => 'Whole league', 'team' => 'One team', 'position' => 'One position', 'watchlist' => 'One of my watchlists'];
const REPORT_POSITIONS = ['G' => 'Guards', 'F' => 'Forwards', 'C' => 'Centers'];
const REPORT_LIMITS = [10, 25, 50, 100];
const REPORT_MAX_COLUMNS = 8;

function owned_report(?int $id): array
{
    if (!$id) {
        not_found('Report');
    }
    $st = db()->prepare(
        'SELECT r.*, s.label AS season_label FROM reports r JOIN seasons s ON s.season_id = r.season_id
         WHERE r.report_id = ? AND r.user_id = ?'
    );
    $st->execute([$id, current_user_id()]);
    $r = $st->fetch();
    if (!$r) {
        not_found('Report');
    }
    return $r;
}

/** The report's chosen columns, in the order they were saved. Only approved measure codes are returned. */
function report_columns(int $id): array
{
    $st = db()->prepare('SELECT measure_code FROM report_columns WHERE report_id = ? ORDER BY sort_order');
    $st->execute([$id]);
    return array_values(array_intersect($st->fetchAll(PDO::FETCH_COLUMN), measure_codes()));
}

/** The signed-in user's watchlists, for the scope dropdown. */
function my_watchlists(): array
{
    $st = db()->prepare('SELECT watchlist_id, name FROM watchlists WHERE user_id = ? ORDER BY name');
    $st->execute([current_user_id()]);
    return $st->fetchAll(PDO::FETCH_KEY_PAIR);
}

/** Human-readable description of who a report includes. Returns null if its watchlist no longer exists. */
function report_scope_label(array $r): ?string
{
    switch ($r['scope_type']) {
        case 'team':
            $st = db()->prepare('SELECT name FROM teams WHERE team_id = ?');
            $st->execute([(int) $r['scope_value']]);
            return 'Team: ' . ($st->fetchColumn() ?: 'unknown team');
        case 'position':
            return 'Position: ' . (REPORT_POSITIONS[$r['scope_value']] ?? $r['scope_value']);
        case 'watchlist':
            $name = my_watchlists()[(int) $r['scope_value']] ?? null;
            return $name === null ? null : 'Watchlist: ' . $name;
        default:
            return 'Whole league';
    }
}

function report_from_post(): array
{
    $v = [
        'name'         => input_str('name'),
        'season_id'    => input_int('season_id', $_POST),
        'scope_type'   => input_str('scope_type'),
        'scope_value'  => null,
        'columns'      => input_allowed_list('columns', measure_codes()),
        'sort_measure' => input_str('sort_measure'),
        'sort_dir'     => input_str('sort_dir') === 'asc' ? 'asc' : 'desc',
        'min_games'    => filter_var($_POST['min_games'] ?? '', FILTER_VALIDATE_INT),
        'row_limit'    => filter_var($_POST['row_limit'] ?? '', FILTER_VALIDATE_INT),
        // keep every scope choice so the form can redisplay it after an error
        'scope_team'      => input_int('scope_team', $_POST),
        'scope_position'  => input_str('scope_position'),
        'scope_watchlist' => input_int('scope_watchlist', $_POST),
    ];
    $errors = [];

    if ($v['name'] === '') {
        $errors['name'] = 'Name is required.';
    } elseif (str_len($v['name']) > 100) {
        $errors['name'] = 'Name must be 100 characters or fewer.';
    }
    if (!season_exists($v['season_id'])) {
        $errors['season_id'] = 'Choose a season.';
    }

    switch ($v['scope_type']) {
        case 'league':
            break;
        case 'team':
            if (!team_exists($v['scope_team'])) {
                $errors['scope'] = 'Choose a team.';
            }
            $v['scope_value'] = (string) $v['scope_team'];
            break;
        case 'position':
            if (!isset(REPORT_POSITIONS[$v['scope_position']])) {
                $errors['scope'] = 'Choose a position.';
            }
            $v['scope_value'] = $v['scope_position'];
            break;
        case 'watchlist':
            if (!$v['scope_watchlist'] || !isset(my_watchlists()[$v['scope_watchlist']])) {
                $errors['scope'] = 'Choose one of your watchlists.';
            }
            $v['scope_value'] = (string) $v['scope_watchlist'];
            break;
        default:
            $errors['scope'] = 'Choose who the report includes.';
            $v['scope_type'] = 'league';
    }

    $raw = $_POST['columns'] ?? [];
    if (has_duplicates('columns')) {
        $errors['columns'] = 'The same column was selected more than once.';
    } elseif (!$v['columns']) {
        $errors['columns'] = 'Choose at least one column.';
    } elseif (is_array($raw) && count($raw) !== count($v['columns'])) {
        $errors['columns'] = 'Choose columns from the list only.';
    } elseif (count($v['columns']) > REPORT_MAX_COLUMNS) {
        $errors['columns'] = 'Choose at most ' . REPORT_MAX_COLUMNS . ' columns.';
    }
    if (!in_array($v['sort_measure'], measure_codes(), true)) {
        $errors['sort_measure'] = 'Choose a stat to sort by.';
    }
    if ($v['min_games'] === false || $v['min_games'] < 0 || $v['min_games'] > 82) {
        $errors['min_games'] = 'Minimum games must be a whole number from 0 to 82.';
        $v['min_games'] = 0;
    }
    if (!in_array($v['row_limit'], REPORT_LIMITS, true)) {
        $errors['row_limit'] = 'Choose how many rows to show.';
        $v['row_limit'] = 25;
    }
    return [$v, $errors];
}

function save_report(array $v, ?int $id = null): int
{
    $pdo = db();
    $pdo->beginTransaction();
    $data = [$v['season_id'], $v['name'], $v['scope_type'], $v['scope_value'], $v['sort_measure'], $v['sort_dir'], $v['min_games'], $v['row_limit']];
    if ($id === null) {
        $pdo->prepare('INSERT INTO reports (season_id, name, scope_type, scope_value, sort_measure, sort_dir, min_games, row_limit, user_id)
                       VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute(array_merge($data, [current_user_id()]));
        $id = (int) $pdo->lastInsertId();
    } else {
        $pdo->prepare("UPDATE reports SET season_id = ?, name = ?, scope_type = ?, scope_value = ?, sort_measure = ?, sort_dir = ?,
                       min_games = ?, row_limit = ?, updated_at = datetime('now') WHERE report_id = ? AND user_id = ?")
            ->execute(array_merge($data, [$id, current_user_id()]));
        $pdo->prepare('DELETE FROM report_columns WHERE report_id = ?')->execute([$id]);
    }
    $ins = $pdo->prepare('INSERT INTO report_columns (report_id, measure_code, sort_order) VALUES (?, ?, ?)');
    foreach ($v['columns'] as $i => $code) {
        $ins->execute([$id, $code, $i]);
    }
    $pdo->commit();
    return $id;
}

/**
 * Run a saved report against the current data (player_stats JOIN players LEFT JOIN teams,
 * plus watchlist_players for watchlist reports). Returns null if its watchlist no longer exists.
 *
 * Column and sort names become part of the SQL, so they are checked against the approved
 * measure list here; every value goes in as a bound parameter.
 */
function run_report(array $r, array $columns): ?array
{
    $allowed = measure_codes();
    $columns = array_values(array_intersect($columns, $allowed));
    $sort = in_array($r['sort_measure'], $allowed, true) ? $r['sort_measure'] : 'ppg';
    $dir = $r['sort_dir'] === 'asc' ? 'ASC' : 'DESC';
    $select = implode(', ', array_map(fn($c) => 's.' . $c, array_unique(array_merge($columns, [$sort]))));

    $join = '';
    $where = ['s.season_id = :season', 'COALESCE(s.games_played, 0) >= :min_games'];
    $params = [':season' => (int) $r['season_id'], ':min_games' => (int) $r['min_games']];

    switch ($r['scope_type']) {
        case 'team':
            $where[] = 'p.team_id = :team';
            $params[':team'] = (int) $r['scope_value'];
            break;
        case 'position':
            $where[] = "('-' || p.position || '-') LIKE :pos";
            $params[':pos'] = '%-' . $r['scope_value'] . '-%';
            break;
        case 'watchlist':
            if (!isset(my_watchlists()[(int) $r['scope_value']])) {
                return null; // the watchlist was deleted
            }
            $join = 'JOIN watchlist_players wp ON wp.player_id = p.player_id AND wp.watchlist_id = :watchlist';
            $params[':watchlist'] = (int) $r['scope_value'];
            break;
    }

    $sql = "SELECT p.player_id, p.first_name || ' ' || p.last_name AS name, p.position, t.team_id, t.abbreviation, $select
            FROM player_stats s
            JOIN players p ON p.player_id = s.player_id
            $join
            LEFT JOIN teams t ON t.team_id = p.team_id
            WHERE " . implode(' AND ', $where) . "
            ORDER BY s.$sort IS NULL, s.$sort $dir, p.last_name
            LIMIT " . (int) $r['row_limit'];
    $st = db()->prepare($sql);
    // Bind numbers as integers: SQLite compares a computed value like COALESCE(...) against a
    // text-bound number as text, which would make "games >= 5" always false.
    foreach ($params as $key => $value) {
        $st->bindValue($key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $st->execute();
    return $st->fetchAll();
}

/** Form values from a saved report (for the edit page). */
function report_values(array $r): array
{
    return [
        'name' => $r['name'], 'season_id' => (int) $r['season_id'], 'scope_type' => $r['scope_type'],
        'columns' => report_columns((int) $r['report_id']), 'sort_measure' => $r['sort_measure'], 'sort_dir' => $r['sort_dir'],
        'min_games' => (int) $r['min_games'], 'row_limit' => (int) $r['row_limit'],
        'scope_team' => $r['scope_type'] === 'team' ? (int) $r['scope_value'] : null,
        'scope_position' => $r['scope_type'] === 'position' ? $r['scope_value'] : '',
        'scope_watchlist' => $r['scope_type'] === 'watchlist' ? (int) $r['scope_value'] : null,
    ];
}

function render_report_form(string $action, array $v, array $errors, string $submitLabel, string $cancelUrl): void
{
    $watchlists = my_watchlists();
    ?>
    <form method="post" action="<?= e($action) ?>" class="card" novalidate>
        <?= csrf_field() ?>
        <label for="name">Report Name *</label>
        <input type="text" id="name" name="name" value="<?= e($v['name']) ?>" maxlength="100" required>
        <?= field_error($errors, 'name') ?>

        <div class="check-grid" style="grid-template-columns: 1fr 1fr">
            <div>
                <label for="season_id">Season *</label>
                <select id="season_id" name="season_id">
                    <?php foreach (all_seasons() as $s): ?>
                        <option value="<?= (int) $s['season_id'] ?>"<?= (int) $v['season_id'] === (int) $s['season_id'] ? ' selected' : '' ?>>
                            <?= e($s['label']) ?><?= $s['is_current'] ? ' (current)' : '' ?></option>
                    <?php endforeach; ?>
                </select>
                <?= field_error($errors, 'season_id') ?>
            </div>
            <div>
                <label for="scope_type">Who to include *</label>
                <select id="scope_type" name="scope_type" data-scope-toggle>
                    <?php foreach (REPORT_SCOPES as $code => $label): ?>
                        <option value="<?= e($code) ?>"<?= $v['scope_type'] === $code ? ' selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
                <div data-scope-panel="team">
                    <select name="scope_team" aria-label="Team">
                        <option value="">Choose a team</option>
                        <?php foreach (all_teams() as $t): ?>
                            <option value="<?= (int) $t['team_id'] ?>"<?= (int) $v['scope_team'] === (int) $t['team_id'] ? ' selected' : '' ?>><?= e($t['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div data-scope-panel="position">
                    <select name="scope_position" aria-label="Position">
                        <option value="">Choose a position</option>
                        <?php foreach (REPORT_POSITIONS as $code => $label): ?>
                            <option value="<?= e($code) ?>"<?= $v['scope_position'] === $code ? ' selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div data-scope-panel="watchlist">
                    <?php if (!$watchlists): ?>
                        <p class="muted small">You have no watchlists yet. <a href="<?= e(url('watchlists/create.php')) ?>">Create one</a> first.</p>
                    <?php else: ?>
                        <select name="scope_watchlist" aria-label="Watchlist">
                            <option value="">Choose a watchlist</option>
                            <?php foreach ($watchlists as $id => $name): ?>
                                <option value="<?= (int) $id ?>"<?= (int) $v['scope_watchlist'] === (int) $id ? ' selected' : '' ?>><?= e($name) ?></option>
                            <?php endforeach; ?>
                        </select>
                    <?php endif; ?>
                </div>
                <?= field_error($errors, 'scope') ?>
            </div>
        </div>

        <fieldset>
            <legend>Columns * <span class="muted small">(1 to <?= REPORT_MAX_COLUMNS ?>)</span></legend>
            <div class="check-grid">
                <?php foreach (MEASURES as $code => $m): ?>
                    <label><input type="checkbox" name="columns[]" value="<?= e($code) ?>"<?= in_array($code, $v['columns'], true) ? ' checked' : '' ?>> <?= e($m['label']) ?></label>
                <?php endforeach; ?>
            </div>
        </fieldset>
        <?= field_error($errors, 'columns') ?>

        <div class="check-grid" style="grid-template-columns: 2fr 1fr 1fr 1fr">
            <div>
                <label for="sort_measure">Sort by *</label>
                <select id="sort_measure" name="sort_measure">
                    <?php foreach (MEASURES as $code => $m): ?>
                        <option value="<?= e($code) ?>"<?= $v['sort_measure'] === $code ? ' selected' : '' ?>><?= e($m['label']) ?></option>
                    <?php endforeach; ?>
                </select>
                <?= field_error($errors, 'sort_measure') ?>
            </div>
            <div>
                <label for="sort_dir">Order</label>
                <select id="sort_dir" name="sort_dir">
                    <option value="desc"<?= $v['sort_dir'] === 'desc' ? ' selected' : '' ?>>Highest first</option>
                    <option value="asc"<?= $v['sort_dir'] === 'asc' ? ' selected' : '' ?>>Lowest first</option>
                </select>
            </div>
            <div>
                <label for="min_games">Min. games played</label>
                <input type="number" id="min_games" name="min_games" min="0" max="82" value="<?= (int) $v['min_games'] ?>">
                <?= field_error($errors, 'min_games') ?>
            </div>
            <div>
                <label for="row_limit">Rows</label>
                <select id="row_limit" name="row_limit">
                    <?php foreach (REPORT_LIMITS as $n): ?>
                        <option value="<?= $n ?>"<?= (int) $v['row_limit'] === $n ? ' selected' : '' ?>>Top <?= $n ?></option>
                    <?php endforeach; ?>
                </select>
                <?= field_error($errors, 'row_limit') ?>
            </div>
        </div>
        <div class="form-actions">
            <button type="submit" class="btn btn-primary"><?= e($submitLabel) ?></button>
            <a href="<?= e($cancelUrl) ?>" class="btn btn-light">Cancel</a>
        </div>
    </form>
    <?php
}
