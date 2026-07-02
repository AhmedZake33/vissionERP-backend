<?php

namespace App\Services\Erp;

use App\Models\Product;
use App\Models\StockMovement;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class StockService
{
    public function move(Product $product, string $type, int $quantity, ?string $notes = null, ?string $referenceType = null, ?int $referenceId = null): StockMovement
    {
        if ($quantity <= 0 && $type !== 'adjustment') {
            throw ValidationException::withMessages(['quantity' => __('messages.quantity_positive')]);
        }

        $before = (int) $product->stock_quantity;
        $after = match ($type) {
            'in' => $before + $quantity,
            'out' => $before - $quantity,
            'adjustment' => $quantity,
            default => throw ValidationException::withMessages(['type' => __('messages.invalid_stock_movement_type')]),
        };

        if ($after < 0) {
            throw ValidationException::withMessages([
                'quantity' => __('messages.insufficient_stock', [
                    'product' => $product->name,
                    'available' => $before,
                ]),
            ]);
        }

        $product->update(['stock_quantity' => $after]);

        return StockMovement::create([
            'product_id' => $product->id,
            'type' => $type,
            'quantity' => $type === 'adjustment' ? $after - $before : $quantity,
            'stock_before' => $before,
            'stock_after' => $after,
            'reference_type' => $referenceType,
            'reference_id' => $referenceId,
            'notes' => $notes,
            'created_by' => Auth::id(),
        ]);
    }
}
