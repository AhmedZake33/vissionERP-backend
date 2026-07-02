<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    public function index(Request $request)
    {
        $query = User::query()->with(['roles:id,name', 'company:id,company_name']);

        if (!$request->user()->isSuperAdmin()) {
            $query->where('company_id', $request->user()->company_id);
        } elseif ($request->filled('company_id')) {
            $query->where('company_id', $request->integer('company_id'));
        }

        if ($request->filled('search')) {
            $query->where(fn ($q) => $q
                ->where('name', 'like', "%{$request->search}%")
                ->orWhere('email', 'like', "%{$request->search}%"));
        }

        return response()->json($query->latest()->paginate(min($request->integer('per_page', 15), 100)));
    }

    public function store(Request $request)
    {
        abort_if($request->user()->isSuperAdmin(), 422, 'Employees must be created from a company account.');
        $company = $request->user()->company;

        abort_if($company->users()->count() >= $company->max_users, 422, 'The company user limit has been reached.');

        $data = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users,email',
            'phone' => 'nullable|string|max:50',
            'password' => ['required', 'confirmed', 'string', 'min:8'],
            'role_id' => [
                'required',
                Rule::exists('roles', 'id')->where(fn ($q) => $q->where('company_id', $company->id)),
            ],
        ]);

        $role = Role::findOrFail($data['role_id']);
        $user = User::create([
            'company_id' => $company->id,
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
            'password' => Hash::make($data['password']),
            'role' => 'employee',
            'is_active' => true,
        ]);
        $user->syncRoles([$role]);

        return response()->json($user->load('roles:id,name'), 201);
    }

    public function update(Request $request, User $user)
    {
        $this->authorizeTenantUser($request, $user);
        abort_if($user->isCompanyOwner(), 422, 'The company owner must be updated from company settings.');

        $data = $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'email' => ['sometimes', 'required', 'email', Rule::unique('users')->ignore($user->id)],
            'phone' => 'nullable|string|max:50',
            'is_active' => 'sometimes|boolean',
            'password' => ['nullable', 'confirmed', 'string', 'min:8'],
        ]);
        if (!empty($data['password'])) {
            $data['password'] = Hash::make($data['password']);
        } else {
            unset($data['password']);
        }
        $user->update($data);

        return response()->json($user->load('roles:id,name'));
    }

    public function destroy(Request $request, User $user)
    {
        $this->authorizeTenantUser($request, $user);
        abort_if($user->isCompanyOwner(), 422, 'The company owner cannot be deleted.');
        $user->delete();

        return response()->json(['message' => 'User deleted successfully.']);
    }

    public function assignRole(Request $request, User $user)
    {
        $this->authorizeTenantUser($request, $user);
        $data = $request->validate([
            'role_id' => [
                'required',
                Rule::exists('roles', 'id')->where(fn ($q) => $q->where('company_id', $user->company_id)),
            ],
        ]);
        $role = Role::findOrFail($data['role_id']);
        $user->syncRoles([$role]);

        return response()->json($user->load('roles:id,name'));
    }

    private function authorizeTenantUser(Request $request, User $user): void
    {
        abort_if($user->isSuperAdmin(), 403);
        abort_unless(
            $request->user()->isSuperAdmin() || (int) $user->company_id === (int) $request->user()->company_id,
            404
        );
    }
}
