<?php

namespace App\Services\Erp;

use App\Models\RawMaterial;
use App\Models\RawMaterialMovement;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class RawMaterialStockService
{
    public function move(RawMaterial $material, string $type, float $quantity, ?string $notes = null, ?string $referenceType = null, ?int $referenceId = null): RawMaterialMovement
    {
        if ($quantity <= 0 && $type !== 'adjustment') {
            throw ValidationException::withMessages(['quantity' => 'Quantity must be greater than zero.']);
        }

        $before = (float) $material->stock_quantity;
        $after = match ($type) {
            'in' => $before + $quantity,
            'out' => $before - $quantity,
            'adjustment' => $quantity,
            default => throw ValidationException::withMessages(['type' => 'Invalid movement type.']),
        };

        if ($after < 0) {
            throw ValidationException::withMessages([
                'quantity' => "Insufficient raw material stock for {$material->name}. Available quantity is {$before}.",
            ]);
        }

        $material->update(['stock_quantity' => round($after, 3)]);

        return RawMaterialMovement::create([
            'raw_material_id' => $material->id,
            'type' => $type,
            'quantity' => round($type === 'adjustment' ? $after - $before : $quantity, 3),
            'stock_before' => round($before, 3),
            'stock_after' => round($after, 3),
            'reference_type' => $referenceType,
            'reference_id' => $referenceId,
            'notes' => $notes,
            'created_by' => Auth::id(),
        ]);
    }
}
