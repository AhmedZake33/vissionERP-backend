<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Services\CompanyRoleService;
use Illuminate\Database\Seeder;

class CompanyRolesSeeder extends Seeder
{
    public function run(CompanyRoleService $companyRoles): void
    {
        Company::query()->each(fn (Company $company) => $companyRoles->provision($company));
    }
}
