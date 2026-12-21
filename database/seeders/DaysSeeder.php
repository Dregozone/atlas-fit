<?php

namespace Database\Seeders;

use App\Models\Day;
use App\Models\Programme;
use Illuminate\Database\Seeder;

class DaysSeeder extends Seeder
{
    public function run(): void
    {
        // Seeds the default programme only; other programmes are left alone.
        $programmeId = Programme::default()->id;
        Day::where('programme_id', $programmeId)->delete();

        Day::insert(array_map(fn (array $row): array => [...$row, 'programme_id' => $programmeId], [
            ['day' => 'Monday',    'session' => 'a',  'created_at' => now(), 'updated_at' => now()],
            ['day' => 'Tuesday',   'session' => null, 'created_at' => now(), 'updated_at' => now()],
            ['day' => 'Wednesday', 'session' => 'b',  'created_at' => now(), 'updated_at' => now()],
            ['day' => 'Thursday',  'session' => null, 'created_at' => now(), 'updated_at' => now()],
            ['day' => 'Friday',    'session' => 'c',  'created_at' => now(), 'updated_at' => now()],
            ['day' => 'Saturday',  'session' => null, 'created_at' => now(), 'updated_at' => now()],
            ['day' => 'Sunday',    'session' => null, 'created_at' => now(), 'updated_at' => now()],
        ]));
    }
}
