<?php

namespace Tests\Feature;

use App\Models\AiLog;
use App\Models\Cv;
use App\Models\CvMatchAnalysis;
use App\Models\JobPost;
use App\Models\User;
use App\Services\AiServiceException;
use App\Services\GeminiClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AiEvaluationTest extends TestCase
{
    use RefreshDatabase;

    private string $storage;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.gemini.key' => 'test-key', 'services.gemini.model' => 'gemini-test', 'services.gemini.fallback_models' => '']);

        // Evaluation files go under storage/app/danh-gia: keep the real results out of reach of the tests.
        $this->storage = sys_get_temp_dir().DIRECTORY_SEPARATOR.'ai-eval-'.uniqid();
        $this->app->useStoragePath($this->storage);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->storage);

        parent::tearDown();
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function fakeGemini(array $payload): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => json_encode($payload)]]]]],
                'usageMetadata' => ['promptTokenCount' => 1200, 'candidatesTokenCount' => 300, 'thoughtsTokenCount' => 100, 'totalTokenCount' => 1600],
            ]),
        ]);
    }

    private function matchPayload(int $score = 70): array
    {
        return [
            'score' => $score, 'headline' => 'Khá phù hợp', 'summary' => 'Tóm tắt.', 'criteria' => [],
            'requirements' => [['requirement' => '2 năm Laravel', 'status' => 'met', 'evidence' => 'Làm Laravel 3 năm.']],
            'strengths' => [], 'suggestions' => [],
        ];
    }

    /**
     * @return array<int, array<int, string>>
     */
    private function csv(string $path): array
    {
        $handle = fopen($path, 'r');
        $lines = [];

        while (($line = fgetcsv($handle, escape: '')) !== false) {
            $lines[] = $line;
        }

        fclose($handle);
        $lines[0][0] = ltrim($lines[0][0], "\u{FEFF}");

        return $lines;
    }

    public function test_each_gemini_call_is_logged_with_duration_and_tokens(): void
    {
        $this->fakeGemini(['ok' => true]);

        app(GeminiClient::class)->generateJson('Hướng dẫn', [['text' => 'xin chào']], ['type' => 'OBJECT'], feature: 'cv_match');

        $log = AiLog::sole();
        $this->assertSame('cv_match', $log->feature);
        $this->assertSame('gemini-test', $log->model);
        $this->assertTrue($log->succeeded);
        $this->assertSame(1200, $log->input_tokens);
        $this->assertSame(400, $log->output_tokens);
        $this->assertSame(1600, $log->total_tokens);
    }

    public function test_failed_gemini_call_is_logged_as_failed(): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response('busy', 503)]);

        try {
            app(GeminiClient::class)->generateJson('Hướng dẫn', [['text' => 'xin chào']], ['type' => 'OBJECT'], feature: 'chat');
            $this->fail('Expected AiServiceException');
        } catch (AiServiceException) {
        }

        $log = AiLog::sole();
        $this->assertFalse($log->succeeded);
        $this->assertSame(503, $log->http_status);
        $this->assertNull($log->input_tokens);
    }

    public function test_cv_match_evaluation_scores_every_pair_and_exports_csv(): void
    {
        $this->fakeGemini($this->matchPayload(70));
        $candidate = User::factory()->candidate()->create(['email' => 'bo-cv@example.com']);
        $cvs = Cv::factory()->for($candidate)->count(2)->create();
        $jobs = JobPost::factory()->count(2)->create();

        $this->artisan('eval:cv-match', ['--jobs' => $jobs->pluck('id')->implode(','), '--candidate' => 'bo-cv@example.com', '--name' => 'thu', '--delay' => 0])
            ->assertSuccessful();

        $folder = storage_path('app/danh-gia/thu');
        $scores = $this->csv("{$folder}/diem_he_thong.csv");
        $this->assertSame(['job_id', 'cv_id', 'diem', 'model', 'loi'], $scores[0]);
        $this->assertCount(5, $scores);
        $this->assertSame('70', $scores[1][2]);
        $this->assertSame(4, CvMatchAnalysis::count());
        $this->assertCount(5, $this->csv("{$folder}/yeu_cau.csv"));
        $this->assertCount(3, $this->csv("{$folder}/tin.csv"));
        $this->assertSame('online', $this->csv("{$folder}/cv.csv")[1][2]);

        // A re-run only scores pairs that are still missing.
        Http::fake();
        $this->artisan('eval:cv-match', ['--jobs' => $jobs->pluck('id')->implode(','), '--cvs' => $cvs->pluck('id')->implode(','), '--name' => 'thu', '--delay' => 0])
            ->assertSuccessful();
        Http::assertNothingSent();
        $this->assertCount(5, $this->csv("{$folder}/diem_he_thong.csv"));
    }

    public function test_simple_prompt_evaluation_does_not_touch_stored_analyses(): void
    {
        $this->fakeGemini(['score' => 40, 'summary' => 'Ít phù hợp.']);
        $cv = Cv::factory()->create();
        $job = JobPost::factory()->create();

        $this->artisan('eval:cv-match', ['--jobs' => $job->id, '--cvs' => $cv->id, '--prompt' => 'simple', '--model' => 'gemini-khac', '--delay' => 0])
            ->assertSuccessful();

        $scores = $this->csv(storage_path('app/danh-gia/simple-gemini-khac/diem_he_thong.csv'));
        $this->assertSame([(string) $job->id, (string) $cv->id, '40', 'gemini-khac', ''], $scores[1]);
        $this->assertSame(0, CvMatchAnalysis::count());
        $this->assertSame('cv_match_simple', AiLog::sole()->feature);
    }

    public function test_interview_stability_grades_each_answer_several_times(): void
    {
        $this->fakeGemini([
            'score' => 70, 'headline' => 'Tốt', 'summary' => 'Ổn.',
            'items' => [['score' => 7, 'comment' => 'Rõ ràng.', 'suggestion' => 'Mẫu.']],
            'strengths' => [], 'improvements' => [],
        ]);
        $job = JobPost::factory()->create();
        $input = $this->storage.DIRECTORY_SEPARATOR.'cau_tra_loi.csv';
        File::ensureDirectoryExists($this->storage);
        file_put_contents($input, "stt,job_id,cau_hoi,cau_tra_loi\n1,{$job->id},Giới thiệu bản thân?,Em là sinh viên năm cuối...\n");

        $this->artisan('eval:interview-stability', ['file' => $input, '--times' => 3, '--delay' => 0])->assertSuccessful();

        $summary = $this->csv(storage_path('app/danh-gia/on-dinh-phong-van/tong_hop.csv'));
        $this->assertSame(['1', '3', '7', '0', '0'], $summary[1]);
        $this->assertCount(3, AiLog::where('feature', 'interview_grading')->get());
    }

    public function test_ai_usage_report_estimates_cost_per_call(): void
    {
        AiLog::create(['feature' => 'cv_match', 'model' => 'm', 'succeeded' => true, 'duration_ms' => 4000, 'input_tokens' => 2000, 'output_tokens' => 500, 'total_tokens' => 2500]);
        AiLog::create(['feature' => 'cv_match', 'model' => 'm', 'succeeded' => true, 'duration_ms' => 6000, 'input_tokens' => 4000, 'output_tokens' => 1500, 'total_tokens' => 5500]);

        $this->artisan('eval:ai-usage', ['--input-price' => 0.5, '--output-price' => 2])->assertSuccessful();

        $rows = $this->csv(storage_path('app/danh-gia/chi-phi-ai.csv'));
        // Averages: 3000 input, 1000 output tokens -> (3000 * 0.5 + 1000 * 2) / 1e6 USD.
        $this->assertSame(['Phân tích mức phù hợp CV - tin', '2', '100%', '5', '6', '3000', '1000', '0.0035', ''], $rows[1]);
    }
}
