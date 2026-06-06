<?php
/**
 * TruckTracker – One-time Setup Script
 * Run this ONCE to create the initial Super Admin account.
 * Delete or restrict access to this file after setup.
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';

$done   = false;
$errors = [];
$msg    = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = trim($_POST['email']    ?? '');
    $password = trim($_POST['password'] ?? '');
    $confirm  = trim($_POST['confirm']  ?? '');
    $fname    = trim($_POST['fname']    ?? '');
    $lname    = trim($_POST['lname']    ?? '');

    if (!$email || !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Valid email required.';
    if (strlen($password) < 8)  $errors[] = 'Password must be at least 8 characters.';
    if ($password !== $confirm)  $errors[] = 'Passwords do not match.';
    if (!$fname) $errors[] = 'First name required.';
    if (!$lname) $errors[] = 'Last name required.';

    if (!$errors) {
        $db   = getDB();
        $hash = password_hash($password, PASSWORD_DEFAULT);

        // Ensure super-admin role exists (id=1 from schema seed)
        $roleId = $db->query("SELECT id FROM roles WHERE level=1 LIMIT 1")->fetchColumn();
        if (!$roleId) {
            $errors[] = 'Super Admin role not found. Please import database/schema.sql first.';
        } else {
            // Delete any existing super admin with this email
            $db->prepare("DELETE FROM users WHERE email = ?")->execute([$email]);
            $db->prepare(
                "INSERT INTO users (company_id,role_id,first_name,last_name,email,password,status)
                 VALUES (NULL,?,?,?,?,?,'active')"
            )->execute([$roleId, $fname, $lname, $email, $hash]);
            $done = true;
            $msg  = "Super Admin created: <strong>{$email}</strong>. You can now log in.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Setup – <?= APP_NAME ?></title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
</head>
<body class="bg-light">
<div class="container py-5" style="max-width:480px">
  <div class="card shadow">
    <div class="card-header bg-primary text-white">
      <h5 class="mb-0"><i class="bi bi-gear me-2"></i><?= APP_NAME ?> – Initial Setup</h5>
    </div>
    <div class="card-body">
      <?php if ($done): ?>
        <div class="alert alert-success"><?= $msg ?></div>
        <a href="login.php" class="btn btn-primary w-100">Go to Login</a>
        <p class="text-danger mt-3 small"><strong>Security:</strong> Delete or restrict <code>setup.php</code> now.</p>
      <?php else: ?>
        <p class="text-muted small">This creates the initial Super Admin user. Run once, then delete this file.</p>
        <?php if ($errors): ?>
          <div class="alert alert-danger"><ul class="mb-0"><?php foreach ($errors as $e): ?><li><?= htmlspecialchars($e) ?></li><?php endforeach; ?></ul></div>
        <?php endif; ?>
        <form method="post">
          <div class="row g-3">
            <div class="col-6">
              <label class="form-label">First Name *</label>
              <input type="text" name="fname" class="form-control" value="<?= htmlspecialchars($_POST['fname'] ?? 'Super') ?>" required>
            </div>
            <div class="col-6">
              <label class="form-label">Last Name *</label>
              <input type="text" name="lname" class="form-control" value="<?= htmlspecialchars($_POST['lname'] ?? 'Admin') ?>" required>
            </div>
            <div class="col-12">
              <label class="form-label">Email *</label>
              <input type="email" name="email" class="form-control" value="<?= htmlspecialchars($_POST['email'] ?? 'superadmin@trucktracker.com') ?>" required>
            </div>
            <div class="col-12">
              <label class="form-label">Password * (min 8 chars)</label>
              <input type="password" name="password" class="form-control" required>
            </div>
            <div class="col-12">
              <label class="form-label">Confirm Password *</label>
              <input type="password" name="confirm" class="form-control" required>
            </div>
          </div>
          <button type="submit" class="btn btn-success w-100 mt-3">Create Super Admin</button>
        </form>
      <?php endif; ?>
    </div>
  </div>
</div>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
</body>
</html>
