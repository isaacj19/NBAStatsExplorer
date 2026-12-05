"""
Downloads current NBA data from stats.nba.com with the nba_api library and writes CSV files
in the same format as the files in db/data (the columns db/import.php expects):
    players.csv, player_stats_<season>.csv, team_stats_<season>.csv
Then load them in the app with:  php db/import.php

Run this on your own computer, not in Codespaces (stats.nba.com ignores cloud servers).
teams.csv and seasons.csv are maintained by hand (arena, conference and division are not in these
endpoints), so this script does not write them.

Setup (once):
    pip install nba_api
Usage:
    python fetch_nba_data.py                         season 2026-27, writes to ./nba-data
    python fetch_nba_data.py --season 2026-27 --out some/folder

Makes 3 requests with a pause between them. Please don't run it in a tight loop.
"""
import argparse
import csv
import os
import sys
import time

PLAYER_COLUMNS = ['player_id', 'first_name', 'last_name', 'team_id', 'jersey_number', 'position', 'height', 'weight',
                  'college', 'country', 'draft_year', 'draft_round', 'draft_number']
STAT_COLUMNS = ['player_id', 'games_played', 'minutes', 'ppg', 'rpg', 'apg', 'spg', 'bpg', 'tov',
                'fg_pct', 'fg3_pct', 'ft_pct', 'plus_minus']
STANDING_COLUMNS = ['abbreviation', 'wins', 'losses']
TIMEOUT = 60


def first_table(endpoint):
    """Return the first result table of an nba_api endpoint as a list of dicts."""
    data = endpoint.get_normalized_dict()
    return next(iter(data.values()))


def require(rows, fields, what):
    missing = [f for f in fields if not rows or f not in rows[0]]
    if missing:
        sys.exit(f"NBA.com {what} data is missing field(s): {', '.join(missing)}. The API may have changed.")


def blank(value):
    """Empty cell for missing values (and the word 'Undrafted'), like the PHP version."""
    if value is None or value == '' or value == 'Undrafted':
        return ''
    return value


def build_rows(players, stats, standings):
    """Turn NBA.com rows into CSV rows. Separated from the downloading so it can be tested."""
    require(players, ['PERSON_ID', 'PLAYER_FIRST_NAME', 'PLAYER_LAST_NAME', 'TEAM_ID', 'TEAM_ABBREVIATION', 'JERSEY_NUMBER',
                      'POSITION', 'HEIGHT', 'WEIGHT', 'COLLEGE', 'COUNTRY', 'DRAFT_YEAR', 'DRAFT_ROUND', 'DRAFT_NUMBER'], 'player')
    require(stats, ['PLAYER_ID', 'GP', 'MIN', 'PTS', 'REB', 'AST', 'STL', 'BLK', 'TOV', 'FG_PCT', 'FG3_PCT', 'FT_PCT'], 'stats')
    require(standings, ['TeamID', 'WINS', 'LOSSES'], 'standings')
    if len(players) < 300 or len(standings) < 30:
        sys.exit(f"Got {len(players)} players and {len(standings)} teams; that looks incomplete, so no files were written.")

    player_rows, abbr_by_team = [], {}
    for p in players:
        team_id = int(p['TEAM_ID'] or 0)
        if team_id:
            abbr_by_team[team_id] = p['TEAM_ABBREVIATION']
        player_rows.append([p['PERSON_ID'], p['PLAYER_FIRST_NAME'], p['PLAYER_LAST_NAME'], team_id or '',
                            blank(p['JERSEY_NUMBER']), blank(p['POSITION']), blank(p['HEIGHT']), blank(p['WEIGHT']),
                            blank(p['COLLEGE']), blank(p['COUNTRY']), blank(p['DRAFT_YEAR']), blank(p['DRAFT_ROUND']),
                            blank(p['DRAFT_NUMBER'])])

    has_pm = 'PLUS_MINUS' in stats[0]
    if not has_pm:
        print("  Warning: NBA.com did not send PLUS_MINUS; the plus_minus column will be blank.")
    stat_rows = [[s['PLAYER_ID'], s['GP'], s['MIN'], s['PTS'], s['REB'], s['AST'], s['STL'], s['BLK'], s['TOV'],
                  s['FG_PCT'], s['FG3_PCT'], s['FT_PCT'], s['PLUS_MINUS'] if has_pm else ''] for s in stats]

    standing_rows = []
    for t in standings:
        abbr = abbr_by_team.get(int(t['TeamID']))
        if not abbr:
            sys.exit(f"No players found for team id {t['TeamID']}, so its abbreviation is unknown. No files were written.")
        standing_rows.append([abbr, t['WINS'], t['LOSSES']])
    standing_rows.sort(key=lambda r: (-int(r[1]), int(r[2])))  # best record first
    return player_rows, stat_rows, standing_rows


def write_csv(path, header, rows):
    """Write to a temp file, then rename, so a failure never leaves a half-written file."""
    tmp = path + '.tmp'
    with open(tmp, 'w', newline='', encoding='utf-8') as f:
        w = csv.writer(f, lineterminator='\n')
        w.writerow(header)
        w.writerows(rows)
    os.replace(tmp, path)
    print(f"  Wrote {len(rows)} rows to {path}")


def download(season):
    try:
        from nba_api.stats.endpoints import playerindex, leaguedashplayerstats, leaguestandingsv3
    except ImportError:
        sys.exit("The nba_api package is not installed. Run:  pip install nba_api")

    steps = [
        ('players', lambda: playerindex.PlayerIndex(season=season, timeout=TIMEOUT)),
        ('per-game stats', lambda: leaguedashplayerstats.LeagueDashPlayerStats(
            season=season, per_mode_detailed='PerGame', timeout=TIMEOUT)),
        ('standings', lambda: leaguestandingsv3.LeagueStandingsV3(season=season, timeout=TIMEOUT)),
    ]
    results = []
    for name, call in steps:
        print(f"  Getting {name} ... ", end='', flush=True)
        started = time.time()
        try:
            rows = first_table(call())
        except Exception as e:  # timeouts, blocked connections, bad responses
            sys.exit(f"\nCould not get {name} after {time.time() - started:.0f} seconds.\nReason: {type(e).__name__}: {e}\n"
                     "If it waited about 60 seconds, NBA.com is ignoring this network.")
        print(f"{len(rows)} rows")
        results.append(rows)
        time.sleep(2)  # pause between requests
    return results


def main():
    parser = argparse.ArgumentParser(description='Download NBA data from stats.nba.com into CSV files.')
    parser.add_argument('--season', default='2026-27')
    parser.add_argument('--out', default=os.path.join(os.getcwd(), 'nba-data'))
    args = parser.parse_args()
    os.makedirs(args.out, exist_ok=True)

    print(f"Fetching {args.season} data from stats.nba.com")
    players, stats, standings = download(args.season)
    player_rows, stat_rows, standing_rows = build_rows(players, stats, standings)
    write_csv(os.path.join(args.out, 'players.csv'), PLAYER_COLUMNS, player_rows)
    write_csv(os.path.join(args.out, f'player_stats_{args.season}.csv'), STAT_COLUMNS, stat_rows)
    write_csv(os.path.join(args.out, f'team_stats_{args.season}.csv'), STANDING_COLUMNS, standing_rows)
    print("\nDone. Put these files in db/data, then run:  php db/import.php")


if __name__ == '__main__':
    main()
