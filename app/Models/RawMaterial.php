<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class RawMaterial extends Model
{
    use BelongsToCompany, HasFactory;

    protected $fillable = [
        'company_id',
        'supplier_id',
        'name',
        'code',
        'unit',
        'description',
        'cost',
        'stock_quantity',
        'reorder_level',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'cost' => 'decimal:2',
            'stock_quantity' => 'decimal:3',
            'reorder_level' => 'decimal:3',
        ];
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    public function suppliers()
    {
        return $this->belongsToMany(Supplier::class, 'raw_material_supplier')->withTimestamps();
    }
}
