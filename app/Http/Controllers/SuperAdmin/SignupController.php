<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\Signup;
use App\Services\CompanyProvisioningService;
use Illuminate\Http\Request;

class SignupController extends Controller
{
    /**
     * List all signups. Mark all as seen automatically.
     */
    public function index(Request $request)
    {
        // Mark all unseen as seen
        Signup::where('is_seen', false)->update(['is_seen' => true]);

        $query = Signup::with('plan:id,name,price_monthly', 'reviewer:id,first_name,last_name');

        if ($status = $request->input('status')) {
            if ($status === 'approved') {
                $query->whereIn('status', ['approved_trial', 'approved_active']);
            } else {
                $query->where('status', $status);
            }
        }

        if ($paymentType = $request->input('payment_type')) {
            $query->where('payment_type', $paymentType);
        }

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('company_name', 'like', '%' . $search . '%')
                  ->orWhere('email', 'like', '%' . $search . '%')
                  ->orWhere('contact_name', 'like', '%' . $search . '%');
            });
        }

        $signups = $query->orderBy('created_at', 'desc')->paginate(25);

        return response()->json([
            'data' => $signups->items(),
            'meta' => [
                'current_page' => $signups->currentPage(),
                'last_page'    => $signups->lastPage(),
                'per_page'     => $signups->perPage(),
                'total'        => $signups->total(),
            ],
        ]);
    }

    /**
     * Return count of unseen signups (for notification badge).
     */
    public function unseenCount()
    {
        $count = Signup::where('is_seen', false)->count();

        return response()->json(['data' => ['count' => $count]]);
    }

    /**
     * Review a signup: approve_trial, approve_active, reject.
     */
    public function review(Request $request, int $id)
    {
        $saUser = $request->user();
        $signup = Signup::findOrFail($id);

        $request->validate([
            'action'       => ['required', 'in:approve_trial,approve_active,reject'],
            'review_notes' => ['nullable', 'string'],
            'trial_days'   => ['nullable', 'integer', 'min:1', 'max:365'],
            'pricing_tier_id' => ['nullable', 'integer', 'exists:pricing_tiers,id'],
        ]);

        $action = $request->input('action');

        if ($action === 'reject') {
            $signup->update([
                'status'       => 'rejected',
                'reviewed_by'  => $saUser->id,
                'reviewed_at'  => now(),
                'review_notes' => $request->input('review_notes'),
                'is_seen'      => true,
            ]);

            return response()->json([
                'data'    => $signup->fresh(),
                'message' => 'Signup rejected.',
            ]);
        }

        $type      = $action === 'approve_trial' ? 'trial' : 'active';
        $trialDays = (int) $request->input('trial_days', (int) env('TRIAL_DAYS', 14));

        ['company' => $company, 'adminUser' => $adminUser] = app(CompanyProvisioningService::class)->provision(
            signup:        $signup,
            type:          $type,
            trialDays:     $trialDays,
            pricingTierId: $request->input('pricing_tier_id'),
            approvedBy:    $saUser->id,
            reviewNotes:   $request->input('review_notes'),
        );

        return response()->json([
            'data' => [
                'signup'     => $signup->fresh(),
                'company'    => $company,
                'admin_user' => $adminUser->only(['id', 'first_name', 'last_name', 'email']),
            ],
            'message' => 'Signup approved. Company and admin user created.',
        ]);
    }
}
