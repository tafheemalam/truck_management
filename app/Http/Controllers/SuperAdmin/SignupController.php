<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Mail\CompanyApprovedMail;
use App\Models\Company;
use App\Models\Role;
use App\Models\Signup;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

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

        // Determine company status and trial dates
        $companyStatus = $action === 'approve_trial' ? 'trial' : 'active';
        $trialStart    = null;
        $trialEnd      = null;

        if ($companyStatus === 'trial') {
            $trialDays  = (int) $request->input('trial_days', 14);
            $trialStart = now()->toDateString();
            $trialEnd   = now()->addDays($trialDays)->toDateString();
        }

        // Create the company
        $company = Company::create([
            'name'            => $signup->company_name,
            'email'           => $signup->email,
            'phone'           => $signup->phone,
            'address'         => $signup->address,
            'status'          => $companyStatus,
            'trial_start'     => $trialStart,
            'trial_end'       => $trialEnd,
            'approved_by'     => $saUser->id,
            'approved_at'     => now(),
            'pricing_tier_id' => $request->input('pricing_tier_id') ?? $signup->selected_plan_id,
        ]);

        // Find or get Admin system role (level=2, is_system=1)
        $adminRole = Role::where('level', 2)->where('is_system', true)->firstOrFail();

        // Use the password the user set during signup; fall back to a generated one if missing
        $usingStoredPassword = ! empty($signup->password_hash);
        $tempPassword        = null;

        if ($usingStoredPassword) {
            $userPassword = $signup->password_hash; // already hashed
        } else {
            $tempPassword = Str::password(12, true, true, false);
            $userPassword = Hash::make($tempPassword);
        }

        // Create the admin user for the company
        $adminUser = User::create([
            'company_id' => $company->id,
            'role_id'    => $adminRole->id,
            'first_name' => $this->extractFirstName($signup->contact_name),
            'last_name'  => $this->extractLastName($signup->contact_name),
            'email'      => $signup->email,
            'password'   => $userPassword,
            'phone'      => $signup->phone,
            'status'     => 'active',
            'created_by' => $saUser->id,
        ]);

        // Update signup record
        $signup->update([
            'status'       => $companyStatus === 'trial' ? 'approved_trial' : 'approved_active',
            'reviewed_by'  => $saUser->id,
            'reviewed_at'  => now(),
            'review_notes' => $request->input('review_notes'),
            'is_seen'      => true,
        ]);

        // Send email
        $loginUrl = env('FRONTEND_URL', 'http://localhost:8080') . '/login';

        try {
            Mail::to($signup->email)->send(new CompanyApprovedMail(
                companyName:  $company->name,
                contactName:  $signup->contact_name,
                loginEmail:   $signup->email,
                tempPassword: $tempPassword ?? '',
                loginUrl:     $loginUrl,
                accountType:  $companyStatus === 'trial' ? 'trial' : 'active',
                usedOwnPassword: $usingStoredPassword,
            ));

            $signup->update(['email_sent_at' => now()]);
        } catch (\Exception $e) {
            // Email failure should not block the approval
            \Log::warning('Failed to send approval email to ' . $signup->email . ': ' . $e->getMessage());
        }

        return response()->json([
            'data' => [
                'signup'        => $signup->fresh(),
                'company'       => $company,
                'admin_user'    => $adminUser->only(['id', 'first_name', 'last_name', 'email']),
                'temp_password' => $tempPassword, // returned once for SA reference
            ],
            'message' => 'Signup approved. Company and admin user created.',
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Helpers
    |--------------------------------------------------------------------------
    */

    private function extractFirstName(string $fullName): string
    {
        $parts = explode(' ', trim($fullName));
        return $parts[0];
    }

    private function extractLastName(string $fullName): string
    {
        $parts = explode(' ', trim($fullName));
        return count($parts) > 1 ? implode(' ', array_slice($parts, 1)) : '';
    }
}
