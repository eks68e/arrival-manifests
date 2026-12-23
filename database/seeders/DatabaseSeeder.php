<?php

namespace Database\Seeders;

use App\Models\Group;
use App\Models\Office;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /** Load offices and groups from the operations team's trusted file. */
    public function run(): void
    {
        $file = fopen(base_path('data/groups.csv'), 'r');
        $header = fgetcsv($file, escape: '');

        while (($line = fgetcsv($file, escape: '')) !== false) {
            if ($line === [null]) {
                continue;
            }

            $row = array_combine($header, $line);
            $office = Office::updateOrCreate(['code' => $row['office_code']], ['name' => $row['office_name']]);
            $office->number ??= Office::max('number') + 1;
            $office->save();

            Group::updateOrCreate(['code' => $row['group_code']], [
                'office_id' => $office->id,
                'capacity' => (int) $row['capacity'],
                'flight_no' => $row['flight_no'],
                'arrives_at_makkah' => $row['arrival_makkah_time'].':00',
                'airport' => $row['airport'],
            ]);
        }

        fclose($file);

        $this->call(DemoUserSeeder::class);
    }
}
