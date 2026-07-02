<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Company extends Model
{
    use HasFactory;

    protected $fillable = [
        'company_name',
        'company_type',
        'owner_name',
        'owner_email',
        'owner_phone',
        'address',
        'subscription_plan',
        'max_users',
        'max_products',
        'max_branches',
        'status',
        'subscription_ends_at',
    ];

    protected function casts(): array
    {
        return [
            'max_users' => 'integer',
            'max_products' => 'integer',
            'max_branches' => 'integer',
            'subscription_ends_at' => 'datetime',
        ];
    }

    public function users()
    {
        return $this->hasMany(User::class);
    }

    public function products()
    {
        return $this->hasMany(Product::class);
    }
}
