<?php

namespace App\Services\Erp;

use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\InvoiceReturn;
use App\Models\InvoiceReturnItem;
use App\Models\Product;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InvoiceReturnService
{
    public function __construct(private readonly StockService $stockService)
    {
    }

    public function create(Invoice $invoice, array $data): InvoiceReturn
    {
        return DB::transaction(function () use ($invoice, $data) {
            $invoice = Invoice::query()
                ->with(['customer', 'items'])
                ->lockForUpdate()
                ->findOrFail($invoice->id);

            $return = $invoice->returns()->create([
                'return_number' => $data['return_number'] ?? $this->nextReturnNumber(),
                'return_date' => $data['return_date'] ?? now()->toDateString(),
                'reason' => $data['reason'] ?? null,
                'created_by' => Auth::id(),
            ]);

            $totals = $this->createItems($invoice, $return, $data['items']);
            $this->applyReturnTotals($invoice, $totals, -1);

            return $return->refresh()->load(['invoice.customer', 'items.product', 'creator:id,name,email']);
        });
    }

    public function delete(InvoiceReturn $return): void
    {
        DB::transaction(function () use ($return) {
            $return = InvoiceReturn::query()
                ->with(['invoice.customer', 'items.product'])
                ->lockForUpdate()
                ->findOrFail($return->id);

            foreach ($return->items as $item) {
                $this->stockService->move(
                    $item->product,
                    'out',
                    (int) $item->quantity,
                    "Deleted return {$return->return_number}",
                    InvoiceReturn::class,
                    $return->id
                );
            }

            $this->applyReturnTotals($return->invoice, [
                'subtotal' => (float) $return->subtotal,
                'discount_total' => (float) $return->discount_total,
                'tax_total' => (float) $return->tax_total,
                'total' => (float) $return->total,
            ], 1);

            $return->delete();
        });
    }

    private function createItems(Invoice $invoice, InvoiceReturn $return, array $items): array
    {
        $subtotal = 0.0;
        $discountTotal = 0.0;
        $taxTotal = 0.0;

        foreach ($items as $row) {
            $invoiceItem = InvoiceItem::query()
                ->where('invoice_id', $invoice->id)
                ->lockForUpdate()
                ->findOrFail($row['invoice_item_id']);

            $quantity = (int) $row['quantity'];
            $available = $this->returnableQuantity($invoiceItem);

            if ($quantity > $available) {
                throw ValidationException::withMessages([
                    'items' => [__('messages.return_quantity_exceeds', [
                        'quantity' => $quantity,
                        'product' => $invoiceItem->product_name,
                        'available' => $available,
                    ])],
                ]);
            }

            $product = Product::query()->lockForUpdate()->findOrFail($invoiceItem->product_id);
            $ratio = $quantity / max((int) $invoiceItem->quantity, 1);
            $lineSubtotal = $quantity * (float) $invoiceItem->unit_price;
            $lineDiscount = round((float) $invoiceItem->discount * $ratio, 2);
            $lineTax = round((float) $invoiceItem->tax * $ratio, 2);
            $lineTotal = max($lineSubtotal - $lineDiscount + $lineTax, 0);

            $return->items()->create([
                'invoice_item_id' => $invoiceItem->id,
                'product_id' => $product->id,
                'product_name' => $invoiceItem->product_name,
                'sku' => $invoiceItem->sku,
                'quantity' => $quantity,
                'unit_price' => $invoiceItem->unit_price,
                'discount' => $lineDiscount,
                'tax' => $lineTax,
                'total' => $lineTotal,
            ]);

            $this->stockService->move($product, 'in', $quantity, "Sales return {$return->return_number}", InvoiceReturn::class, $return->id);

            $subtotal += $lineSubtotal;
            $discountTotal += $lineDiscount;
            $taxTotal += $lineTax;
        }

        $totals = [
            'subtotal' => round($subtotal, 2),
            'discount_total' => round($discountTotal, 2),
            'tax_total' => round($taxTotal, 2),
            'total' => round($subtotal - $discountTotal + $taxTotal, 2),
        ];

        $return->update($totals);

        return $totals;
    }

    private function returnableQuantity(InvoiceItem $invoiceItem): int
    {
        $returned = InvoiceReturnItem::query()
            ->where('invoice_item_id', $invoiceItem->id)
            ->sum('quantity');

        return max((int) $invoiceItem->quantity - (int) $returned, 0);
    }

    private function applyReturnTotals(Invoice $invoice, array $totals, int $direction): void
    {
        $invoice = Invoice::query()->with('customer')->lockForUpdate()->findOrFail($invoice->id);
        $oldRemaining = (float) $invoice->remaining_amount;

        $subtotal = max((float) $invoice->subtotal + ($direction * $totals['subtotal']), 0);
        $discount = max((float) $invoice->discount_total + ($direction * $totals['discount_total']), 0);
        $tax = max((float) $invoice->tax_total + ($direction * $totals['tax_total']), 0);
        $total = max((float) $invoice->total + ($direction * $totals['total']), 0);
        $paid = min((float) $invoice->paid_amount, $total);
        $remaining = max($total - $paid, 0);

        $invoice->update([
            'subtotal' => round($subtotal, 2),
            'discount_total' => round($discount, 2),
            'tax_total' => round($tax, 2),
            'total' => round($total, 2),
            'paid_amount' => round($paid, 2),
            'remaining_amount' => round($remaining, 2),
            'status' => $this->statusFor($total, $paid),
        ]);

        $invoice->customer->increment('balance', $remaining - $oldRemaining);
    }

    private function statusFor(float $total, float $paid): string
    {
        if ($paid <= 0 && $total > 0) {
            return 'unpaid';
        }

        return $paid >= $total ? 'paid' : 'partially_paid';
    }

    private function nextReturnNumber(): string
    {
        $prefix = 'RET-' . now()->format('Ymd') . '-';
        $next = InvoiceReturn::where('return_number', 'like', $prefix . '%')->count() + 1;

        return $prefix . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }
}
