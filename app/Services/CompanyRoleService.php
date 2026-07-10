<?php

namespace App\Services;

use App\Models\Company;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class CompanyRoleService
{
    public function provision(Company $company): void
    {
        $roles = [
            'Manager' => Permission::pluck('name')->all(),
            'Sales' => [
                'erp.products.view',
                'erp.customers.view',
                'erp.customers.create',
                'erp.customers.edit',
                'erp.invoices.view',
                'erp.invoices.create',
                'erp.invoices.edit',
                'erp.invoice-payments.view',
                'erp.invoice-payments.create',
                'erp.reports.view',
            ],
            'Accountant' => [
                'erp.customers.view',
                'erp.invoices.view',
                'erp.invoices.create',
                'erp.invoices.edit',
                'erp.invoice-payments.view',
                'erp.invoice-payments.create',
                'erp.invoice-payments.delete',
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
            ],
            'Store Keeper' => [
                'erp.categories.view',
                'erp.products.view',
                'erp.products.create',
                'erp.products.edit',
                'erp.inventory.view',
                'erp.inventory.create',
                'erp.inventory.edit',
                'erp.operations.view',
            ],
            'HR' => [
                'erp.employees.view',
                'erp.employees.create',
                'erp.employees.edit',
                'erp.employee-adjustments.view',
                'erp.employee-adjustments.create',
                'erp.employee-adjustments.edit',
                'erp.salaries.view',
                'erp.salaries.create',
                'erp.salaries.edit',
            ],
        ];

        foreach ($roles as $name => $permissions) {
            $role = Role::query()
                ->where('company_id', $company->id)
                ->where('name', $name)
                ->where('guard_name', 'web')
                ->first();

            if (!$role) {
                $role = new Role(['name' => $name, 'guard_name' => 'web']);
                $role->setAttribute('company_id', $company->id);
                $role->save();
            }

            $role->syncPermissions($permissions);
        }
    }
}
