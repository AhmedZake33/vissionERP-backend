<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('supplier_raw_material')) {
            Schema::create('supplier_raw_material', function (Blueprint $table) {
                $table->id();
                $table->foreignId('supplier_id')->constrained()->cascadeOnDelete();
                $table->foreignId('raw_material_id')->constrained()->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['supplier_id', 'raw_material_id'], 'supplier_material_unique');
            });
        }

        if (Schema::hasColumn('raw_materials', 'supplier_id')) {
            DB::table('raw_materials')
                ->whereNotNull('supplier_id')
                ->orderBy('id')
                ->get(['id', 'supplier_id'])
                ->each(function ($material) {
                    DB::table('supplier_raw_material')->updateOrInsert(
                        [
                            'supplier_id' => $material->supplier_id,
                            'raw_material_id' => $material->id,
                        ],
                        [
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]
                    );
                });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_raw_material');
    }
};