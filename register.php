<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/stripe.php';
bootSession();

if (!empty($_SESSION['user_id'])) redirect(BASE_PATH . '/dashboard.php');

$db     = getDB();
$errors = [];
$success = false;

$tiers = $db->query("SELECT * FROM pricing_tiers WHERE status='active' ORDER BY price_monthly")->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validateCsrf();
    $data = [
        'company_name' => trim($_POST['company_name'] ?? ''),
        'contact_name' => trim($_POST['contact_name'] ?? ''),
        'email'        => trim($_POST['email']        ?? ''),
        'phone'        => trim($_POST['phone']        ?? ''),
        'address'      => trim($_POST['address']      ?? ''),
        'message'      => trim($_POST['message']      ?? ''),
    ];
    $planId       = (int)($_POST['plan_id']             ?? 0);
    $paymentType  = ($_POST['payment_type'] ?? 'trial') === 'paid' ? 'paid' : 'trial';
    $intentId     = trim($_POST['payment_intent_id']    ?? '');
    $intentStatus = trim($_POST['payment_intent_status']?? '');

    if (!$data['company_name']) $errors[] = 'Company name is required.';
    if (!$data['contact_name']) $errors[] = 'Contact name is required.';
    if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'A valid email is required.';
    if (!$planId) $errors[] = 'Please select a subscription package.';

    if ($paymentType === 'paid') {
        if (!$intentId) {
            $errors[] = 'Payment could not be verified. Please try again.';
        } elseif (stripeIsConfigured()) {
            $pi = stripeGetPaymentIntent($intentId);
            if (($pi['status'] ?? '') !== 'succeeded') {
                $errors[] = 'Payment was not completed. Please check your card details.';
            }
        }
    }

    if (!$errors) {
        $dup = $db->prepare("SELECT COUNT(*) FROM signups WHERE email = ?");
        $dup->execute([$data['email']]);
        if ($dup->fetchColumn() > 0) {
            $errors[] = 'A registration request with this email already exists.';
        }
    }

    if (!$errors) {
        $planStmt = $db->prepare("SELECT * FROM pricing_tiers WHERE id = ?");
        $planStmt->execute([$planId]);
        $planRow = $planStmt->fetch();
        $amount  = ($paymentType === 'paid' && $planRow) ? $planRow['price_monthly'] : null;

        $db->prepare("
            INSERT INTO signups
              (company_name, contact_name, email, phone, address, message,
               selected_plan_id, payment_type, payment_status, payment_intent_id, payment_amount)
            VALUES (?,?,?,?,?,?,?,?,?,?,?)
        ")->execute([
            $data['company_name'], $data['contact_name'], $data['email'],
            $data['phone'] ?: null, $data['address'] ?: null, $data['message'] ?: null,
            $planId,
            $paymentType,
            $paymentType === 'paid' ? 'completed' : 'pending',
            $intentId ?: null,
            $amount,
        ]);
        $success = true;
    }
}

// Build JS-ready tiers array
$tiersJson = json_encode(array_values(array_map(fn($t) => [
    'id'          => (int)$t['id'],
    'name'        => $t['name'],
    'description' => $t['description'] ?? '',
    'price_m'     => (float)$t['price_monthly'],
    'price_y'     => (float)$t['price_yearly'],
    'max_users'   => (int)$t['max_users'],
    'max_ship'    => (int)$t['max_shipments'],
    'features'    => array_values(array_filter(array_map('trim', explode(',', $t['features'] ?? '')))),
], $tiers)));

