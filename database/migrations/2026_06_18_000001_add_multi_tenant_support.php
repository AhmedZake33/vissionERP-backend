<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private array $tenantTables = [
        'product_categories',
        'products',
        'customers',
        'invoices',
        'invoice_items',
        'stock_movements',
        'employees',
        'salaries',
    ];

    public function up(): void
    {
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('company_name')->unique();
            $table->enum('company_type', ['factory', 'company'])->default('company');
            $table->string('owner_name');
            $table->string('owner_email')->unique();
            $table->string('owner_phone')->nullable();
            $table->text('address')->nullable();
            $table->string('subscription_plan')->default('starter');
            $table->unsignedInteger('max_users')->default(5);
            $table->unsignedInteger('max_products')->default(100);
            $table->unsignedInteger('max_branches')->default(1);
            $table->enum('status', ['active', 'suspended', 'inactive'])->default('active');
            $table->timestamp('subscription_ends_at')->nullable();
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('company_id')->nullable()->after('id')->constrained()->nullOnDelete();
        });

        Schema::table('roles', function (Blueprint $table) {
            $table->dropUnique(['name', 'guard_name']);
            $table->foreignId('company_id')->nullable()->after('id')->constrained()->cascadeOnDelete();
            $table->unique(['company_id', 'name', 'guard_name']);
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE users MODIFY role VARCHAR(50) NOT NULL DEFAULT 'employee'");
        }

        foreach ($this->tenantTables as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->foreignId('company_id')->nullable()->after('id')->constrained()->cascadeOnDelete();
            });
        }

        $companyId = DB::table('companies')->insertGetId([
            'company_name' => 'VisionERP Demo Company',
            'company_type' => 'company',
            'owner_name' => 'Company Owner',
            'owner_email' => 'owner@visionerp.com',
            'subscription_plan' => 'enterprise',
            'max_users' => 100,
            'max_products' => 10000,
            'max_branches' => 20,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach ($this->tenantTables as $tableName) {
            DB::table($tableName)->whereNull('company_id')->update(['company_id' => $companyId]);
        }

        DB::table('users')
            ->where('role', '!=', 'admin')
            ->whereNull('company_id')
            ->update(['company_id' => $companyId]);
        DB::table('users')->where('role', 'admin')->update([
            'role' => 'super_admin',
            'company_id' => null,
        ]);

        DB::table('users')->updateOrInsert(
            ['email' => 'owner@visionerp.com'],
            [
                'company_id' => $companyId,
                'name' => 'Company Owner',
                'role' => 'company_owner',
                'password' => Hash::make('12345678'),
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );

        Schema::table('product_categories', function (Blueprint $table) {
            $table->dropUnique('product_categories_name_unique');
            $table->unique(['company_id', 'name']);
        });
        Schema::table('products', function (Blueprint $table) {
            $table->dropUnique('products_sku_unique');
            $table->unique(['company_id', 'sku']);
        });
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropUnique('invoices_invoice_number_unique');
            $table->unique(['company_id', 'invoice_number']);
        });
        Schema::table('employees', function (Blueprint $table) {
            $table->dropUnique('employees_email_unique');
            $table->unique(['company_id', 'email']);
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action');
            $table->string('auditable_type')->nullable();
            $table->unsignedBigInteger('auditable_id')->nullable();
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamps();
            $table->index(['company_id', 'created_at']);
            $table->index(['auditable_type', 'auditable_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');

        Schema::table('employees', function (Blueprint $table) {
            $table->dropUnique(['company_id', 'email']);
            $table->unique('email');
        });
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropUnique(['company_id', 'invoice_number']);
            $table->unique('invoice_number');
        });
        Schema::table('products', function (Blueprint $table) {
            $table->dropUnique(['company_id', 'sku']);
            $table->unique('sku');
        });
        Schema::table('product_categories', function (Blueprint $table) {
            $table->dropUnique(['company_id', 'name']);
            $table->unique('name');
        });

        foreach (array_reverse($this->tenantTables) as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropConstrainedForeignId('company_id');
            });
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('company_id');
        });

        Schema::table('roles', function (Blueprint $table) {
            $table->dropUnique(['company_id', 'name', 'guard_name']);
            $table->dropConstrainedForeignId('company_id');
            $table->unique(['name', 'guard_name']);
        });

        Schema::dropIfExists('companies');
    }
};
