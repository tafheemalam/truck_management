<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Shipment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $user      = $request->user();
        $companyId = $user->company_id;

        // Active shipments = not in terminal statuses
        $terminalStatuses = ['Delivered', 'Cancel', 'TONU'];

        $activeShipments = Shipment::forCompany($companyId)
            ->whereNotIn('status', $terminalStatuses)
            ->count();

        // Completed this month
        $completedThisMonth = Shipment::forCompany($companyId)
            ->where('status', 'Delivered')
            ->whereMonth('updated_at', now()->month)
            ->whereYear('updated_at', now()->year)
            ->count();

        // Monthly revenue (sum of total_pay for delivered this month)
        $monthlyRevenue = Shipment::forCompany($companyId)
            ->where('status', 'Delivered')
            ->whereMonth('updated_at', now()->month)
            ->whereYear('updated_at', now()->year)
            ->sum('total_pay');

        // Pending invoices (Invoice Sent)
        $pendingInvoices = Shipment::forCompany($companyId)
            ->where('status', 'Invoice Sent')
            ->count();

        // Recent shipments (last 10)
        $recentShipments = Shipment::forCompany($companyId)
            ->orderBy('created_at', 'desc')
            ->limit(10)
            ->get(['id', 'order_no', 'load_no', 'driver_name', 'status', 'total_pay',
                   'pickup_location', 'delivery_location', 'created_at']);

        // Monthly chart data — last 6 months
        $months = [];
        for ($i = 5; $i >= 0; $i--) {
            $date = now()->subMonths($i);

            $revenue = Shipment::forCompany($companyId)
                ->where('status', 'Delivered')
                ->whereMonth('updated_at', $date->month)
                ->whereYear('updated_at', $date->year)
                ->sum('total_pay');

            $count = Shipment::forCompany($companyId)
                ->whereMonth('created_at', $date->month)
                ->whereYear('created_at', $date->year)
                ->count();

            $months[] = [
                'label'    => $date->format('M Y'),
                'revenue'  => (float) $revenue,
                'shipments'=> (int) $count,
            ];
        }

        // Status distribution
        $statusDistribution = Shipment::forCompany($companyId)
            ->select('status', DB::raw('COUNT(*) as count'))
            ->groupBy('status')
            ->orderBy('count', 'desc')
            ->get()
            ->map(fn ($row) => ['status' => $row->status, 'count' => (int) $row->count]);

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
                'recent_shipments' => $recentShipments,
            ],
        ]);
    }
}
