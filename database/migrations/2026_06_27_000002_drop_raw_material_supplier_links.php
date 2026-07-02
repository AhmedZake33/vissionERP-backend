<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('supplier_raw_material');
        Schema::dropIfExists('raw_material_supplier');
    }

    public function down(): void
    {
        // Intentionally left blank. Raw materials and suppliers are independent modules.
    }
};