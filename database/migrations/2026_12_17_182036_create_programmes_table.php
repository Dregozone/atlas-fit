<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The tables that make up a programme: its weekdays, sessions, exercises and rotation.
     *
     * @var list<string>
     */
    private const PROGRAMME_TABLES = ['days', 'workout_sessions', 'workouts', 'rotations'];

    /**
     * Run the migrations: everything that exists becomes the default "Atlas Classic" programme, and
     * users without a programme keep following it.
     */
    public function up(): void
    {
        Schema::create('programmes', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->string('level', 30);
            $table->unsignedTinyInteger('days_per_week');
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });

        $defaultId = DB::table('programmes')->insertGetId([
            'name' => 'Atlas Classic',
            'slug' => 'atlas-classic',
            'description' => 'The original Atlas Fit split: three sessions a week pairing two muscle groups each, through a heavy, volume and contraction rotation.',
            'level' => 'Intermediate',
            'days_per_week' => 3,
            'is_default' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach (self::PROGRAMME_TABLES as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->foreignId('programme_id')->nullable()->after('id')->constrained()->cascadeOnDelete();
            });

            DB::table($tableName)->update(['programme_id' => $defaultId]);
        }

        // A weekday, and a session key, is unique within its programme rather than overall.
        Schema::table('days', function (Blueprint $table) {
            $table->dropUnique(['day']);
            $table->unique(['programme_id', 'day']);
        });

        Schema::table('workout_sessions', function (Blueprint $table) {
            $table->dropUnique(['session']);
            $table->unique(['programme_id', 'session']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('programme_id')->nullable()->after('fitness_goal')->constrained()->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations. Rows of other programmes are removed so the old unique keys hold.
     */
    public function down(): void
    {
        $defaultId = DB::table('programmes')->where('is_default', true)->value('id');

        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('programme_id');
        });

        foreach (self::PROGRAMME_TABLES as $tableName) {
            DB::table($tableName)->where('programme_id', '!=', $defaultId)->delete();
        }

        Schema::table('workout_sessions', function (Blueprint $table) {
            $table->dropUnique(['programme_id', 'session']);
            $table->unique('session');
        });

        Schema::table('days', function (Blueprint $table) {
            $table->dropUnique(['programme_id', 'day']);
            $table->unique('day');
        });

        foreach (self::PROGRAMME_TABLES as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropConstrainedForeignId('programme_id');
            });
        }

        Schema::dropIfExists('programmes');
    }
};
