-- NBA Stats Explorer schema (SQLite)
-- Reference data (teams, seasons, players, stats) is maintained by the import process.
-- User content (watchlists, comparisons, notes, reports, game rounds) belongs to one user each.

PRAGMA foreign_keys = ON;

CREATE TABLE IF NOT EXISTS teams (
    team_id      INTEGER PRIMARY KEY,
    name         TEXT NOT NULL,
    abbreviation TEXT NOT NULL UNIQUE,
    city         TEXT NOT NULL,
    conference   TEXT NOT NULL CHECK (conference IN ('East', 'West')),
    division     TEXT NOT NULL,
    arena        TEXT,
    is_active    INTEGER NOT NULL DEFAULT 1   -- 0 = no longer in the league (kept for saved notes and game history)
);

CREATE TABLE IF NOT EXISTS seasons (
    season_id  INTEGER PRIMARY KEY,
    label      TEXT NOT NULL UNIQUE,          -- e.g. 2026-27
    start_date TEXT NOT NULL,
    end_date   TEXT NOT NULL,
    is_current INTEGER NOT NULL DEFAULT 0
);

CREATE TABLE IF NOT EXISTS players (
    player_id     INTEGER PRIMARY KEY,
    first_name    TEXT NOT NULL,
    last_name     TEXT NOT NULL,
    team_id       INTEGER REFERENCES teams (team_id) ON DELETE SET NULL,
    jersey_number TEXT,
    position      TEXT,
    height        TEXT,
    weight        TEXT,
    college       TEXT,
    country       TEXT,
    draft_year    INTEGER,
    draft_round   INTEGER,
    draft_number  INTEGER
);
CREATE INDEX IF NOT EXISTS idx_players_team ON players (team_id);

CREATE TABLE IF NOT EXISTS player_stats (
    stat_id      INTEGER PRIMARY KEY,
    player_id    INTEGER NOT NULL REFERENCES players (player_id) ON DELETE CASCADE,
    season_id    INTEGER NOT NULL REFERENCES seasons (season_id),
    games_played INTEGER,
    minutes      REAL,
    ppg          REAL,
    rpg          REAL,
    apg          REAL,
    spg          REAL,
    bpg          REAL,
    tov          REAL,
    fg_pct       REAL,
    fg3_pct      REAL,
    ft_pct       REAL,
    plus_minus   REAL,                        -- per game; blank until imported
    UNIQUE (player_id, season_id)
);

CREATE TABLE IF NOT EXISTS team_stats (
    team_stat_id INTEGER PRIMARY KEY,
    team_id      INTEGER NOT NULL REFERENCES teams (team_id) ON DELETE CASCADE,
    season_id    INTEGER NOT NULL REFERENCES seasons (season_id),
    wins         INTEGER NOT NULL DEFAULT 0,
    losses       INTEGER NOT NULL DEFAULT 0,
    UNIQUE (team_id, season_id)
);

CREATE TABLE IF NOT EXISTS import_runs (
    run_id       INTEGER PRIMARY KEY,
    started_at   TEXT NOT NULL,
    finished_at  TEXT,
    status       TEXT NOT NULL CHECK (status IN ('success', 'failed', 'running')),
    rows_updated INTEGER NOT NULL DEFAULT 0,
    message      TEXT
);

CREATE TABLE IF NOT EXISTS users (
    user_id       INTEGER PRIMARY KEY,
    username      TEXT NOT NULL UNIQUE COLLATE NOCASE,
    password_hash TEXT NOT NULL,
    role          TEXT NOT NULL DEFAULT 'user' CHECK (role IN ('admin', 'user')),
    is_active     INTEGER NOT NULL DEFAULT 1,
    created_at    TEXT NOT NULL DEFAULT (datetime('now')),
    last_login_at TEXT
);

