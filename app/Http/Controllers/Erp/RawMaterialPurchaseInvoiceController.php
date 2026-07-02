<?php

namespace App\Http\Controllers\Erp;

use App\Http\Controllers\Controller;
use App\Models\RawMaterialPurchaseInvoice;
use App\Models\RawMaterialPurchasePayment;
use App\Services\Erp\AppliesListQuery;
use App\Services\Erp\RawMaterialPurchaseService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RawMaterialPurchaseInvoiceController extends Controller
{
    use AppliesListQuery;

    public function __construct(private readonly RawMaterialPurchaseService $purchaseService)
    {
    }

    public function index(Request $request)
    {
        $query = RawMaterialPurchaseInvoice::query()->with('supplier');

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('invoice_number', 'like', "%{$search}%")
                    ->orWhereHas('supplier', fn ($supplier) => $supplier->where('name', 'like', "%{$search}%"));
            });
        }
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('supplier_id')) {
            $query->where('supplier_id', $request->supplier_id);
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
        return response()->json($this->purchaseService->create($this->validated($request)), 201);
    }

    public function show(RawMaterialPurchaseInvoice $rawMaterialPurchase)
    {
        return response()->json($rawMaterialPurchase->load(['supplier', 'items.rawMaterial', 'payments.creator:id,name,email', 'creator:id,name,email']));
    }

    public function update(Request $request, RawMaterialPurchaseInvoice $rawMaterialPurchase)
    {
        return response()->json($this->purchaseService->update($rawMaterialPurchase, $this->validated($request)));
    }

    public function destroy(RawMaterialPurchaseInvoice $rawMaterialPurchase)
    {
        $this->purchaseService->delete($rawMaterialPurchase);

        return response()->json(['message' => 'Raw material purchase invoice deleted successfully.']);
    }

    public function payments(RawMaterialPurchaseInvoice $rawMaterialPurchase)
    {
        return response()->json($rawMaterialPurchase->payments()->with('creator:id,name,email')->latest('payment_date')->latest()->get());
    }

    public function storePayment(Request $request, RawMaterialPurchaseInvoice $rawMaterialPurchase)
    {
        return response()->json($this->purchaseService->addPayment($rawMaterialPurchase, $this->validatedPayment($request)), 201);
    }

    public function destroyPayment(RawMaterialPurchaseInvoice $rawMaterialPurchase, RawMaterialPurchasePayment $payment)
    {
        abort_unless((int) $payment->raw_material_purchase_invoice_id === (int) $rawMaterialPurchase->id, 404);
        $this->purchaseService->deletePayment($payment);

        return response()->json(['message' => 'Raw material purchase payment deleted successfully.']);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'supplier_id' => [
                'required',
                Rule::exists('suppliers', 'id')->where('company_id', $request->user()->company_id),
            ],
            'invoice_number' => [
                'nullable',
                'string',
                'max:100',
                Rule::unique('raw_material_purchase_invoices', 'invoice_number')
                    ->where('company_id', $request->user()->company_id)
                    ->ignore(optional($request->route('rawMaterialPurchase'))->id),
            ],
            'invoice_date' => 'nullable|date',
            'due_date' => 'nullable|date|after_or_equal:invoice_date',
            'paid_amount' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string',
            'items' => 'required|array|min:1',
            'items.*.raw_material_id' => [
                'required',
                Rule::exists('raw_materials', 'id')->where('company_id', $request->user()->company_id),
            ],
            'items.*.quantity' => 'required|numeric|min:0.001',
            'items.*.unit_cost' => 'nullable|numeric|min:0',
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
