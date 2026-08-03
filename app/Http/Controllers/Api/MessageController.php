<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Message;
use App\Models\MessageAttachment;
use App\Models\Shipment;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class MessageController extends Controller
{
    /**
     * List messages for a thread.
     * Pass ?shipment_id={id} for an issue thread, omit for General Discussion.
     */
    private function isManager($user): bool
    {
        return $user->role_level <= 2;
    }

    public function index(Request $request)
    {
        $user       = $request->user();
        $shipmentId = $request->input('shipment_id') ?: null;

        if ($shipmentId) {
            $shipment = Shipment::forCompany($user->company_id)->where('id', $shipmentId)->first();
            if (!$shipment) {
                return response()->json(['message' => 'Invalid issue.'], 403);
            }
            if (!$this->isManager($user) && !$shipment->assignedUsers()->where('users.id', $user->id)->exists()) {
                return response()->json(['message' => 'Access denied.'], 403);
            }
        }

        $messages = Message::where('company_id', $user->company_id)
            ->where('shipment_id', $shipmentId)
            ->with(['user:id,first_name,last_name', 'attachments'])
            ->orderBy('created_at', 'asc')
            ->get();

        return response()->json(['data' => $messages]);
    }

    /**
     * Post a new message (supports multipart/form-data for file uploads).
     */
    public function store(Request $request)
    {
        $user = $request->user();

        $request->validate([
            'body'        => ['nullable', 'string', 'max:5000'],
            'shipment_id' => ['nullable', 'integer'],
            'files'       => ['nullable', 'array', 'max:10'],
            'files.*'     => ['file', 'max:20480', 'mimes:jpg,jpeg,png,gif,pdf,doc,docx,xls,xlsx,txt,csv'],
        ]);

        $body       = trim($request->input('body', ''));
        $shipmentId = $request->input('shipment_id') ?: null;
        $hasFiles   = $request->hasFile('files');

        if ($body === '' && !$hasFiles) {
            return response()->json(['message' => 'Message or attachment is required.'], 422);
        }

        if ($shipmentId) {
            $shipment = Shipment::forCompany($user->company_id)->where('id', $shipmentId)->first();
            if (!$shipment) {
                return response()->json(['message' => 'Invalid issue.'], 403);
            }
            if (!$this->isManager($user) && !$shipment->assignedUsers()->where('users.id', $user->id)->exists()) {
                return response()->json(['message' => 'Access denied.'], 403);
            }
        }

        $message = Message::create([
            'company_id'  => $user->company_id,
            'shipment_id' => $shipmentId,
            'user_id'     => $user->id,
            'body'        => $body,
        ]);

        if ($hasFiles) {
            $companyId = $user->company_id;
            $uploadDir = public_path("uploads/msg/{$companyId}");

            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0755, true);
            }

            foreach ($request->file('files') as $file) {
                $originalName = $file->getClientOriginalName();
                $mimeType     = $file->getMimeType() ?: $file->getClientMimeType();
                $fileSize     = $file->getSize();
                $ext          = $file->getClientOriginalExtension();
                $storedName   = Str::uuid() . ($ext ? ".{$ext}" : '');

                $file->move($uploadDir, $storedName);

                MessageAttachment::create([
                    'message_id'    => $message->id,
                    'original_name' => $originalName,
                    'stored_path'   => "{$companyId}/{$storedName}",
                    'mime_type'     => $mimeType,
                    'file_size'     => $fileSize,
                ]);
            }
        }

        return response()->json([
            'data' => $message->load(['user:id,first_name,last_name', 'attachments']),
        ], 201);
    }

    /**
     * Delete own message (and its files from disk).
     */
    public function destroy(Request $request, int $id)
    {
        $message = Message::where('company_id', $request->user()->company_id)
            ->where('user_id', $request->user()->id)
            ->findOrFail($id);

        foreach ($message->attachments as $att) {
            $filePath = public_path('uploads/msg/' . $att->stored_path);
            if (file_exists($filePath)) {
                @unlink($filePath);
            }
        }

        $message->delete();

        return response()->json(['message' => 'Message deleted.']);
    }
}
