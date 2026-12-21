<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Services\WeightUnit;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['name', 'username', 'email', 'password', 'body_weight_lbs', 'fitness_goal', 'sex', 'height_cm', 'birth_date', 'activity_level', 'rest_day_targets', 'programme_id', 'weight_unit', 'timezone', 'programme_started_on', 'onboarded_at', 'is_admin'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable, TwoFactorAuthenticatable;

    /**
     * Remove the user's rows from tables that have no cascading foreign key to users.
     * Every other user-owned table (workouts, food diary, weigh-ins, goals, schedule changes,
     * training maxes and logins) is removed by its cascadeOnDelete foreign key.
     */
    protected static function booted(): void
    {
        static::deleting(function (User $user): void {
            $user->tokens()->delete();
            DB::table('sessions')->where('user_id', $user->id)->delete();
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_active_at' => 'datetime',
            'programme_started_on' => 'date',
            'birth_date' => 'date',
            'height_cm' => 'integer',
            'rest_day_targets' => 'boolean',
            'onboarded_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /**
     * The unit the user sees and enters weights in (weights are stored in lbs).
     */
    public function weightUnit(): WeightUnit
    {
        return WeightUnit::for($this);
    }

    /**
     * Whether the user has finished (or skipped) the onboarding wizard.
     */
    public function hasOnboarded(): bool
    {
        return $this->onboarded_at !== null;
    }

    /**
     * Get the user's initials
     */
    public function initials(): string
    {
        return Str::of($this->name)
            ->explode(' ')
            ->take(2)
            ->map(fn ($word) => Str::substr($word, 0, 1))
            ->implode('');
    }

    public function completedWorkouts()
    {
        return $this->hasMany(CompletedWorkout::class);
    }

    public function consumeds()
    {
        return $this->hasMany(Consumed::class);
    }

    /**
     * Foods the user has starred to keep at the top of the catalogue.
     */
    public function favouriteMealItems(): BelongsToMany
    {
        return $this->belongsToMany(MealItem::class, 'favourite_meal_items')->withTimestamps();
    }

    /**
     * Meals the user has saved to log again in one tap.
     */
    public function savedMeals(): HasMany
    {
        return $this->hasMany(SavedMeal::class);
    }

    /**
     * Foods the user added for themselves.
     */
    public function mealItems(): HasMany
    {
        return $this->hasMany(MealItem::class);
    }

    public function bodyWeights()
    {
        return $this->hasMany(BodyWeight::class);
    }

    public function bodyWeightGoal()
    {
        return $this->hasOne(BodyWeightGoal::class);
    }

    /**
     * Programme exercises the user has switched off (for example, ones needing gym equipment they don't have).
     */
    public function excludedWorkouts(): BelongsToMany
    {
        return $this->belongsToMany(Workout::class, 'excluded_workouts')->withTimestamps();
    }

    /**
     * The user's one-rep maxes, one per exercise.
     */
    public function trainingMaxes(): HasMany
    {
        return $this->hasMany(TrainingMax::class);
    }

    /**
     * Programme exercises the user has swapped for another exercise from the same muscle group.
     */
    public function workoutSubstitutions(): HasMany
    {
        return $this->hasMany(UserWorkoutSubstitution::class);
    }

    /**
     * The programme the user has chosen; null means the default programme.
     */
    public function programme(): BelongsTo
    {
        return $this->belongsTo(Programme::class);
    }

    /**
     * Weekdays where the user trains a different session, or rests, instead of following the programme.
     */
    public function scheduleDays(): HasMany
    {
        return $this->hasMany(UserDay::class);
    }
}
