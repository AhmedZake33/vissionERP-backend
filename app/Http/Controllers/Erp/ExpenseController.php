<?php

namespace App\Http\Controllers\Erp;

use App\Http\Controllers\Controller;
use App\Models\Expense;
use App\Services\Erp\AppliesListQuery;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class ExpenseController extends Controller
{
    use AppliesListQuery;

    public function index(Request $request)
    {
        $query = Expense::query()->with('creator:id,name,email');

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('category', 'like', "%{$search}%")
                    ->orWhere('reference_number', 'like', "%{$search}%");
            });
        }

        if ($request->filled('category')) {
            $query->where('category', $request->category);
        }

        if ($request->filled('payment_method')) {
            $query->where('payment_method', $request->payment_method);
        }

        if ($request->filled('from')) {
            $query->whereDate('expense_date', '>=', $request->from);
        }

        if ($request->filled('to')) {
            $query->whereDate('expense_date', '<=', $request->to);
        }

        $statsQuery = clone $query;
        $stats = [
            'total_count' => (clone $statsQuery)->count(),
            'total_amount' => (float) (clone $statsQuery)->sum('amount'),
            'cash_total' => (float) (clone $statsQuery)->where('payment_method', 'cash')->sum('amount'),
            'instapay_total' => (float) (clone $statsQuery)->where('payment_method', 'instapay')->sum('amount'),
            'bank_transfer_total' => (float) (clone $statsQuery)->where('payment_method', 'bank_transfer')->sum('amount'),
            'cheque_total' => (float) (clone $statsQuery)->where('payment_method', 'cheque')->sum('amount'),
        ];

        $payload = $this->paginate($query, $request, ['id', 'expense_date', 'amount', 'category', 'payment_method'])->toArray();
        $payload['stats'] = $stats;

        return response()->json($payload);
    }

    public function store(Request $request)
    {
        $expense = Expense::create($this->validated($request) + ['created_by' => Auth::id()]);

        return response()->json($expense->load('creator:id,name,email'), 201);
    }

    public function show(Expense $expense)
    {
        return response()->json($expense->load('creator:id,name,email'));
    }

    public function update(Request $request, Expense $expense)
    {
        $expense->update($this->validated($request));

        return response()->json($expense->refresh()->load('creator:id,name,email'));
    }

    public function destroy(Expense $expense)
    {
        $expense->delete();

        return response()->json(['message' => 'Expense deleted successfully.']);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'title' => 'required|string|max:255',
            'category' => 'nullable|string|max:120',
            'amount' => 'required|numeric|min:0.01',
            'payment_method' => ['required', Rule::in(['cash', 'instapay', 'bank_transfer', 'cheque'])],
            'expense_date' => 'required|date',
            'reference_number' => 'nullable|string|max:150',
            'notes' => 'nullable|string',
        ]);
    }
}
