<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(OfficialAreaSeeder::class);

        DB::table('categories')->insertOrIgnore([
            ['slug' => 'dien', 'name' => 'Sửa điện', 'kind' => 'repair', 'active' => true],
            ['slug' => 'nuoc', 'name' => 'Sửa nước', 'kind' => 'repair', 'active' => true],
            ['slug' => 'cua-khoa', 'name' => 'Cửa và khóa', 'kind' => 'repair', 'active' => false],
            ['slug' => 'dieu-hoa', 'name' => 'Điều hòa', 'kind' => 'repair', 'active' => false],
            ['slug' => 'lap-dat-dien-nuoc', 'name' => 'Lắp đặt điện nước', 'kind' => 'installation', 'active' => false],
            ['slug' => 'lap-dat-thiet-bi', 'name' => 'Lắp đặt thiết bị', 'kind' => 'installation', 'active' => false],
            ['slug' => 'son-va-cai-tao-nho', 'name' => 'Sơn và cải tạo nhỏ', 'kind' => 'renovation', 'active' => false],
        ]);
    }
}
