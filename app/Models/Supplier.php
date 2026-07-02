<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Supplier extends Model
{
    use BelongsToCompany, HasFactory;

    protected $fillable = [
        'company_id',
        'name',
        'phone',
        'email',
        'address',
        'notes',
        'status',
    ];

    public function rawMaterials()
    {
        return $this->hasMany(RawMaterial::class);
    }

    public function linkedRawMaterials()
    {
        return $this->belongsToMany(RawMaterial::class, 'raw_material_supplier')->withTimestamps();
    }
}
