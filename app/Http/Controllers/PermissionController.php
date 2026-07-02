<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Permission;

class PermissionController extends Controller
{
    public function index(Request $request)
    {
        $permissions = Permission::query()->orderBy('name')->get(['id', 'name']);

        if (!$request->boolean('grouped')) {
            return response()->json($permissions);
        }

        return response()->json($permissions->groupBy(function (Permission $permission) {
            $parts = explode('.', $permission->name);
            return $parts[1] ?? $parts[0];
        }));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150', Rule::unique('permissions', 'name')],
        ]);

        return response()->json(Permission::create(['name' => $data['name'], 'guard_name' => 'web']), 201);
    }

    public function destroy(Permission $permission)
    {
        $permission->delete();

        return response()->json(['message' => 'Permission deleted successfully.']);
    }
}
