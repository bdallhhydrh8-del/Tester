<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsProjectData;
use Tests\TestCase;

class ResultsEndpointsTest extends TestCase
{
    use BuildsProjectData, RefreshDatabase;

    private array $s;

    protected function setUp(): void
    {
        parent::setUp();
        $this->s = $this->resultsScenario();
    }

    private function url(string $path = ''): string
    {
        return "/api/projects/{$this->s['project']->id}".$path;
    }

    private function asAdmin(): static
    {
        return $this->actingAs($this->admin(), 'sanctum');
    }

    public function test_logged_out_gets_401_and_a_tester_gets_403(): void
    {
        $this->getJson($this->url('/results/tasks'))->assertUnauthorized();
        $this->actingAs($this->s['t1'], 'sanctum')->getJson($this->url('/results/tasks'))->assertForbidden();
    }

    public function test_tasks_returns_one_row_per_card_with_the_srs_fields(): void
    {
        $this->asAdmin()->getJson($this->url('/results/tasks'))->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonStructure(['data' => [['position', 'title', 'reached', 'answers', 'avg_seconds', 'median_seconds', 'success_rate', 'avg_ease', 'no_count', 'problem_reasons', 'custom_questions']], 'message']);
    }

    public function test_testers_list_is_paged_filterable_and_private(): void
    {
        $res = $this->asAdmin()->getJson($this->url('/results/testers?per_page=2'))->assertOk()
            ->assertJsonCount(2, 'data')->assertJsonPath('meta.total', 4)->assertJsonPath('meta.per_page', 2)
            ->assertJsonMissingPath('data.0.name')->assertJsonMissingPath('data.0.phone');

        foreach ([$this->s['t1'], $this->s['t2'], $this->s['t3']] as $t) {
            $this->assertStringNotContainsString($t->phone, $res->getContent());
            $this->assertStringNotContainsString($t->name, $res->getContent());
        }

        $this->getJson($this->url('/results/testers?tester_status=ended_early'))->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson($this->url('/results/testers?tester_status=finished'))->assertJsonPath('meta.total', 1);
    }

    public function test_bad_filter_value_is_422(): void
    {
        $this->asAdmin()->getJson($this->url('/results/testers?tester_status=banana'))->assertUnprocessable();
    }

    public function test_unknown_project_and_unknown_tester_are_404(): void
    {
        $this->asAdmin()->getJson('/api/projects/99999/dashboard')->assertNotFound();
        $this->getJson($this->url('/results/testers/999'))->assertNotFound();
    }

    public function test_tester_detail_accepts_an_access_id(): void
    {
        $this->asAdmin()->getJson($this->url('/results/testers/1'))->assertOk()->assertJsonPath('data.attempt', 2);
        $this->getJson($this->url('/results/testers/1?access_id='.$this->s['a1']->id))->assertOk()
            ->assertJsonPath('data.attempt', 1)->assertJsonCount(3, 'data.answers');
    }

    public function test_dashboard_times_notes_summary_overview_and_report_respond(): void
    {
        $this->asAdmin();
        $this->getJson($this->url('/dashboard'))->assertOk()->assertJsonPath('data.finished', 1)->assertJsonPath('data.ended_early', 1);
        $this->getJson($this->url('/results/times'))->assertOk()->assertJsonCount(4, 'data.testers');
        $this->getJson($this->url('/notes'))->assertOk()->assertJsonStructure(['data' => [['id', 'tester_number', 'notes']], 'meta']);
        $this->getJson($this->url('/summary'))->assertOk()->assertJsonPath('data.status', 'pending');
        $this->getJson('/api/overview')->assertOk()->assertJsonPath('data.live_projects', 1)->assertJsonPath('data.registered_testers', 3);
    }

    public function test_report_returns_only_the_selected_notes(): void
    {
        $this->asAdmin();
        $ids = collect($this->getJson($this->url('/notes'))->json('data'))->pluck('id');

        $this->postJson($this->url('/report'), ['selected_ids' => [$ids[0]]])->assertOk()
            ->assertJsonCount(3, 'data.tasks')->assertJsonCount(1, 'data.notes');
        $this->postJson($this->url('/report'))->assertOk()->assertJsonCount($ids->count(), 'data.notes');
    }

    public function test_csv_export_has_bom_header_arabic_and_no_private_data(): void
    {
        $res = $this->asAdmin()->post($this->url('/export/csv'));
        $res->assertOk();
        $csv = $res->streamedContent();

        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $header = str_getcsv(strtok(substr($csv, 3), "\n"), ',', '"', '');
        $this->assertSame(['المختبر', 'المحاولة', 'رابط الدعوة', 'رقم المهمة', 'المهمة', 'المدة (د:ث)', 'هل أنجز المهمة؟', 'سهولة المهمة (من 5)', 'سبب المشكلة', 'وصف المشكلة', 'ملاحظات المختبر', 'إجابات الأسئلة'], $header);
        $this->assertStringContainsString('ممتاز', $csv);
        $this->assertStringContainsString('الزر لا يعمل', $csv);
        $this->assertStringNotContainsString($this->s['t1']->phone, $csv);
        $this->assertStringNotContainsString($this->s['t1']->name, $csv);
    }

    public function test_issues_export_has_the_issue_columns_and_no_internal_note(): void
    {
        $this->s['issue']->update(['internal_note' => 'secret']);

        $csv = $this->asAdmin()->post($this->url('/export/issues'))->streamedContent();

        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $header = str_getcsv(strtok(substr($csv, 3), "\n"), ',', '"', '');
        $this->assertSame(['رقم البلاغ', 'المختبر', 'المحاولة', 'رقم المهمة', 'المهمة', 'سبب المشكلة', 'الوصف', 'الحالة', 'مكرر لبلاغ رقم', 'تاريخ البلاغ'], $header);
        $this->assertStringContainsString('الزر لا يعمل', $csv);
        $this->assertStringNotContainsString('secret', $csv);
        $this->assertStringNotContainsString($this->s['t2']->phone, $csv);
    }
}
