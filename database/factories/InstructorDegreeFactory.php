<?php

namespace Database\Factories;

use App\Models\InstructorDegree;
use Illuminate\Database\Eloquent\Factories\Factory;

class InstructorDegreeFactory extends Factory
{
    protected $model = InstructorDegree::class;

    public function definition(): array
    {
        return [
            'level' => 'bachelor',
            'title' => 'بكالوريوس هندسة كهربائية',
            'country' => 'KW',
            'obtained_on' => '2012-06-01',
        ];
    }
}
