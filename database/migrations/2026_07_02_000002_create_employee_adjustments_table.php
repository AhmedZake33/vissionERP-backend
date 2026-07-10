<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->enum('type', ['bonus', 'deduction']);
            $table->string('title');
            $table->decimal('amount', 12, 2);
            $table->date('adjustment_date');
            $table->boolean('applied_to_salary')->default(false);
            $table->foreignId('salary_id')->nullable()->constrained()->nullOnDelete();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'employee_id', 'adjustment_date'], 'emp_adj_company_employee_date_idx');
            $table->index(['company_id', 'type', 'applied_to_salary'], 'emp_adj_company_type_applied_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_adjustments');
    }
};
