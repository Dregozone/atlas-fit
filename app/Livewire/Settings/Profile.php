<?php

namespace App\Livewire\Settings;

use App\Concerns\ProfileValidationRules;
use App\Services\UserClock;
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

    public ?float $bodyWeightLbs = null;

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
        $this->bodyWeightLbs = $user->body_weight_lbs;
        $this->timezone = $user->timezone ?? UserClock::DEFAULT_TIMEZONE;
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
                'bodyWeightLbs' => ['nullable', 'numeric', 'min:50', 'max:1000'],
                'timezone' => ['required', 'string', Rule::in(DateTimeZone::listIdentifiers())],
            ]
        ));

        $user->fill([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'username' => $validated['username'] ?? null,
            'fitness_goal' => $validated['fitnessGoal'] ?? null,
            'body_weight_lbs' => $validated['bodyWeightLbs'] ?? null,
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
