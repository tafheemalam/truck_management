<?php
require_once __DIR__ . '/functions.php';

// ── Session bootstrap ─────────────────────────────────────────
function bootSession(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'secure'   => false,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }
    // Expire idle sessions
    if (isset($_SESSION['last_activity'])
        && (time() - $_SESSION['last_activity']) > SESSION_TIMEOUT) {
        session_unset();
        session_destroy();
        session_start();
        setFlash('warning', 'Your session has expired. Please log in again.');
    }
    $_SESSION['last_activity'] = time();
}

// ── Auth guards ───────────────────────────────────────────────
function requireLogin(string $back = ''): void
{
    bootSession();
    if (empty($_SESSION['user_id'])) {
        $qs = $back ? '?redirect=' . urlencode($back) : '';
        redirect(BASE_PATH . '/login.php' . $qs);
    }
}

function requireLevel(int $maxLevel): void
{
    requireLogin();
    if ((int)($_SESSION['user']['role_level'] ?? 99) > $maxLevel) {
        setFlash('error', 'You do not have permission to access that page.');
        redirect(BASE_PATH . '/dashboard.php');
    }
}

function requireSuperAdmin(): void
{
    requireLevel(1);
}

function requireAdmin(): void
{
    requireLevel(2);
}

// ── Login / logout ────────────────────────────────────────────
function attemptLogin(string $email, string $password): string
{
    $db   = getDB();
    $stmt = $db->prepare("
        SELECT u.*, r.level AS role_level, r.name AS role_name,
               c.name AS company_name, c.status AS company_status
        FROM users u
        JOIN  roles r ON u.role_id    = r.id
        LEFT JOIN companies c ON u.company_id = c.id
        WHERE u.email = ?
    ");
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['password'])) {
        return 'invalid_credentials';
    }
    if ($user['status'] !== 'active') {
        return 'account_inactive';
    }
    // Non-super-admins must belong to an active/trial company
    if ($user['company_id'] !== null
        && !in_array($user['company_status'], ['trial', 'active'], true)) {
        return 'company_inactive';
    }

    $_SESSION['user_id'] = (int)$user['id'];
    $_SESSION['user']    = $user;
    $_SESSION['last_activity'] = time();

    $db->prepare("UPDATE users SET last_login = NOW() WHERE id = ?")
       ->execute([$user['id']]);

    logActivity((int)$user['id'], $user['company_id'], 'login');
    return 'ok';
}

function doLogout(): never
{
    bootSession();
    $userId    = currentUserId();
    $companyId = currentCompanyId();
    if ($userId) logActivity($userId, $companyId, 'logout');
    session_unset();
    session_destroy();
    redirect(BASE_PATH . '/login.php');
}

// ── Current user helpers ──────────────────────────────────────
function currentUser(): array  { return $_SESSION['user']       ?? []; }
function currentUserId(): int  { return (int)($_SESSION['user_id'] ?? 0); }
function currentCompanyId(): ?int { return $_SESSION['user']['company_id'] ?? null; }

function isSuperAdmin(): bool { return (int)($_SESSION['user']['role_level'] ?? 99) === 1; }
function isAdmin(): bool      { return (int)($_SESSION['user']['role_level'] ?? 99) <= 2; }

// ── Permission system ─────────────────────────────────────────
function hasPermission(string $menuKey, string $perm = 'can_view'): bool
{
    $isSaMenu = str_starts_with($menuKey, 'sa_');

    if (isSuperAdmin()) {
        // Super Admin only has access to SA menus — never to truck/company-user pages
        return $isSaMenu;
    }
    // Regular users can never access SA menus
    if ($isSaMenu) return false;

    $db     = getDB();
    $userId = currentUserId();
    $roleId = (int)($_SESSION['user']['role_id'] ?? 0);

    // User-level override (explicit NULL = not set, use role)
    $stmt = $db->prepare("
        SELECT up.$perm
        FROM user_permissions up
        JOIN menus m ON up.menu_id = m.id
        WHERE up.user_id = ? AND m.menu_key = ?
    ");
    $stmt->execute([$userId, $menuKey]);
    $val = $stmt->fetchColumn();
    if ($val !== false) return (bool)$val;

    // Role-level permission
    $stmt = $db->prepare("
        SELECT rm.$perm
        FROM role_menus rm
        JOIN menus m ON rm.menu_id = m.id
        WHERE rm.role_id = ? AND m.menu_key = ?
    ");
    $stmt->execute([$roleId, $menuKey]);
    $val = $stmt->fetchColumn();
    return (bool)$val;
}

// Returns array of menus visible to the current user
function visibleMenus(): array
{
    $db = getDB();
    if (isSuperAdmin()) {
        // SA only sees their own admin menus
        return $db->query("SELECT * FROM menus WHERE menu_key LIKE 'sa_%' ORDER BY sort_order")->fetchAll();
    }
    $roleId = (int)($_SESSION['user']['role_id'] ?? 0);
    $userId = currentUserId();
    $stmt   = $db->prepare("
        SELECT DISTINCT m.*
        FROM menus m
        LEFT JOIN role_menus    rm ON m.id = rm.menu_id AND rm.role_id = ?
        LEFT JOIN user_permissions up ON m.id = up.menu_id AND up.user_id = ?
        WHERE (COALESCE(up.can_view, rm.can_view, 0) = 1)
          AND m.menu_key NOT LIKE 'sa_%'
        ORDER BY m.sort_order
    ");
    $stmt->execute([$roleId, $userId]);
    return $stmt->fetchAll();
}

// Shorthand permission check; dies with JSON if AJAX
function guard(string $menuKey, string $perm = 'can_view'): void
{
    requireLogin();
    if (!hasPermission($menuKey, $perm)) {
        if (isAjax()) jsonOut(['error' => 'Permission denied.'], 403);
        setFlash('error', 'You do not have permission to perform that action.');
        $dest = isSuperAdmin()
            ? BASE_PATH . '/superadmin/index.php'
            : BASE_PATH . '/dashboard.php';
        redirect($dest);
    }
}

// Redirect SA away from company-user pages
function blockSuperAdmin(): void
{
    requireLogin();
    if (isSuperAdmin()) {
        setFlash('error', 'Super Admin does not have access to company operations.');
        redirect(BASE_PATH . '/superadmin/index.php');
    }
}
