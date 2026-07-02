<?php

namespace App\Services\Erp;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\Product;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class InvoiceService
{
    public function __construct(private readonly StockService $stockService)
    {
    }

    public function create(array $data): Invoice
    {
        return DB::transaction(function () use ($data) {
            $customer = Customer::lockForUpdate()->findOrFail($data['customer_id']);
            $invoice = Invoice::create($this->invoicePayload($data));

            $totals = $this->createItems($invoice, $data['items']);
            $paid = (float) ($data['paid_amount'] ?? 0);
            $remaining = max($totals['total'] - $paid, 0);

            $invoice->update([
                'subtotal' => $totals['subtotal'],
                'discount_total' => $totals['discount_total'],
                'tax_total' => $totals['tax_total'],
                'total' => $totals['total'],
                'paid_amount' => $paid,
                'remaining_amount' => $remaining,
                'status' => $this->statusFor($totals['total'], $paid),
            ]);

            $customer->increment('balance', $remaining);

            return $invoice->load(['customer', 'items.product']);
        });
    }

    public function update(Invoice $invoice, array $data): Invoice
    {
        return DB::transaction(function () use ($invoice, $data) {
            $invoice->load('items.product', 'customer');
            $oldCustomerId = $invoice->customer_id;
            $oldRemaining = (float) $invoice->remaining_amount;

            foreach ($invoice->items as $item) {
                $this->stockService->move($item->product, 'in', (int) $item->quantity, "Reversal for invoice {$invoice->invoice_number}", Invoice::class, $invoice->id);
            }

            $invoice->items()->delete();
            $invoice->update($this->invoicePayload(array_merge($invoice->toArray(), $data), false));

            $totals = $this->createItems($invoice, $data['items']);
            $paid = (float) ($data['paid_amount'] ?? $invoice->paid_amount);
            $remaining = max($totals['total'] - $paid, 0);

            $invoice->update([
                'subtotal' => $totals['subtotal'],
                'discount_total' => $totals['discount_total'],
                'tax_total' => $totals['tax_total'],
                'total' => $totals['total'],
                'paid_amount' => $paid,
                'remaining_amount' => $remaining,
                'status' => $this->statusFor($totals['total'], $paid),
            ]);

            if ((int) $oldCustomerId === (int) $invoice->customer_id) {
                $invoice->customer()->lockForUpdate()->first()->increment('balance', $remaining - $oldRemaining);
            } else {
                Customer::whereKey($oldCustomerId)->lockForUpdate()->first()?->decrement('balance', $oldRemaining);
                Customer::whereKey($invoice->customer_id)->lockForUpdate()->first()?->increment('balance', $remaining);
            }

            return $invoice->refresh()->load(['customer', 'items.product']);
        });
    }

    public function delete(Invoice $invoice): void
    {
        DB::transaction(function () use ($invoice) {
            $invoice->load('items.product', 'customer');

            foreach ($invoice->items as $item) {
                $this->stockService->move($item->product, 'in', (int) $item->quantity, "Deleted invoice {$invoice->invoice_number}", Invoice::class, $invoice->id);
            }

            $invoice->customer->decrement('balance', (float) $invoice->remaining_amount);
            $invoice->delete();
        });
    }

    public function addPayment(Invoice $invoice, array $data): InvoicePayment
    {
        return DB::transaction(function () use ($invoice, $data) {
            $invoice = Invoice::query()->with('customer')->lockForUpdate()->findOrFail($invoice->id);
            $amount = round((float) $data['amount'], 2);
            $remaining = (float) $invoice->remaining_amount;

            if ($amount > $remaining) {
                throw ValidationException::withMessages([
                    'amount' => ['Payment amount cannot be greater than the remaining invoice amount.'],
                ]);
            }

            $payment = $invoice->payments()->create([
                'amount' => $amount,
                'payment_method' => $data['payment_method'],
                'payment_date' => $data['payment_date'] ?? now()->toDateString(),
                'reference_number' => $data['reference_number'] ?? null,
                'notes' => $data['notes'] ?? null,
                'created_by' => Auth::id(),
            ]);

            $this->applyPaidAmount($invoice, $amount);

            return $payment->load('creator:id,name,email');
        });
    }

    public function deletePayment(InvoicePayment $payment): void
    {
        DB::transaction(function () use ($payment) {
            $payment = InvoicePayment::query()->lockForUpdate()->findOrFail($payment->id);
            $invoice = Invoice::query()->with('customer')->lockForUpdate()->findOrFail($payment->invoice_id);

            $this->applyPaidAmount($invoice, -1 * (float) $payment->amount);
            $payment->delete();
        });
    }

    private function createItems(Invoice $invoice, array $items): array
    {
        $subtotal = 0.0;
        $discountTotal = 0.0;
        $taxTotal = 0.0;

        foreach ($items as $row) {
            $product = Product::lockForUpdate()->findOrFail($row['product_id']);
            $quantity = (int) $row['quantity'];
            $unitPrice = (float) ($row['unit_price'] ?? $product->price);
            $discount = (float) ($row['discount'] ?? 0);
            $tax = (float) ($row['tax'] ?? 0);
            $lineSubtotal = $quantity * $unitPrice;
            $lineTotal = max($lineSubtotal - $discount + $tax, 0);

            $invoice->items()->create([
                'product_id' => $product->id,
                'product_name' => $product->name,
                'sku' => $product->sku,
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'discount' => $discount,
                'tax' => $tax,
                'total' => $lineTotal,
            ]);

            $this->stockService->move($product, 'out', $quantity, "Sales invoice {$invoice->invoice_number}", Invoice::class, $invoice->id);

            $subtotal += $lineSubtotal;
            $discountTotal += $discount;
            $taxTotal += $tax;
        }

        return [
            'subtotal' => round($subtotal, 2),
            'discount_total' => round($discountTotal, 2),
            'tax_total' => round($taxTotal, 2),
            'total' => round($subtotal - $discountTotal + $taxTotal, 2),
        ];
    }

    private function invoicePayload(array $data, bool $creating = true): array
    {
        $payload = [
            'customer_id' => $data['customer_id'],
            'invoice_date' => $data['invoice_date'] ?? now()->toDateString(),
            'due_date' => $data['due_date'] ?? null,
            'notes' => $data['notes'] ?? null,
            'created_by' => $creating ? Auth::id() : ($data['created_by'] ?? Auth::id()),
        ];

        if ($creating || isset($data['invoice_number'])) {
            $payload['invoice_number'] = $data['invoice_number'] ?? $this->nextInvoiceNumber();
        }

        return $payload;
    }

    private function statusFor(float $total, float $paid): string
    {
        if ($paid <= 0) {
            return 'unpaid';
        }

        return $paid >= $total ? 'paid' : 'partially_paid';
    }

    private function applyPaidAmount(Invoice $invoice, float $delta): void
    {
        $paid = max((float) $invoice->paid_amount + $delta, 0);
        $remaining = max((float) $invoice->total - $paid, 0);

        $invoice->update([
            'paid_amount' => round($paid, 2),
            'remaining_amount' => round($remaining, 2),
            'status' => $this->statusFor((float) $invoice->total, $paid),
        ]);

        if ($delta > 0) {
            $invoice->customer->decrement('balance', $delta);
        } elseif ($delta < 0) {
            $invoice->customer->increment('balance', abs($delta));
        }
    }

    private function nextInvoiceNumber(): string
    {
        $prefix = 'INV-' . now()->format('Ymd') . '-';
        $next = Invoice::where('invoice_number', 'like', $prefix . '%')->count() + 1;

        return $prefix . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }
}
