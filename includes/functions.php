<?php
require_once __DIR__ . '/db.php';

// ── CSRF ─────────────────────────────────────────────────────
function generateCsrfToken(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function validateCsrf(): void
{
    $token = $_POST['csrf_token'] ?? '';
    if (!isset($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) {
        http_response_code(403);
        die('Invalid CSRF token.');
    }
}

function csrfField(): string
{
    return '<input type="hidden" name="csrf_token" value="' . generateCsrfToken() . '">';
}

// ── Flash messages ────────────────────────────────────────────
function setFlash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function displayFlash(): string
{
    if (empty($_SESSION['flash'])) return '';
    $f     = $_SESSION['flash'];
    unset($_SESSION['flash']);
    $class = match($f['type']) {
        'success'         => 'alert-success',
        'error', 'danger' => 'alert-danger',
        'warning'         => 'alert-warning',
        default           => 'alert-info',
    };
    return '<div class="alert ' . $class . ' alert-dismissible fade show" role="alert">'
        . htmlspecialchars($f['message'])
        . '<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>';
}

// ── Formatting ────────────────────────────────────────────────
function e(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}

function formatDate(?string $d): string
{
    if (!$d || $d === '0000-00-00') return '—';
    try { return (new DateTime($d))->format('m/d/Y'); }
    catch (Exception) { return $d; }
}

function formatMoney(float|string|null $v): string
{
    if ($v === null || $v === '') return '—';
    return '$' . number_format((float)$v, 2);
}

function formatNumber(float|string|null $v, int $dec = 0): string
{
    if ($v === null || $v === '') return '—';
    return number_format((float)$v, $dec);
}

// ── Shipment statuses ─────────────────────────────────────────
function getStatuses(): array
{
    return [
        'Open', 'Dispatched', 'Shipper', 'On Route', 'Empty',
        'Invoice Sent', 'Invoice Paid', 'Invoice Issue',
        'Receiver', 'Cancel', 'Delivered', 'Trailer',
        'TONU', 'Dispute', 'Truck Breakdown', 'BOL Received',
    ];
}

function statusBadge(string $status): string
{
    $color = match($status) {
        'Open'                      => 'secondary',
        'Dispatched'                => 'primary',
        'Shipper', 'Receiver'       => 'info',
        'On Route'                  => 'warning',
        'Empty', 'Trailer'          => 'light',
        'Invoice Sent'              => 'primary',
        'Invoice Paid'              => 'success',
        'Invoice Issue', 'Dispute'  => 'danger',
        'Cancel', 'TONU'            => 'dark',
        'Delivered', 'BOL Received' => 'success',
        'Truck Breakdown'           => 'danger',
        default                     => 'secondary',
    };
    return '<span class="badge text-bg-' . $color . '">' . e($status) . '</span>';
}

// ── Navigation helpers ────────────────────────────────────────
function redirect(string $url): never
{
    header('Location: ' . $url);
    exit;
}

function basePath(string $path = ''): string
{
    return BASE_PATH . '/' . ltrim($path, '/');
}

function isActivePage(string $file): bool
{
    return basename($_SERVER['PHP_SELF']) === basename($file)
        || strpos($_SERVER['PHP_SELF'], $file) !== false;
}

// ── AJAX ──────────────────────────────────────────────────────
function isAjax(): bool
{
    return ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest';
}

function jsonOut(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

// ── Activity log ──────────────────────────────────────────────
function logActivity(
    int $userId, ?int $companyId,
    string $action,
    string $entityType = '', int $entityId = 0,
    string $details = ''
): void {
    try {
        getDB()->prepare(
            'INSERT INTO activity_log
             (user_id,company_id,action,entity_type,entity_id,details,ip_address)
             VALUES (?,?,?,?,?,?,?)'
        )->execute([
            $userId, $companyId, $action,
            $entityType ?: null, $entityId ?: null,
            $details ?: null,
            $_SERVER['REMOTE_ADDR'] ?? null,
        ]);
    } catch (Throwable) { /* non-fatal */ }
}

// ── Export helpers ────────────────────────────────────────────
function exportCsv(string $filename, array $headers, array $rows): never
{
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    $fp = fopen('php://output', 'wb');
    fputcsv($fp, $headers);
    foreach ($rows as $row) fputcsv($fp, $row);
    fclose($fp);
    exit;
}

// ── Pagination ────────────────────────────────────────────────
function paginate(int $total, int $page, int $perPage): array
{
    $totalPages = max(1, (int)ceil($total / $perPage));
    $page       = max(1, min($page, $totalPages));
    return [
        'total'      => $total,
        'page'       => $page,
        'perPage'    => $perPage,
        'totalPages' => $totalPages,
        'offset'     => ($page - 1) * $perPage,
    ];
}

function paginationHtml(array $pag, string $baseUrl): string
{
    if ($pag['totalPages'] <= 1) return '';
    $html = '<nav><ul class="pagination pagination-sm mb-0">';
    for ($i = 1; $i <= $pag['totalPages']; $i++) {
        $active = $i === $pag['page'] ? ' active' : '';
        $sep    = strpos($baseUrl, '?') !== false ? '&' : '?';
        $html  .= '<li class="page-item' . $active . '">'
                . '<a class="page-link" href="' . $baseUrl . $sep . 'page=' . $i . '">' . $i . '</a></li>';
    }
    $html .= '</ul></nav>';
    return $html;
}
