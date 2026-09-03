<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Signup;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SaDashboardController extends Controller
{
    public function index(Request $request)
    {
        // Stats
        $pendingRequests = Signup::where('status', 'pending')->count();
        $approved        = Signup::whereIn('status', ['approved_trial', 'approved_active'])->count();
        $rejected        = Signup::where('status', 'rejected')->count();
        $totalRequests   = Signup::count();

        $activeCompanies = Company::where('status', 'active')->count();
        $onTrial         = Company::where('status', 'trial')->count();
        $suspended       = Company::where('status', 'suspended')->count();

        $expectedMrr = Company::where('companies.status', 'active')
            ->whereNotNull('pricing_tier_id')
            ->join('pricing_tiers', 'companies.pricing_tier_id', '=', 'pricing_tiers.id')
            ->sum('pricing_tiers.price_monthly');

        // Charts: last 6 months
        $months = [];
        for ($i = 5; $i >= 0; $i--) {
            $date      = now()->subMonths($i);
            $total     = Signup::whereMonth('created_at', $date->month)->whereYear('created_at', $date->year)->count();
            $approvedM = Signup::whereIn('status', ['approved_trial', 'approved_active'])
                ->whereMonth('created_at', $date->month)->whereYear('created_at', $date->year)->count();

            $months[] = [
                'label'    => $date->format('M Y'),
                'total'    => $total,
                'approved' => $approvedM,
            ];
        }

        // Per-company ticket status breakdown
        $pendingStatuses     = ['Open'];
        $inProgressStatuses  = ['Dispatched','Shipper','On Route','Empty','Receiver','Trailer','Truck Breakdown','BOL Received','TONU','Dispute'];
        $completedStatuses   = ['Invoice Sent','Invoice Paid','Invoice Issue','Cancel','Delivered'];

        $rawRows = DB::table('companies')
            ->leftJoin('shipments', 'companies.id', '=', 'shipments.company_id')
            ->select('companies.id', 'companies.name as company_name', 'shipments.status', DB::raw('COUNT(shipments.id) as cnt'))
            ->whereIn('companies.status', ['active', 'trial'])
            ->groupBy('companies.id', 'companies.name', 'shipments.status')
            ->get();

        $companyTickets = [];
        foreach ($rawRows as $row) {
            $id = $row->id;
            if (!isset($companyTickets[$id])) {
                $companyTickets[$id] = ['company_name' => $row->company_name, 'pending' => 0, 'in_progress' => 0, 'completed' => 0];
            }
            $cnt = (int) $row->cnt;
            if (in_array($row->status, $pendingStatuses))    $companyTickets[$id]['pending']     += $cnt;
            elseif (in_array($row->status, $inProgressStatuses)) $companyTickets[$id]['in_progress'] += $cnt;
            elseif (in_array($row->status, $completedStatuses))  $companyTickets[$id]['completed']   += $cnt;
        }

        // Recent requests
        $recentRequests = Signup::with('plan:id,name')
            ->orderBy('created_at', 'desc')
            ->limit(10)
            ->get(['id', 'company_name', 'contact_name', 'email', 'status', 'selected_plan_id', 'payment_type', 'is_seen', 'created_at'])
            ->map(fn($s) => [
                'id'             => $s->id,
                'company_name'   => $s->company_name,
                'contact_name'   => $s->contact_name,
                'plan_name'      => $s->plan?->name,
                'payment_option' => $s->payment_type,
                'status'         => $s->status,
                'is_seen'        => $s->is_seen,
                'created_at'     => $s->created_at,
            ]);

        // Expiring trials
        $expiringTrials = Company::where('status', 'trial')
            ->whereNotNull('trial_end')
            ->whereDate('trial_end', '>=', now()->toDateString())
            ->whereDate('trial_end', '<=', now()->addDays(7)->toDateString())
            ->get(['id', 'name', 'email', 'trial_end'])
            ->map(fn($c) => [
                'id'           => $c->id,
                'company_name' => $c->name,
                'email'        => $c->email,
                'days_left'    => (int) now()->diffInDays($c->trial_end, false),
            ]);

        return response()->json([
            'data' => [
                'stats' => [
                    'pending_requests' => $pendingRequests,
                    'approved'         => $approved,
                    'rejected'         => $rejected,
                    'expected_mrr'     => (float) $expectedMrr,
                    'active_companies' => $activeCompanies,
                    'on_trial'         => $onTrial,
                    'suspended'        => $suspended,
                    'total_requests'   => $totalRequests,
                ],
                'charts' => [
                    'months' => $months,
                ],
                'recent_requests'  => $recentRequests,
                'expiring_trials'  => $expiringTrials,
                'company_tickets'  => array_values($companyTickets),
            ],
        ]);
    }
}
