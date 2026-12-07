<?php

namespace Database\Factories;

use App\Models\ScholarshipDecree;
use App\Models\ScholarshipRecipient;
use App\Models\Student;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ScholarshipRecipient>
 */
class ScholarshipRecipientFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'scholarship_decree_id' => ScholarshipDecree::factory(),
            'student_id' => Student::factory(),
            'sequence' => fake()->numberBetween(1, 400),
            'amount' => 2000000,
            'notes' => 'Hasil Seleksi Sipenmaru 2026',
        ];
    }
}
