<?php
require_once dirname(__DIR__) . '/includes/auth.php';
requireLogin();
requireSuperAdmin();

$db = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validateCsrf();
    $action = $_POST['action'] ?? '';
    $did    = (int)($_POST['id'] ?? 0);

    if ($action === 'save') {
        $f = [
            'code'           => strtoupper(trim($_POST['code'] ?? '')),
            'description'    => trim($_POST['description'] ?? ''),
            'discount_type'  => trim($_POST['discount_type'] ?? 'percentage'),
            'discount_value' => (float)($_POST['discount_value'] ?? 0),
            'valid_from'     => trim($_POST['valid_from'] ?? '') ?: null,
            'valid_to'       => trim($_POST['valid_to']   ?? '') ?: null,
            'max_uses'       => (int)($_POST['max_uses']  ?? 0) ?: null,
            'status'         => trim($_POST['status']     ?? 'active'),
        ];
        if (!$f['code']) { setFlash('error','Code required.'); redirect(BASE_PATH.'/superadmin/discounts.php'); }

        // Check duplicate code
        $dup = $db->prepare("SELECT id FROM discounts WHERE code=?" . ($did ? " AND id!=?" : ""));
        $dup->execute($did ? [$f['code'], $did] : [$f['code']]);
        if ($dup->fetch()) { setFlash('error','Discount code already exists.'); redirect(BASE_PATH.'/superadmin/discounts.php'); }

        if ($did) {
            $db->prepare("UPDATE discounts SET code=?,description=?,discount_type=?,discount_value=?,valid_from=?,valid_to=?,max_uses=?,status=? WHERE id=?")
               ->execute(array_merge(array_values($f), [$did]));
        } else {
            $db->prepare("INSERT INTO discounts (code,description,discount_type,discount_value,valid_from,valid_to,max_uses,status) VALUES(?,?,?,?,?,?,?,?)")
               ->execute(array_values($f));
        }
        setFlash('success', 'Discount saved.');

    } elseif ($action === 'delete' && $did) {
        $db->prepare("DELETE FROM discounts WHERE id=?")->execute([$did]);
        setFlash('warning','Discount deleted.');
    } elseif ($action === 'toggle' && $did) {
        $cur = $db->query("SELECT status FROM discounts WHERE id=$did")->fetchColumn();
        $db->prepare("UPDATE discounts SET status=? WHERE id=?")->execute([$cur==='active'?'inactive':'active', $did]);
        setFlash('success','Discount toggled.');
    }
    redirect(BASE_PATH . '/superadmin/discounts.php');
}

$discounts = $db->query("SELECT * FROM discounts ORDER BY created_at DESC")->fetchAll();

$pageTitle = 'Discounts';
include dirname(__DIR__) . '/includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3">
  <h4 class="fw-bold mb-0"><i class="bi bi-percent me-2 text-primary"></i>Discount Codes</h4>
  <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#discModal">
    <i class="bi bi-plus-lg me-1"></i>Add Discount
  </button>
</div>

