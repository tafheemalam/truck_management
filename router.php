<?php
/**
 * Router for PHP built-in server (start.bat)
 * Serves static assets directly; routes everything else through index.php
 */
$uri  = urldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
$file = __DIR__ . $uri;

// Let the built-in server serve existing files directly (PHP + static assets)
if ($uri !== '/' && file_exists($file) && !is_dir($file)) {
    return false;
}

// Root or unknown path → entry point
require __DIR__ . '/index.php';
