<?php

namespace Database\Factories;

use App\Models\Invitation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class InvitationFactory extends Factory
{
    protected $model = Invitation::class;

    public function definition(): array
    {
        return [
            'name' => fake()->words(2, true),
            'token' => Str::random(40),
            'status' => Invitation::ACTIVE,
            'created_by' => User::factory()->admin(),
        ];
    }

    public function disabled(): static
    {
        return $this->state(fn () => ['status' => Invitation::DISABLED]);
    }
}
