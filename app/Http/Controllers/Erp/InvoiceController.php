<?php

namespace App\Http\Controllers\Erp;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Services\Erp\AppliesListQuery;
use App\Services\Erp\InvoiceService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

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

        $statsQuery = clone $query;
        $stats = [
            'total_count' => (clone $statsQuery)->count(),
            'total_amount' => (float) (clone $statsQuery)->sum('total'),
            'paid_amount' => (float) (clone $statsQuery)->sum('paid_amount'),
            'remaining_amount' => (float) (clone $statsQuery)->sum('remaining_amount'),
            'paid_count' => (clone $statsQuery)->where('status', 'paid')->count(),
            'unpaid_count' => (clone $statsQuery)->where('status', 'unpaid')->count(),
            'partially_paid_count' => (clone $statsQuery)->where('status', 'partially_paid')->count(),
        ];

        $payload = $this->paginate($query, $request, ['id', 'invoice_number', 'invoice_date', 'total', 'paid_amount', 'remaining_amount', 'status'])->toArray();
        $payload['stats'] = $stats;

        return response()->json($payload);
    }

    public function store(Request $request)
    {
        return response()->json($this->invoiceService->create($this->validated($request)), 201);
    }

    public function show(Invoice $invoice)
    {
        return response()->json($invoice->load(['customer', 'items.product', 'payments.creator:id,name,email', 'returns.items.product', 'returns.creator:id,name,email', 'creator:id,name,email']));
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
        $invoice->load(['customer', 'items.product', 'payments.creator:id,name,email', 'returns.items.product', 'returns.creator:id,name,email', 'creator:id,name,email']);

        return response()->json([
            'company' => [
                'name' => $invoice->company->company_name,
                'generated_at' => now()->toIso8601String(),
            ],
            'invoice' => $invoice,
        ]);
    }

    public function payments(Invoice $invoice)
    {
        return response()->json($invoice->payments()->with('creator:id,name,email')->latest('payment_date')->latest()->get());
    }

    public function storePayment(Request $request, Invoice $invoice)
    {
        return response()->json($this->invoiceService->addPayment($invoice, $this->validatedPayment($request)), 201);
    }

    public function destroyPayment(Invoice $invoice, InvoicePayment $payment)
    {
        abort_unless((int) $payment->invoice_id === (int) $invoice->id, 404);

        $this->invoiceService->deletePayment($payment);

        return response()->json(['message' => 'Invoice payment deleted successfully.']);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'customer_id' => [
                'required',
                Rule::exists('customers', 'id')->where('company_id', $request->user()->company_id),
            ],
            'invoice_number' => [
                'nullable',
                'string',
                'max:100',
                Rule::unique('invoices', 'invoice_number')
                    ->where('company_id', $request->user()->company_id)
                    ->ignore(optional($request->route('invoice'))->id),
            ],
            'invoice_date' => 'nullable|date',
            'due_date' => 'nullable|date|after_or_equal:invoice_date',
            'paid_amount' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string',
            'items' => 'required|array|min:1',
            'items.*.product_id' => [
                'required',
                Rule::exists('products', 'id')->where('company_id', $request->user()->company_id),
            ],
            'items.*.quantity' => 'required|integer|min:1',
            'items.*.unit_price' => 'nullable|numeric|min:0',
            'items.*.discount' => 'nullable|numeric|min:0',
            'items.*.tax' => 'nullable|numeric|min:0',
        ]);
    }

    private function validatedPayment(Request $request): array
    {
        return $request->validate([
            'amount' => 'required|numeric|min:0.01',
            'payment_method' => ['required', Rule::in(['cash', 'instapay', 'bank_transfer', 'cheque'])],
            'payment_date' => 'nullable|date',
            'reference_number' => 'nullable|string|max:150',
            'notes' => 'nullable|string',
        ]);
    }
}
