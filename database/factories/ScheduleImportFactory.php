<?php

namespace Database\Factories;

use App\Models\ScheduleImport;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ScheduleImport>
 */
class ScheduleImportFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'file_name' => 'SCHEDULE '.fake()->word().'.xlsm',
            'file_path' => null,
            'status' => 'done',
            'date_from' => now()->toDateString(),
            'date_to' => now()->addDay()->toDateString(),
            'rows_imported' => fake()->numberBetween(1, 80),
            'rows_replaced' => 0,
            'messages' => [],
        ];
    }

    public function failed(): static
    {
        return $this->state(fn () => ['status' => 'failed', 'date_from' => null, 'date_to' => null, 'rows_imported' => 0, 'messages' => ['Sheet SCHEDULE tidak berisi baris schedule.']]);
    }
}
