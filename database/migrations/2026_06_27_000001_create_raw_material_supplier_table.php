<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('raw_material_supplier')) {
            return;
        }

        Schema::create('raw_material_supplier', function (Blueprint $table) {
            $table->id();
            $table->foreignId('raw_material_id')->constrained()->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['raw_material_id', 'supplier_id'], 'rm_supplier_unique');
            $table->index('supplier_id', 'rm_supplier_supplier_idx');
        });

        DB::table('raw_materials')
            ->whereNotNull('supplier_id')
            ->orderBy('id')
            ->select(['id', 'supplier_id'])
            ->chunk(500, function ($materials) {
                $now = now();
                $rows = [];

                foreach ($materials as $material) {
                    $rows[] = [
                        'raw_material_id' => $material->id,
                        'supplier_id' => $material->supplier_id,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }

                if ($rows) {
                    DB::table('raw_material_supplier')->insertOrIgnore($rows);
                }
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('raw_material_supplier');
    }
};
