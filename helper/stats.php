<?php
// NBA data helpers: the approved list of measures, seasons, teams, players and formatting.

/** Approved stat measures. Keys are player_stats column names, so they are safe to use in SQL. */
const MEASURES = [
    'ppg'          => ['label' => 'Points Per Game',      'short' => 'PPG', 'type' => 'num'],
    'rpg'          => ['label' => 'Rebounds Per Game',    'short' => 'RPG', 'type' => 'num'],
    'apg'          => ['label' => 'Assists Per Game',     'short' => 'APG', 'type' => 'num'],
    'spg'          => ['label' => 'Steals Per Game',      'short' => 'SPG', 'type' => 'num'],
    'bpg'          => ['label' => 'Blocks Per Game',      'short' => 'BPG', 'type' => 'num'],
    'tov'          => ['label' => 'Turnovers Per Game',   'short' => 'TOV', 'type' => 'num'],
    'minutes'      => ['label' => 'Minutes Per Game',     'short' => 'MIN', 'type' => 'num'],
    'fg_pct'       => ['label' => 'Field Goal %',         'short' => 'FG%', 'type' => 'pct'],
    'fg3_pct'      => ['label' => '3-Point %',            'short' => '3P%', 'type' => 'pct'],
    'ft_pct'       => ['label' => 'Free Throw %',         'short' => 'FT%', 'type' => 'pct'],
    'plus_minus'   => ['label' => 'Plus/Minus Per Game',  'short' => '+/-', 'type' => 'signed'],
    'games_played' => ['label' => 'Games Played',         'short' => 'GP',  'type' => 'int'],
];

const NOTE_CATEGORIES = ['Strength', 'Weakness', 'Trend', 'Injury', 'Matchup', 'Fantasy', 'Other'];

function measure_codes(): array
{
    return array_keys(MEASURES);
}

/** Format a stat for display; missing values show as "Unavailable" rather than 0. */
function fmt_measure(string $code, $value): string
{
    if ($value === null || $value === '') {
        return '<span class="muted" title="No data for this season">Unavailable</span>';
    }
    switch (MEASURES[$code]['type'] ?? 'num') {
        case 'pct':
            return e(number_format((float) $value * 100, 1) . '%');
        case 'int':
            return e((string) (int) $value);
        case 'signed':
            return e(sprintf('%+.1f', (float) $value));
        default:
            return e(number_format((float) $value, 1));
    }
}

/** Plain-text version for CSV export. */
function fmt_measure_plain(string $code, $value): string
{
    if ($value === null || $value === '') {
        return '';
    }
    switch (MEASURES[$code]['type'] ?? '') {
        case 'pct':
            return number_format((float) $value * 100, 1);
        case 'signed':
            return sprintf('%+.1f', (float) $value);
        default:
            return (string) $value;
    }
}

function all_seasons(): array
{
    return db()->query('SELECT season_id, label, is_current FROM seasons ORDER BY start_date DESC')->fetchAll();
}

function current_season(): array
{
    $s = db()->query('SELECT * FROM seasons WHERE is_current = 1 LIMIT 1')->fetch();
    return $s ?: ['season_id' => 0, 'label' => 'n/a'];
}

function season_exists(?int $id): bool
{
    if (!$id) {
        return false;
    }
    $st = db()->prepare('SELECT 1 FROM seasons WHERE season_id = ?');
    $st->execute([$id]);
    return (bool) $st->fetchColumn();
}

function all_teams(): array
{
    return db()->query('SELECT team_id, name, abbreviation FROM teams WHERE is_active = 1 ORDER BY name')->fetchAll();
}

function team_exists(?int $id): bool
{
    if (!$id) {
        return false;
    }
    $st = db()->prepare('SELECT 1 FROM teams WHERE team_id = ?');
    $st->execute([$id]);
    return (bool) $st->fetchColumn();
}

/** Players for the searchable picker: id, name, team and position. */
function picker_players(): array
{
    return db()->query(
        "SELECT p.player_id, p.first_name || ' ' || p.last_name AS name, p.position, t.abbreviation
         FROM players p LEFT JOIN teams t ON t.team_id = p.team_id
         ORDER BY p.last_name, p.first_name"
    )->fetchAll();
}

/** Keep only ids that exist in the players table. */
function existing_player_ids(array $ids): array
{
    if (!$ids) {
        return [];
    }
    $in = implode(',', array_fill(0, count($ids), '?'));
    $st = db()->prepare("SELECT player_id FROM players WHERE player_id IN ($in)");
    $st->execute(array_values($ids));
    return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
}

/** Time of the last successful data import, shown as "data refreshed". */
function last_refresh(): string
{
    $t = db()->query("SELECT finished_at FROM import_runs WHERE status = 'success' ORDER BY finished_at DESC LIMIT 1")->fetchColumn();
    return $t ? fmt_date($t) : 'never';
}

function player_link(int $id, string $name): string
{
    return '<a href="' . e(url('players/view.php', ['id' => $id])) . '">' . e($name) . '</a>';
}

function team_link(int $id, string $name): string
{
    return '<a href="' . e(url('teams/view.php', ['id' => $id])) . '">' . e($name) . '</a>';
}

/** Searchable checkbox (or radio) list of players. Filtering is done by js/app.js. */
function render_player_picker(string $field, array $selected, bool $multiple = true, string $id = 'player-picker'): void
{
    $players = picker_players();
    $selected = array_map('intval', $selected);
    $type = $multiple ? 'checkbox' : 'radio';
    $name = $multiple ? $field . '[]' : $field;
    echo '<div class="picker" id="' . e($id) . '">';
    echo '<input type="search" class="picker-search" placeholder="Search players by name or team..." aria-label="Search players">';
    echo '<div class="picker-selected muted"></div>';
    echo '<div class="picker-list">';
    foreach ($players as $p) {
        $checked = in_array((int) $p['player_id'], $selected, true) ? ' checked' : '';
        $label = $p['name'] . ' (' . ($p['abbreviation'] ?: 'FA') . ($p['position'] ? ', ' . $p['position'] : '') . ')';
        echo '<label class="picker-item"><input type="' . $type . '" name="' . e($name) . '" value="' . (int) $p['player_id'] . '"' . $checked . '> '
            . e($label) . '</label>';
    }
    echo '</div></div>';
}
