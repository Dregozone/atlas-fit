<?php

use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('timezone')->nullable()->after('fitness_goal');
            $table->date('programme_started_on')->nullable()->after('timezone');
        });

        // Existing users start their programme on the Monday of the week they signed up.
        DB::table('users')
            ->whereNull('programme_started_on')
            ->orderBy('id')
            ->select(['id', 'created_at'])
            ->chunkById(500, function ($users) {
                foreach ($users as $user) {
                    $signedUpAt = $user->created_at
                        ? CarbonImmutable::parse($user->created_at, 'UTC')->setTimezone('Europe/London')
                        : CarbonImmutable::now('Europe/London');

                    DB::table('users')
                        ->where('id', $user->id)
                        ->update(['programme_started_on' => $signedUpAt->startOfWeek()->toDateString()]);
                }
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['timezone', 'programme_started_on']);
        });
    }
};
