<?php

namespace App\Http\Controllers\Erp;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Services\Erp\AppliesListQuery;
use Illuminate\Http\Request;

class CustomerController extends Controller
{
    use AppliesListQuery;

    public function index(Request $request)
    {
        $query = Customer::query()->withCount('invoices');

        if ($request->filled('search')) {
            $query->where(function ($q) use ($request) {
                $q->where('name', 'like', "%{$request->search}%")
                    ->orWhere('phone', 'like', "%{$request->search}%")
                    ->orWhere('email', 'like', "%{$request->search}%");
            });
        }
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        return response()->json($this->paginate($query, $request, ['id', 'name', 'balance', 'status', 'created_at']));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);

        return response()->json(Customer::create($data), 201);
    }

    public function show(Customer $customer)
    {
        return response()->json($customer->load(['invoices' => fn ($q) => $q->latest()->limit(20)]));
    }

    public function update(Request $request, Customer $customer)
    {
        $customer->update($this->validated($request, true));

        return response()->json($customer);
    }

    public function destroy(Customer $customer)
    {
        $customer->delete();

        return response()->json(['message' => 'Customer deleted successfully.']);
    }

    public function invoices(Customer $customer)
    {
        return response()->json($customer->invoices()->with('items')->latest()->paginate(15));
    }

    private function validated(Request $request, bool $updating = false): array
    {
        return $request->validate([
            'name' => ($updating ? 'sometimes|required' : 'required') . '|string|max:255',
            'phone' => 'nullable|string|max:50',
            'email' => 'nullable|email|max:255',
            'address' => 'nullable|string',
            'balance' => 'nullable|numeric',
            'status' => 'nullable|in:active,inactive',
        ]);
    }
}
