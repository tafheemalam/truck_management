<?php
require_once __DIR__ . '/includes/auth.php';
bootSession();

if (!empty($_SESSION['user_id'])) {
    redirect(BASE_PATH . '/dashboard.php');
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validateCsrf();
    $email    = trim($_POST['email']    ?? '');
    $password = trim($_POST['password'] ?? '');

    if (!$email || !$password) {
        $error = 'Please enter your email and password.';
    } else {
        $result = attemptLogin($email, $password);
        switch ($result) {
            case 'ok':
                $redirect = $_GET['redirect'] ?? (BASE_PATH . '/dashboard.php');
                redirect($redirect);
            case 'invalid_credentials':
                $error = 'Invalid email or password.';
                break;
            case 'account_inactive':
                $error = 'Your account is inactive. Please contact your administrator.';
                break;
            case 'company_inactive':
                $error = 'Your company account is not active. Please contact support.';
                break;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Login – <?= APP_NAME ?></title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
<link rel="stylesheet" href="<?= BASE_PATH ?>/assets/css/style.css">
<style>
  body { background: linear-gradient(135deg, #1a3c5e 0%, #2d6a9f 100%); min-height: 100vh; }
  .login-card { max-width: 420px; border-radius: 16px; box-shadow: 0 8px 32px rgba(0,0,0,.25); }
</style>
</head>
<body class="d-flex align-items-center justify-content-center">
<div class="login-card card w-100 mx-3 my-4">
  <div class="card-body p-4 p-md-5">
    <div class="text-center mb-4">
      <i class="bi bi-truck-front-fill text-primary" style="font-size:3rem"></i>
      <h3 class="mt-2 fw-bold"><?= APP_NAME ?></h3>
      <p class="text-muted small">Truck Management System</p>
    </div>

    <?php if ($error): ?>
      <div class="alert alert-danger"><?= e($error) ?></div>
    <?php endif; ?>

    <?php if ($flash = displayFlash()): echo $flash; endif; ?>

    <form method="post" autocomplete="on" novalidate>
      <?= csrfField() ?>
      <div class="mb-3">
        <label class="form-label fw-semibold">Email address</label>
        <div class="input-group">
          <span class="input-group-text"><i class="bi bi-envelope"></i></span>
          <input type="email" name="email" class="form-control"
                 value="<?= e($_POST['email'] ?? '') ?>"
                 placeholder="you@example.com" required autofocus>
        </div>
      </div>
      <div class="mb-4">
        <label class="form-label fw-semibold">Password</label>
        <div class="input-group">
          <span class="input-group-text"><i class="bi bi-lock"></i></span>
          <input type="password" name="password" class="form-control" placeholder="••••••••" required>
          <button class="btn btn-outline-secondary" type="button" id="togglePwd">
            <i class="bi bi-eye" id="eyeIcon"></i>
          </button>
        </div>
      </div>
      <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">
        <i class="bi bi-box-arrow-in-right me-2"></i>Sign In
      </button>
    </form>

    <hr class="my-4">
    <p class="text-center small mb-0">
      New company?
      <a href="<?= BASE_PATH ?>/register.php" class="fw-semibold">Request Access</a>
    </p>
  </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.getElementById('togglePwd').addEventListener('click', function() {
  const p = document.querySelector('[name=password]');
  const i = document.getElementById('eyeIcon');
  if (p.type === 'password') { p.type = 'text';     i.className = 'bi bi-eye-slash'; }
  else                       { p.type = 'password'; i.className = 'bi bi-eye'; }
});
</script>
</body>
</html>
