<?php
require_once dirname(__DIR__) . '/includes/auth.php';
requireLogin();
requireSuperAdmin();

$db = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validateCsrf();
    $action = $_POST['action'] ?? '';
    $tid    = (int)($_POST['id'] ?? 0);

    if ($action === 'save') {
        $f = [
            'name'          => trim($_POST['name'] ?? ''),
            'description'   => trim($_POST['description'] ?? ''),
            'price_monthly' => (float)($_POST['price_monthly'] ?? 0),
            'price_yearly'  => (float)($_POST['price_yearly']  ?? 0),
            'max_users'     => (int)($_POST['max_users']  ?? 5),
            'max_shipments' => (int)($_POST['max_shipments'] ?? 1000),
            'features'      => trim($_POST['features'] ?? ''),
            'status'        => trim($_POST['status'] ?? 'active'),
        ];
        if (!$f['name']) { setFlash('error','Name required.'); redirect(BASE_PATH.'/superadmin/pricing_tiers.php'); }

        if ($tid) {
            $db->prepare("UPDATE pricing_tiers SET name=?,description=?,price_monthly=?,price_yearly=?,max_users=?,max_shipments=?,features=?,status=? WHERE id=?")
               ->execute(array_merge(array_values($f), [$tid]));
        } else {
            $db->prepare("INSERT INTO pricing_tiers (name,description,price_monthly,price_yearly,max_users,max_shipments,features,status) VALUES(?,?,?,?,?,?,?,?)")
               ->execute(array_values($f));
        }
        setFlash('success', 'Pricing tier saved.');
    } elseif ($action === 'delete' && $tid) {
        $db->prepare("DELETE FROM pricing_tiers WHERE id=?")->execute([$tid]);
        setFlash('warning', 'Pricing tier deleted.');
    } elseif ($action === 'toggle' && $tid) {
        $cur = $db->query("SELECT status FROM pricing_tiers WHERE id=$tid")->fetchColumn();
        $new = $cur === 'active' ? 'inactive' : 'active';
        $db->prepare("UPDATE pricing_tiers SET status=? WHERE id=?")->execute([$new, $tid]);
        setFlash('success', "Tier set to $new.");
    }
    redirect(BASE_PATH . '/superadmin/pricing_tiers.php');
}

$tiers = $db->query("SELECT * FROM pricing_tiers ORDER BY price_monthly")->fetchAll();

$pageTitle = 'Pricing Tiers';
include dirname(__DIR__) . '/includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3">
  <h4 class="fw-bold mb-0"><i class="bi bi-tags me-2 text-primary"></i>Pricing Tiers</h4>
  <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#tierModal">
    <i class="bi bi-plus-lg me-1"></i>Add Tier
  </button>
</div>

