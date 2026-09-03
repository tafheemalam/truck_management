<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Shipment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    private function isManager($user): bool
    {
        return $user->role_level <= 2;
    }

    private function baseQuery($user)
    {
        $q = Shipment::forCompany($user->company_id);
        if (!$this->isManager($user)) {
            $q->whereHas('assignedUsers', fn ($sub) => $sub->where('users.id', $user->id));
        }
        return $q;
    }

    public function index(Request $request)
    {
        $user      = $request->user();
        $companyId = $user->company_id;

        $terminalStatuses = ['Delivered', 'Cancel', 'TONU'];

        $activeShipments = $this->baseQuery($user)
            ->whereNotIn('status', $terminalStatuses)
            ->count();

        $completedThisMonth = $this->baseQuery($user)
            ->where('status', 'Delivered')
            ->whereMonth('updated_at', now()->month)
            ->whereYear('updated_at', now()->year)
            ->count();

        $monthlyRevenue = $this->baseQuery($user)
            ->where('status', 'Delivered')
            ->whereMonth('updated_at', now()->month)
            ->whereYear('updated_at', now()->year)
            ->sum('total_pay');

        $pendingInvoices = $this->baseQuery($user)
            ->where('status', 'Invoice Sent')
            ->count();

        $recentShipments = $this->baseQuery($user)
            ->orderBy('created_at', 'desc')
            ->limit(10)
            ->get(['id', 'order_no', 'load_no', 'driver_name', 'company_name', 'status', 'total_pay',
                   'pickup_location', 'delivery_location', 'created_at']);

        $months = [];
        for ($i = 5; $i >= 0; $i--) {
            $date = now()->subMonths($i);

            $revenue = $this->baseQuery($user)
                ->where('status', 'Delivered')
                ->whereMonth('updated_at', $date->month)
                ->whereYear('updated_at', $date->year)
                ->sum('total_pay');

            $count = $this->baseQuery($user)
                ->whereMonth('created_at', $date->month)
                ->whereYear('created_at', $date->year)
                ->count();

            $months[] = [
                'label'    => $date->format('M Y'),
                'revenue'  => (float) $revenue,
                'shipments'=> (int) $count,
            ];
        }

        $statusDistribution = $this->baseQuery($user)
            ->select('status', DB::raw('COUNT(*) as count'))
            ->groupBy('status')
            ->orderBy('count', 'desc')
            ->get()
            ->map(fn ($row) => ['status' => $row->status, 'count' => (int) $row->count]);

        // Per-company_name ticket status breakdown
        $pendingStatuses     = ['Open'];
        $inProgressStatuses  = ['Dispatched','Shipper','On Route','Empty','Receiver','Trailer','Truck Breakdown','BOL Received','TONU','Dispute'];
        $completedStatuses   = ['Invoice Sent','Invoice Paid','Invoice Issue','Cancel','Delivered'];

        $rawCompanyRows = $this->baseQuery($user)
            ->whereNotNull('company_name')
            ->where('company_name', '!=', '')
            ->select('company_name', 'status', DB::raw('COUNT(*) as cnt'))
            ->groupBy('company_name', 'status')
            ->get();

        $companyBreakdown = [];
        foreach ($rawCompanyRows as $row) {
            $name = $row->company_name;
            if (!isset($companyBreakdown[$name])) {
                $companyBreakdown[$name] = ['company_name' => $name, 'pending' => 0, 'in_progress' => 0, 'completed' => 0];
            }
            $cnt = (int) $row->cnt;
            if (in_array($row->status, $pendingStatuses))         $companyBreakdown[$name]['pending']     += $cnt;
            elseif (in_array($row->status, $inProgressStatuses))  $companyBreakdown[$name]['in_progress'] += $cnt;
            elseif (in_array($row->status, $completedStatuses))   $companyBreakdown[$name]['completed']   += $cnt;
        }

        return response()->json([
            'data' => [
                'stats' => [
                    'active_shipments'     => $activeShipments,
                    'completed_this_month' => $completedThisMonth,
                    'monthly_revenue'      => (float) $monthlyRevenue,
                    'pending_invoices'     => $pendingInvoices,
                ],
                'charts' => [
                    'months'              => $months,
                    'status_distribution' => $statusDistribution,
                ],
                'recent_shipments'  => $recentShipments,
                'company_breakdown' => array_values($companyBreakdown),
            ],
        ]);
    }
}
