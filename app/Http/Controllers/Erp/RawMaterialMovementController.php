<?php

namespace App\Http\Controllers\Erp;

use App\Http\Controllers\Controller;
use App\Models\RawMaterial;
use App\Models\RawMaterialMovement;
use App\Services\Erp\AppliesListQuery;
use App\Services\Erp\RawMaterialStockService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RawMaterialMovementController extends Controller
{
    use AppliesListQuery;

    public function __construct(private readonly RawMaterialStockService $stockService)
    {
    }

    public function index(Request $request)
    {
        $query = RawMaterialMovement::query()->with(['rawMaterial.supplier', 'creator:id,name,email']);

        if ($request->filled('raw_material_id')) {
            $query->where('raw_material_id', $request->raw_material_id);
        }
        if ($request->filled('type')) {
            $query->where('type', $request->type);
        }
        if ($request->filled('from')) {
            $query->whereDate('created_at', '>=', $request->from);
        }
        if ($request->filled('to')) {
            $query->whereDate('created_at', '<=', $request->to);
        }

        return response()->json($this->paginate($query, $request, ['id', 'type', 'quantity', 'created_at']));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'raw_material_id' => [
                'required',
                Rule::exists('raw_materials', 'id')->where('company_id', $request->user()->company_id),
            ],
            'type' => 'required|in:in,out,adjustment',
            'quantity' => 'required|numeric|min:0',
            'notes' => 'nullable|string',
        ]);

        $movement = $this->stockService->move(
            RawMaterial::findOrFail($data['raw_material_id']),
            $data['type'],
            (float) $data['quantity'],
            $data['notes'] ?? null
        );

        return response()->json($movement->load('rawMaterial'), 201);
    }
}
