<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class ErpRolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        $modules = [
            'products',
            'categories',
            'customers',
            'suppliers',
            'raw-materials',
            'raw-material-purchases',
            'raw-material-operations',
            'invoices',
            'invoice-returns',
            'inventory',
            'expenses',
            'employees',
            'employee-adjustments',
            'salaries',
            'reports',
        ];

        $actions = ['view', 'create', 'edit', 'delete'];
        $permissions = [];

        foreach ($modules as $module) {
            foreach ($actions as $action) {
                if ($module === 'reports' && $action !== 'view') {
                    continue;
                }
                $permissions[] = "erp.{$module}.{$action}";
            }
        }

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        foreach (['erp.access.view', 'erp.access.manage', 'erp.operations.view'] as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
            $permissions[] = $permission;
        }

        foreach (['erp.invoice-payments.view', 'erp.invoice-payments.create', 'erp.invoice-payments.delete'] as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
            $permissions[] = $permission;
        }

        foreach (['erp.raw-material-payments.view', 'erp.raw-material-payments.create', 'erp.raw-material-payments.delete'] as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
            $permissions[] = $permission;
        }

        $admin = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $admin->givePermissionTo($permissions);

        $superAdmin = Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
        $superAdmin->syncPermissions($permissions);

        $companyOwner = Role::firstOrCreate(['name' => 'company_owner', 'guard_name' => 'web']);
        $companyOwner->syncPermissions($permissions);

        $manager = Role::firstOrCreate(['name' => 'manager', 'guard_name' => 'web']);
        $manager->syncPermissions($permissions);

        $accountant = Role::firstOrCreate(['name' => 'accountant', 'guard_name' => 'web']);
        $accountant->syncPermissions([
            'erp.customers.view',
            'erp.suppliers.view',
            'erp.raw-materials.view',
            'erp.raw-material-purchases.view',
            'erp.raw-material-purchases.create',
            'erp.raw-material-purchases.edit',
            'erp.raw-material-payments.view',
            'erp.raw-material-payments.create',
            'erp.raw-material-operations.view',
            'erp.invoices.view',
            'erp.invoices.create',
            'erp.invoices.edit',
            'erp.invoice-payments.view',
            'erp.invoice-payments.create',
            'erp.invoice-payments.delete',
            'erp.invoice-returns.view',
            'erp.invoice-returns.create',
            'erp.invoice-returns.delete',
            'erp.operations.view',
            'erp.expenses.view',
            'erp.expenses.create',
            'erp.expenses.edit',
            'erp.expenses.delete',
            'erp.employee-adjustments.view',
            'erp.employee-adjustments.create',
            'erp.employee-adjustments.edit',
            'erp.employee-adjustments.delete',
            'erp.salaries.view',
            'erp.salaries.create',
            'erp.salaries.edit',
            'erp.reports.view',
        ]);

        $sales = Role::firstOrCreate(['name' => 'sales', 'guard_name' => 'web']);
        $sales->syncPermissions([
            'erp.products.view',
            'erp.customers.view',
            'erp.customers.create',
            'erp.customers.edit',
            'erp.invoices.view',
            'erp.invoices.create',
            'erp.invoice-payments.view',
            'erp.invoice-payments.create',
            'erp.invoice-returns.view',
            'erp.invoice-returns.create',
            'erp.reports.view',
        ]);

        $employee = Role::firstOrCreate(['name' => 'employee', 'guard_name' => 'web']);
        $employee->syncPermissions([
            'erp.products.view',
            'erp.categories.view',
            'erp.customers.view',
            'erp.suppliers.view',
            'erp.raw-materials.view',
            'erp.raw-material-operations.view',
            'erp.inventory.view',
            'erp.operations.view',
        ]);

        User::query()->whereIn('role', ['super_admin', 'admin', 'company_owner', 'manager', 'employee', 'accountant', 'sales'])->chunk(100, function ($users) {
            foreach ($users as $user) {
                if ($user->role) {
                    $user->syncRoles([$user->role]);
                }
            }
        });
    }
}
