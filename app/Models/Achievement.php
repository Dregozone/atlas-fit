<?php

namespace App\Models;

use Database\Factories\AchievementFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A goal a user unlocks by reaching `satisfied_by_amount` of what its type measures. For lift_max,
 * `satisfied_by_item` is the equipment; for the other types it names what is counted.
 */
#[Fillable(['type', 'name', 'img', 'details', 'satisfied_by_item', 'satisfied_by_amount'])]
class Achievement extends Model
{
    /** @use HasFactory<AchievementFactory> */
    use HasFactory;

    /** The heaviest weight logged on a lift (satisfied_by_item is the equipment). */
    public const TYPE_LIFT_MAX = 'lift_max';

    /** The number of distinct days with a logged workout. */
    public const TYPE_WORKOUT_COUNT = 'workout_count';

    /** Consecutive weeks with at least 3 training days. */
    public const TYPE_STREAK_WEEKS = 'streak_weeks';

    /** Weigh-ins and body weight goals (satisfied_by_item: first_weigh_in, milestone_goal or end_goal). */
    public const TYPE_WEIGHT_GOAL = 'weight_goal';
}
