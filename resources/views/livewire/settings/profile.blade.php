<section class="w-full">
    @include('partials.settings-heading')

    <flux:heading class="sr-only">{{ __('Profile settings') }}</flux:heading>

    <x-settings.layout :heading="__('Profile')" :subheading="__('Update your name, email, and fitness profile')">
        <form wire:submit="updateProfileInformation" class="my-6 w-full space-y-6">
            <flux:input wire:model="name" :label="__('Name')" type="text" required autofocus autocomplete="name" />

            <flux:input wire:model="username" :label="__('Username')" type="text" autocomplete="username" placeholder="Optional" />

            <div>
                <flux:input wire:model="email" :label="__('Email')" type="email" required autocomplete="email" />

                @if ($this->hasUnverifiedEmail)
                    <div>
                        <flux:text class="mt-4">
                            {{ __('Your email address is unverified.') }}

                            <flux:link class="text-sm cursor-pointer" wire:click.prevent="resendVerificationNotification">
                                {{ __('Click here to re-send the verification email.') }}
                            </flux:link>
                        </flux:text>

                        @if (session('status') === 'verification-link-sent')
                            <flux:text class="mt-2 font-medium !dark:text-green-400 !text-green-600">
                                {{ __('A new verification link has been sent to your email address.') }}
                            </flux:text>
                        @endif
                    </div>
                @endif
            </div>

            <flux:separator />

            <flux:heading size="sm">Fitness Profile</flux:heading>
            <flux:text class="text-sm text-zinc-500 -mt-4">Used to calculate personalised macro targets on the Nutrition and Dashboard pages.</flux:text>

            <flux:field>
                <flux:label>Fitness Goal</flux:label>
                <flux:select wire:model="fitnessGoal" placeholder="Select a goal...">
                    <flux:select.option value="">— Not set —</flux:select.option>
                    <flux:select.option value="Bulking">Bulking (calorie surplus)</flux:select.option>
                    <flux:select.option value="Maintaining">Maintaining</flux:select.option>
                    <flux:select.option value="Cutting">Cutting (calorie deficit)</flux:select.option>
                </flux:select>
                <flux:error name="fitnessGoal" />
            </flux:field>

            <flux:radio.group wire:model.live="weightUnit" :label="__('Weight unit')" variant="segmented">
                <flux:radio value="lbs" label="lbs" />
                <flux:radio value="kg" label="kg" />
            </flux:radio.group>

            <flux:field>
                <flux:label>Starting Body Weight ({{ $weightUnit === 'kg' ? 'kg' : 'lbs' }})</flux:label>
                <flux:input wire:model="bodyWeightLbs" type="number" step="0.1" :placeholder="$weightUnit === 'kg' ? 'e.g. 84' : 'e.g. 185'" />
                <flux:description>Used with your fitness goal to calculate protein, carb, and fat targets until you log weigh-ins. After that, your targets follow the 7-day average of your weigh-ins.</flux:description>
                <flux:error name="bodyWeightLbs" />
            </flux:field>

            <div class="space-y-4 rounded-xl border border-zinc-200 p-4 dark:border-white/10" id="detailed-profile">
                <div>
                    <flux:heading size="sm">Detailed profile (optional)</flux:heading>
                    <flux:text class="text-sm">Fill in all four to base your targets on your energy needs (the Mifflin-St Jeor formula) instead of body weight alone. Cutting is then a 20% deficit and bulking a 10% surplus.</flux:text>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <flux:field>
                        <flux:label>Sex</flux:label>
                        <flux:select wire:model="sex">
                            <flux:select.option value="">— Not set —</flux:select.option>
                            <flux:select.option value="male">Male</flux:select.option>
                            <flux:select.option value="female">Female</flux:select.option>
                        </flux:select>
                        <flux:error name="sex" />
                    </flux:field>

                    <flux:field>
                        <flux:label>Height (cm)</flux:label>
                        <flux:input wire:model="heightCm" type="number" step="1" min="100" max="250" inputmode="numeric" placeholder="e.g. 178" />
                        <flux:error name="heightCm" />
                    </flux:field>

                    <flux:field>
                        <flux:label>Date of birth</flux:label>
                        <flux:input wire:model="birthDate" type="date" />
                        <flux:error name="birthDate" />
                    </flux:field>

                    <flux:field>
                        <flux:label>Activity level</flux:label>
                        <flux:select wire:model="activityLevel">
                            <flux:select.option value="">— Not set —</flux:select.option>
                            <flux:select.option value="sedentary">Sedentary (desk job, little exercise)</flux:select.option>
                            <flux:select.option value="light">Light (exercise 1–3 days a week)</flux:select.option>
                            <flux:select.option value="moderate">Moderate (exercise 3–5 days a week)</flux:select.option>
                            <flux:select.option value="very">Very active (hard exercise 6–7 days a week)</flux:select.option>
                            <flux:select.option value="extra">Extra active (physical job plus training)</flux:select.option>
                        </flux:select>
                        <flux:error name="activityLevel" />
                    </flux:field>
                </div>

                <flux:switch wire:model="restDayTargets" label="Lower carbs on rest days" description="On rest days in your schedule, carbs drop by 15% and calories follow." />
            </div>

            <flux:field>
                <flux:label>Timezone</flux:label>
                <flux:select wire:model="timezone" variant="listbox" searchable placeholder="Europe/London">
                    @foreach (\DateTimeZone::listIdentifiers() as $identifier)
                        <flux:select.option value="{{ $identifier }}">{{ str_replace('_', ' ', $identifier) }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:description>Decides when your day starts: today's workout, food diary and weigh-in days.</flux:description>
                <flux:error name="timezone" />
            </flux:field>

            <div class="flex items-center gap-4">
                <div class="flex items-center justify-end">
                    <flux:button variant="primary" type="submit" class="w-full">{{ __('Save') }}</flux:button>
                </div>

                <x-action-message class="me-3" on="profile-updated">
                    {{ __('Saved.') }}
                </x-action-message>
            </div>
        </form>

        <section class="mt-10 space-y-6">
            <div class="relative mb-5">
                <flux:heading>{{ __('Your data') }}</flux:heading>
                <flux:subheading>{{ __('Download a copy of everything Atlas Fit stores about you: your profile, workouts (including deleted ones), food diary, weigh-ins, goals, schedule changes, training maxes and logins. You get a ZIP with a CSV per table and a data.json.') }}</flux:subheading>
            </div>

            <flux:button :href="route('settings.export')" icon="arrow-down-tray" data-test="download-my-data">
                {{ __('Download my data') }}
            </flux:button>
        </section>

        @if ($this->showDeleteUser)
            <livewire:settings.delete-user-form />
        @endif
    </x-settings.layout>
</section>
