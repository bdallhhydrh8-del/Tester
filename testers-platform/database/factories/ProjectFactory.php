<?php

namespace Database\Factories;

use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class ProjectFactory extends Factory
{
    protected $model = Project::class;

    public function definition(): array
    {
        return [
            'name' => fake()->words(3, true),
            'type' => 'website',
            'link' => fake()->url(),
            'note' => fake()->sentence(),
            'status' => 'live',
            'created_by' => User::factory()->admin(),
        ];
    }

    public function website(): static
    {
        return $this->state(fn () => ['type' => 'website']);
    }

    public function app(): static
    {
        return $this->state(fn () => ['type' => 'app']);
    }

    public function live(): static
    {
        return $this->state(fn () => ['status' => 'live']);
    }

    public function disabled(): static
    {
        return $this->state(fn () => ['status' => 'disabled']);
    }

    public function done(): static
    {
        return $this->state(fn () => ['status' => 'done']);
    }
}