-- CRUD set 1: watchlists
CREATE TABLE IF NOT EXISTS watchlists (
    watchlist_id INTEGER PRIMARY KEY,
    user_id      INTEGER NOT NULL REFERENCES users (user_id) ON DELETE CASCADE,
    name         TEXT NOT NULL,
    description  TEXT,
    created_at   TEXT NOT NULL DEFAULT (datetime('now')),
    updated_at   TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE TABLE IF NOT EXISTS watchlist_players (
    watchlist_id INTEGER NOT NULL REFERENCES watchlists (watchlist_id) ON DELETE CASCADE,
    player_id    INTEGER NOT NULL REFERENCES players (player_id) ON DELETE CASCADE,
    PRIMARY KEY (watchlist_id, player_id)
);

-- CRUD set 2: saved comparisons
CREATE TABLE IF NOT EXISTS comparisons (
    comparison_id INTEGER PRIMARY KEY,
    user_id       INTEGER NOT NULL REFERENCES users (user_id) ON DELETE CASCADE,
    season_id     INTEGER NOT NULL REFERENCES seasons (season_id),
    title         TEXT NOT NULL,
    created_at    TEXT NOT NULL DEFAULT (datetime('now')),
    updated_at    TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE TABLE IF NOT EXISTS comparison_players (
    comparison_id INTEGER NOT NULL REFERENCES comparisons (comparison_id) ON DELETE CASCADE,
    player_id     INTEGER NOT NULL REFERENCES players (player_id) ON DELETE CASCADE,
    PRIMARY KEY (comparison_id, player_id)
);
CREATE TABLE IF NOT EXISTS comparison_measures (
    comparison_id INTEGER NOT NULL REFERENCES comparisons (comparison_id) ON DELETE CASCADE,
    measure_code  TEXT NOT NULL,
    PRIMARY KEY (comparison_id, measure_code)
);

-- CRUD set 4: scouting notes (target is exactly one player or one team)
CREATE TABLE IF NOT EXISTS scouting_notes (
    note_id    INTEGER PRIMARY KEY,
    user_id    INTEGER NOT NULL REFERENCES users (user_id) ON DELETE CASCADE,
    player_id  INTEGER REFERENCES players (player_id) ON DELETE CASCADE,
    team_id    INTEGER REFERENCES teams (team_id) ON DELETE CASCADE,
    title      TEXT NOT NULL,
    category   TEXT NOT NULL,
    rating     INTEGER NOT NULL CHECK (rating BETWEEN 1 AND 5),
    body       TEXT NOT NULL,
    created_at TEXT NOT NULL DEFAULT (datetime('now')),
    updated_at TEXT NOT NULL DEFAULT (datetime('now')),
    CHECK ((player_id IS NULL) <> (team_id IS NULL))
);

-- CRUD set 5: custom report definitions
CREATE TABLE IF NOT EXISTS reports (
    report_id   INTEGER PRIMARY KEY,
    user_id     INTEGER NOT NULL REFERENCES users (user_id) ON DELETE CASCADE,
    season_id   INTEGER NOT NULL REFERENCES seasons (season_id),
    name        TEXT NOT NULL,
    scope_type  TEXT NOT NULL CHECK (scope_type IN ('league', 'team', 'position', 'watchlist')),
    scope_value TEXT,
    sort_measure TEXT NOT NULL,
    sort_dir    TEXT NOT NULL DEFAULT 'desc' CHECK (sort_dir IN ('asc', 'desc')),
    min_games   INTEGER NOT NULL DEFAULT 0,
    row_limit   INTEGER NOT NULL DEFAULT 25,
    created_at  TEXT NOT NULL DEFAULT (datetime('now')),
    updated_at  TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE TABLE IF NOT EXISTS report_columns (
    report_id    INTEGER NOT NULL REFERENCES reports (report_id) ON DELETE CASCADE,
    measure_code TEXT NOT NULL,
    sort_order   INTEGER NOT NULL DEFAULT 0,
    PRIMARY KEY (report_id, measure_code)
);

-- Interactive use case: Starting Five Challenge
-- A round deals 5 random teams (repeats allowed), revealed one per pick. From each team the user
-- picks one player and places him in an open slot (G1, G2, F1, F2, C). Hit all three targets to win.
CREATE TABLE IF NOT EXISTS game_rounds (
    round_id     INTEGER PRIMARY KEY,
    user_id      INTEGER NOT NULL REFERENCES users (user_id) ON DELETE CASCADE,
    season_id    INTEGER NOT NULL REFERENCES seasons (season_id),
    difficulty   TEXT NOT NULL CHECK (difficulty IN ('easy', 'medium', 'hard')),
    target_ppg   REAL NOT NULL,
    target_rpg   REAL NOT NULL,
    target_apg   REAL NOT NULL,
    total_ppg    REAL,
    total_rpg    REAL,
    total_apg    REAL,
    status       TEXT NOT NULL DEFAULT 'in_progress' CHECK (status IN ('in_progress', 'won', 'lost')),
    created_at   TEXT NOT NULL DEFAULT (datetime('now')),
    completed_at TEXT
);
CREATE TABLE IF NOT EXISTS round_picks (
    round_id  INTEGER NOT NULL REFERENCES game_rounds (round_id) ON DELETE CASCADE,
    pick_no   INTEGER NOT NULL CHECK (pick_no BETWEEN 1 AND 5),
    team_id   INTEGER NOT NULL REFERENCES teams (team_id),   -- the team dealt for this pick
    player_id INTEGER REFERENCES players (player_id),        -- filled in when the user picks
    slot      TEXT CHECK (slot IN ('G1', 'G2', 'F1', 'F2', 'C')),
    picked_at TEXT,
    PRIMARY KEY (round_id, pick_no),
    UNIQUE (round_id, slot),
    UNIQUE (round_id, player_id)
);