$popularIdx = 1; // middle tier highlighted as "Popular"
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Request Access – <?= APP_NAME ?></title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
<link rel="stylesheet" href="<?= BASE_PATH ?>/assets/css/style.css">
<script src="https://js.stripe.com/v3/"></script>
<style>
body { background: linear-gradient(135deg,#1a3c5e 0%,#2d6a9f 100%); min-height:100vh; }

/* Package selector button area */
.pkg-select-btn {
  border: 2px dashed #adb5bd;
  border-radius: 12px;
  padding: 22px;
  text-align: center;
  cursor: pointer;
  transition: .2s;
  background: #fff;
}
.pkg-select-btn:hover { border-color: #0d6efd; background: #f0f4ff; }
.pkg-select-btn .icon { font-size: 2.2rem; color: #adb5bd; margin-bottom: 8px; }

/* Selected package summary box */
.pkg-selected {
  border: 2px solid #0d6efd;
  border-radius: 12px;
  background: #f0f4ff;
  padding: 18px 20px;
  position: relative;
}
.pkg-selected .pkg-badge {
  position: absolute; top: -11px; left: 16px;
  background: #0d6efd; color: #fff;
  font-size: .7rem; font-weight: 700;
  padding: 2px 10px; border-radius: 20px;
  text-transform: uppercase; letter-spacing: .05em;
}
.pkg-change-link { font-size: .82rem; }

/* Modal plan cards */
.modal-plan-card {
  border: 2px solid #dee2e6;
  border-radius: 14px;
  transition: .2s;
  overflow: hidden;
  height: 100%;
}
.modal-plan-card:hover { border-color: #0d6efd; transform: translateY(-2px); box-shadow: 0 6px 20px rgba(13,110,253,.12); }
.modal-plan-card.popular { border-color: #0d6efd; }
.popular-badge {
  background: #0d6efd; color: #fff;
  font-size: .72rem; font-weight: 700;
  padding: 3px 12px; text-transform: uppercase; letter-spacing: .08em;
}
.plan-modal-price { font-size: 2rem; font-weight: 800; color: #0d6efd; line-height: 1; }

/* Payment tabs */
.pay-tab { cursor:pointer; border:2px solid #dee2e6; border-radius:10px; padding:12px 16px;
           transition:.2s; display:flex; align-items:center; gap:10px; background:#fff; }
.pay-tab:hover { border-color:#0d6efd; }
.pay-tab.selected { border-color:#0d6efd; background:#f0f4ff; }
.pay-tab .tab-icon { font-size:1.3rem; }

/* Stripe */
#card-element { border:1px solid #ced4da; border-radius:8px; padding:12px 14px; background:#fff; }
#card-element.StripeElement--focus { border-color:#86b7fe; box-shadow:0 0 0 .25rem rgba(13,110,253,.25); }
#card-errors { color:#dc3545; font-size:.875rem; margin-top:.4rem; min-height:1.2em; }
</style>
</head>
<body class="py-4">
<div class="container" style="max-width:860px">

  <div class="text-center text-white mb-4">
    <i class="bi bi-truck-front-fill" style="font-size:2.5rem"></i>
    <h3 class="fw-bold mt-2"><?= APP_NAME ?></h3>
    <p class="opacity-75">Start managing your trucking operations today</p>
  </div>

  <?php if ($success): ?>
  <div class="card border-0 shadow-lg" style="border-radius:16px">
    <div class="card-body p-5 text-center">
      <div class="text-success mb-3" style="font-size:4rem"><i class="bi bi-check-circle-fill"></i></div>
      <h4 class="fw-bold">Request Submitted!</h4>
      <p class="text-muted">
        Our team will review your request and contact you at
        <strong><?= e($_POST['email'] ?? '') ?></strong> within 1 business day.
      </p>
      <?php if (($_POST['payment_type'] ?? '') === 'paid'): ?>
      <div class="alert alert-success mt-3">
        <i class="bi bi-shield-check me-2"></i>
        Payment received. Your account will be activated (not just trial) upon approval.
      </div>
      <?php else: ?>
      <div class="alert alert-info mt-3">
        <i class="bi bi-hourglass-split me-2"></i>
        Free trial selected. <?= TRIAL_DAYS ?> days will start upon approval.
      </div>
      <?php endif; ?>
      <a href="<?= BASE_PATH ?>/login.php" class="btn btn-primary mt-2">
        <i class="bi bi-arrow-left me-2"></i>Back to Login
      </a>
    </div>
  </div>

  <?php else: ?>
  <div class="card border-0 shadow-lg" style="border-radius:16px;overflow:hidden">
    <div class="card-body p-0">

      <?php if ($errors): ?>
      <div class="alert alert-danger m-4 mb-0">
        <ul class="mb-0"><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul>
      </div>
      <?php endif; ?>

      <form method="post" id="regForm" novalidate>
        <?= csrfField() ?>
        <input type="hidden" name="plan_id"              id="planIdField"       value="<?= e($_POST['plan_id'] ?? '') ?>">
        <input type="hidden" name="payment_type"         id="paymentTypeField"  value="trial">
        <input type="hidden" name="payment_intent_id"    id="hiddenIntentId">
        <input type="hidden" name="payment_intent_status"id="hiddenIntentStatus">

        <div class="row g-0">

          <!-- ── Left: company info ─────────────────────────── -->
          <div class="col-lg-6 p-4 border-end">
            <h5 class="fw-bold mb-4">
              <i class="bi bi-building me-2 text-primary"></i>Company Information
            </h5>
            <div class="mb-3">
              <label class="form-label fw-semibold">Company Name <span class="text-danger">*</span></label>
              <input type="text" name="company_name" class="form-control" required
                     value="<?= e($_POST['company_name'] ?? '') ?>" placeholder="ABC Transport LLC">
            </div>
            <div class="mb-3">
              <label class="form-label fw-semibold">Contact Name <span class="text-danger">*</span></label>
              <input type="text" name="contact_name" class="form-control" required
                     value="<?= e($_POST['contact_name'] ?? '') ?>" placeholder="John Smith">
            </div>
            <div class="mb-3">
              <label class="form-label fw-semibold">Email Address <span class="text-danger">*</span></label>
              <input type="email" name="email" id="emailField" class="form-control" required
                     value="<?= e($_POST['email'] ?? '') ?>" placeholder="you@company.com">
            </div>
            <div class="mb-3">
              <label class="form-label fw-semibold">Phone</label>
              <input type="tel" name="phone" class="form-control"
                     value="<?= e($_POST['phone'] ?? '') ?>" placeholder="+1 (555) 000-0000">
            </div>
            <div class="mb-3">
              <label class="form-label fw-semibold">Address</label>
              <input type="text" name="address" class="form-control"
                     value="<?= e($_POST['address'] ?? '') ?>" placeholder="City, State">
            </div>
            <div class="mb-0">
              <label class="form-label fw-semibold">Message / Notes</label>
              <textarea name="message" class="form-control" rows="3"
                        placeholder="Tell us about your fleet size, routes, etc."><?= e($_POST['message'] ?? '') ?></textarea>
            </div>
          </div>

          <!-- ── Right: package + payment ──────────────────── -->
          <div class="col-lg-6 p-4 bg-light">
            <h5 class="fw-bold mb-3">
              <i class="bi bi-tags me-2 text-primary"></i>Subscription Package
              <span class="text-danger">*</span>
            </h5>

            <!-- Package selector — toggles between "none" and "selected" states -->
            <div id="pkgNone" class="<?= empty($_POST['plan_id']) ? '' : 'd-none' ?>">
              <div class="pkg-select-btn" id="openPkgModalBtn">
                <div class="icon"><i class="bi bi-grid-3x3-gap"></i></div>
                <div class="fw-semibold text-secondary">Click to Select a Package</div>
                <div class="text-muted small mt-1">Compare plans and choose the best fit</div>
              </div>
              <?php if (!empty($errors) && !empty($_POST) && !$_POST['plan_id']): ?>
                <div class="text-danger small mt-2"><i class="bi bi-exclamation-circle me-1"></i>Please select a package.</div>
              <?php endif; ?>
            </div>

            <!-- Selected package summary (shown after selection) -->
            <div id="pkgSelected" class="<?= empty($_POST['plan_id']) ? 'd-none' : '' ?>">
              <div class="pkg-selected">
                <div class="pkg-badge"><i class="bi bi-check2 me-1"></i>Selected</div>
                <div class="d-flex justify-content-between align-items-start mt-1">
                  <div>
                    <div class="fw-bold fs-5" id="selPkgName">—</div>
                    <div class="text-muted small" id="selPkgDesc"></div>
                    <ul class="list-unstyled mt-2 mb-0 small" id="selPkgFeatures"></ul>
                  </div>
                  <div class="text-end ms-3 flex-shrink-0">
                    <div class="fw-bold text-primary" style="font-size:1.5rem" id="selPkgPrice">—</div>
                    <div class="text-muted" style="font-size:.75rem">/month</div>
                    <div class="text-muted" style="font-size:.75rem" id="selPkgPriceY"></div>
                  </div>
                </div>
                <div class="mt-2 pt-2 border-top">
                  <a href="#" class="pkg-change-link text-primary pkg-change-link" id="changePkgBtn">
                    <i class="bi bi-arrow-repeat me-1"></i>Change Package
                  </a>
                </div>
              </div>
            </div>

            <hr class="my-4">

            <!-- Payment option -->
            <h6 class="fw-bold mb-2">
              <i class="bi bi-credit-card me-2 text-primary"></i>Payment Option
            </h6>
            <div class="d-flex gap-2 mb-3">
              <div class="pay-tab flex-fill selected" id="tabTrial">
                <i class="bi bi-hourglass-split tab-icon text-warning"></i>
                <div>
                  <div class="fw-semibold small">Free Trial</div>
                  <div class="text-muted" style="font-size:.75rem"><?= TRIAL_DAYS ?> days, no card</div>
                </div>
              </div>
              <div class="pay-tab flex-fill" id="tabPaid">
                <i class="bi bi-credit-card-fill tab-icon text-success"></i>
                <div>
                  <div class="fw-semibold small">Pay Now</div>
                  <div class="text-muted" style="font-size:.75rem">Activate immediately</div>
                </div>
              </div>
            </div>

            <div id="trialInfo" class="alert alert-warning small py-2 mb-3">
              <i class="bi bi-info-circle me-1"></i>
              <strong><?= TRIAL_DAYS ?>-day free trial</strong> — no credit card required.
              Account activates after admin approval.
            </div>

            <div id="stripeSection" class="d-none">
              <div class="alert alert-info small py-2 mb-3">
                <i class="bi bi-shield-check me-1"></i>
                Pay <strong id="payAmount">$0</strong>/month · activates immediately on approval.
              </div>
              <label class="form-label fw-semibold small">Card Details</label>
              <div id="card-element"></div>
              <div id="card-errors"></div>
              <div class="text-muted mt-2" style="font-size:.75rem">
                <i class="bi bi-lock-fill me-1"></i>Secured by Stripe · We never store card details.
              </div>
            </div>

            <div class="mt-4">
              <button type="submit" class="btn btn-primary w-100 fw-semibold py-2" id="submitBtn">
                <i class="bi bi-send me-2"></i>
                <span id="submitLabel">Submit Request (Free Trial)</span>
              </button>
              <div id="paySpinner" class="text-center mt-2 d-none">
                <div class="spinner-border spinner-border-sm text-primary me-2"></div>
                Processing payment…
              </div>
            </div>
          </div>
        </div><!-- /row -->
      </form>
    </div>
  </div>

  <div class="text-center mt-3">
    <a href="<?= BASE_PATH ?>/login.php" class="text-white opacity-75 small">
      Already have an account? Sign in
    </a>
  </div>
  <?php endif; ?>
</div>

<!-- ══════════════════════════════════════════════════════════
     Package Selection Modal
     ══════════════════════════════════════════════════════════ -->
<div class="modal fade" id="pkgModal" tabindex="-1" data-bs-backdrop="static">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content">

      <div class="modal-header border-0 pb-0">
        <div>
          <h4 class="modal-title fw-bold">Choose Your Plan</h4>
          <p class="text-muted small mb-0">Select the package that fits your business needs</p>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" id="pkgModalClose"></button>
      </div>

      <div class="modal-body pt-3 pb-4 px-4">
        <div class="row g-3" id="modalPlanCards">
          <!-- Rendered by JS from tiersData -->
        </div>
      </div>

    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
(function () {
  // ── Package data from PHP ─────────────────────────────────
  const tiersData  = <?= $tiersJson ?>;
  const popularIdx = <?= $popularIdx ?>;

  let selectedPlan = null;
  const planField  = document.getElementById('planIdField');

  // Pre-select if coming back from a POST error
  const preselected = parseInt(planField.value) || 0;
  if (preselected) {
    selectedPlan = tiersData.find(t => t.id === preselected) || null;
    if (selectedPlan) _renderSelectedSummary(selectedPlan);
  }

  // ── Build modal plan cards ────────────────────────────────
  const grid = document.getElementById('modalPlanCards');

  tiersData.forEach((t, i) => {
    const isPopular = i === popularIdx;
    const featureHtml = t.features.map(f =>
      `<li class="mb-1"><i class="bi bi-check2-circle text-success me-2"></i>${_esc(f)}</li>`
    ).join('');
    const maxUsers = t.max_users < 0 ? 'Unlimited' : t.max_users;
    const maxShip  = t.max_ship  < 0 ? 'Unlimited' : t.max_ship.toLocaleString();

    grid.insertAdjacentHTML('beforeend', `
      <div class="col-md-4">
        <div class="modal-plan-card d-flex flex-column ${isPopular ? 'popular shadow' : ''}">
          ${isPopular ? '<div class="text-center py-1 popular-badge">Most Popular</div>' : ''}
          <div class="p-4 flex-grow-1 d-flex flex-column">
            <div class="fw-bold fs-5 mb-1">${_esc(t.name)}</div>
            <div class="text-muted small mb-3">${_esc(t.description)}</div>
            <div class="mb-1">
              <span class="plan-modal-price">$${Math.round(t.price_m)}</span>
              <span class="text-muted small ms-1">/month</span>
            </div>
            <div class="text-muted mb-3" style="font-size:.8rem">$${Math.round(t.price_y)}/year · Save ${Math.round(100-(t.price_y/(t.price_m*12))*100)}%</div>
            <ul class="list-unstyled small flex-grow-1">
              <li class="mb-1"><i class="bi bi-people me-2 text-primary"></i><strong>${maxUsers}</strong> users</li>
              <li class="mb-1"><i class="bi bi-truck me-2 text-primary"></i><strong>${maxShip}</strong> shipments</li>
              ${featureHtml}
            </ul>
            <button type="button"
              class="btn ${isPopular ? 'btn-primary' : 'btn-outline-primary'} w-100 mt-3 fw-semibold btn-select-plan"
              data-id="${t.id}" data-idx="${i}">
              <i class="bi bi-check-circle me-1"></i>Select This Plan
            </button>
          </div>
        </div>
      </div>
    `);
  });

  // ── Open modal ────────────────────────────────────────────
  const pkgModal   = new bootstrap.Modal(document.getElementById('pkgModal'));
  const pkgNone    = document.getElementById('pkgNone');
  const pkgSelectedDiv = document.getElementById('pkgSelected');

  document.getElementById('openPkgModalBtn').addEventListener('click', () => pkgModal.show());
  document.getElementById('changePkgBtn')?.addEventListener('click', e => {
    e.preventDefault();
    pkgModal.show();
  });

  // ── Plan selected in modal ────────────────────────────────
  grid.addEventListener('click', e => {
    const btn = e.target.closest('.btn-select-plan');
    if (!btn) return;
    const idx = parseInt(btn.dataset.idx);
    selectedPlan = tiersData[idx];
    planField.value = selectedPlan.id;

    // Highlight chosen card in modal
    grid.querySelectorAll('.btn-select-plan').forEach(b => {
      b.textContent = 'Select This Plan';
      b.classList.remove('btn-success');
      b.classList.add(parseInt(b.dataset.idx) === popularIdx ? 'btn-primary' : 'btn-outline-primary');
    });
    btn.innerHTML = '<i class="bi bi-check2 me-1"></i>Selected!';
    btn.classList.remove('btn-primary','btn-outline-primary');
    btn.classList.add('btn-success');

    // Short delay then close modal and show summary
    setTimeout(() => {
      pkgModal.hide();
      _renderSelectedSummary(selectedPlan);
      _updatePayAmount();
    }, 320);
  });

  function _renderSelectedSummary(plan) {
    document.getElementById('selPkgName').textContent  = plan.name;
    document.getElementById('selPkgDesc').textContent  = plan.description;
    document.getElementById('selPkgPrice').textContent = '$' + Math.round(plan.price_m);
    document.getElementById('selPkgPriceY').textContent = '$' + Math.round(plan.price_y) + '/yr';
    const ul = document.getElementById('selPkgFeatures');
    ul.innerHTML = plan.features.slice(0, 4).map(f =>
      `<li><i class="bi bi-check2 text-success me-1"></i>${_esc(f)}</li>`
    ).join('');
    pkgNone.classList.add('d-none');
    pkgSelectedDiv.classList.remove('d-none');
  }

  // ── Payment type tabs ─────────────────────────────────────
  const typeField     = document.getElementById('paymentTypeField');
  const submitLabel   = document.getElementById('submitLabel');
  const trialInfo     = document.getElementById('trialInfo');
  const stripeSection = document.getElementById('stripeSection');

  function setPayType(type) {
    typeField.value = type;
    document.getElementById('tabTrial').classList.toggle('selected', type === 'trial');
    document.getElementById('tabPaid').classList.toggle('selected',  type === 'paid');
    if (type === 'trial') {
      trialInfo.classList.remove('d-none');
      stripeSection.classList.add('d-none');
      submitLabel.textContent = 'Submit Request (Free Trial)';
    } else {
      trialInfo.classList.add('d-none');
      stripeSection.classList.remove('d-none');
      _updatePayAmount();
      submitLabel.textContent = 'Pay & Submit Request';
    }
  }

  function _updatePayAmount() {
    if (selectedPlan)
      document.getElementById('payAmount').textContent = '$' + Math.round(selectedPlan.price_m);
  }

  document.getElementById('tabTrial').addEventListener('click', () => setPayType('trial'));
  document.getElementById('tabPaid').addEventListener('click',  () => setPayType('paid'));

  // ── Stripe ────────────────────────────────────────────────
  const stripeKey        = '<?= STRIPE_PUBLIC_KEY ?>';
  const stripeConfigured = stripeKey.startsWith('pk_') && stripeKey.length > 20;
  let stripe, cardElement;

  if (stripeConfigured) {
    stripe = Stripe(stripeKey);
    cardElement = stripe.elements().create('card', {
      style: {
        base:    { fontSize:'15px', color:'#212529', '::placeholder':{ color:'#adb5bd' } },
        invalid: { color:'#dc3545' }
      }
    });
    cardElement.mount('#card-element');
    cardElement.on('change', e => {
      document.getElementById('card-errors').textContent = e.error ? e.error.message : '';
    });
  } else {
    document.getElementById('tabPaid').style.display = 'none';
  }

  // ── Form submit ───────────────────────────────────────────
  document.getElementById('regForm').addEventListener('submit', async function(e) {
    e.preventDefault();

    if (!planField.value) {
      pkgModal.show();
      return;
    }

    if (typeField.value === 'trial' || !stripeConfigured) {
      this.submit(); return;
    }

    document.getElementById('submitBtn').disabled = true;
    document.getElementById('paySpinner').classList.remove('d-none');
    document.getElementById('card-errors').textContent = '';

    let intentResp;
    try {
      const fd = new FormData();
      fd.append('plan_id', planField.value);
      intentResp = await fetch('payment_intent.php', { method:'POST', body:fd }).then(r=>r.json());
    } catch { _payError('Network error. Please try again.'); return; }

    if (intentResp.error) { _payError(intentResp.error); return; }

    const { paymentIntent, error } = await stripe.confirmCardPayment(intentResp.client_secret, {
      payment_method: {
        card: cardElement,
        billing_details: {
          name:  document.querySelector('[name=contact_name]').value,
          email: document.getElementById('emailField').value,
        }
      }
    });

    if (error) { _payError(error.message); return; }

    document.getElementById('hiddenIntentId').value     = paymentIntent.id;
    document.getElementById('hiddenIntentStatus').value = paymentIntent.status;
    this.submit();
  });

  function _payError(msg) {
    document.getElementById('card-errors').textContent = msg;
    document.getElementById('submitBtn').disabled = false;
    document.getElementById('paySpinner').classList.add('d-none');
  }

  function _esc(s) {
    return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
  }
})();
</script>
</body>
</html>
