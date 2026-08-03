<?php
if (!isset($_GET['run']) || $_GET['run'] !== 'yes') {
    die('<h2>Add ?run=yes to the URL to run migrations.</h2>');
}

define('LARAVEL_START', microtime(true));
require __DIR__ . '/../vendor/autoload.php';

$app = require_once __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$db = $app->make(Illuminate\Database\DatabaseManager::class)->connection();

echo '<pre style="font-family:monospace;background:#1e1e1e;color:#d4d4d4;padding:2rem;">';

function tableExists($db, $table) {
    return count($db->select("SHOW TABLES LIKE '$table'")) > 0;
}

function migrationRecorded($db, $name) {
    return count($db->select("SELECT id FROM migrations WHERE migration = ?", [$name])) > 0;
}

function recordMigration($db, $name) {
    $batch = $db->scalar("SELECT COALESCE(MAX(batch), 0) + 1 FROM migrations");
    $db->insert("INSERT INTO migrations (migration, batch) VALUES (?, ?)", [$name, $batch]);
}

$m1 = '2026_08_02_000001_create_messages_table';
$m2 = '2026_08_02_000002_create_message_attachments_table';

// ── messages ──────────────────────────────────────────────────
if (!tableExists($db, 'messages')) {
    $db->statement('CREATE TABLE `messages` (
        `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        `company_id` BIGINT UNSIGNED NOT NULL,
        `shipment_id` BIGINT UNSIGNED NULL,
        `user_id` BIGINT UNSIGNED NOT NULL,
        `body` TEXT NOT NULL,
        `created_at` TIMESTAMP NULL,
        `updated_at` TIMESTAMP NULL,
        INDEX `messages_company_shipment_created_at_index` (`company_id`, `shipment_id`, `created_at`),
        FOREIGN KEY (`company_id`) REFERENCES `companies`(`id`) ON DELETE CASCADE,
        FOREIGN KEY (`shipment_id`) REFERENCES `shipments`(`id`) ON DELETE CASCADE,
        FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    echo "✓ Created table: messages\n";
} else {
    echo "- Table already exists: messages\n";
}

if (!migrationRecorded($db, $m1)) {
    recordMigration($db, $m1);
    echo "✓ Recorded migration: $m1\n";
} else {
    echo "- Migration already recorded: $m1\n";
}

// ── message_attachments ───────────────────────────────────────
if (!tableExists($db, 'message_attachments')) {
    $db->statement('CREATE TABLE `message_attachments` (
        `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        `message_id` BIGINT UNSIGNED NOT NULL,
        `original_name` VARCHAR(255) NOT NULL,
        `stored_path` VARCHAR(500) NOT NULL,
        `mime_type` VARCHAR(100) NULL,
        `file_size` BIGINT UNSIGNED NOT NULL DEFAULT 0,
        `created_at` TIMESTAMP NULL,
        `updated_at` TIMESTAMP NULL,
        FOREIGN KEY (`message_id`) REFERENCES `messages`(`id`) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    echo "✓ Created table: message_attachments\n";
} else {
    echo "- Table already exists: message_attachments\n";
}

if (!migrationRecorded($db, $m2)) {
    recordMigration($db, $m2);
    echo "✓ Recorded migration: $m2\n";
} else {
    echo "- Migration already recorded: $m2\n";
}

$m3 = '2026_08_02_000003_create_shipment_users_table';

// ── shipment_users ────────────────────────────────────────────
if (!tableExists($db, 'shipment_users')) {
    $db->statement('CREATE TABLE `shipment_users` (
        `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        `shipment_id` BIGINT UNSIGNED NOT NULL,
        `user_id` BIGINT UNSIGNED NOT NULL,
        `created_at` TIMESTAMP NULL,
        `updated_at` TIMESTAMP NULL,
        UNIQUE KEY `shipment_users_unique` (`shipment_id`, `user_id`),
        FOREIGN KEY (`shipment_id`) REFERENCES `shipments`(`id`) ON DELETE CASCADE,
        FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');

    // Migrate existing assigned_to values
    $db->statement("INSERT IGNORE INTO shipment_users (shipment_id, user_id, created_at, updated_at)
        SELECT id, assigned_to, NOW(), NOW() FROM shipments WHERE assigned_to IS NOT NULL");

    echo "✓ Created table: shipment_users (existing assigned_to data migrated)\n";
} else {
    echo "- Table already exists: shipment_users\n";
}

if (!migrationRecorded($db, $m3)) {
    recordMigration($db, $m3);
    echo "✓ Recorded migration: $m3\n";
} else {
    echo "- Migration already recorded: $m3\n";
}

echo "\n✓ Done! DELETE public/migrate.php now.\n";
echo '</pre>';
