<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\Company;
use App\Models\Cv;
use App\Models\CvMatchAnalysis;
use App\Models\JobPost;
use App\Models\User;
use App\Services\GeminiClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BusinessLogicFixesTest extends TestCase
{
    use RefreshDatabase;

    public function test_application_timezone_defaults_to_ho_chi_minh(): void
    {
        $this->assertSame('Asia/Ho_Chi_Minh', config('app.timezone'));
    }

    public function test_employer_and_candidate_can_save_max_only_salary(): void
    {
        $employer = User::factory()->employer()->create();
        $this->actingAs($employer)->post(route('employer.jobs.store'), [
            'title' => 'Thực tập sinh QA',
            'company_name' => $employer->company->name,
            'category' => 'IT - Phần mềm',
            'location' => 'Hà Nội',
            'job_type' => 'internship',
            'salary_min' => '',
            'salary_max' => 25,
            'description' => 'Mô tả công việc.',
            'status' => 'open',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame('Đến 25 triệu', $employer->jobPosts()->sole()->salaryLabel());

        $candidate = User::factory()->candidate()->create();
        $this->actingAs($candidate)->put(route('candidate.profile.update'), [
            'name' => $candidate->name,
            'desired_salary_min' => '',
            'desired_salary_max' => 25,
            'skills' => 'PHP',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame('Đến 25 triệu', $candidate->profile()->fresh()->salaryLabel());
    }

    public function test_employer_applicant_pool_displays_ai_score_for_submitted_cv_only(): void
    {
        $company = Company::factory()->verified()->create();
        $job = JobPost::factory()->create(['user_id' => $company->user_id]);
        $candidate = User::factory()->candidate()->create();
        $submittedCv = Cv::factory()->for($candidate)->create(['title' => 'CV Nộp']);
        $otherCv = Cv::factory()->for($candidate)->create(['title' => 'CV Khác']);

        CvMatchAnalysis::query()->create([
            'user_id' => $candidate->id,
            'job_post_id' => $job->id,
            'cv_id' => $submittedCv->id,
            'score' => 88,
            'headline' => 'Rất phù hợp',
            'summary' => 'Tóm tắt',
            'criteria' => [],
            'requirements' => [],
            'source_hash' => 'h1',
            'model' => 'm',
        ]);
        CvMatchAnalysis::query()->create([
            'user_id' => $candidate->id,
            'job_post_id' => $job->id,
            'cv_id' => $otherCv->id,
            'score' => 22,
            'headline' => 'Ít phù hợp',
            'summary' => 'Tóm tắt',
            'criteria' => [],
            'requirements' => [],
            'source_hash' => 'h2',
            'model' => 'm',
        ]);

        Application::factory()->create([
            'user_id' => $candidate->id,
            'job_post_id' => $job->id,
            'cv_id' => $submittedCv->id,
            'cv_title' => $submittedCv->title,
        ]);

        $this->actingAs($company->owner)
            ->get(route('employer.applications.index'))
            ->assertOk()
            ->assertSee('88%')
            ->assertDontSee('22%');
    }

    public function test_employer_applicant_pool_searches_vietnamese_unicode_json_fields(): void
    {
        $company = Company::factory()->verified()->create();
        $job = JobPost::factory()->create(['user_id' => $company->user_id]);
        $app = Application::factory()->create(['job_post_id' => $job->id]);
        $app->candidate->update(['name' => 'Lê Minh Tuấn']);
        $app->candidate->profile()->update([
            'desired_locations' => ['Hà Nội', 'Đà Nẵng'],
            'skills' => ['Tiếng Anh', 'Kế toán'],
        ]);

        $this->actingAs($company->owner)
            ->get(route('employer.applications.index', ['city' => 'Hà Nội']))
            ->assertOk()
            ->assertSee('Lê Minh Tuấn');

        $this->actingAs($company->owner)
            ->get(route('employer.applications.index', ['q' => 'Tiếng Anh']))
            ->assertOk()
            ->assertSee('Lê Minh Tuấn');
    }

    public function test_gemini_client_falls_back_on_429_rate_limit(): void
    {
        config([
            'services.gemini.key' => 'test-key',
            'services.gemini.model' => 'primary-model',
            'services.gemini.fallback_models' => 'fallback-model',
        ]);

        Http::fake([
            'generativelanguage.googleapis.com/v1beta/models/primary-model:generateContent' => Http::response([], 429),
            'generativelanguage.googleapis.com/v1beta/models/fallback-model:generateContent' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => '{"ok":true}']]]]],
            ], 200),
        ]);

        $client = app(GeminiClient::class);
        $result = $client->generateJson('sys', [['text' => 'hi']], ['type' => 'OBJECT', 'properties' => ['ok' => ['type' => 'BOOLEAN']]]);

        $this->assertSame(['ok' => true], $result);
        $this->assertSame('fallback-model', $client->model());
    }

    public function test_kpi_page_runs_bounded_queries_without_n_plus_one(): void
    {
        $this->travelTo('2026-06-17 10:00:00');
        $company = Company::factory()->verified()->create();
        $job = JobPost::factory()->create(['user_id' => $company->user_id]);
        Application::factory()->count(2)->create(['job_post_id' => $job->id]);

        DB::enableQueryLog();
        DB::flushQueryLog();

        $this->actingAs($company->owner)->get(route('employer.kpi'))->assertOk();
        $queryCount = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertLessThanOrEqual(12, $queryCount, "Expected <= 12 SQL queries on KPI page, got {$queryCount}.");
    }
}
