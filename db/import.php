<?php
// Updates NBA data (seasons, teams, players, stats, standings) from the CSV files in db/data.
// Users and everything they saved are left untouched.
// Run from the project root:  php db/import.php

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Run this script from the command line.');
}

require_once __DIR__ . '/connection.php';
require_once __DIR__ . '/import_lib.php';

try {
    $s = run_import(db());
} catch (Throwable $e) {
    fwrite(STDERR, "Import FAILED. Nothing was changed.\nReason: " . $e->getMessage() . "\n");
    exit(1);
}

echo "Import finished.\n";
printf("  Seasons:  %d\n", $s['seasons']);
printf("  Teams:    %d updated, %d added, %d marked inactive\n", $s['teams_updated'], $s['teams_added'], $s['teams_inactive']);
printf("  Players:  %d updated, %d added, %d moved to free agency\n", $s['players_updated'], $s['players_added'], $s['players_to_free_agency']);
printf("  Stats:    %d player stat lines, %d team standings rows\n", $s['player_stats'], $s['team_stats']);
foreach ($s['warnings'] as $w) {
    echo "  Warning:  $w\n";
}
