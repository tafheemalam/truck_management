<?php
/**
 * Temporary one-time setup script.
 * DELETE THIS FILE immediately after running it.
 */

// Basic protection — remove this block and add a secret token if needed
if (!isset($_GET['run']) || $_GET['run'] !== 'yes') {
    die('<h2>Add ?run=yes to the URL to execute setup.</h2>');
}

define('LARAVEL_START', microtime(true));

require __DIR__ . '/../vendor/autoload.php';

$app = require_once __DIR__ . '/../bootstrap/app.php';

$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);

$commands = [
    ['key:generate', ['--force' => true]],
    ['migrate',      ['--force' => true]],
    ['db:seed',      ['--force' => true]],
    ['config:cache', []],
    ['route:cache',  []],
];

echo '<!DOCTYPE html><html><head><title>TruckTracker Setup</title>';
echo '<style>body{font-family:monospace;background:#1e1e1e;color:#d4d4d4;padding:2rem;}';
echo 'h1{color:#4ec9b0;} .ok{color:#6a9955;} .cmd{color:#569cd6;} .err{color:#f44747;}</style></head><body>';
echo '<h1>Cargo Booking — First-time Setup</h1><hr>';

foreach ($commands as [$command, $args]) {
    echo "<p class='cmd'>&#9658; php artisan $command</p><pre>";
    $exitCode = $kernel->call($command, $args);
    $output   = htmlspecialchars($kernel->output());
    echo $output ?: '(no output)';
    echo '</pre>';
    if ($exitCode === 0) {
        echo "<p class='ok'>&#10003; Done (exit 0)</p><hr>";
    } else {
        echo "<p class='err'>&#10007; Failed (exit $exitCode)</p><hr>";
    }
}

// Storage permissions
@chmod(__DIR__ . '/../storage',           0775);
@chmod(__DIR__ . '/../bootstrap/cache',   0775);
echo "<p class='ok'>&#10003; Storage permissions set</p><hr>";

echo '<h2 style="color:#f44747;">&#9888; DELETE public/setup.php from your server NOW.</h2>';
echo '</body></html>';
