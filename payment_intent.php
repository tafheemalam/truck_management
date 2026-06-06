<?php
/**
 * Public AJAX endpoint — creates a Stripe PaymentIntent.
 * Called from register.php when user chooses to pay.
 */
require_once __DIR__ . '/includes/stripe.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed.']);
    exit;
}

$planId = (int)($_POST['plan_id'] ?? 0);

if (!$planId) {
    echo json_encode(['error' => 'No plan selected.']);
    exit;
}

if (!stripeIsConfigured()) {
    echo json_encode(['error' => 'Payment is not configured yet. Please choose the free trial option.']);
    exit;
}

$db   = getDB();
$plan = $db->prepare("SELECT * FROM pricing_tiers WHERE id = ? AND status = 'active'");
$plan->execute([$planId]);
$plan = $plan->fetch();

if (!$plan) {
    echo json_encode(['error' => 'Invalid plan selected.']);
    exit;
}

$amountCents = (int)round($plan['price_monthly'] * 100);
if ($amountCents < 50) {
    echo json_encode(['error' => 'Plan amount is too low for payment processing.']);
    exit;
}

$intent = stripeCreatePaymentIntent($amountCents, APP_NAME . ' – ' . $plan['name'], [
    'plan_id'   => $planId,
    'plan_name' => $plan['name'],
]);

if (isset($intent['error'])) {
    echo json_encode(['error' => $intent['error']['message'] ?? 'Payment error.']);
    exit;
}

echo json_encode([
    'client_secret' => $intent['client_secret'],
    'amount'        => $plan['price_monthly'],
    'plan'          => $plan['name'],
]);
