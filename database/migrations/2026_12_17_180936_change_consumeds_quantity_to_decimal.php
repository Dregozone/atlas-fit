<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations: servings can be fractions, such as half a portion.
     */
    public function up(): void
    {
        Schema::table('consumeds', function (Blueprint $table) {
            $table->decimal('quantity', 6, 2)->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('consumeds', function (Blueprint $table) {
            $table->unsignedInteger('quantity')->change();
        });
    }
};
