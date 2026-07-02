<?php

namespace App\Http\Controllers\Erp;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\StockMovement;
use App\Services\Erp\AppliesListQuery;
use App\Services\Erp\StockService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class StockMovementController extends Controller
{
    use AppliesListQuery;

    public function __construct(private readonly StockService $stockService)
    {
    }

    public function index(Request $request)
    {
        $query = StockMovement::query()->with(['product', 'creator:id,name,email']);

        if ($request->filled('product_id')) {
            $query->where('product_id', $request->product_id);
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
            'product_id' => [
                'required',
                Rule::exists('products', 'id')->where('company_id', $request->user()->company_id),
            ],
            'type' => 'required|in:in,out,adjustment',
            'quantity' => 'required|integer|min:0',
            'notes' => 'nullable|string',
        ]);

        $movement = $this->stockService->move(
            Product::findOrFail($data['product_id']),
            $data['type'],
            (int) $data['quantity'],
            $data['notes'] ?? null
        );

        return response()->json($movement->load('product'), 201);
    }

    public function lowStock()
    {
        return response()->json([
            'data' => Product::query()
                ->with('category')
                ->whereColumn('stock_quantity', '<=', 'low_stock_threshold')
                ->orderBy('stock_quantity')
                ->get(),
        ]);
    }
}
