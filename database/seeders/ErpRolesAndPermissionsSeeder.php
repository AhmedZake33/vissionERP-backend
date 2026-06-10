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
            'invoices',
            'inventory',
            'employees',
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

        $admin = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $admin->givePermissionTo($permissions);

        $manager = Role::firstOrCreate(['name' => 'manager', 'guard_name' => 'web']);
        $manager->syncPermissions($permissions);

        $accountant = Role::firstOrCreate(['name' => 'accountant', 'guard_name' => 'web']);
        $accountant->syncPermissions([
            'erp.customers.view',
            'erp.invoices.view',
            'erp.invoices.create',
            'erp.invoices.edit',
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
            'erp.reports.view',
        ]);

        $employee = Role::firstOrCreate(['name' => 'employee', 'guard_name' => 'web']);
        $employee->syncPermissions([
            'erp.products.view',
            'erp.categories.view',
            'erp.customers.view',
            'erp.inventory.view',
        ]);

        User::query()->whereIn('role', ['admin', 'manager', 'employee', 'accountant', 'sales'])->chunk(100, function ($users) {
            foreach ($users as $user) {
                if ($user->role) {
                    $user->syncRoles([$user->role]);
                }
            }
        });
    }
}
