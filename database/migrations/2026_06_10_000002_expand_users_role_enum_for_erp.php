<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->addColumnIfMissing('phone', fn (Blueprint $table) => $table->string('phone')->nullable()->after('email'));
        $this->addColumnIfMissing('whatsapp_number', fn (Blueprint $table) => $table->string('whatsapp_number')->nullable()->after('phone'));
        $this->addColumnIfMissing('doctor_id', fn (Blueprint $table) => $table->unsignedBigInteger('doctor_id')->nullable()->index()->after('password'));
        $this->addColumnIfMissing('parent_doctor_id', fn (Blueprint $table) => $table->unsignedBigInteger('parent_doctor_id')->nullable()->index()->after('doctor_id'));
        $this->addColumnIfMissing('subscription_start', fn (Blueprint $table) => $table->date('subscription_start')->nullable()->after('parent_doctor_id'));
        $this->addColumnIfMissing('subscription_end', fn (Blueprint $table) => $table->date('subscription_end')->nullable()->after('subscription_start'));
        $this->addColumnIfMissing('is_active', fn (Blueprint $table) => $table->boolean('is_active')->default(true)->after('subscription_end'));
        $this->addColumnIfMissing('subscription_plan', fn (Blueprint $table) => $table->string('subscription_plan')->nullable()->after('is_active'));
        $this->addColumnIfMissing('subscription_amount', fn (Blueprint $table) => $table->decimal('subscription_amount', 12, 2)->nullable()->after('subscription_plan'));
        $this->addColumnIfMissing('notes', fn (Blueprint $table) => $table->text('notes')->nullable()->after('subscription_amount'));
        $this->addColumnIfMissing('max_sub_doctors', fn (Blueprint $table) => $table->unsignedInteger('max_sub_doctors')->nullable()->after('notes'));

        if (!Schema::hasColumn('users', 'role')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('role')->default('employee')->after('email');
            });

            return;
        }

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE users MODIFY role ENUM('admin','doctor','assistant','client','sub-doctor','manager','employee','accountant','sales') NOT NULL DEFAULT 'employee'");
        }
    }

    public function down(): void
    {
        if (!Schema::hasColumn('users', 'role')) {
            return;
        }

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE users MODIFY role ENUM('admin','doctor','assistant','client','sub-doctor') NOT NULL DEFAULT 'client'");
        }
    }

    private function addColumnIfMissing(string $column, \Closure $definition): void
    {
        if (Schema::hasColumn('users', $column)) {
            return;
        }

        Schema::table('users', function (Blueprint $table) use ($definition) {
            $definition($table);
        });
    }
};
