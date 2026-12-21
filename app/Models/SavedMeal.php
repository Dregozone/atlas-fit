<?php

namespace App\Models;

use Database\Factories\SavedMealFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A named set of foods and servings a user logs together in one tap, such as "Usual breakfast".
 */
#[Fillable(['user_id', 'name'])]
class SavedMeal extends Model
{
    /** @use HasFactory<SavedMealFactory> */
    use HasFactory;

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The foods in the meal, each with its servings in `pivot->quantity`.
     */
    public function mealItems(): BelongsToMany
    {
        return $this->belongsToMany(MealItem::class, 'saved_meal_items')
            ->withPivot('quantity')
            ->withTimestamps();
    }
}
