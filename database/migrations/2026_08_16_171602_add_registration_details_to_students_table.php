<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->boolean('is_adult')->default(false)->after('status');
            $table->date('registration_date')->nullable()->after('is_adult');
            $table->json('docs_submitted')->nullable()->after('registration_date');
        });
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->dropColumn(['is_adult', 'registration_date', 'docs_submitted']);
        });
    }
};