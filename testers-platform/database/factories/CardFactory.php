<?php

namespace Database\Factories;

use App\Models\Card;
use App\Models\Project;
use Illuminate\Database\Eloquent\Factories\Factory;

class CardFactory extends Factory
{
    protected $model = Card::class;

    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'position' => 1,
            'title' => fake()->sentence(3),
            'instructions' => "Open the page.\nPress the main button.",
            'ask_ease' => true,
            'ask_notes' => true,
            'ask_file' => false,
            'required' => true,
            'custom_questions' => [],
        ];
    }

    public function askingFile(): static
    {
        return $this->state(fn () => ['ask_file' => true]);
    }

    public function bare(): static
    {
        return $this->state(fn () => ['ask_ease' => false, 'ask_notes' => false, 'ask_file' => false]);
    }

    public function withCheckboxQuestion(bool $required = true): static
    {
        return $this->state(fn () => ['custom_questions' => [[
            'id' => 'q1', 'type' => 'checkbox', 'display' => 'list',
            'label' => 'What did you see?',
            'options' => ['Menu', 'Banner', 'Footer'],
            'required' => $required,
        ]]]);
    }

    public function withScaleQuestion(bool $required = true): static
    {
        return $this->state(fn () => ['custom_questions' => [[
            'id' => 'q1', 'type' => 'radio', 'display' => 'scale',
            'scale_labels' => ['Poor', 'Great'],
            'label' => 'How clear was the page?',
            'options' => ['1', '2', '3', '4', '5'],
            'required' => $required,
        ]]]);
    }
}
