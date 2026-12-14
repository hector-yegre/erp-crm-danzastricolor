<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('academic_levels', function (Blueprint $table) {
            //$
            $table->unsignedInteger('hierarchy')
                ->nullable()
                ->after('description') // Ubica la columna después de 'description'
                ->comment('Orden jerárquico del nivel académico');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('academic_levels', function (Blueprint $table) {
            //
            $table->dropColumn('hierarchy');
        });
    }
};
