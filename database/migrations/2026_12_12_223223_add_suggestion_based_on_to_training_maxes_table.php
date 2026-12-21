<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The logged workout an accepted progressive overload suggestion was based on, so the same
     * suggestion is not offered (and applied) twice.
     */
    public function up(): void
    {
        Schema::table('training_maxes', function (Blueprint $table) {
            $table->unsignedBigInteger('suggestion_based_on_id')->nullable()->after('source');
        });
    }

    public function down(): void
    {
        Schema::table('training_maxes', function (Blueprint $table) {
            $table->dropColumn('suggestion_based_on_id');
        });
    }
};
