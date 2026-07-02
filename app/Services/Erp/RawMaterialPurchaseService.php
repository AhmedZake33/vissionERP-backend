<?php

namespace App\Services\Erp;

use App\Models\RawMaterial;
use App\Models\RawMaterialPurchaseInvoice;
use App\Models\RawMaterialPurchasePayment;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RawMaterialPurchaseService
{
    public function __construct(private readonly RawMaterialStockService $stockService)
    {
    }

    public function create(array $data): RawMaterialPurchaseInvoice
    {
        return DB::transaction(function () use ($data) {
            $invoice = RawMaterialPurchaseInvoice::create($this->invoicePayload($data));
            $totals = $this->createItems($invoice, $data['items']);
            $paid = (float) ($data['paid_amount'] ?? 0);

            $invoice->update([
                'subtotal' => $totals['subtotal'],
                'discount_total' => $totals['discount_total'],
                'tax_total' => $totals['tax_total'],
                'total' => $totals['total'],
                'paid_amount' => $paid,
                'remaining_amount' => max($totals['total'] - $paid, 0),
                'status' => $this->statusFor($totals['total'], $paid),
            ]);

            return $invoice->load(['supplier', 'items.rawMaterial']);
        });
    }

    public function update(RawMaterialPurchaseInvoice $invoice, array $data): RawMaterialPurchaseInvoice
    {
        return DB::transaction(function () use ($invoice, $data) {
            $invoice->load('items.rawMaterial');

            foreach ($invoice->items as $item) {
                $this->stockService->move(
                    $item->rawMaterial,
                    'out',
                    (float) $item->quantity,
                    "Reversal for raw material purchase {$invoice->invoice_number}",
                    RawMaterialPurchaseInvoice::class,
                    $invoice->id
                );
            }

            $invoice->items()->delete();
            $invoice->update($this->invoicePayload(array_merge($invoice->toArray(), $data), false));

            $totals = $this->createItems($invoice, $data['items']);
            $paid = min((float) $invoice->paid_amount, $totals['total']);

            $invoice->update([
                'subtotal' => $totals['subtotal'],
                'discount_total' => $totals['discount_total'],
                'tax_total' => $totals['tax_total'],
                'total' => $totals['total'],
                'paid_amount' => $paid,
                'remaining_amount' => max($totals['total'] - $paid, 0),
                'status' => $this->statusFor($totals['total'], $paid),
            ]);

            return $invoice->refresh()->load(['supplier', 'items.rawMaterial']);
        });
    }

    public function delete(RawMaterialPurchaseInvoice $invoice): void
    {
        DB::transaction(function () use ($invoice) {
            $invoice->load('items.rawMaterial');

            foreach ($invoice->items as $item) {
                $this->stockService->move(
                    $item->rawMaterial,
                    'out',
                    (float) $item->quantity,
                    "Deleted raw material purchase {$invoice->invoice_number}",
                    RawMaterialPurchaseInvoice::class,
                    $invoice->id
                );
            }

            $invoice->delete();
        });
    }

    public function addPayment(RawMaterialPurchaseInvoice $invoice, array $data): RawMaterialPurchasePayment
    {
        return DB::transaction(function () use ($invoice, $data) {
            $invoice = RawMaterialPurchaseInvoice::query()->lockForUpdate()->findOrFail($invoice->id);
            $amount = round((float) $data['amount'], 2);

            if ($amount > (float) $invoice->remaining_amount) {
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

    public function deletePayment(RawMaterialPurchasePayment $payment): void
    {
        DB::transaction(function () use ($payment) {
            $payment = RawMaterialPurchasePayment::query()->lockForUpdate()->findOrFail($payment->id);
            $invoice = RawMaterialPurchaseInvoice::query()->lockForUpdate()->findOrFail($payment->raw_material_purchase_invoice_id);
            $this->applyPaidAmount($invoice, -1 * (float) $payment->amount);
            $payment->delete();
        });
    }

    private function createItems(RawMaterialPurchaseInvoice $invoice, array $items): array
    {
        $subtotal = 0.0;
        $discountTotal = 0.0;
        $taxTotal = 0.0;

        foreach ($items as $row) {
            $material = RawMaterial::lockForUpdate()->findOrFail($row['raw_material_id']);

            $quantity = (float) $row['quantity'];
            $unitCost = (float) ($row['unit_cost'] ?? $material->cost);
            $discount = (float) ($row['discount'] ?? 0);
            $tax = (float) ($row['tax'] ?? 0);
            $lineSubtotal = $quantity * $unitCost;
            $lineTotal = max($lineSubtotal - $discount + $tax, 0);

            $invoice->items()->create([
                'raw_material_id' => $material->id,
                'material_name' => $material->name,
                'code' => $material->code,
                'unit' => $material->unit,
                'quantity' => $quantity,
                'unit_cost' => $unitCost,
                'discount' => $discount,
                'tax' => $tax,
                'total' => $lineTotal,
            ]);

            $material->update(['cost' => $unitCost]);
            $this->stockService->move($material, 'in', $quantity, "Purchase invoice {$invoice->invoice_number}", RawMaterialPurchaseInvoice::class, $invoice->id);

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
            'supplier_id' => $data['supplier_id'],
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

    private function applyPaidAmount(RawMaterialPurchaseInvoice $invoice, float $delta): void
    {
        $paid = max((float) $invoice->paid_amount + $delta, 0);
        $remaining = max((float) $invoice->total - $paid, 0);

        $invoice->update([
            'paid_amount' => round($paid, 2),
            'remaining_amount' => round($remaining, 2),
            'status' => $this->statusFor((float) $invoice->total, $paid),
        ]);
    }

    private function nextInvoiceNumber(): string
    {
        $prefix = 'RMP-' . now()->format('Ymd') . '-';
        $next = RawMaterialPurchaseInvoice::where('invoice_number', 'like', $prefix . '%')->count() + 1;

        return $prefix . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }
}
