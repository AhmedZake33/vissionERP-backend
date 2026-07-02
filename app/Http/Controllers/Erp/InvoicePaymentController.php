<?php

namespace App\Http\Controllers\Erp;

use App\Http\Controllers\Controller;
use App\Models\InvoicePayment;
use App\Services\Erp\AppliesListQuery;
use Illuminate\Http\Request;

class InvoicePaymentController extends Controller
{
    use AppliesListQuery;

    public function index(Request $request)
    {
        $query = InvoicePayment::query()->with(['invoice.customer', 'creator:id,name,email']);

        if ($request->filled('search')) {
            $search = trim((string) $request->search);
            if (preg_match('/^#\s*(\d+)$/', $search, $matches)) {
                $query->whereHas('invoice.customer', fn ($customer) => $customer->whereKey((int) $matches[1]));
            } else {
                $query->where(function ($q) use ($search) {
                    $q->where('reference_number', 'like', "%{$search}%")
                        ->orWhereHas('invoice', fn ($invoice) => $invoice->where('invoice_number', 'like', "%{$search}%"))
                        ->orWhereHas('invoice.customer', function ($customer) use ($search) {
                            $customer->where('name', 'like', "%{$search}%")
                                ->orWhere('email', 'like', "%{$search}%")
                                ->orWhere('phone', 'like', "%{$search}%");

                            if (ctype_digit($search)) {
                                $customer->orWhereKey((int) $search);
                            }
                        });
                });
            }
        }

        if ($request->filled('payment_method')) {
            $query->where('payment_method', $request->payment_method);
        }

        if ($request->filled('from')) {
            $query->whereDate('payment_date', '>=', $request->from);
        }

        if ($request->filled('to')) {
            $query->whereDate('payment_date', '<=', $request->to);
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

        $payload = $this->paginate($query, $request, ['id', 'payment_date', 'amount', 'payment_method'])->toArray();
        $payload['stats'] = $stats;

        return response()->json($payload);
    }
}
