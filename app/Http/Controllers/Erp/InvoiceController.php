<?php

namespace App\Http\Controllers\Erp;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Services\Erp\AppliesListQuery;
use App\Services\Erp\InvoiceService;
use Illuminate\Http\Request;

class InvoiceController extends Controller
{
    use AppliesListQuery;

    public function __construct(private readonly InvoiceService $invoiceService)
    {
    }

    public function index(Request $request)
    {
        $query = Invoice::query()->with('customer');

        if ($request->filled('search')) {
            $query->where('invoice_number', 'like', "%{$request->search}%");
        }
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('customer_id')) {
            $query->where('customer_id', $request->customer_id);
        }
        if ($request->filled('from')) {
            $query->whereDate('invoice_date', '>=', $request->from);
        }
        if ($request->filled('to')) {
            $query->whereDate('invoice_date', '<=', $request->to);
        }

        return response()->json($this->paginate($query, $request, ['id', 'invoice_number', 'invoice_date', 'total', 'paid_amount', 'remaining_amount', 'status']));
    }

    public function store(Request $request)
    {
        return response()->json($this->invoiceService->create($this->validated($request)), 201);
    }

    public function show(Invoice $invoice)
    {
        return response()->json($invoice->load(['customer', 'items.product', 'creator:id,name,email']));
    }

    public function update(Request $request, Invoice $invoice)
    {
        return response()->json($this->invoiceService->update($invoice, $this->validated($request)));
    }

    public function destroy(Invoice $invoice)
    {
        $this->invoiceService->delete($invoice);

        return response()->json(['message' => 'Invoice deleted successfully.']);
    }

    public function print(Invoice $invoice)
    {
        $invoice->load(['customer', 'items.product', 'creator:id,name,email']);

        return response()->json([
            'company' => [
                'name' => config('app.name'),
                'generated_at' => now()->toIso8601String(),
            ],
            'invoice' => $invoice,
        ]);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'customer_id' => 'required|exists:customers,id',
            'invoice_number' => 'nullable|string|max:100|unique:invoices,invoice_number,' . optional($request->route('invoice'))->id,
            'invoice_date' => 'nullable|date',
            'due_date' => 'nullable|date|after_or_equal:invoice_date',
            'paid_amount' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.quantity' => 'required|integer|min:1',
            'items.*.unit_price' => 'nullable|numeric|min:0',
            'items.*.discount' => 'nullable|numeric|min:0',
            'items.*.tax' => 'nullable|numeric|min:0',
        ]);
    }
}
