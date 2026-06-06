<?php

namespace App\Http\Controllers;

use App\Models\PricingTier;
use App\Models\Signup;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class PublicController extends Controller
{
    /**
     * Handle a public company registration form submission.
     */
    public function register(Request $request)
    {
        $validated = $request->validate([
            'company_name'    => ['required', 'string', 'max:255'],
            'contact_name'    => ['required', 'string', 'max:255'],
            'email'           => ['required', 'email', 'max:255'],
            'password'        => ['required', 'string', 'min:8', 'confirmed'],
            'phone'           => ['nullable', 'string', 'max:50'],
            'address'         => ['nullable', 'string'],
            'message'         => ['nullable', 'string'],
            'selected_plan_id'=> ['nullable', 'integer', 'exists:pricing_tiers,id'],
            'payment_type'    => ['nullable', 'in:trial,paid'],
            'payment_intent_id'=> ['nullable', 'string', 'max:255'],
            'payment_amount'  => ['nullable', 'numeric', 'min:0'],
        ]);

        // Check for duplicate pending application
        $existing = Signup::where('email', $validated['email'])
            ->whereIn('status', ['pending', 'approved_trial', 'approved_active'])
            ->first();

        if ($existing) {
            return response()->json([
                'message' => 'An application with this email already exists.',
                'error'   => 'DUPLICATE_SIGNUP',
            ], 422);
        }

        $signup = Signup::create([
            'company_name'     => $validated['company_name'],
            'contact_name'     => $validated['contact_name'],
            'email'            => $validated['email'],
            'password_hash'    => Hash::make($validated['password']),
            'phone'            => $validated['phone'] ?? null,
            'address'          => $validated['address'] ?? null,
            'message'          => $validated['message'] ?? null,
            'selected_plan_id' => $validated['selected_plan_id'] ?? null,
            'payment_type'     => $validated['payment_type'] ?? 'trial',
            'payment_intent_id'=> $validated['payment_intent_id'] ?? null,
            'payment_amount'   => $validated['payment_amount'] ?? null,
            'payment_status'   => isset($validated['payment_intent_id']) ? 'pending' : 'pending',
            'status'           => 'pending',
            'is_seen'          => false,
        ]);

        return response()->json([
            'data'    => [
                'id'           => $signup->id,
                'company_name' => $signup->company_name,
                'email'        => $signup->email,
                'status'       => $signup->status,
            ],
            'message' => 'Your application has been submitted. We will review it and contact you shortly.',
        ], 201);
    }

    /**
     * Return active pricing tiers for the public registration page.
     */
    public function pricingTiers()
    {
        $tiers = PricingTier::where('status', 'active')->orderBy('price_monthly')->get();
        return response()->json(['data' => $tiers]);
    }

    /**
     * Create a Stripe PaymentIntent for paid plan signups.
     */
    public function paymentIntent(Request $request)
    {
        $request->validate([
            'amount'          => ['required', 'numeric', 'min:1'],
            'pricing_tier_id' => ['nullable', 'integer', 'exists:pricing_tiers,id'],
        ]);

        $stripeSecret = config('services.stripe.secret', env('STRIPE_SECRET'));

        if (! $stripeSecret) {
            return response()->json([
                'message' => 'Payment processing is not configured.',
                'error'   => 'STRIPE_NOT_CONFIGURED',
            ], 503);
        }

        try {
            $stripe = new \Stripe\StripeClient($stripeSecret);

            $intent = $stripe->paymentIntents->create([
                'amount'   => (int) round($request->input('amount') * 100), // cents
                'currency' => 'usd',
                'automatic_payment_methods' => ['enabled' => true],
                'metadata' => [
                    'pricing_tier_id' => $request->input('pricing_tier_id'),
                    'source'          => 'trucktracker_signup',
                ],
            ]);

            return response()->json([
                'data' => [
                    'client_secret'     => $intent->client_secret,
                    'payment_intent_id' => $intent->id,
                ],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to create payment intent: ' . $e->getMessage(),
                'error'   => 'PAYMENT_INTENT_FAILED',
            ], 500);
        }
    }
}
