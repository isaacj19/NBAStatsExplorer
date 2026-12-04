<?php
// Single shared PDO connection to the SQLite database (db/nba.db).

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        try {
            $pdo = new PDO('sqlite:' . __DIR__ . '/nba.db');
            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
            $pdo->exec('PRAGMA foreign_keys = ON');
        } catch (PDOException $e) {
            error_log($e->getMessage());
            http_response_code(500);
            exit('Database temporarily unavailable.');
        }
    }
    return $pdo;
}
