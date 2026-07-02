<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RoleController extends Controller
{
    public function index(Request $request)
    {
        $companyId = $request->user()->company_id;

        $roles = Role::query()
                ->where('company_id', $companyId)
                ->with('permissions:id,name')
                ->orderBy('name')
                ->get();

        $userCounts = DB::table('model_has_roles')
            ->join('users', function ($join) {
                $join->on('users.id', '=', 'model_has_roles.model_id')
                    ->where('model_has_roles.model_type', User::class);
            })
            ->where('users.company_id', $companyId)
            ->whereIn('model_has_roles.role_id', $roles->pluck('id'))
            ->select('model_has_roles.role_id', DB::raw('COUNT(*) as users_count'))
            ->groupBy('model_has_roles.role_id')
            ->pluck('users_count', 'model_has_roles.role_id');

        return response()->json(
            $roles->map(fn (Role $role) => $this->payload($role, (int) ($userCounts[$role->id] ?? 0)))
        );
    }

    public function store(Request $request)
    {
        abort_if($request->user()->isSuperAdmin(), 422, 'Select a company owner to manage company roles.');
        $data = $this->validated($request);
        $role = new Role(['name' => $data['name'], 'guard_name' => 'web']);
        $role->setAttribute('company_id', $request->user()->company_id);
        $role->save();
        $role->syncPermissions($data['permissions'] ?? []);

        return response()->json($this->payload($role), 201);
    }

    public function show(Request $request, Role $role)
    {
        $this->authorizeCompanyRole($request, $role);

        return response()->json($this->payload($role));
    }

    public function update(Request $request, Role $role)
    {
        $this->authorizeCompanyRole($request, $role, true);
        $data = $this->validated($request, $role);
        $role->update(['name' => $data['name']]);
        $role->syncPermissions($data['permissions'] ?? []);

        return response()->json($this->payload($role));
    }

    public function destroy(Request $request, Role $role)
    {
        $this->authorizeCompanyRole($request, $role, true);
        $role->delete();

        return response()->json(['message' => 'Role deleted successfully.']);
    }

    private function validated(Request $request, ?Role $role = null): array
    {
        return $request->validate([
            'name' => [
                'required',
                'string',
                'max:100',
                Rule::unique('roles', 'name')
                    ->where('guard_name', 'web')
                    ->where('company_id', $request->user()->company_id)
                    ->ignore($role?->id),
            ],
            'permissions' => 'nullable|array',
            'permissions.*' => ['string', Rule::exists(Permission::class, 'name')],
        ]);
    }

    private function authorizeCompanyRole(Request $request, Role $role, bool $mustBeOwned = false): void
    {
        if ($request->user()->isSuperAdmin()) {
            return;
        }

        abort_unless(
            (int) $role->getAttribute('company_id') === (int) $request->user()->company_id
                || (!$mustBeOwned && $role->getAttribute('company_id') === null),
            404
        );
    }

    private function payload(Role $role, ?int $usersCount = null): array
    {
        $role->load('permissions:id,name');
        $usersCount ??= DB::table('model_has_roles')
            ->where('role_id', $role->id)
            ->where('model_type', User::class)
            ->count();

        return [
            'id' => $role->id,
            'name' => $role->name,
            'company_id' => $role->getAttribute('company_id'),
            'system' => $role->getAttribute('company_id') === null,
            'users_count' => $usersCount,
            'permissions' => $role->permissions->pluck('name')->values(),
        ];
    }
}
