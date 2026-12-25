<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsProjectData;
use Tests\TestCase;

class DefaultCardsTest extends TestCase
{
    use BuildsProjectData, RefreshDatabase;

    public function test_editing_the_template_only_changes_future_projects(): void
    {
        $this->actingAs($this->admin(), 'sanctum');
        $url = '/api/settings/default-cards';
        $first = ['title' => 'Browse', 'instructions' => 'Open the catalogue', 'ask_notes' => false];
        $second = ['title' => 'Pay', 'instructions' => 'Open checkout'];
        $this->putJson($url, ['default_cards' => [$first, $second]])->assertOk();
        $this->getJson($url)->assertOk()->assertJsonPath('data.default_cards.0.ask_notes', false);
        $id = $this->postJson('/api/projects', ['name' => 'First project', 'type' => 'website'])
            ->assertCreated()->assertJsonPath('data.cards.1.position', 2)->json('data.id');

        $this->putJson($url, ['default_cards' => [$second]])->assertOk();
        $this->postJson('/api/projects', ['name' => 'Second project', 'type' => 'website'])
            ->assertCreated()->assertJsonCount(1, 'data.cards')->assertJsonPath('data.cards.0.title', 'Pay');
        $this->getJson("/api/projects/$id")->assertOk()->assertJsonCount(2, 'data.cards')
            ->assertJsonPath('data.cards.0.title', 'Browse')->assertJsonPath('data.cards.0.ask_notes', false);
    }

    public function test_invalid_templates_preserve_the_current_settings(): void
    {
        $this->actingAs($this->admin(), 'sanctum');
        $url = '/api/settings/default-cards';
        $before = $this->getJson($url)->assertOk()->json('data.default_cards');
        $this->putJson($url, ['default_cards' => []])->assertUnprocessable();
        $this->putJson($url, ['default_cards' => [['title' => 'Missing instructions']]])
            ->assertUnprocessable()->assertJsonValidationErrors('default_cards.0.instructions');
        $this->assertSame($before, $this->getJson($url)->assertOk()->json('data.default_cards'));
    }
}
