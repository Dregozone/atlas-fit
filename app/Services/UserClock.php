<?php

namespace App\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Dates and times as one user sees them, in their own timezone. Timestamps stay stored in UTC;
 * this turns "today" for the user into the UTC range to query.
 */
class UserClock
{
    public const DEFAULT_TIMEZONE = 'Europe/London';

    public function __construct(public User $user) {}

    public function timezone(): string
    {
        return $this->user->timezone ?: self::DEFAULT_TIMEZONE;
    }

    /**
     * The current moment in the user's timezone.
     */
    public function now(): CarbonImmutable
    {
        return CarbonImmutable::now($this->timezone());
    }

    /**
     * Midnight at the start of the user's current day, in their timezone.
     */
    public function today(): CarbonImmutable
    {
        return $this->now()->startOfDay();
    }

    /**
     * The given moment (for example a stored UTC timestamp) in the user's timezone.
     */
    public function local(CarbonInterface $moment): CarbonImmutable
    {
        return CarbonImmutable::instance($moment)->setTimezone($this->timezone());
    }

    /**
     * The UTC start (inclusive) and end (exclusive) of the user's local calendar day for the given date.
     *
     * @return array{0: string, 1: string}
     */
    public function utcBoundsFor(CarbonInterface $localDate): array
    {
        $start = CarbonImmutable::parse($localDate->toDateString(), $this->timezone())->startOfDay();

        return [
            $start->utc()->toDateTimeString(),
            $start->addDay()->utc()->toDateTimeString(),
        ];
    }
}
