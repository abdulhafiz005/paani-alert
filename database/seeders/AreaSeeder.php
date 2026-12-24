<?php

namespace Database\Seeders;

use App\Models\Area;
use Illuminate\Database\Seeder;

class AreaSeeder extends Seeder
{
    /**
     * Seed the 12 Karachi areas with approximate centre coordinates.
     *
     * @var list<array{name: string, name_ur: string, lat: float, lng: float}>
     */
    public const array AREAS = [
        ['name' => 'Clifton', 'name_ur' => 'کلفٹن', 'lat' => 24.8138, 'lng' => 67.0300],
        ['name' => 'Defence (DHA)', 'name_ur' => 'ڈیفنس', 'lat' => 24.8065, 'lng' => 67.0643],
        ['name' => 'Saddar', 'name_ur' => 'صدر', 'lat' => 24.8607, 'lng' => 67.0104],
        ['name' => 'Gulshan-e-Iqbal', 'name_ur' => 'گلشنِ اقبال', 'lat' => 24.9180, 'lng' => 67.0971],
        ['name' => 'Gulistan-e-Johar', 'name_ur' => 'گلستانِ جوہر', 'lat' => 24.9207, 'lng' => 67.1344],
        ['name' => 'North Nazimabad', 'name_ur' => 'نارتھ ناظم آباد', 'lat' => 24.9372, 'lng' => 67.0422],
        ['name' => 'Nazimabad', 'name_ur' => 'ناظم آباد', 'lat' => 24.9107, 'lng' => 67.0311],
        ['name' => 'PECHS', 'name_ur' => 'پی ای سی ایچ ایس', 'lat' => 24.8719, 'lng' => 67.0588],
        ['name' => 'Korangi', 'name_ur' => 'کورنگی', 'lat' => 24.8358, 'lng' => 67.1333],
        ['name' => 'Malir', 'name_ur' => 'ملیر', 'lat' => 24.8934, 'lng' => 67.1981],
        ['name' => 'Orangi Town', 'name_ur' => 'اورنگی ٹاؤن', 'lat' => 24.9496, 'lng' => 66.9912],
        ['name' => 'Lyari', 'name_ur' => 'لیاری', 'lat' => 24.8698, 'lng' => 66.9963],
    ];

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        foreach (self::AREAS as $area) {
            Area::query()->updateOrCreate(
                ['name' => $area['name']],
                [
                    'name_ur' => $area['name_ur'],
                    'lat' => $area['lat'],
                    'lng' => $area['lng'],
                ],
            );
        }
    }
}
