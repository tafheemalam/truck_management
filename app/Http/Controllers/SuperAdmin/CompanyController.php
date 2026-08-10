<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CompanyController extends Controller
{
    /**
     * List all companies with user/shipment counts.
     */
    public function index(Request $request)
    {
        $query = Company::with('pricingTier:id,name,price_monthly')
            ->withCount(['users', 'shipments']);

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', '%' . $search . '%')
                  ->orWhere('email', 'like', '%' . $search . '%');
            });
        }

        $companies = $query->orderBy('created_at', 'desc')->paginate(25);

        return response()->json([
            'data' => $companies->items(),
            'meta' => [
                'current_page' => $companies->currentPage(),
                'last_page'    => $companies->lastPage(),
                'per_page'     => $companies->perPage(),
                'total'        => $companies->total(),
            ],
        ]);
    }

    /**
     * Create a company directly (SA use).
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name'            => ['required', 'string', 'max:255'],
            'email'           => ['required', 'email', 'unique:companies,email'],
            'phone'           => ['nullable', 'string', 'max:50'],
            'address'         => ['nullable', 'string'],
            'status'          => ['nullable', 'in:pending,trial,active,suspended,cancelled'],
            'trial_start'     => ['nullable', 'date'],
            'trial_end'       => ['nullable', 'date', 'after_or_equal:trial_start'],
            'pricing_tier_id' => ['nullable', 'integer', 'exists:pricing_tiers,id'],
            'notes'           => ['nullable', 'string'],
        ]);

        $validated['approved_by'] = $request->user()->id;
        $validated['approved_at'] = now();

        $company = Company::create($validated);

        return response()->json([
            'data'    => $company->load('pricingTier:id,name'),
            'message' => 'Company created successfully.',
        ], 201);
    }

    /**
     * Show a single company with full details.
     */
    public function show(int $id)
    {
        $company = Company::with([
            'pricingTier:id,name,price_monthly,price_yearly',
            'users:id,company_id,role_id,first_name,last_name,email,status',
            'users.role:id,name,level',
        ])
        ->withCount(['users', 'shipments'])
        ->findOrFail($id);

        return response()->json(['data' => $company]);
    }

    /**
     * Update company details.
     */
    public function update(Request $request, int $id)
    {
        $company = Company::findOrFail($id);

        $validated = $request->validate([
            'name'            => ['sometimes', 'required', 'string', 'max:255'],
            'slug'            => ['sometimes', 'nullable', 'string', 'max:100', 'regex:/^[a-z0-9-]+$/', \Illuminate\Validation\Rule::unique('companies')->ignore($company->id)],
            'email'           => ['sometimes', 'required', 'email', \Illuminate\Validation\Rule::unique('companies')->ignore($company->id)],
            'phone'           => ['nullable', 'string', 'max:50'],
            'address'         => ['nullable', 'string'],
            'pricing_tier_id' => ['nullable', 'integer', 'exists:pricing_tiers,id'],
            'notes'           => ['nullable', 'string'],
            'trial_start'     => ['nullable', 'date'],
            'trial_end'       => ['nullable', 'date'],
        ]);

        $company->update($validated);

        return response()->json([
            'data'    => $company->fresh()->load('pricingTier:id,name'),
            'message' => 'Company updated successfully.',
        ]);
    }

    /**
     * Change company status.
     * Actions: activate, trial, inactivate (requires reason), cancel
     */
    public function updateStatus(Request $request, int $id)
    {
        $company = Company::findOrFail($id);
        $saUser  = $request->user();

        $request->validate([
            'action'     => ['required', 'in:activate,trial,inactivate,cancel'],
            'reason'     => ['nullable', 'string'],
            'trial_end'  => ['nullable', 'date'],
        ]);

        $action = $request->input('action');

        switch ($action) {
            case 'activate':
                $company->update([
                    'status'      => 'active',
                    'approved_by' => $saUser->id,
                    'approved_at' => now(),
                    'suspension_reason' => null,
                ]);
                break;

            case 'trial':
                $trialEnd = $request->input('trial_end', now()->addDays(14)->toDateString());
                $company->update([
                    'status'      => 'trial',
                    'trial_start' => now()->toDateString(),
                    'trial_end'   => $trialEnd,
                    'approved_by' => $saUser->id,
                    'approved_at' => now(),
                    'suspension_reason' => null,
                ]);
                break;

            case 'inactivate':
                $reason = $request->input('reason');
                if (! $reason) {
                    return response()->json([
                        'message' => 'A reason is required to inactivate a company.',
                        'error'   => 'REASON_REQUIRED',
                    ], 422);
                }
                $company->update([
                    'status'             => 'suspended',
                    'terminated_by'      => $saUser->id,
                    'terminated_at'      => now(),
                    'suspension_reason'  => $reason,
                ]);
                break;

            case 'cancel':
                $company->update([
                    'status'        => 'cancelled',
                    'terminated_by' => $saUser->id,
                    'terminated_at' => now(),
                    'suspension_reason' => $request->input('reason'),
                ]);
                break;
        }

        return response()->json([
            'data'    => $company->fresh(),
            'message' => 'Company status updated to ' . $company->fresh()->status . '.',
        ]);
    }
}
