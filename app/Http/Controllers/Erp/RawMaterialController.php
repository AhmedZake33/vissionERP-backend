<?php

namespace App\Http\Controllers\Erp;

use App\Http\Controllers\Controller;
use App\Models\RawMaterial;
use App\Services\Erp\AppliesListQuery;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RawMaterialController extends Controller
{
    use AppliesListQuery;

    public function index(Request $request)
    {
        $query = RawMaterial::query();

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%");
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->boolean('low_stock')) {
            $query->whereColumn('stock_quantity', '<=', 'reorder_level');
        }

        return response()->json($this->paginate($query, $request, ['id', 'name', 'code', 'cost', 'stock_quantity', 'status', 'created_at']));
    }

    public function store(Request $request)
    {
        $rawMaterial = RawMaterial::create($this->validated($request));

        return response()->json($rawMaterial, 201);
    }

    public function show(RawMaterial $rawMaterial)
    {
        return response()->json($rawMaterial);
    }

    public function update(Request $request, RawMaterial $rawMaterial)
    {
        $rawMaterial->update($this->validated($request, $rawMaterial));

        return response()->json($rawMaterial);
    }

    public function destroy(RawMaterial $rawMaterial)
    {
        $rawMaterial->delete();

        return response()->json(['message' => 'Raw material deleted successfully.']);
    }

    private function validated(Request $request, ?RawMaterial $rawMaterial = null): array
    {
        return $request->validate([
            'name' => ($rawMaterial ? 'sometimes|required' : 'required') . '|string|max:255',
            'code' => [
                $rawMaterial ? 'sometimes' : 'required',
                'required',
                'string',
                'max:100',
                Rule::unique('raw_materials', 'code')
                    ->where('company_id', $request->user()->company_id)
                    ->ignore($rawMaterial?->id),
            ],
            'unit' => 'nullable|string|max:50',
            'description' => 'nullable|string',
            'cost' => 'nullable|numeric|min:0',
            'stock_quantity' => 'nullable|numeric|min:0',
            'reorder_level' => 'nullable|numeric|min:0',
            'status' => 'nullable|in:active,inactive,discontinued',
        ]);
    }
}
