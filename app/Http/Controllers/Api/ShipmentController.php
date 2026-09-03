<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Shipment;
use App\Models\ShipmentAttachment;
use App\Models\ShipmentStatusHistory;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ShipmentController extends Controller
{
    private function isManager($user): bool
    {
        return $user->role_level <= 2;
    }

    private function canAccessShipment($user, Shipment $shipment): bool
    {
        if ($this->isManager($user)) return true;
        return $shipment->assignedUsers()->where('users.id', $user->id)->exists();
    }

    public function index(Request $request)
    {
        $user      = $request->user();
        $companyId = $user->company_id;

        $query = Shipment::forCompany($companyId)
            ->withCount('attachments')
            ->with(['createdBy:id,first_name,last_name', 'assignedUsers']);

        // Regular users only see shipments they're assigned to
        if (!$this->isManager($user)) {
            $query->whereHas('assignedUsers', fn($q) => $q->where('users.id', $user->id));
        }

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

        if ($company = $request->input('company')) {
            $query->where('company_name', 'like', '%' . $company . '%');
        }

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('load_no',      'like', '%' . $search . '%')
                  ->orWhere('driver_name',  'like', '%' . $search . '%')
                  ->orWhere('broker_name',  'like', '%' . $search . '%')
                  ->orWhere('truck_no',     'like', '%' . $search . '%')
                  ->orWhere('order_no',     'like', '%' . $search . '%')
                  ->orWhere('company_name', 'like', '%' . $search . '%');
            });
        }

        $perPage   = (int) $request->input('per_page', 25);
        $shipments = $query->orderBy('created_at', 'desc')->paginate($perPage);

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

    public function store(Request $request)
    {
        $user      = $request->user();
        $companyId = $user->company_id;

        $validated = $request->validate([
            'company_name'      => ['nullable', 'string', 'max:255'],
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
            'assigned_users'    => ['nullable', 'array'],
            'assigned_users.*'  => ['integer', 'exists:users,id'],
        ]);

        $assignedUserIds = $validated['assigned_users'] ?? [];
        unset($validated['assigned_users']);

        $validated['company_id'] = $companyId;
        $validated['created_by'] = $user->id;
        $validated['status']     = $validated['status'] ?? 'Open';
        $validated['order_no']   = $this->generateOrderNo($companyId);

        $shipment = Shipment::create($validated);

        if (!empty($assignedUserIds)) {
            $shipment->assignedUsers()->sync($assignedUserIds);
        }

        ActivityLog::record($request, 'create', 'shipment', $shipment->id, [
            'order_no' => $shipment->order_no,
            'driver'   => $shipment->driver_name,
        ]);

        ShipmentStatusHistory::create([
            'shipment_id' => $shipment->id,
            'old_status'  => null,
            'new_status'  => $shipment->status,
            'changed_by'  => $user->id,
            'notes'       => 'Shipment created.',
            'changed_at'  => now(),
        ]);

        return response()->json([
            'data'    => $shipment->load(['createdBy', 'assignedUsers']),
            'message' => 'Shipment created successfully.',
        ], 201);
    }

    public function show(Request $request, int $id)
    {
        $user     = $request->user();
        $shipment = Shipment::forCompany($user->company_id)
            ->with(['company:id,name', 'createdBy:id,first_name,last_name', 'assignedUsers', 'statusHistory.changedBy:id,first_name,last_name', 'attachments'])
            ->findOrFail($id);

        if (!$this->canAccessShipment($user, $shipment)) {
            return response()->json(['message' => 'Access denied.'], 403);
        }

        return response()->json(['data' => $shipment]);
    }

    public function storeAttachments(Request $request, int $id)
    {
        $user     = $request->user();
        $shipment = Shipment::forCompany($user->company_id)->findOrFail($id);

        if (!$this->canAccessShipment($user, $shipment)) {
            return response()->json(['message' => 'Access denied.'], 403);
        }

        $request->validate([
            'files'   => ['required', 'array', 'max:10'],
            'files.*' => ['file', 'max:20480', 'mimes:jpg,jpeg,png,gif,pdf'],
        ]);

        $uploadDir = public_path("uploads/shipments/{$user->company_id}");
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        $saved = [];
        foreach ($request->file('files') as $file) {
            $ext          = $file->getClientOriginalExtension();
            $storedName   = Str::uuid() . ($ext ? ".{$ext}" : '');
            $originalName = $file->getClientOriginalName();
            $mimeType     = $file->getClientMimeType();
            $fileSize     = $file->getSize();

            $file->move($uploadDir, $storedName);

            $saved[] = ShipmentAttachment::create([
                'shipment_id'   => $shipment->id,
                'original_name' => $originalName,
                'stored_path'   => "{$user->company_id}/{$storedName}",
                'mime_type'     => $mimeType,
                'file_size'     => $fileSize,
                'uploaded_by'   => $user->id,
            ]);
        }

        return response()->json(['data' => $saved], 201);
    }

    public function deleteAttachment(Request $request, int $id, int $attId)
    {
        $user     = $request->user();
        $shipment = Shipment::forCompany($user->company_id)->findOrFail($id);

        if (!$this->canAccessShipment($user, $shipment)) {
            return response()->json(['message' => 'Access denied.'], 403);
        }

        $att = ShipmentAttachment::where('shipment_id', $shipment->id)->findOrFail($attId);

        $filePath = public_path('uploads/shipments/' . $att->stored_path);
        if (file_exists($filePath)) {
            @unlink($filePath);
        }

        $att->delete();

        return response()->json(['message' => 'Attachment deleted.']);
    }

    public function update(Request $request, int $id)
    {
        $user     = $request->user();
        $shipment = Shipment::forCompany($user->company_id)->findOrFail($id);

        if (!$this->canAccessShipment($user, $shipment)) {
            return response()->json(['message' => 'Access denied.'], 403);
        }

        $validated = $request->validate([
            'company_name'      => ['nullable', 'string', 'max:255'],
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
            'assigned_users'    => ['nullable', 'array'],
            'assigned_users.*'  => ['integer', 'exists:users,id'],
        ]);

        $assignedUserIds = $validated['assigned_users'] ?? null;
        unset($validated['assigned_users'], $validated['order_no']);

        $oldStatus = $shipment->status;
        $shipment->update($validated);

        if ($assignedUserIds !== null) {
            $shipment->assignedUsers()->sync($assignedUserIds);
        }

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
            'data'    => $shipment->fresh()->load(['createdBy', 'assignedUsers', 'statusHistory']),
            'message' => 'Shipment updated successfully.',
        ]);
    }

    public function destroy(Request $request, int $id)
    {
        $user     = $request->user();
        $shipment = Shipment::forCompany($user->company_id)->findOrFail($id);

        if (!$this->canAccessShipment($user, $shipment)) {
            return response()->json(['message' => 'Access denied.'], 403);
        }

        ActivityLog::record($request, 'delete', 'shipment', $shipment->id, [
            'order_no' => $shipment->order_no,
            'driver'   => $shipment->driver_name,
            'status'   => $shipment->status,
        ]);

        $shipment->statusHistory()->delete();
        $shipment->delete();

        return response()->json(['message' => 'Shipment deleted successfully.']);
    }

    public function updateStatus(Request $request, int $id)
    {
        $user     = $request->user();
        $shipment = Shipment::forCompany($user->company_id)->findOrFail($id);

        if (!$this->canAccessShipment($user, $shipment)) {
            return response()->json(['message' => 'Access denied.'], 403);
        }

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
        $prefix3     = strtoupper(substr($alpha . 'XXX', 0, 3));

        $today  = now()->format('dmY');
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
