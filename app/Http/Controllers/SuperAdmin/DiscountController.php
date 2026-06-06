<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\Discount;
use Illuminate\Http\Request;

class DiscountController extends Controller
{
    public function index(Request $request)
    {
        $query = Discount::query();

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('code', 'like', '%' . $search . '%')
                  ->orWhere('description', 'like', '%' . $search . '%');
            });
        }

        $discounts = $query->orderBy('created_at', 'desc')->paginate(25);

        return response()->json([
            'data' => $discounts->items(),
            'meta' => [
                'current_page' => $discounts->currentPage(),
                'last_page'    => $discounts->lastPage(),
                'per_page'     => $discounts->perPage(),
                'total'        => $discounts->total(),
            ],
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'code'           => ['required', 'string', 'max:50', 'unique:discounts,code'],
            'description'    => ['nullable', 'string'],
            'discount_type'  => ['required', 'in:percentage,fixed'],
            'discount_value' => ['required', 'numeric', 'min:0'],
            'valid_from'     => ['nullable', 'date'],
            'valid_to'       => ['nullable', 'date', 'after_or_equal:valid_from'],
            'max_uses'       => ['nullable', 'integer', 'min:1'],
            'status'         => ['nullable', 'in:active,inactive'],
        ]);

        // Normalise code to uppercase
        $validated['code'] = strtoupper($validated['code']);

        $discount = Discount::create($validated);

        return response()->json([
            'data'    => $discount,
            'message' => 'Discount code created successfully.',
        ], 201);
    }

    public function update(Request $request, int $id)
    {
        $discount = Discount::findOrFail($id);

        $validated = $request->validate([
            'code'           => ['sometimes', 'required', 'string', 'max:50', \Illuminate\Validation\Rule::unique('discounts')->ignore($discount->id)],
            'description'    => ['nullable', 'string'],
            'discount_type'  => ['sometimes', 'required', 'in:percentage,fixed'],
            'discount_value' => ['sometimes', 'required', 'numeric', 'min:0'],
            'valid_from'     => ['nullable', 'date'],
            'valid_to'       => ['nullable', 'date'],
            'max_uses'       => ['nullable', 'integer', 'min:1'],
            'status'         => ['nullable', 'in:active,inactive'],
        ]);

        if (isset($validated['code'])) {
            $validated['code'] = strtoupper($validated['code']);
        }

        $discount->update($validated);

        return response()->json([
            'data'    => $discount->fresh(),
            'message' => 'Discount code updated successfully.',
        ]);
    }

    public function destroy(int $id)
    {
        $discount = Discount::findOrFail($id);
        $discount->delete();

        return response()->json(['message' => 'Discount code deleted successfully.']);
    }
}
