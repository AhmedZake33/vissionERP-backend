<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\User;
use App\Services\AuditService;
use App\Services\CompanyRoleService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;

class CompanyController extends Controller
{
    public function __construct(
        private readonly AuditService $audit,
        private readonly CompanyRoleService $companyRoles,
    ) {
    }

    public function index(Request $request)
    {
        $query = Company::query()->withCount(['users', 'products']);

        if ($request->filled('search')) {
            $query->where(fn ($q) => $q
                ->where('company_name', 'like', "%{$request->search}%")
                ->orWhere('owner_name', 'like', "%{$request->search}%")
                ->orWhere('owner_email', 'like', "%{$request->search}%"));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('company_type')) {
            $query->where('company_type', $request->company_type);
        }

        return response()->json($query->latest()->paginate(min($request->integer('per_page', 15), 100)));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);

        $company = DB::transaction(function () use ($data) {
            $ownerPassword = $data['owner_password'];
            unset($data['owner_password']);
            $company = Company::create($data);
            $owner = User::create([
                'company_id' => $company->id,
                'name' => $company->owner_name,
                'email' => $company->owner_email,
                'phone' => $company->owner_phone,
                'password' => Hash::make($ownerPassword),
                'role' => 'company_owner',
                'is_active' => true,
            ]);

            $ownerRole = Role::firstOrCreate(['name' => 'company_owner', 'guard_name' => 'web']);
            $ownerRole->syncPermissions(\Spatie\Permission\Models\Permission::all());
            $owner->syncRoles([$ownerRole]);
            $this->companyRoles->provision($company);

            return $company->load('users');
        });

        $this->audit->record('company.created', $company, [], $company->toArray());

        return response()->json($company, 201);
    }

    public function show(Company $company)
    {
        return response()->json($company->loadCount(['users', 'products'])->load('users.roles:id,name'));
    }

    public function update(Request $request, Company $company)
    {
        $old = $company->toArray();
        $data = $this->validated($request, $company, true);
        $newPassword = $data['owner_password'] ?? null;
        unset($data['owner_password']);
        $company->update($data);

        $owner = $company->users()->where('role', 'company_owner')->first();
        $owner?->update([
            'name' => $company->owner_name,
            'email' => $company->owner_email,
            'phone' => $company->owner_phone,
            ...($newPassword ? ['password' => Hash::make($newPassword)] : []),
        ]);

        $this->audit->record('company.updated', $company, $old, $company->fresh()->toArray());

        return response()->json($company->fresh());
    }

    public function destroy(Company $company)
    {
        $this->audit->record('company.deleted', $company, $company->toArray());
        $company->delete();

        return response()->json(['message' => 'Company deleted successfully.']);
    }

    public function setStatus(Request $request, Company $company)
    {
        $data = $request->validate(['status' => 'required|in:active,suspended,inactive']);
        $oldStatus = $company->status;
        $company->update($data);
        $this->audit->record('company.status_changed', $company, ['status' => $oldStatus], $data);

        return response()->json($company);
    }

    public function statistics()
    {
        return response()->json([
            'total_companies' => Company::count(),
            'active_companies' => Company::where('status', 'active')->count(),
            'suspended_companies' => Company::where('status', 'suspended')->count(),
            'total_users' => User::count(),
            'total_products' => Product::withoutGlobalScopes()->count(),
            'total_invoices' => Invoice::withoutGlobalScopes()->count(),
        ]);
    }

    private function validated(Request $request, ?Company $company = null, bool $updating = false): array
    {
        return $request->validate([
            'company_name' => [
                $updating ? 'sometimes' : 'required',
                'string',
                'max:255',
                Rule::unique('companies')->ignore($company?->id),
            ],
            'company_type' => [$updating ? 'sometimes' : 'required', Rule::in(['factory', 'company'])],
            'owner_name' => ($updating ? 'sometimes|required' : 'required') . '|string|max:255',
            'owner_email' => [
                $updating ? 'sometimes' : 'required',
                'email',
                'max:255',
                Rule::unique('companies')->ignore($company?->id),
                Rule::unique('users', 'email')->ignore($company?->users()->where('role', 'company_owner')->value('id')),
            ],
            'owner_phone' => 'nullable|string|max:50',
            'owner_password' => [$updating ? 'nullable' : 'required', 'string', 'min:8'],
            'address' => 'nullable|string',
            'subscription_plan' => 'required|string|max:100',
            'max_users' => 'required|integer|min:1',
            'max_products' => 'required|integer|min:1',
            'max_branches' => 'required|integer|min:1',
            'status' => ['nullable', Rule::in(['active', 'suspended', 'inactive'])],
            'subscription_ends_at' => 'nullable|date',
        ]);
    }
}
