<?php

namespace App\Http\Controllers\Erp;

use App\Http\Controllers\Controller;
use App\Models\ProductCategory;
use App\Services\Erp\AppliesListQuery;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ProductCategoryController extends Controller
{
    use AppliesListQuery;

    public function index(Request $request)
    {
        $query = ProductCategory::query()->withCount('products');

        if ($request->filled('search')) {
            $query->where('name', 'like', "%{$request->search}%");
        }
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        return response()->json($this->paginate($query, $request, ['id', 'name', 'status', 'created_at']));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('product_categories', 'name')->where('company_id', $request->user()->company_id),
            ],
            'description' => 'nullable|string',
            'status' => 'nullable|in:active,inactive',
        ]);

        return response()->json(ProductCategory::create($data), 201);
    }

    public function show(ProductCategory $category)
    {
        return response()->json($category->loadCount('products'));
    }

    public function update(Request $request, ProductCategory $category)
    {
        $data = $request->validate([
            'name' => [
                'sometimes',
                'required',
                'string',
                'max:255',
                Rule::unique('product_categories', 'name')
                    ->where('company_id', $request->user()->company_id)
                    ->ignore($category->id),
            ],
            'description' => 'nullable|string',
            'status' => 'sometimes|required|in:active,inactive',
        ]);

        $category->update($data);

        return response()->json($category);
    }

    public function destroy(ProductCategory $category)
    {
        $category->delete();

        return response()->json(['message' => 'Category deleted successfully.']);
    }
}
