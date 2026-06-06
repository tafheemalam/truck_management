<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Shipment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReportController extends Controller
{
    public function show(Request $request, string $type)
    {
        $companyId = $request->user()->company_id;

        $baseQuery = Shipment::forCompany($companyId);

        if ($from = $request->input('date_from')) {
            $baseQuery->whereDate('pickup_date', '>=', $from);
        }
        if ($to = $request->input('date_to')) {
            $baseQuery->whereDate('pickup_date', '<=', $to);
        }
        if ($status = $request->input('status')) {
            $baseQuery->where('status', $status);
        }
        if ($driver = $request->input('driver')) {
            $baseQuery->where('driver_name', 'like', '%' . $driver . '%');
        }
        if ($broker = $request->input('broker')) {
            $baseQuery->where('broker_name', 'like', '%' . $broker . '%');
        }

        // Summary stats shared by all report types
        $summary = [
            'total_shipments' => (clone $baseQuery)->count(),
            'total_revenue'   => (float) (clone $baseQuery)->sum('total_pay'),
            'total_miles'     => (float) (clone $baseQuery)->sum('total_miles'),
            'total_detention' => (float) (clone $baseQuery)->sum('detention'),
        ];

        switch ($type) {

            case 'summary':
                $rows = (clone $baseQuery)
                    ->orderBy('created_at', 'desc')
                    ->get(['id', 'order_no', 'driver_name', 'broker_name', 'pickup_location',
                           'delivery_location', 'total_miles', 'total_pay', 'detention', 'status']);
                break;

            case 'by_driver':
                $rows = (clone $baseQuery)
                    ->select(
                        'driver_name',
                        DB::raw('COUNT(*) as count'),
                        DB::raw('SUM(total_pay) as total_pay'),
                        DB::raw('SUM(total_miles) as total_miles'),
                        DB::raw('SUM(detention) as detention')
                    )
                    ->groupBy('driver_name')
                    ->orderBy('total_pay', 'desc')
                    ->get();
                break;

            case 'by_broker':
                $rows = (clone $baseQuery)
                    ->select(
                        'broker_name',
                        DB::raw('COUNT(*) as count'),
                        DB::raw('SUM(total_pay) as total_pay'),
                        DB::raw('SUM(total_miles) as total_miles'),
                        DB::raw('SUM(detention) as detention')
                    )
                    ->groupBy('broker_name')
                    ->orderBy('total_pay', 'desc')
                    ->get();
                break;

            case 'by_status':
                $rows = (clone $baseQuery)
                    ->select(
                        'status',
                        DB::raw('COUNT(*) as count'),
                        DB::raw('SUM(total_pay) as total_pay')
                    )
                    ->groupBy('status')
                    ->orderBy('count', 'desc')
                    ->get();
                break;

            case 'by_truck':
                $rows = (clone $baseQuery)
                    ->select(
                        'truck_no',
                        DB::raw('COUNT(*) as count'),
                        DB::raw('SUM(total_pay) as total_pay'),
                        DB::raw('SUM(total_miles) as total_miles'),
                        DB::raw('SUM(detention) as detention')
                    )
                    ->groupBy('truck_no')
                    ->orderBy('count', 'desc')
                    ->get();
                break;

            case 'revenue':
                $rows = (clone $baseQuery)
                    ->whereNotNull('pickup_date')
                    ->select(
                        DB::raw('DATE_FORMAT(pickup_date, "%b %Y") as period'),
                        DB::raw('COUNT(*) as count'),
                        DB::raw('SUM(total_pay) as total_pay'),
                        DB::raw('SUM(total_miles) as total_miles')
                    )
                    ->groupBy(DB::raw('DATE_FORMAT(pickup_date, "%Y-%m")'), DB::raw('DATE_FORMAT(pickup_date, "%b %Y")'))
                    ->orderBy(DB::raw('MIN(pickup_date)'), 'asc')
                    ->get();
                break;

            case 'detention':
                $rows = (clone $baseQuery)
                    ->where('detention', '>', 0)
                    ->select(
                        DB::raw('DATE_FORMAT(pickup_date, "%b %Y") as period'),
                        DB::raw('COUNT(*) as count'),
                        DB::raw('SUM(detention) as detention')
                    )
                    ->groupBy(DB::raw('DATE_FORMAT(pickup_date, "%Y-%m")'), DB::raw('DATE_FORMAT(pickup_date, "%b %Y")'))
                    ->orderBy(DB::raw('MIN(pickup_date)'), 'asc')
                    ->get();
                break;

            default:
                return response()->json([
                    'message' => 'Invalid report type.',
                    'error'   => 'INVALID_REPORT_TYPE',
                ], 422);
        }

        return response()->json([
            'data' => [
                'summary' => $summary,
                'rows'    => $rows,
            ],
        ]);
    }
}
