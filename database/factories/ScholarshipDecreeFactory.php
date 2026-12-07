<?php

namespace Database\Factories;

use App\Enums\Semester;
use App\Models\ScholarshipDecree;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ScholarshipDecree>
 */
class ScholarshipDecreeFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'scholarship' => 'GAKIN',
            'decree_number' => 'KH.03.02/F.XXX/'.fake()->unique()->numberBetween(1000, 9999).'/2026',
            'decree_date' => '2026-11-30',
            'academic_year' => '2026/2027',
            'semester' => Semester::Ganjil,
            'title' => 'Penetapan nama-nama mahasiswa kategori tidak mampu yang menerima beasiswa GAKIN',
            'amount_per_student' => 2000000,
        ];
    }
}
