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
        Schema::create('saved_meals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('saved_meal_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('saved_meal_id')->constrained()->cascadeOnDelete();
            $table->foreignId('meal_item_id')->constrained()->cascadeOnDelete();
            $table->decimal('quantity', 6, 2);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('saved_meal_items');
        Schema::dropIfExists('saved_meals');
    }
};
