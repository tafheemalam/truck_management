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

$m4 = '2026_08_03_000001_add_slug_to_companies_table';

// ── companies.slug ────────────────────────────────────────────
$slugExists = count($db->select("SHOW COLUMNS FROM `companies` LIKE 'slug'")) > 0;
if (!$slugExists) {
    $db->statement("ALTER TABLE `companies` ADD COLUMN `slug` VARCHAR(100) NULL UNIQUE AFTER `name`");
    echo "✓ Added column: companies.slug\n";

    // Backfill slugs for existing companies
    $companies = $db->select("SELECT id, name FROM companies WHERE slug IS NULL OR slug = ''");
    foreach ($companies as $c) {
        $base = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '-', $c->name), '-'));
        if (!$base) $base = 'company';
        $slug = $base;
        $i = 2;
        while (count($db->select("SELECT id FROM companies WHERE slug = ?", [$slug])) > 0) {
            $slug = $base . '-' . $i++;
        }
        $db->statement("UPDATE companies SET slug = ? WHERE id = ?", [$slug, $c->id]);
    }
    echo "✓ Backfilled slugs for existing companies\n";
} else {
    echo "- Column already exists: companies.slug\n";
}

if (!migrationRecorded($db, $m4)) {
    recordMigration($db, $m4);
    echo "✓ Recorded migration: $m4\n";
} else {
    echo "- Migration already recorded: $m4\n";
}

$m5 = '2026_08_21_000001_add_company_name_to_shipments_table';

// ── shipments.company_name ────────────────────────────────────
$colExists = count($db->select("SHOW COLUMNS FROM `shipments` LIKE 'company_name'")) > 0;
if (!$colExists) {
    $db->statement("ALTER TABLE `shipments` ADD COLUMN `company_name` VARCHAR(255) NULL AFTER `company_id`");
    echo "✓ Added column: shipments.company_name\n";
} else {
    echo "- Column already exists: shipments.company_name\n";
}

if (!migrationRecorded($db, $m5)) {
    recordMigration($db, $m5);
    echo "✓ Recorded migration: $m5\n";
} else {
    echo "- Migration already recorded: $m5\n";
}

$m6 = '2026_08_22_000001_create_shipment_attachments_table';

// ── shipment_attachments ──────────────────────────────────────
if (!tableExists($db, 'shipment_attachments')) {
    $db->statement('CREATE TABLE `shipment_attachments` (
        `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        `shipment_id` BIGINT UNSIGNED NOT NULL,
        `original_name` VARCHAR(255) NOT NULL,
        `stored_path` VARCHAR(500) NOT NULL,
        `mime_type` VARCHAR(100) NULL,
        `file_size` BIGINT UNSIGNED NOT NULL DEFAULT 0,
        `uploaded_by` BIGINT UNSIGNED NULL,
        `created_at` TIMESTAMP NULL,
        `updated_at` TIMESTAMP NULL,
        FOREIGN KEY (`shipment_id`) REFERENCES `shipments`(`id`) ON DELETE CASCADE,
        FOREIGN KEY (`uploaded_by`) REFERENCES `users`(`id`) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    echo "✓ Created table: shipment_attachments\n";
} else {
    echo "- Table already exists: shipment_attachments\n";
}

if (!migrationRecorded($db, $m6)) {
    recordMigration($db, $m6);
    echo "✓ Recorded migration: $m6\n";
} else {
    echo "- Migration already recorded: $m6\n";
}

$m7 = '2026_08_22_000002_change_shipment_dates_to_datetime';

// ── shipments.pickup_date / delivery_date → DATETIME ─────────
$pickupType = $db->selectOne("SELECT DATA_TYPE FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'shipments' AND COLUMN_NAME = 'pickup_date'");
if ($pickupType && strtolower($pickupType->DATA_TYPE) === 'date') {
    $db->statement("ALTER TABLE `shipments`
        MODIFY COLUMN `pickup_date` DATETIME NULL,
        MODIFY COLUMN `delivery_date` DATETIME NULL");
    echo "✓ Changed shipments.pickup_date and delivery_date from DATE to DATETIME\n";
} else {
    echo "- shipments date columns already DATETIME\n";
}

if (!migrationRecorded($db, $m7)) {
    recordMigration($db, $m7);
    echo "✓ Recorded migration: $m7\n";
} else {
    echo "- Migration already recorded: $m7\n";
}

// ── deduplicate roles ─────────────────────────────────────────
// The seeder uses insertOrIgnore but the roles table has no unique
// constraint, so running the seeder twice creates duplicate rows.
$dupCount = $db->scalar("
    SELECT COUNT(*) FROM roles r1
    INNER JOIN roles r2
      ON r1.name = r2.name
      AND (
            (r1.company_id IS NULL AND r2.company_id IS NULL)
            OR r1.company_id = r2.company_id
          )
      AND r1.id > r2.id
");
if ($dupCount > 0) {
    $db->statement("
        DELETE r1 FROM roles r1
        INNER JOIN roles r2
          ON r1.name = r2.name
          AND (
                (r1.company_id IS NULL AND r2.company_id IS NULL)
                OR r1.company_id = r2.company_id
              )
          AND r1.id > r2.id
    ");
    echo "✓ Removed $dupCount duplicate role row(s)\n";
} else {
    echo "- No duplicate roles found\n";
}

echo "\n✓ Done! DELETE public/migrate.php now.\n";
echo '</pre>';