<div class="card border-0 shadow-sm">
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0 small" id="discsTable">
        <thead class="table-dark">
          <tr><th>Code</th><th>Type</th><th>Value</th><th>Valid From</th><th>Valid To</th><th>Uses</th><th>Status</th><th>Actions</th></tr>
        </thead>
        <tbody>
          <?php foreach ($discounts as $d):
            $expired = $d['valid_to'] && strtotime($d['valid_to']) < time();
          ?>
          <tr class="<?= $expired?'table-secondary':'' ?>">
            <td class="fw-bold font-monospace"><?= e($d['code']) ?></td>
            <td><?= ucfirst($d['discount_type']) ?></td>
            <td>
              <?= $d['discount_type']==='percentage'
                  ? number_format($d['discount_value'],0).'%'
                  : formatMoney($d['discount_value']) ?>
            </td>
            <td><?= $d['valid_from'] ? formatDate($d['valid_from']) : '—' ?></td>
            <td><?= $d['valid_to'] ? formatDate($d['valid_to']) . ($expired ? ' <span class="badge text-bg-danger">Expired</span>' : '') : '—' ?></td>
            <td><?= $d['current_uses'] ?><?= $d['max_uses'] ? ' / '.$d['max_uses'] : '' ?></td>
            <td>
              <span class="badge text-bg-<?= $d['status']==='active'?'success':'secondary' ?>"><?= $d['status'] ?></span>
            </td>
            <td>
              <div class="d-flex gap-1">
                <button class="btn btn-xs btn-outline-secondary btn-edit-disc"
                        data-id="<?= $d['id'] ?>" data-code="<?= e($d['code']) ?>"
                        data-description="<?= e($d['description']) ?>"
                        data-discount_type="<?= $d['discount_type'] ?>"
                        data-discount_value="<?= $d['discount_value'] ?>"
                        data-valid_from="<?= $d['valid_from'] ?? '' ?>"
                        data-valid_to="<?= $d['valid_to'] ?? '' ?>"
                        data-max_uses="<?= $d['max_uses'] ?? '' ?>"
                        data-status="<?= $d['status'] ?>">
                  <i class="bi bi-pencil"></i>
                </button>
                <form method="post">
                  <?= csrfField() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= $d['id'] ?>">
                  <button class="btn btn-xs btn-outline-<?= $d['status']==='active'?'warning':'success' ?>">
                    <?= $d['status']==='active'?'Off':'On' ?>
                  </button>
                </form>
                <form method="post" onsubmit="return confirm('Delete?')">
                  <?= csrfField() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $d['id'] ?>">
                  <button class="btn btn-xs btn-outline-danger"><i class="bi bi-trash"></i></button>
                </form>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- Discount Modal -->
<div class="modal fade" id="discModal" tabindex="-1">
  <div class="modal-dialog">
    <div class="modal-content">
      <form method="post">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" id="discId" value="">
        <div class="modal-header">
          <h5 class="modal-title">Add/Edit Discount</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <div class="row g-3">
            <div class="col-md-6"><label>Code *</label><input type="text" name="code" id="discCode" class="form-control text-uppercase" required placeholder="SUMMER20"></div>
            <div class="col-md-6"><label>Status</label><select name="status" id="discStatus" class="form-select"><option value="active">Active</option><option value="inactive">Inactive</option></select></div>
            <div class="col-12"><label>Description</label><input type="text" name="description" id="discDesc" class="form-control"></div>
            <div class="col-md-6"><label>Type</label><select name="discount_type" id="discType" class="form-select"><option value="percentage">Percentage (%)</option><option value="fixed">Fixed ($)</option></select></div>
            <div class="col-md-6"><label>Value *</label><input type="number" step="0.01" name="discount_value" id="discValue" class="form-control" required></div>
            <div class="col-md-6"><label>Valid From</label><input type="date" name="valid_from" id="discFrom" class="form-control"></div>
            <div class="col-md-6"><label>Valid To</label><input type="date" name="valid_to" id="discTo" class="form-control"></div>
            <div class="col-12"><label>Max Uses (blank=unlimited)</label><input type="number" name="max_uses" id="discMaxUses" class="form-control" placeholder="100"></div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-primary">Save</button>
        </div>
      </form>
    </div>
  </div>
</div>

<?php
$extraJs = '
$("#discsTable").DataTable({order:[[6,"desc"]]});
$(".btn-edit-disc").on("click", function() {
  const d = $(this).data();
  $("#discId").val(d.id);
  $("#discCode").val(d.code);
  $("#discDesc").val(d.description);
  $("#discType").val(d.discount_type);
  $("#discValue").val(d.discount_value);
  $("#discFrom").val(d.valid_from);
  $("#discTo").val(d.valid_to);
  $("#discMaxUses").val(d.max_uses);
  $("#discStatus").val(d.status);
  new bootstrap.Modal(document.getElementById("discModal")).show();
});
$("[name=code]").on("input", function(){ this.value = this.value.toUpperCase(); });
';
include dirname(__DIR__) . '/includes/footer.php';
?>
