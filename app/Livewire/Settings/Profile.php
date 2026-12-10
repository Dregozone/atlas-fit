<?php

namespace App\Livewire\Settings;

use App\Concerns\ProfileValidationRules;
use App\Services\UserClock;
use App\Services\WeightUnit;
use DateTimeZone;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Profile settings')]
class Profile extends Component
{
    use ProfileValidationRules;

    public string $name = '';

    public string $email = '';

    public string $username = '';

    public string $fitnessGoal = '';

    /**
     * Body weight in the user's chosen unit (lbs unless they chose kg). Stored in lbs.
     */
    public ?float $bodyWeightLbs = null;

    public string $weightUnit = WeightUnit::LBS;

    public string $timezone = UserClock::DEFAULT_TIMEZONE;

    /**
     * Mount the component.
     */
    public function mount(): void
    {
        $user = Auth::user();
        $this->name = $user->name;
        $this->email = $user->email;
        $this->username = $user->username ?? '';
        $this->fitnessGoal = $user->fitness_goal ?? '';
        $this->weightUnit = $user->weightUnit()->unit;
        $this->bodyWeightLbs = $user->body_weight_lbs ? $user->weightUnit()->fromLbs($user->body_weight_lbs) : null;
        $this->timezone = $user->timezone ?? UserClock::DEFAULT_TIMEZONE;
    }

    /**
     * Keeps the body weight shown the same weight when the user switches unit.
     */
    public function updatedWeightUnit(string $newUnit): void
    {
        if (! in_array($newUnit, WeightUnit::UNITS, true) || $this->bodyWeightLbs === null || ! is_numeric($this->bodyWeightLbs)) {
            return;
        }

        $previousUnit = $newUnit === WeightUnit::KG ? WeightUnit::LBS : WeightUnit::KG;
        $lbs = (new WeightUnit($previousUnit))->toLbs((float) $this->bodyWeightLbs);

        $this->bodyWeightLbs = (new WeightUnit($newUnit))->fromLbs($lbs);
    }

    /**
     * Update the profile information for the currently authenticated user.
     */
    public function updateProfileInformation(): void
    {
        $user = Auth::user();

        $validated = $this->validate(array_merge(
            $this->profileRules($user->id),
            [
                'username' => ['nullable', 'string', 'max:50'],
                'fitnessGoal' => ['nullable', 'string', 'in:Bulking,Maintaining,Cutting'],
                'weightUnit' => ['required', Rule::in(WeightUnit::UNITS)],
                'bodyWeightLbs' => ['nullable', 'numeric', 'min:'.$this->unit()->fromLbs(50), 'max:'.$this->unit()->fromLbs(1000)],
                'timezone' => ['required', 'string', Rule::in(DateTimeZone::listIdentifiers())],
            ]
        ));

        $unit = new WeightUnit($validated['weightUnit']);

        $user->fill([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'username' => $validated['username'] ?? null,
            'fitness_goal' => $validated['fitnessGoal'] ?? null,
            'weight_unit' => $unit->unit,
            'body_weight_lbs' => isset($validated['bodyWeightLbs']) ? $unit->toLbs((float) $validated['bodyWeightLbs']) : null,
            'timezone' => $validated['timezone'],
        ]);

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();

        $this->dispatch('profile-updated', name: $user->name);
    }

    /**
     * Send an email verification notification to the current user.
     */
    public function resendVerificationNotification(): void
    {
        $user = Auth::user();

        if ($user->hasVerifiedEmail()) {
            $this->redirectIntended(default: route('dashboard', absolute: false));

            return;
        }

        $user->sendEmailVerificationNotification();

        Session::flash('status', 'verification-link-sent');
    }

    private function unit(): WeightUnit
    {
        return new WeightUnit($this->weightUnit);
    }

    #[Computed]
    public function hasUnverifiedEmail(): bool
    {
        return Auth::user() instanceof MustVerifyEmail && ! Auth::user()->hasVerifiedEmail();
    }

    #[Computed]
    public function showDeleteUser(): bool
    {
        return ! Auth::user() instanceof MustVerifyEmail
            || (Auth::user() instanceof MustVerifyEmail && Auth::user()->hasVerifiedEmail());
    }
}