<div class="row g-3 mb-4">
  <?php foreach ($tiers as $t): ?>
  <div class="col-md-4">
    <div class="card border-0 shadow-sm h-100 <?= $t['status'] === 'inactive' ? 'opacity-50' : '' ?>">
      <div class="card-header bg-primary text-white fw-bold d-flex justify-content-between">
        <span><?= e($t['name']) ?></span>
        <span class="badge <?= $t['status']==='active'?'bg-success':'bg-secondary' ?>"><?= $t['status'] ?></span>
      </div>
      <div class="card-body">
        <div class="display-6 fw-bold text-center mb-2"><?= formatMoney($t['price_monthly']) ?><small class="fs-6 text-muted">/mo</small></div>
        <div class="text-center text-muted small mb-3"><?= formatMoney($t['price_yearly']) ?>/year</div>
        <p class="text-muted small"><?= e($t['description'] ?: '') ?></p>
        <ul class="list-unstyled small">
          <li><i class="bi bi-people me-1 text-success"></i> <?= $t['max_users'] < 0 ? 'Unlimited' : $t['max_users'] ?> users</li>
          <li><i class="bi bi-truck me-1 text-success"></i> <?= $t['max_shipments'] < 0 ? 'Unlimited' : number_format($t['max_shipments']) ?> shipments</li>
          <?php foreach (explode(',', $t['features'] ?? '') as $feat): ?>
            <?php if (trim($feat)): ?><li><i class="bi bi-check2 me-1 text-success"></i> <?= e(trim($feat)) ?></li><?php endif; ?>
          <?php endforeach; ?>
        </ul>
      </div>
      <div class="card-footer d-flex gap-2">
        <button class="btn btn-sm btn-outline-secondary flex-fill btn-edit-tier"
                data-id="<?= $t['id'] ?>" data-name="<?= e($t['name']) ?>"
                data-description="<?= e($t['description']) ?>"
                data-price_monthly="<?= $t['price_monthly'] ?>" data-price_yearly="<?= $t['price_yearly'] ?>"
                data-max_users="<?= $t['max_users'] ?>" data-max_shipments="<?= $t['max_shipments'] ?>"
                data-features="<?= e($t['features']) ?>" data-status="<?= $t['status'] ?>">
          <i class="bi bi-pencil me-1"></i>Edit
        </button>
        <form method="post" class="flex-fill">
          <?= csrfField() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= $t['id'] ?>">
          <button type="submit" class="btn btn-sm btn-outline-<?= $t['status']==='active'?'warning':'success' ?> w-100">
            <?= $t['status']==='active'?'Deactivate':'Activate' ?>
          </button>
        </form>
        <form method="post" onsubmit="return confirm('Delete tier?')">
          <?= csrfField() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $t['id'] ?>">
          <button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
        </form>
      </div>
    </div>
  </div>
  <?php endforeach; ?>
</div>

<!-- Tier Modal -->
<div class="modal fade" id="tierModal" tabindex="-1">
  <div class="modal-dialog">
    <div class="modal-content">
      <form method="post">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" id="tierId" value="">
        <div class="modal-header">
          <h5 class="modal-title" id="tierModalTitle">Add Pricing Tier</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <div class="row g-3">
            <div class="col-12"><label class="form-label">Name *</label><input type="text" name="name" id="tierName" class="form-control" required></div>
            <div class="col-12"><label class="form-label">Description</label><textarea name="description" id="tierDesc" class="form-control" rows="2"></textarea></div>
            <div class="col-6"><label class="form-label">Monthly Price</label><div class="input-group"><span class="input-group-text">$</span><input type="number" step="0.01" name="price_monthly" id="tierPriceM" class="form-control" value="0"></div></div>
            <div class="col-6"><label class="form-label">Yearly Price</label><div class="input-group"><span class="input-group-text">$</span><input type="number" step="0.01" name="price_yearly" id="tierPriceY" class="form-control" value="0"></div></div>
            <div class="col-6"><label class="form-label">Max Users (-1=unlimited)</label><input type="number" name="max_users" id="tierUsers" class="form-control" value="5"></div>
            <div class="col-6"><label class="form-label">Max Shipments (-1=unlimited)</label><input type="number" name="max_shipments" id="tierShipments" class="form-control" value="1000"></div>
            <div class="col-12"><label class="form-label">Features (comma-separated)</label><textarea name="features" id="tierFeatures" class="form-control" rows="2" placeholder="CSV export,Reports,..."></textarea></div>
            <div class="col-12">
              <label class="form-label">Status</label>
              <select name="status" id="tierStatus" class="form-select"><option value="active">Active</option><option value="inactive">Inactive</option></select>
            </div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-primary">Save Tier</button>
        </div>
      </form>
    </div>
  </div>
</div>

<?php
$extraJs = '
$(".btn-edit-tier").on("click", function() {
  const d = $(this).data();
  $("#tierId").val(d.id);
  $("#tierName").val(d.name);
  $("#tierDesc").val(d.description);
  $("#tierPriceM").val(d.price_monthly);
  $("#tierPriceY").val(d.price_yearly);
  $("#tierUsers").val(d.max_users);
  $("#tierShipments").val(d.max_shipments);
  $("#tierFeatures").val(d.features);
  $("#tierStatus").val(d.status);
  $("#tierModalTitle").text("Edit Tier");
  new bootstrap.Modal(document.getElementById("tierModal")).show();
});
';
include dirname(__DIR__) . '/includes/footer.php';
?>
