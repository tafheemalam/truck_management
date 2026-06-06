<?php
require_once dirname(__DIR__) . '/config.php';

function getDB(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
            DB_HOST, DB_PORT, DB_NAME
        );
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
        } catch (PDOException $e) {
            // Show friendly error; never expose credentials in production
            die('<div style="font-family:sans-serif;padding:2rem;color:#721c24;background:#f8d7da;border-radius:8px;max-width:600px;margin:4rem auto">'
                . '<h3>Database Connection Error</h3>'
                . '<p>Could not connect to the database. Please check <code>config.php</code>.</p>'
                . '<pre style="font-size:.85rem">' . htmlspecialchars($e->getMessage()) . '</pre></div>');
        }
    }
    return $pdo;
}
