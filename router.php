<?php
// Router for PHP's built-in web server. Start the site with:  php -S localhost:8000 router.php
// Blocks direct downloads from the db/ folder (database, schema, CSV files). Every other request is served normally.

$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '');
$file = realpath($_SERVER['DOCUMENT_ROOT'] . $path);
$dbFolder = __DIR__ . DIRECTORY_SEPARATOR . 'db';

if ($file !== false && (strcasecmp($file, $dbFolder) === 0 || stripos($file, $dbFolder . DIRECTORY_SEPARATOR) === 0)) {
    http_response_code(403);
    exit('403 Forbidden');
}
return false;
