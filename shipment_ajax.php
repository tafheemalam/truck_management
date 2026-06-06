<?php
require_once __DIR__ . '/includes/auth.php';
requireLogin();
header('Content-Type: application/json');

$action = $_POST['action'] ?? '';
$id     = (int)($_POST['id'] ?? 0);
$db     = getDB();
$isSA   = isSuperAdmin();
$cid    = currentCompanyId();

switch ($action) {
    case 'delete':
        validateCsrf();
        guard('shipments', 'can_delete');
        if (!$id) jsonOut(['error' => 'Invalid ID.'], 400);
        $q = $db->prepare("SELECT id FROM shipments WHERE id = ?" . (!$isSA ? " AND company_id = $cid" : ""));
        $q->execute([$id]);
        if (!$q->fetch()) jsonOut(['error' => 'Not found or access denied.'], 404);
        $db->prepare("DELETE FROM shipment_status_history WHERE shipment_id = ?")->execute([$id]);
        $db->prepare("DELETE FROM shipments WHERE id = ?")->execute([$id]);
        logActivity(currentUserId(), $cid, 'delete_shipment', 'shipment', $id);
        jsonOut(['ok' => true]);

    case 'status':
        validateCsrf();
        guard('shipments', 'can_edit');
        $newStatus = trim($_POST['status'] ?? '');
        if (!in_array($newStatus, getStatuses())) jsonOut(['error' => 'Invalid status.'], 400);
        $q = $db->prepare("SELECT id, status FROM shipments WHERE id = ?" . (!$isSA ? " AND company_id = $cid" : ""));
        $q->execute([$id]);
        $s = $q->fetch();
        if (!$s) jsonOut(['error' => 'Not found or access denied.'], 404);
        $db->prepare("UPDATE shipments SET status=? WHERE id=?")->execute([$newStatus, $id]);
        $db->prepare("INSERT INTO shipment_status_history (shipment_id,old_status,new_status,changed_by) VALUES(?,?,?,?)")
           ->execute([$id, $s['status'], $newStatus, currentUserId()]);
        logActivity(currentUserId(), $cid, 'status_change', 'shipment', $id, $s['status'].' → '.$newStatus);
        jsonOut(['ok' => true, 'status' => $newStatus]);

    default:
        jsonOut(['error' => 'Unknown action.'], 400);
}
