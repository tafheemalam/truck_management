<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Shipment;
use App\Models\ShipmentStatusHistory;
use Illuminate\Http\Request;

class ShipmentController extends Controller
{
    /**
     * Paginated list of shipments with optional filters.
     */
    public function index(Request $request)
    {
        $user      = $request->user();
        $companyId = $user->company_id;

        $query = Shipment::forCompany($companyId)
            ->with(['createdBy:id,first_name,last_name', 'assignedTo:id,first_name,last_name']);

        // Filters
        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        if ($driver = $request->input('driver')) {
            $query->where('driver_name', 'like', '%' . $driver . '%');
        }

        if ($broker = $request->input('broker')) {
            $query->where('broker_name', 'like', '%' . $broker . '%');
        }

        if ($from = $request->input('from')) {
            $query->whereDate('pickup_date', '>=', $from);
        }

        if ($to = $request->input('to')) {
            $query->whereDate('pickup_date', '<=', $to);
        }

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('load_no', 'like', '%' . $search . '%')
                  ->orWhere('driver_name', 'like', '%' . $search . '%')
                  ->orWhere('broker_name', 'like', '%' . $search . '%')
                  ->orWhere('truck_no', 'like', '%' . $search . '%')
                  ->orWhere('order_no', 'like', '%' . $search . '%');
            });
        }

        $shipments = $query->orderBy('created_at', 'desc')->paginate(25);

        return response()->json([
            'data' => $shipments->items(),
            'meta' => [
                'current_page' => $shipments->currentPage(),
                'last_page'    => $shipments->lastPage(),
                'per_page'     => $shipments->perPage(),
                'total'        => $shipments->total(),
            ],
        ]);
    }

    /**
     * Create a new shipment.
     */
    public function store(Request $request)
    {
        $user      = $request->user();
        $companyId = $user->company_id;

        $validated = $request->validate([
            'driver_name'       => ['required', 'string', 'max:255'],
            'broker_name'       => ['required', 'string', 'max:255'],
            'load_no'           => ['required', 'string', 'max:100'],
            'truck_no'          => ['required', 'string', 'max:50'],
            'trailer_no'        => ['nullable', 'string', 'max:50'],
            'weight'            => ['nullable', 'numeric', 'min:0'],
            'pickup_date'       => ['nullable', 'date'],
            'delivery_date'     => ['nullable', 'date'],
            'pickup_location'   => ['nullable', 'string', 'max:500'],
            'delivery_location' => ['nullable', 'string', 'max:500'],
            'detention'         => ['nullable', 'numeric', 'min:0'],
            'total_pay'         => ['nullable', 'numeric', 'min:0'],
            'total_miles'       => ['nullable', 'numeric', 'min:0'],
            'summary'           => ['nullable', 'string', 'max:500'],
            'description'       => ['nullable', 'string'],
            'status'            => ['nullable', 'string', 'in:' . implode(',', Shipment::STATUSES)],
            'assigned_to'       => ['nullable', 'integer', 'exists:users,id'],
        ]);

        $validated['company_id'] = $companyId;
        $validated['created_by'] = $user->id;
        $validated['status']     = $validated['status'] ?? 'Open';
        $validated['order_no']   = $this->generateOrderNo($companyId);

        $shipment = Shipment::create($validated);

        ActivityLog::record($request, 'create', 'shipment', $shipment->id, [
            'order_no' => $shipment->order_no,
            'driver'   => $shipment->driver_name,
        ]);

        // Log initial status
        ShipmentStatusHistory::create([
            'shipment_id' => $shipment->id,
            'old_status'  => null,
            'new_status'  => $shipment->status,
            'changed_by'  => $user->id,
            'notes'       => 'Shipment created.',
            'changed_at'  => now(),
        ]);

        return response()->json([
            'data'    => $shipment->load('createdBy', 'assignedTo'),
            'message' => 'Shipment created successfully.',
        ], 201);
    }

    /**
     * Get a single shipment with status history.
     */
    public function show(Request $request, int $id)
    {
        $shipment = Shipment::forCompany($request->user()->company_id)
            ->with(['company:id,name', 'createdBy:id,first_name,last_name', 'assignedTo:id,first_name,last_name', 'statusHistory.changedBy:id,first_name,last_name'])
            ->findOrFail($id);

        return response()->json(['data' => $shipment]);
    }

    /**
     * Update a shipment.
     */
    public function update(Request $request, int $id)
    {
        $user     = $request->user();
        $shipment = Shipment::forCompany($user->company_id)->findOrFail($id);

        $validated = $request->validate([
            'driver_name'       => ['sometimes', 'required', 'string', 'max:255'],
            'broker_name'       => ['sometimes', 'required', 'string', 'max:255'],
            'load_no'           => ['sometimes', 'required', 'string', 'max:100'],
            'truck_no'          => ['sometimes', 'required', 'string', 'max:50'],
            'trailer_no'        => ['nullable', 'string', 'max:50'],
            'weight'            => ['nullable', 'numeric', 'min:0'],
            'pickup_date'       => ['nullable', 'date'],
            'delivery_date'     => ['nullable', 'date'],
            'pickup_location'   => ['nullable', 'string', 'max:500'],
            'delivery_location' => ['nullable', 'string', 'max:500'],
            'detention'         => ['nullable', 'numeric', 'min:0'],
            'total_pay'         => ['nullable', 'numeric', 'min:0'],
            'total_miles'       => ['nullable', 'numeric', 'min:0'],
            'summary'           => ['nullable', 'string', 'max:500'],
            'description'       => ['nullable', 'string'],
            'status'            => ['nullable', 'string', 'in:' . implode(',', Shipment::STATUSES)],
            'assigned_to'       => ['nullable', 'integer', 'exists:users,id'],
        ]);

        unset($validated['order_no']); // order_no is immutable after creation

        $oldStatus = $shipment->status;

        $shipment->update($validated);

        // Log status change if changed
        if (isset($validated['status']) && $validated['status'] !== $oldStatus) {
            ShipmentStatusHistory::create([
                'shipment_id' => $shipment->id,
                'old_status'  => $oldStatus,
                'new_status'  => $validated['status'],
                'changed_by'  => $user->id,
                'notes'       => $request->input('status_note'),
                'changed_at'  => now(),
            ]);
        }

        return response()->json([
            'data'    => $shipment->fresh()->load('createdBy', 'assignedTo', 'statusHistory'),
            'message' => 'Shipment updated successfully.',
        ]);
    }

    /**
     * Delete a shipment and its history.
     */
    public function destroy(Request $request, int $id)
    {
        $shipment = Shipment::forCompany($request->user()->company_id)->findOrFail($id);

        ActivityLog::record($request, 'delete', 'shipment', $shipment->id, [
            'order_no' => $shipment->order_no,
            'driver'   => $shipment->driver_name,
            'status'   => $shipment->status,
        ]);

        $shipment->statusHistory()->delete();
        $shipment->delete();

        return response()->json(['message' => 'Shipment deleted successfully.']);
    }

    /**
     * Quick status update.
     */
    public function updateStatus(Request $request, int $id)
    {
        $user     = $request->user();
        $shipment = Shipment::forCompany($user->company_id)->findOrFail($id);

        $request->validate([
            'status' => ['required', 'string', 'in:' . implode(',', Shipment::STATUSES)],
            'notes'  => ['nullable', 'string'],
        ]);

        $oldStatus = $shipment->status;
        $newStatus = $request->input('status');

        $shipment->update(['status' => $newStatus]);

        ShipmentStatusHistory::create([
            'shipment_id' => $shipment->id,
            'old_status'  => $oldStatus,
            'new_status'  => $newStatus,
            'changed_by'  => $user->id,
            'notes'       => $request->input('notes'),
            'changed_at'  => now(),
        ]);

        return response()->json([
            'data'    => $shipment->fresh(),
            'message' => 'Status updated to ' . $newStatus . '.',
        ]);
    }

    private function generateOrderNo(int $companyId): string
    {
        $companyName = \App\Models\Company::where('id', $companyId)->value('name') ?? '';
        $alpha       = preg_replace('/[^A-Za-z0-9]/', '', $companyName);
        $prefix3     = strtoupper(substr($alpha . 'XXX', 0, 3)); // pad with X if name is short

        $today  = now()->format('dmY'); // ddMMyyyy
        $prefix = "{$prefix3}-{$today}-";

        $last = Shipment::where('company_id', $companyId)
            ->whereRaw('order_no LIKE BINARY ?', [$prefix . '%'])
            ->orderBy('order_no', 'desc')
            ->value('order_no');

        if ($last) {
            $parts   = explode('-', $last);
            $nextSeq = ((int) end($parts)) + 1;
        } else {
            $nextSeq = 1;
        }

        return $prefix . str_pad($nextSeq, 3, '0', STR_PAD_LEFT);
    }
}
