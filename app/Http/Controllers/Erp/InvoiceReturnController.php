<?php

namespace App\Http\Controllers\Erp;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\InvoiceReturn;
use App\Services\Erp\AppliesListQuery;
use App\Services\Erp\InvoiceReturnService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class InvoiceReturnController extends Controller
{
    use AppliesListQuery;

    public function __construct(private readonly InvoiceReturnService $returnService)
    {
    }

    public function index(Request $request)
    {
        $query = InvoiceReturn::query()->with(['invoice.customer', 'creator:id,name,email']);

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('return_number', 'like', "%{$search}%")
                    ->orWhereHas('invoice', fn ($invoice) => $invoice->where('invoice_number', 'like', "%{$search}%"))
                    ->orWhereHas('invoice.customer', fn ($customer) => $customer
                        ->where('name', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%"));
            });
        }

        if ($request->filled('invoice_id')) {
            $query->where('invoice_id', $request->invoice_id);
        }
        if ($request->filled('from')) {
            $query->whereDate('return_date', '>=', $request->from);
        }
        if ($request->filled('to')) {
            $query->whereDate('return_date', '<=', $request->to);
        }

        $statsQuery = clone $query;
        $payload = $this->paginate($query, $request, ['id', 'return_number', 'return_date', 'total', 'created_at'])->toArray();
        $payload['stats'] = [
            'total_count' => (clone $statsQuery)->count(),
            'total_amount' => (float) (clone $statsQuery)->sum('total'),
        ];

        return response()->json($payload);
    }

    public function store(Request $request, Invoice $invoice)
    {
        return response()->json($this->returnService->create($invoice, $this->validated($request)), 201);
    }

    public function show(InvoiceReturn $invoiceReturn)
    {
        return response()->json($invoiceReturn->load(['invoice.customer', 'items.product', 'creator:id,name,email']));
    }

    public function destroy(InvoiceReturn $invoiceReturn)
    {
        $this->returnService->delete($invoiceReturn);

        return response()->json(['message' => 'Invoice return deleted successfully.']);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'return_number' => [
                'nullable',
                'string',
                'max:100',
                Rule::unique('invoice_returns', 'return_number')
                    ->where('company_id', $request->user()->company_id),
            ],
            'return_date' => 'nullable|date',
            'reason' => 'nullable|string',
            'items' => 'required|array|min:1',
            'items.*.invoice_item_id' => [
                'required',
                Rule::exists('invoice_items', 'id')->where('company_id', $request->user()->company_id),
            ],
            'items.*.quantity' => 'required|integer|min:1',
        ]);
    }
}
