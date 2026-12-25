<?php

namespace Tests\Feature;

use App\Services\Ai\GeminiSummaryGenerator;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class GeminiSummaryGeneratorTest extends TestCase
{
    private function generator(): GeminiSummaryGenerator
    {
        return new GeminiSummaryGenerator('test-key', 'gemini-3.5-flash', 10);
    }

    public function test_it_sends_the_notes_and_returns_the_text(): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [[
                'content' => ['parts' => [['text' => 'Testers found checkout slow.']]],
                'finishReason' => 'STOP',
            ]],
        ])]);

        $out = $this->generator()->summarize("1. checkout is slow\n2. ممتاز");

        $this->assertSame('Testers found checkout slow.', $out);

        Http::assertSent(function (Request $r) {
            $text = $r['contents'][0]['parts'][0]['text'];

            return $r->hasHeader('x-goog-api-key', 'test-key')
                && str_contains($r->url(), 'gemini-3.5-flash:generateContent')
                && str_contains($text, 'checkout is slow')
                && str_contains($text, 'ممتاز');
        });
    }

    public function test_an_api_error_throws_so_the_job_can_retry(): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['error' => 'overloaded'], 503)]);

        $this->expectException(RequestException::class);
        $this->generator()->summarize('1. note');
    }

    public function test_a_blocked_or_empty_reply_throws_with_the_reason(): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'promptFeedback' => ['blockReason' => 'SAFETY'],
        ])]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('SAFETY');
        $this->generator()->summarize('1. note');
    }

    public function test_a_missing_key_fails_fast(): void
    {
        $this->expectException(RuntimeException::class);
        new GeminiSummaryGenerator('', 'gemini-2.5-flash');
    }
}
