<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class UserFactory extends Factory
{
    protected $model = User::class;

    private static int $sequence = 0;

    public function definition(): array
    {
        $n = ++self::$sequence;

        return [
            'role' => 'tester',
            'status' => 'active',
            'name' => fake()->name(),
            'phone' => sprintf('+9677%08d', $n),
            'tester_number' => $n,
        ];
    }

    public function admin(): static
    {
        return $this->staff('admin');
    }

    public function superAdmin(): static
    {
        return $this->staff('super_admin');
    }

    private function staff(string $role): static
    {
        return $this->state(fn () => [
            'role' => $role,
            'username' => 'staff'.++self::$sequence,
            'password' => 'password123',
            'phone' => null,
            'tester_number' => null,
        ]);
    }
}
