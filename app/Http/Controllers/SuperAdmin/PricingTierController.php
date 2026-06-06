<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\PricingTier;
use Illuminate\Http\Request;

class PricingTierController extends Controller
{
    public function index()
    {
        $tiers = PricingTier::withCount('companies')
            ->orderBy('price_monthly')
            ->get();

        return response()->json(['data' => $tiers]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name'           => ['required', 'string', 'max:100'],
            'description'    => ['nullable', 'string'],
            'price_monthly'  => ['required', 'numeric', 'min:0'],
            'price_yearly'   => ['required', 'numeric', 'min:0'],
            'max_users'      => ['required', 'integer', 'min:-1'],
            'max_shipments'  => ['required', 'integer', 'min:-1'],
            'features'       => ['nullable'],
            'status'         => ['nullable', 'in:active,inactive'],
        ]);

        // Normalise features to array
        if (isset($validated['features']) && is_string($validated['features'])) {
            $validated['features'] = array_map('trim', explode(',', $validated['features']));
        }

        $tier = PricingTier::create($validated);

        return response()->json([
            'data'    => $tier,
            'message' => 'Pricing tier created successfully.',
        ], 201);
    }

    public function update(Request $request, int $id)
    {
        $tier = PricingTier::findOrFail($id);

        $validated = $request->validate([
            'name'           => ['sometimes', 'required', 'string', 'max:100'],
            'description'    => ['nullable', 'string'],
            'price_monthly'  => ['sometimes', 'required', 'numeric', 'min:0'],
            'price_yearly'   => ['sometimes', 'required', 'numeric', 'min:0'],
            'max_users'      => ['sometimes', 'required', 'integer', 'min:-1'],
            'max_shipments'  => ['sometimes', 'required', 'integer', 'min:-1'],
            'features'       => ['nullable'],
            'status'         => ['nullable', 'in:active,inactive'],
        ]);

        if (isset($validated['features']) && is_string($validated['features'])) {
            $validated['features'] = array_map('trim', explode(',', $validated['features']));
        }

        $tier->update($validated);

        return response()->json([
            'data'    => $tier->fresh(),
            'message' => 'Pricing tier updated successfully.',
        ]);
    }

    public function destroy(int $id)
    {
        $tier = PricingTier::findOrFail($id);

        if ($tier->companies()->count() > 0) {
            return response()->json([
                'message' => 'Cannot delete a pricing tier that is assigned to companies.',
                'error'   => 'TIER_IN_USE',
            ], 422);
        }

        $tier->delete();

        return response()->json(['message' => 'Pricing tier deleted successfully.']);
    }
}
