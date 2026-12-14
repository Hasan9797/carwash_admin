<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Car;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Car>
 */
class CarFactory extends Factory
{
    protected $model = Car::class;

    public function definition(): array
    {
        $regionCode = fake()->randomElement(['01', '10', '30', '40', '60', '80']);
        $letters = strtoupper(fake()->lexify('???'));
        $numbers = fake()->numerify('###');

        return [
            'plate_number' => "{$regionCode}{$numbers}{$letters}",
            'region_id' => null,
            'order_id' => null,
            'camera_id' => 'CAM-'.fake()->numberBetween(1, 5),
            'detected_at' => fake()->dateTimeBetween('-7 days', 'now'),
        ];
    }
}
