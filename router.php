<?php
// Router for PHP's built-in web server. Start the site with:  php -S localhost:8000 router.php
// Blocks direct access to internal folders (database, schema, CSV files, shared code) and hidden files
// such as .git. Every other request is served normally.

const BLOCKED_FOLDERS = ['db', 'helper', 'security', 'includes'];

// Take the path straight from the request line (not parse_url, which reads a leading "//db" as a host name).
$path = rawurldecode(strtok($_SERVER['REQUEST_URI'] ?? '/', '?#') ?: '/');
$path = preg_replace('#^[a-z][a-z0-9+.-]*://[^/]*#i', '', $path); // "GET http://host/db/..." form

// Work out the real path from the text alone (resolving "." and ".."), so tricks like
// /x/../db/nba.db are caught even when the folders in them don't exist.
$parts = [];
foreach (preg_split('#[/\\\\]+#', $path) as $segment) {
    if ($segment === '' || $segment === '.') {
        continue;
    }
    if ($segment === '..') {
        array_pop($parts);
        continue;
    }
    $parts[] = $segment;
}

$blocked = strpos($path, "\0") !== false                                         // null bytes
    || ($parts && in_array(strtolower($parts[0]), BLOCKED_FOLDERS, true))           // internal folders
    || array_filter($parts, fn($p) => $p[0] === '.')                               // hidden files (.git, .htaccess)
    || ($parts && preg_match('/^_.*\.php$/i', end($parts)));                        // shared _*.php helper files

if ($blocked) {
    http_response_code(403);
    exit('403 Forbidden');
}
return false;
