<?php

namespace App\Models;

use Database\Factories\MealItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A food in the catalogue, with its macros per serving. Foods without an owner are shared with
 * everyone; a food with an owner is that user's own and only they see it.
 */
#[Fillable(['user_id', 'img', 'name', 'carbs', 'protein', 'fat', 'calories', 'is_active'])]
class MealItem extends Model
{
    /** @use HasFactory<MealItemFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function consumeds(): HasMany
    {
        return $this->hasMany(Consumed::class);
    }

    public function isShared(): bool
    {
        return $this->user_id === null;
    }

    public function isOwnedBy(User $user): bool
    {
        return $this->user_id !== null && (int) $this->user_id === (int) $user->id;
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Shared foods plus the user's own.
     *
     * @param  Builder<MealItem>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $query->where(fn (Builder $query) => $query->whereNull('meal_items.user_id')->orWhere('meal_items.user_id', $user->id));
    }
}
