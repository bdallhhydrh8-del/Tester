<?php

namespace Tests\Feature;

use Tests\TestCase;

class ApiEntryPointTest extends TestCase
{
    public function test_root_identifies_the_api_without_rendering_the_framework_page(): void
    {
        $this->getJson('/')->assertOk()->assertExactJson(['service' => 'Test it for me API']);
    }

    public function test_single_origin_preflight_returns_the_fixed_origin(): void
    {
        config(['cors.allowed_origins' => ['https://portal.example.test']]);

        $this->options('/api/admin/login', [], [
            'Origin' => 'https://other.example.test',
            'Access-Control-Request-Method' => 'POST',
        ])->assertHeader('Access-Control-Allow-Origin', 'https://portal.example.test');
    }

    public function test_multiple_origin_preflight_only_reflects_configured_origins(): void
    {
        config(['cors.allowed_origins' => ['https://portal.example.test', 'https://admin.example.test']]);

        $headers = ['Access-Control-Request-Method' => 'POST'];
        $this->options('/api/admin/login', [], $headers + ['Origin' => 'https://portal.example.test'])
            ->assertHeader('Access-Control-Allow-Origin', 'https://portal.example.test');

        $this->options('/api/admin/login', [], $headers + ['Origin' => 'https://other.example.test'])
            ->assertHeaderMissing('Access-Control-Allow-Origin');
    }
}
