# NBA Stats Explorer

NBA Stats Explorer is a PHP and SQLite website for looking up NBA player and team stats for the 2026-27 season. Logged-in users can save player watchlists, compare players side by side, write scouting notes, build custom stat reports, and play the Starting Five Challenge. Admins can manage user accounts.

## Requirements

- PHP 8 with the `pdo_sqlite` extension (already included in GitHub Codespaces and XAMPP)
- No other installs are needed to run the site. Python is only needed to download new NBA data (see below).

## Setup

1. Open a terminal in the project folder (the folder with `index.php`).
2. Build the database:

   ```
   php db/setup.php
   ```

   This creates `db/nba.db` with the NBA data from `db/data` and the demo users. Running it again resets everything back to the starting demo data.

3. Start the site:

   ```
   php -S localhost:8000 router.php
   ```

4. Open http://localhost:8000 in the browser. In Codespaces, open the forwarded port 8000.

`router.php` blocks anyone from downloading the database, schema and CSV files in `db/`, and from opening the internal folders (`helper/`, `security/`, `includes/`), hidden files such as `.git`, and the shared `_*.php` files. It also catches tricks like `/x/../db/nba.db`. Always start the site with it. If the site runs on Apache (XAMPP), `db/.htaccess` blocks the `db/` folder.

## Test accounts

| Username | Password | Role |
| --- | --- | --- |
| bsmith | mysecret | admin |
| pjones | acrobat | user |
| admin | AdminPass123 | admin |
| hoopsfan23 | Password123 | user |

The other demo users also use `Password123`. `clutch_kay` is deactivated and can't log in.

## Features

- **Seasons**: Only current season 26-27 is supported with data. Season implemented in database and site to allow for expansion in the future if wanted.
- **Players and Teams**: search and filter players, view a player's stats, view standings and team pages. Visitors can use these without logging in.
- **Watchlists**: create, view, edit and delete lists of players.
- **Comparisons**: compare 2 or more players across chosen stats for a season.
- **Scouting Notes**: write notes about a player or team with a category and a 1 to 5 impact rating.
- **Reports**: build a stat table for the whole league, a team, a position or one of your watchlists.
- **Starting Five Challenge**: pick one player from each of five random teams to hit points, rebounds and assists targets.
- **Profile**: change your password or delete your account.
- **Admin (admins only)**: list all users with their saved-item counts, add a user with a role, change a role, deactivate, reset a password, or delete a user.

## Security

- Passwords are stored with `password_hash()` and checked with `password_verify()`.
- Every form has a CSRF token.
- Login locks for 60 seconds after 5 failed tries.
- Every page that needs an account calls `require_login()`. Every admin page calls `require_role('admin')`, and other users get a 403 page.
- Users can only open, edit or delete their own watchlists, comparisons, notes, reports and game rounds.
- An admin can't demote, deactivate or delete themselves, and the last active admin can't be removed.

## Updating NBA data

Data comes from NBA.com. stats.nba.com blocks cloud servers, so download new data on your own computer:

```
pip install nba_api
python db/fetch_nba_data.py --season 2026-27 --out db/data
php db/import.php
```

`db/import.php` only updates the NBA tables and leaves users and their saved content alone. Each run is logged in the `import_runs` table.

## Folder structure

| Folder | What's in it |
| --- | --- |
| `db/` | Database connection, schema, setup and import scripts, CSV data |
| `security/` | Sessions, CSRF tokens, login and role checks |
| `helper/` | Shared functions, stat formatting, game logic |
| `includes/` | Page start-up, header and footer |
| `user/` | Login, register, logout, profile |
| `players/`, `teams/` | Player and team pages |
| `watchlists/`, `comparisons/`, `notes/`, `reports/` | Saved-content pages for logged-in users |
| `game/` | Starting Five Challenge |
| `admin/` | User management (admins only) |
| `css/`, `js/` | Styles and page scripts |
