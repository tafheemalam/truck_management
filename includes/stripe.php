<?php
require_once __DIR__ . '/db.php';

/**
 * Make a request to the Stripe REST API using cURL.
 */
function stripeRequest(string $method, string $endpoint, array $data = []): array
{
    if (!function_exists('curl_init')) {
        return ['error' => ['message' => 'cURL is required for Stripe integration.']];
    }

    $ch = curl_init('https://api.stripe.com/v1/' . $endpoint);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_USERPWD        => STRIPE_SECRET_KEY . ':',
        CURLOPT_CUSTOMREQUEST  => $method,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/x-www-form-urlencoded'],
        CURLOPT_POSTFIELDS     => _flattenStripeParams($data),
        CURLOPT_TIMEOUT        => 15,
    ]);
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if (!$response) return ['error' => ['message' => 'No response from Stripe.']];
    $decoded = json_decode($response, true);
    return $decoded ?? ['error' => ['message' => 'Invalid Stripe response.']];
}

/**
 * Flatten nested arrays into Stripe's bracket notation:
 * metadata[key]=value, automatic_payment_methods[enabled]=true
 */
function _flattenStripeParams(array $data, string $prefix = ''): string
{
    $parts = [];
    foreach ($data as $key => $val) {
        $name = $prefix ? "{$prefix}[{$key}]" : $key;
        if (is_array($val)) {
            $parts[] = _flattenStripeParams($val, $name);
        } else {
            $parts[] = urlencode($name) . '=' . urlencode((string)$val);
        }
    }
    return implode('&', $parts);
}

/**
 * Create a Stripe PaymentIntent.
 * $amountCents: amount in cents (e.g. 2999 for $29.99)
 */
function stripeCreatePaymentIntent(int $amountCents, string $description = '', array $metadata = []): array
{
    return stripeRequest('POST', 'payment_intents', [
        'amount'      => $amountCents,
        'currency'    => STRIPE_CURRENCY,
        'description' => $description,
        'metadata'    => $metadata,
        'automatic_payment_methods' => ['enabled' => 'true'],
    ]);
}

/**
 * Retrieve a PaymentIntent to check its status.
 */
function stripeGetPaymentIntent(string $intentId): array
{
    return stripeRequest('GET', 'payment_intents/' . $intentId);
}

/**
 * Check if Stripe keys look like real test/live keys.
 */
function stripeIsConfigured(): bool
{
    return defined('STRIPE_SECRET_KEY')
        && str_starts_with(STRIPE_SECRET_KEY, 'sk_')
        && strlen(STRIPE_SECRET_KEY) > 20;
}
