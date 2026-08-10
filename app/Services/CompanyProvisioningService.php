<?php

namespace App\Services;

use App\Mail\CompanyApprovedMail;
use App\Models\Company;
use App\Models\Role;
use App\Models\Signup;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class CompanyProvisioningService
{
    public function provision(
        Signup $signup,
        string $type           = 'trial',
        int    $trialDays      = 14,
        ?int   $pricingTierId  = null,
        ?int   $approvedBy     = null,
        ?string $reviewNotes   = null,
    ): array {
        $companyStatus = $type === 'trial' ? 'trial' : 'active';
        $trialStart = $trialEnd = null;

        if ($companyStatus === 'trial') {
            $trialStart = now()->toDateString();
            $trialEnd   = now()->addDays($trialDays)->toDateString();
        }

        $company = Company::create([
            'name'            => $signup->company_name,
            'slug'            => $this->generateUniqueSlug($signup->company_name),
            'email'           => $signup->email,
            'phone'           => $signup->phone,
            'address'         => $signup->address,
            'status'          => $companyStatus,
            'trial_start'     => $trialStart,
            'trial_end'       => $trialEnd,
            'approved_by'     => $approvedBy,
            'approved_at'     => now(),
            'pricing_tier_id' => $pricingTierId ?? $signup->selected_plan_id,
        ]);

        $adminRole = Role::where('level', 2)->where('is_system', true)->firstOrFail();

        $usingStoredPassword = ! empty($signup->password_hash);
        $tempPassword = null;

        if ($usingStoredPassword) {
            $userPassword = $signup->password_hash;
        } else {
            $tempPassword = Str::password(12, true, true, false);
            $userPassword = Hash::make($tempPassword);
        }

        $adminUser = User::create([
            'company_id' => $company->id,
            'role_id'    => $adminRole->id,
            'first_name' => $this->extractFirstName($signup->contact_name),
            'last_name'  => $this->extractLastName($signup->contact_name),
            'email'      => $signup->email,
            'password'   => $userPassword,
            'phone'      => $signup->phone,
            'status'     => 'active',
            'created_by' => $approvedBy,
        ]);

        $signup->update([
            'status'       => $companyStatus === 'trial' ? 'approved_trial' : 'approved_active',
            'reviewed_by'  => $approvedBy,
            'reviewed_at'  => now(),
            'review_notes' => $reviewNotes,
            'is_seen'      => true,
        ]);

        $loginUrl = env('FRONTEND_URL', 'http://localhost:8080') . '/' . $company->slug . '/login';

        try {
            Mail::to($signup->email)->send(new CompanyApprovedMail(
                companyName:     $company->name,
                contactName:     $signup->contact_name,
                loginEmail:      $signup->email,
                tempPassword:    $tempPassword ?? '',
                loginUrl:        $loginUrl,
                accountType:     $companyStatus === 'trial' ? 'trial' : 'active',
                usedOwnPassword: $usingStoredPassword,
            ));

            $signup->update(['email_sent_at' => now()]);
        } catch (\Throwable) {
            // Email failure must not block provisioning
        }

        return compact('company', 'adminUser');
    }

    private function generateUniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'company';
        $slug = $base;
        $i = 2;
        while (Company::where('slug', $slug)->exists()) {
            $slug = $base . '-' . $i++;
        }
        return $slug;
    }

    private function extractFirstName(string $fullName): string
    {
        return explode(' ', trim($fullName))[0];
    }

    private function extractLastName(string $fullName): string
    {
        $parts = explode(' ', trim($fullName));
        return count($parts) > 1 ? implode(' ', array_slice($parts, 1)) : '';
    }
}
