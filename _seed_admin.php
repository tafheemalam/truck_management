<?php
/**
 * Standalone seed script – called once from start.bat
 * Creates the default Super Admin user if it doesn't already exist.
 */
try {
    $pdo = new PDO(
        'mysql:host=localhost;port=3306;dbname=trucktracker;charset=utf8mb4',
        'root', '',
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    $roleId = $pdo->query("SELECT id FROM roles WHERE level=1 LIMIT 1")->fetchColumn();
    if (!$roleId) {
        echo "Super Admin role not found – check schema import.\n";
        exit(1);
    }

    $exists = $pdo->prepare("SELECT id FROM users WHERE email = ?");
    $exists->execute(['superadmin@trucktracker.com']);
    if ($exists->fetchColumn()) {
        echo "Admin already exists.\n";
        exit(0);
    }

    $hash = password_hash('Admin@123', PASSWORD_DEFAULT);
    $pdo->prepare("
        INSERT INTO users (company_id, role_id, first_name, last_name, email, password, status)
        VALUES (NULL, ?, 'Super', 'Admin', 'superadmin@trucktracker.com', ?, 'active')
    ")->execute([$roleId, $hash]);

    echo "Default admin created: superadmin@trucktracker.com / Admin@123\n";

} catch (Exception $e) {
    echo "Seed error: " . $e->getMessage() . "\n";
    exit(1);
}
