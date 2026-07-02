<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class SystemAdminSeeder extends Seeder
{
    public function run(): void
    {
        $email = env('SYSTEM_ADMIN_EMAIL', 'admin@visionerp.com');
        $password = env('SYSTEM_ADMIN_PASSWORD', '12345678');

        $user = User::updateOrCreate(
            ['email' => $email],
            [
                'name' => env('SYSTEM_ADMIN_NAME', 'System Administrator'),
                'password' => Hash::make($password),
                'role' => 'super_admin',
                'company_id' => null,
            ]
        );

        $role = \Spatie\Permission\Models\Role::firstOrCreate([
            'name' => 'super_admin',
            'guard_name' => 'web',
        ]);
        $role->syncPermissions(\Spatie\Permission\Models\Permission::all());
        $user->syncRoles([$role]);

        $this->command?->info("System admin created: {$user->email}");
    }
}
