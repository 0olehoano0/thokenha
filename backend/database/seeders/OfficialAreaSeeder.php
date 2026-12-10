<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class OfficialAreaSeeder extends Seeder
{
    public function run(): void
    {
        $dataset = json_decode(file_get_contents(database_path('data/vietnam-areas.json')), true, flags: JSON_THROW_ON_ERROR);

        DB::transaction(function () use ($dataset) {
            foreach ($dataset['provinces'] as $province) {
                DB::table('provinces')->upsert([
                    ['code' => $province['code'], 'name' => $province['name']],
                ], ['code'], ['name']);

                $areas = array_map(fn (array $area): array => [
                    'ward_code' => $area['code'],
                    'name' => $area['name'],
                    'province_code' => $province['code'],
                    'unit_type' => $area['type'],
                    'slug' => 'vn-'.$area['type'].'-'.$area['code'],
                    'active' => true,
                ], $province['areas']);

                foreach (array_chunk($areas, 100) as $batch) {
                    DB::table('areas')->upsert($batch, ['ward_code'], ['province_code', 'name', 'unit_type']);
                }
            }
        });
    }
}
