<?php
// Every page must: require_once __DIR__ . '/includes/auth.php';
// then call requireLogin() before including this file.
// Expected variables: $pageTitle (string)
$user    = currentUser();
$menus   = visibleMenus();
$flash   = displayFlash();
$base    = BASE_PATH;
$current = $_SERVER['PHP_SELF'];
$isSA    = isSuperAdmin();

// Notification count for SA
$unseenCount = 0;
if ($isSA) {
    try {
        $unseenCount = (int)getDB()->query("SELECT COUNT(*) FROM signups WHERE is_seen = 0")->fetchColumn();
    } catch (Throwable) {}
}
$homeLink = $isSA ? $base . '/superadmin/index.php' : $base . '/dashboard.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= e($pageTitle ?? 'TruckTracker') ?> – <?= APP_NAME ?></title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.8/css/dataTables.bootstrap5.min.css">
<link rel="stylesheet" href="https://cdn.datatables.net/buttons/2.4.2/css/buttons.bootstrap5.min.css">
<link rel="stylesheet" href="<?= $base ?>/assets/css/style.css">
</head>
<body>

<!-- ── Top Navbar ─────────────────────────────────────────── -->
<nav class="navbar navbar-dark bg-primary sticky-top px-3 py-0" style="min-height:52px">
  <a class="navbar-brand fw-bold d-flex align-items-center gap-2" href="<?= $homeLink ?>">
    <i class="bi bi-truck-front-fill fs-5"></i> <?= APP_NAME ?>
    <?php if ($isSA): ?>
      <span class="badge bg-warning text-dark ms-1" style="font-size:.65rem;vertical-align:middle">SUPER ADMIN</span>
    <?php endif; ?>
  </a>

  <div class="d-flex align-items-center gap-2 ms-auto">

    <?php if (!$isSA && ($user['company_name'] ?? '')): ?>
      <span class="badge bg-white text-primary fw-semibold d-none d-md-inline">
        <i class="bi bi-building me-1"></i><?= e($user['company_name']) ?>
      </span>
    <?php endif; ?>

    <!-- ── Notification bell (SA only) ─────────────────────── -->
    <?php if ($isSA): ?>
    <a href="<?= $base ?>/superadmin/signups.php"
       class="btn btn-sm btn-outline-light position-relative"
       title="Subscription Requests">
      <i class="bi bi-bell-fill"></i>
      <?php if ($unseenCount > 0): ?>
      <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger"
            style="font-size:.6rem;padding:3px 5px"
            id="notifBadge">
        <?= $unseenCount > 99 ? '99+' : $unseenCount ?>
      </span>
      <?php endif; ?>
    </a>
    <?php endif; ?>

    <!-- ── User dropdown ───────────────────────────────────── -->
    <div class="dropdown">
      <button class="btn btn-sm btn-outline-light dropdown-toggle" data-bs-toggle="dropdown">
        <i class="bi bi-person-circle me-1"></i>
        <?= e($user['first_name'] . ' ' . $user['last_name']) ?>
      </button>
      <ul class="dropdown-menu dropdown-menu-end">
        <li><span class="dropdown-item-text text-muted small"><?= e($user['role_name'] ?? '') ?></span></li>
        <li><hr class="dropdown-divider"></li>
        <li><a class="dropdown-item" href="<?= $base ?>/logout.php">
          <i class="bi bi-box-arrow-right me-2"></i>Logout
        </a></li>
      </ul>
    </div>

    <button class="navbar-toggler border-0 d-lg-none" type="button"
            data-bs-toggle="offcanvas" data-bs-target="#sidebar">
      <span class="navbar-toggler-icon"></span>
    </button>
  </div>
</nav>

<div class="d-flex" style="min-height:calc(100vh - 52px)">

<!-- ── Sidebar ────────────────────────────────────────────── -->
<div class="offcanvas-lg offcanvas-start sidebar-nav" id="sidebar" tabindex="-1">
  <div class="offcanvas-header border-bottom d-lg-none">
    <span class="fw-bold"><?= APP_NAME ?></span>
    <button class="btn-close" data-bs-dismiss="offcanvas" data-bs-target="#sidebar"></button>
  </div>
  <div class="offcanvas-body p-0 flex-column d-flex">
    <ul class="nav flex-column py-2 flex-grow-1">
      <?php foreach ($menus as $m):
        $mBase   = basename($m['url'] ?? '');
        $mPath   = $m['url'] ?? '';
        $active  = (basename($current) === $mBase || str_contains($current, $mPath)) ? 'active' : '';

        // Show notification count next to Subscription Requests in sidebar
        $badge = '';
        if ($isSA && $m['menu_key'] === 'sa_signups' && $unseenCount > 0) {
            $badge = '<span class="badge bg-danger ms-auto" style="font-size:.65rem">'
                   . ($unseenCount > 99 ? '99+' : $unseenCount) . '</span>';
        }
      ?>
      <li class="nav-item">
        <a class="nav-link d-flex align-items-center <?= $active ?>"
           href="<?= $base ?>/<?= e($mPath) ?>">
          <i class="bi <?= e($m['icon'] ?? 'bi-circle') ?> me-2"></i>
          <?= e($m['name']) ?>
          <?= $badge ?>
        </a>
      </li>
      <?php endforeach; ?>
    </ul>

    <div class="p-3 border-top small text-muted">
      <?= APP_NAME ?> v<?= APP_VERSION ?>
    </div>
  </div>
</div>

<!-- ── Main content ───────────────────────────────────────── -->
<main class="flex-grow-1 bg-light overflow-auto">
  <div class="container-fluid px-4 py-3">
    <?= $flash ?>
