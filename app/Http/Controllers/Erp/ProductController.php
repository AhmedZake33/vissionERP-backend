<?php

namespace App\Http\Controllers\Erp;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\Erp\AppliesListQuery;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ProductController extends Controller
{
    use AppliesListQuery;

    public function index(Request $request)
    {
        $query = Product::query()->with('category');

        if ($request->filled('search')) {
            $query->where(function ($q) use ($request) {
                $q->where('name', 'like', "%{$request->search}%")
                    ->orWhere('sku', 'like', "%{$request->search}%");
            });
        }
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('category_id')) {
            $query->where('product_category_id', $request->category_id);
        }
        if ($request->boolean('low_stock')) {
            $query->whereColumn('stock_quantity', '<=', 'low_stock_threshold');
        }

        return response()->json($this->paginate($query, $request, ['id', 'name', 'sku', 'price', 'cost', 'stock_quantity', 'status', 'created_at']));
    }

    public function store(Request $request)
    {
        abort_if(
            $request->user()->company->products()->count() >= $request->user()->company->max_products,
            422,
            'The company product limit has been reached.'
        );
        $data = $this->validated($request);

        return response()->json(Product::create($data)->load('category'), 201);
    }

    public function show(Product $product)
    {
        return response()->json($product->load('category'));
    }

    public function update(Request $request, Product $product)
    {
        $data = $this->validated($request, $product);
        $product->update($data);

        return response()->json($product->load('category'));
    }

    public function destroy(Product $product)
    {
        $product->delete();

        return response()->json(['message' => 'Product deleted successfully.']);
    }

    private function validated(Request $request, ?Product $product = null): array
    {
        $id = $product?->id;

        return $request->validate([
            'product_category_id' => [
                'nullable',
                Rule::exists('product_categories', 'id')->where('company_id', $request->user()->company_id),
            ],
            'name' => ($product ? 'sometimes|required' : 'required') . '|string|max:255',
            'sku' => [
                $product ? 'sometimes' : 'required',
                'string',
                'max:100',
                Rule::unique('products', 'sku')
                    ->where('company_id', $request->user()->company_id)
                    ->ignore($id),
            ],
            'description' => 'nullable|string',
            'price' => ($product ? 'sometimes|required' : 'required') . '|numeric|min:0',
            'cost' => 'nullable|numeric|min:0',
            'stock_quantity' => 'nullable|integer|min:0',
            'low_stock_threshold' => 'nullable|integer|min:0',
            'status' => 'nullable|in:active,inactive,discontinued',
        ]);
    }
}
