<?php

namespace App\Services\Erp;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

trait AppliesListQuery
{
    protected function paginate(Builder $query, Request $request, array $sortable = ['id']): mixed
    {
        $sortBy = $request->input('sort_by', 'id');
        $sortDir = strtolower($request->input('sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        if (!in_array($sortBy, $sortable, true)) {
            $sortBy = 'id';
        }

        $perPage = min(max((int) $request->input('per_page', 15), 1), 100);

        return $query->orderBy($sortBy, $sortDir)->paginate($perPage);
    }
}
