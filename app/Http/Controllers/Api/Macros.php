<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\DailyIntake;
use App\Services\MacroTargets;
use App\Services\UserClock;
use Illuminate\Support\Arr;

class Macros extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(string $identifier, string $token)
    {
        // Check that both are present to enforce users that have opted out of API access to not have their data returned.
        if (empty($identifier) || empty($token)) {
            return response()->json([
                'message' => 'Missing identifier or token',
            ], 400)->header('Cache-Control', 'no-store');
        }

        // Check that a user exists with the provided identifier and token
        $user = User::query()
            ->where([
                ['api_identifier', $identifier],
                ['api_token', $token],
            ])
            ->first();
        if (! $user) {
            return response()->json([
                'message' => 'Invalid identifier or token',
            ], 401)->header('Cache-Control', 'no-store');
        }

        // Find consumed on the user's current local day
        $consumedToday = app(DailyIntake::class)
            ->totalsFor($user, (new UserClock($user))->today())
            ->getAttributes();

        // Find daily goals
        $targets = app(MacroTargets::class)->for($user);

        if (! $targets) {
            return response()->json([
                'message' => 'User body weight and fitness goal are required to calculate macros',
            ], 400)->header('Cache-Control', 'no-store');
        }

        $macroGoals = Arr::only($targets, ['carbs', 'protein', 'fat', 'calories']);

        return response()->json([
            'consumedToday' => $consumedToday,
            'macroGoals' => $macroGoals,
            'basedOn' => [
                'weight_lbs' => $targets['weight_lbs'],
                'source' => $targets['weight_source'],
            ],
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
            ],
            'unit' => $user->weightUnit()->unit,
        ])->header('Cache-Control', 'no-store');
    }
}
