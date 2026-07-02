<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('raw_material_purchase_invoices')) {
            Schema::create('raw_material_purchase_invoices', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained()->cascadeOnDelete();
                $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
                $table->string('invoice_number');
                $table->date('invoice_date');
                $table->date('due_date')->nullable();
                $table->decimal('subtotal', 12, 2)->default(0);
                $table->decimal('discount_total', 12, 2)->default(0);
                $table->decimal('tax_total', 12, 2)->default(0);
                $table->decimal('total', 12, 2)->default(0);
                $table->decimal('paid_amount', 12, 2)->default(0);
                $table->decimal('remaining_amount', 12, 2)->default(0);
                $table->enum('status', ['paid', 'unpaid', 'partially_paid'])->default('unpaid');
                $table->text('notes')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->unique(['company_id', 'invoice_number'], 'rmp_inv_company_number_unique');
                $table->index(['company_id', 'invoice_date', 'status'], 'rmp_inv_company_date_status_idx');
            });
        }

        if (!Schema::hasTable('raw_material_purchase_items')) {
            Schema::create('raw_material_purchase_items', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('raw_material_purchase_invoice_id');
                $table->foreignId('raw_material_id')->constrained()->restrictOnDelete();
                $table->string('material_name');
                $table->string('code');
                $table->string('unit')->nullable();
                $table->decimal('quantity', 12, 3);
                $table->decimal('unit_cost', 12, 2);
                $table->decimal('discount', 12, 2)->default(0);
                $table->decimal('tax', 12, 2)->default(0);
                $table->decimal('total', 12, 2);

                $table->foreign('raw_material_purchase_invoice_id', 'rmp_item_invoice_fk')
                    ->references('id')
                    ->on('raw_material_purchase_invoices')
                    ->cascadeOnDelete();
            });
        }

        if (!Schema::hasTable('raw_material_purchase_payments')) {
            Schema::create('raw_material_purchase_payments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained()->cascadeOnDelete();
                $table->unsignedBigInteger('raw_material_purchase_invoice_id');
                $table->decimal('amount', 12, 2);
                $table->enum('payment_method', ['cash', 'instapay', 'bank_transfer', 'cheque']);
                $table->date('payment_date');
                $table->string('reference_number')->nullable();
                $table->text('notes')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->foreign('raw_material_purchase_invoice_id', 'rmp_pay_invoice_fk')
                    ->references('id')
                    ->on('raw_material_purchase_invoices')
                    ->cascadeOnDelete();
                $table->index(['company_id', 'payment_date', 'payment_method'], 'rmp_pay_company_date_method_idx');
            });
        }

        if (!Schema::hasTable('raw_material_movements')) {
            Schema::create('raw_material_movements', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained()->cascadeOnDelete();
                $table->foreignId('raw_material_id')->constrained()->cascadeOnDelete();
                $table->enum('type', ['in', 'out', 'adjustment']);
                $table->decimal('quantity', 12, 3);
                $table->decimal('stock_before', 12, 3);
                $table->decimal('stock_after', 12, 3);
                $table->string('reference_type')->nullable();
                $table->unsignedBigInteger('reference_id')->nullable();
                $table->text('notes')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['company_id', 'type', 'created_at'], 'rm_move_company_type_date_idx');
                $table->index(['reference_type', 'reference_id'], 'rm_move_reference_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('raw_material_movements');
        Schema::dropIfExists('raw_material_purchase_payments');
        Schema::dropIfExists('raw_material_purchase_items');
        Schema::dropIfExists('raw_material_purchase_invoices');
    }
};
