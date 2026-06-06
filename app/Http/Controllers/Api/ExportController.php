<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Shipment;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ExportController extends Controller
{
    /**
     * Export shipments data as CSV.
     * Types: shipments, drivers, brokers
     */
    public function export(Request $request, string $type)
    {
        $companyId = $request->user()->company_id;

        $from = $request->input('from');
        $to   = $request->input('to');

        $query = Shipment::forCompany($companyId);

        if ($from) {
            $query->whereDate('pickup_date', '>=', $from);
        }
        if ($to) {
            $query->whereDate('pickup_date', '<=', $to);
        }

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        switch ($type) {
            case 'shipments':
                $rows = $query->orderBy('created_at', 'desc')->get([
                    'id', 'order_no', 'load_no', 'driver_name', 'broker_name',
                    'truck_no', 'trailer_no', 'pickup_location', 'delivery_location',
                    'pickup_date', 'delivery_date', 'weight', 'total_miles',
                    'total_pay', 'detention', 'status', 'created_at',
                ]);

                $headers = [
                    'ID', 'Order No', 'Load No', 'Driver', 'Broker', 'Truck', 'Trailer',
                    'Pickup Location', 'Delivery Location', 'Pickup Date', 'Delivery Date',
                    'Weight (lbs)', 'Miles', 'Total Pay', 'Detention', 'Status', 'Created At',
                ];

                $csvRows = $rows->map(fn ($s) => [
                    $s->id, $s->order_no, $s->load_no, $s->driver_name, $s->broker_name,
                    $s->truck_no, $s->trailer_no, $s->pickup_location, $s->delivery_location,
                    $s->pickup_date, $s->delivery_date, $s->weight, $s->total_miles,
                    $s->total_pay, $s->detention, $s->status, $s->created_at,
                ]);

                $filename = 'shipments_' . date('Y-m-d') . '.csv';
                break;

            case 'drivers':
                $rows = $query
                    ->selectRaw('driver_name, COUNT(*) as total_loads, SUM(total_pay) as total_revenue, SUM(total_miles) as total_miles, SUM(detention) as total_detention')
                    ->groupBy('driver_name')
                    ->orderBy('total_revenue', 'desc')
                    ->get();

                $headers  = ['Driver Name', 'Total Loads', 'Total Revenue', 'Total Miles', 'Total Detention'];
                $csvRows  = $rows->map(fn ($r) => [$r->driver_name, $r->total_loads, $r->total_revenue, $r->total_miles, $r->total_detention]);
                $filename = 'drivers_report_' . date('Y-m-d') . '.csv';
                break;

            case 'brokers':
                $rows = $query
                    ->selectRaw('broker_name, COUNT(*) as total_loads, SUM(total_pay) as total_revenue, SUM(total_miles) as total_miles')
                    ->groupBy('broker_name')
                    ->orderBy('total_revenue', 'desc')
                    ->get();

                $headers  = ['Broker Name', 'Total Loads', 'Total Revenue', 'Total Miles'];
                $csvRows  = $rows->map(fn ($r) => [$r->broker_name, $r->total_loads, $r->total_revenue, $r->total_miles]);
                $filename = 'brokers_report_' . date('Y-m-d') . '.csv';
                break;

            default:
                return response()->json([
                    'message' => 'Invalid export type. Valid types: shipments, drivers, brokers.',
                    'error'   => 'INVALID_EXPORT_TYPE',
                ], 422);
        }

        // Build CSV content
        $csvContent  = implode(',', array_map([$this, 'csvEscape'], $headers)) . "\n";
        foreach ($csvRows as $row) {
            $csvContent .= implode(',', array_map([$this, 'csvEscape'], (array) $row)) . "\n";
        }

        return response($csvContent, 200, [
            'Content-Type'        => 'text/csv',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'Pragma'              => 'no-cache',
            'Cache-Control'       => 'must-revalidate, post-check=0, pre-check=0',
        ]);
    }

    private function csvEscape(mixed $value): string
    {
        $value = (string) ($value ?? '');
        if (str_contains($value, ',') || str_contains($value, '"') || str_contains($value, "\n")) {
            $value = '"' . str_replace('"', '""', $value) . '"';
        }
        return $value;
    }
}
