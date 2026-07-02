<?php

namespace App\Models\Concerns;

use App\Models\Company;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

trait BelongsToCompany
{
    protected static function bootBelongsToCompany(): void
    {
        static::addGlobalScope('company', function (Builder $builder) {
            $user = Auth::user();

            if ($user && !$user->isSuperAdmin()) {
                $builder->where($builder->qualifyColumn('company_id'), $user->company_id);
            }
        });

        static::creating(function ($model) {
            $user = Auth::user();

            if (!$model->company_id && $user && !$user->isSuperAdmin()) {
                $model->company_id = $user->company_id;
            }
        });
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
