<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private array $tables = [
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
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        foreach ($this->tables as $table) {
            DB::statement("ALTER TABLE {$table} MODIFY company_id BIGINT UNSIGNED NOT NULL");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        foreach ($this->tables as $table) {
            DB::statement("ALTER TABLE {$table} MODIFY company_id BIGINT UNSIGNED NULL");
        }
    }
};
