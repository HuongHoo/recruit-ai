<?php

namespace Tests\Feature;

use App\Enums\CompanyStatus;
use App\Enums\OrderStatus;
use App\Models\Application;
use App\Models\CommunityPost;
use App\Models\Company;
use App\Models\Cv;
use App\Models\Education;
use App\Models\Experience;
use App\Models\Interview;
use App\Models\JobAlert;
use App\Models\JobPost;
use App\Models\Order;
use App\Models\Post;
use App\Models\User;
use App\Models\VideoCv;
use App\Notifications\CompanyReviewed;
use App\Notifications\NewJobsForAlert;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MissingRoutesCoverageTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_and_admin_posts_routes_work_end_to_end(): void
    {
        Storage::fake('public');

        $article = Post::factory()->create(['title' => 'Cẩm nang viết CV']);
        $event = Post::factory()->event()->create(['title' => 'Ngày hội việc làm IT']);

        $this->get(route('posts.index'))->assertOk()->assertSee('Cẩm nang viết CV')->assertSee('Ngày hội việc làm IT');
        $this->get(route('posts.index', ['type' => 'event']))->assertOk()->assertSee('Ngày hội việc làm IT')->assertDontSee('Cẩm nang viết CV');

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get(route('admin.posts.create'))->assertOk();
        $this->actingAs($admin)->get(route('admin.posts.edit', $article))->assertOk();
        $this->actingAs($admin)->put(route('admin.posts.update', $article), [
            'type' => 'article',
            'title' => 'Cẩm nang viết CV 2026',
            'category' => 'Cẩm nang nghề nghiệp',
            'excerpt' => 'Tóm tắt mới',
            'content' => 'Nội dung mới đầy đủ',
            'published_at' => now()->subMinute()->format('Y-m-d H:i'),
            'cover' => UploadedFile::fake()->image('cover.png', 1200, 630),
        ])->assertRedirect(route('admin.posts.index'));

        $this->assertSame('Cẩm nang viết CV 2026', $article->fresh()->title);
        Storage::disk('public')->assertExists($article->fresh()->cover_path);
    }

    public function test_video_cv_photo_public_cv_owner_view_count_and_answer_delete(): void
    {
        Storage::fake('local');
        $candidate = User::factory()->candidate()->create();
        $videoCv = VideoCv::forUser($candidate);
        $answer = $videoCv->answers()->first();

        $this->actingAs($candidate)->post(route('candidate.video-cv.answers.store', $answer), [
            'video' => UploadedFile::fake()->create('clip.webm', 512, 'video/webm'),
            'duration_seconds' => 30,
            'source' => 'record',
        ])->assertRedirect();

        $cv = Cv::factory()->for($candidate)->create(['title' => 'CV Đính Kèm']);
        $this->actingAs($candidate)->put(route('candidate.video-cv.info'), [
            'full_name' => $candidate->name,
            'position' => 'Backend Developer',
            'photo' => UploadedFile::fake()->image('avatar.jpg'),
            'cv_id' => $cv->id,
        ])->assertRedirect();

        $this->actingAs($candidate)->get(route('candidate.video-cv.photo'))->assertOk();
        $this->actingAs($candidate)->post(route('candidate.video-cv.share'))->assertRedirect();
        $token = $videoCv->fresh()->share_token;

        // Owner viewing own share link must not increment view_count.
        $this->actingAs($candidate)->get(route('video-cv.public', $token))->assertOk();
        $this->assertSame(0, $videoCv->fresh()->view_count);

        auth()->logout();
        $this->get(route('video-cv.public.photo', $token))->assertOk();
        $this->get(route('video-cv.public.cv', $token))->assertOk()->assertSee($candidate->name);

        // Uploaded PDF CV via share link & missing CV returns 404.
        $uploadedCv = Cv::factory()->for($candidate)->uploaded()->create([
            'file_path' => UploadedFile::fake()->create('shared.pdf', 100, 'application/pdf')->store("cvs/{$candidate->id}", 'local'),
            'original_name' => 'shared.pdf',
            'mime_type' => 'application/pdf',
        ]);
        $videoCv->forceFill(['cv_id' => $uploadedCv->id])->save();
        $this->get(route('video-cv.public.cv', $token))->assertOk();

        $videoCv->forceFill(['cv_id' => null])->save();
        $this->get(route('video-cv.public.cv', $token))->assertNotFound();

        // Employer viewing applicant's video photo.
        $company = Company::factory()->verified()->create();
        $job = JobPost::factory()->create(['user_id' => $company->user_id]);
        $application = Application::factory()->create(['user_id' => $candidate->id, 'job_post_id' => $job->id, 'cv_id' => $cv->id]);
        $this->actingAs($company->owner)->get(route('employer.applications.video-photo', $application))->assertOk();

        // Candidate deletes own answer clip.
        $oldPath = $answer->fresh()->file_path;
        $this->actingAs($candidate)->delete(route('candidate.video-cv.answers.destroy', $answer))->assertRedirect();
        $this->assertNull($answer->fresh()->file_path);
        Storage::disk('local')->assertMissing($oldPath);
    }

    public function test_candidate_profile_subresources_and_cv_edit_pages_render_and_update(): void
    {
        $candidate = User::factory()->candidate()->create();
        $education = Education::factory()->for($candidate)->create(['school' => 'ĐH Bách Khoa']);
        $experience = Experience::factory()->for($candidate)->create(['company' => 'FPT Software']);
        $onlineCv = Cv::factory()->for($candidate)->create();
        $uploadedCv = Cv::factory()->for($candidate)->uploaded()->create();

        $this->actingAs($candidate)->get(route('candidate.educations.create'))->assertOk();
        $this->actingAs($candidate)->get(route('candidate.educations.edit', $education))->assertOk()->assertSee('ĐH Bách Khoa');

        $this->actingAs($candidate)->get(route('candidate.experiences.create'))->assertOk();
        $this->actingAs($candidate)->get(route('candidate.experiences.edit', $experience))->assertOk()->assertSee('FPT Software');
        $this->actingAs($candidate)->put(route('candidate.experiences.update', $experience), [
            'company' => 'VNG Corporation',
            'position' => 'Senior PHP',
            'start_date' => '2022-01',
            'is_current' => '1',
        ])->assertRedirect(route('candidate.profile.edit').'#kinh-nghiem');
        $this->assertSame('VNG Corporation', $experience->fresh()->company);

        $this->actingAs($candidate)->delete(route('candidate.experiences.destroy', $experience))
            ->assertRedirect(route('candidate.profile.edit').'#kinh-nghiem');
        $this->assertModelMissing($experience);

        $this->actingAs($candidate)->get(route('candidate.cvs.edit', $onlineCv))->assertOk();
        $this->actingAs($candidate)->get(route('candidate.cvs.edit', $uploadedCv))->assertOk();
    }

    public function test_job_alerts_index_limits_authorization_and_send_branches(): void
    {
        Notification::fake();
        $this->travelTo('2026-06-14 10:00:00');
        $candidate = User::factory()->candidate()->create();
        $other = User::factory()->candidate()->create();

        $alert = JobAlert::factory()->for($candidate)->create(['category' => 'IT - Phần mềm', 'location' => 'Hà Nội', 'keyword' => null]);
        $emptyAlert = JobAlert::factory()->for($candidate)->create(['keyword' => null, 'category' => null, 'location' => null]);
        $zeroMatchAlert = JobAlert::factory()->for($candidate)->create(['keyword' => 'KhôngCóViệcNàoKhớp123']);

        $this->actingAs($candidate)->get(route('candidate.job-alerts.index'))->assertOk();
        $this->actingAs($other)->put(route('candidate.job-alerts.update', $alert))->assertForbidden();

        // Enforce max 5 job alerts per user.
        JobAlert::factory()->for($candidate)->count(2)->create();
        $this->actingAs($candidate)->post(route('candidate.job-alerts.store'), ['keyword' => 'Thứ sáu'])
            ->assertSessionHasErrors('keyword');

        $this->travelTo('2026-06-15 10:00:00');
        // 12 matching IT Hà Nội jobs -> capped at 10 per email; closed job excluded.
        JobPost::factory()->count(12)->create(['category' => 'IT - Phần mềm', 'location' => 'Hà Nội']);
        JobPost::factory()->closed()->create(['category' => 'IT - Phần mềm', 'location' => 'Hà Nội']);

        $this->artisan('job-alerts:send')->assertSuccessful();

        Notification::assertSentTo($candidate, NewJobsForAlert::class, function (NewJobsForAlert $notification): bool {
            return $notification->jobs->count() === 10;
        });
        $this->assertNotNull($alert->fresh()->last_sent_at);
        $this->assertNotNull($emptyAlert->fresh()->last_sent_at);
        $this->assertNull($zeroMatchAlert->fresh()->last_sent_at);

        // Mail HTML escaping check on NewJobsForAlert.
        $xssJob = JobPost::factory()->make([
            'id' => 999,
            'title' => '<script>alert("xss")</script> Dev',
            'company_name' => 'O\'Reilly <img src=x onerror=alert(1)>',
        ]);
        $xssAlert = JobAlert::factory()->make(['keyword' => '<b>PHP</b>']);
        $rendered = (string) (new NewJobsForAlert($xssAlert, $xssJob->newCollection([$xssJob])))->toMail($candidate)->render();
        $this->assertStringNotContainsString('<script>alert("xss")</script>', $rendered);
        $this->assertStringNotContainsString('<img src=x onerror=alert(1)>', $rendered);
    }

    public function test_employer_and_admin_missing_happy_paths_and_escaping(): void
    {
        Notification::fake();
        $admin = User::factory()->admin()->create();
        $employer = User::factory()->employer()->create();
        $job = JobPost::factory()->create(['user_id' => $employer->id, 'title' => 'Frontend Vue']);
        $application = Application::factory()->create(['job_post_id' => $job->id]);

        // Employer jobs index, show, edit.
        $this->actingAs($employer)->get(route('employer.jobs.index'))->assertOk()->assertSee('Frontend Vue');
        $this->actingAs($employer)->get(route('employer.jobs.show', $job))->assertOk()->assertSee('Frontend Vue');
        $this->actingAs($employer)->get(route('employer.jobs.edit', $job))->assertOk()->assertSee('Frontend Vue');

        // Employer cart remove & order cancel; Admin orders index & double-confirm 422.
        $this->actingAs($employer)->post(route('employer.packages.cart.store'), ['tier' => 'basic', 'days' => 7, 'quantity' => 1]);
        $this->actingAs($employer)->delete(route('employer.packages.cart.destroy', 'basic-7'))->assertRedirect();
        $this->actingAs($employer)->get(route('employer.packages.cart'))->assertOk()->assertDontSee('750.000');

        $order = Order::place($employer, [['tier' => 'basic', 'days' => 7, 'quantity' => 1]]);
        $this->actingAs($admin)->get(route('admin.orders.index'))->assertOk()->assertSee($order->code);
        $this->actingAs($employer)->patch(route('employer.orders.cancel', $order))->assertRedirect(route('employer.purchased.index'));
        $this->assertSame(OrderStatus::Cancelled, $order->fresh()->status);

        $paidOrder = Order::place($employer, [['tier' => 'basic', 'days' => 7, 'quantity' => 1]]);
        $this->actingAs($admin)->patch(route('admin.orders.confirm', $paidOrder))->assertRedirect();
        $this->actingAs($admin)->patch(route('admin.orders.confirm', $paidOrder))->assertStatus(422);

        // Employer interview destroy happy path.
        $interview = Interview::factory()->create(['application_id' => $application->id]);
        $this->actingAs($employer)->delete(route('employer.interviews.destroy', $interview))->assertRedirect();
        $this->assertModelMissing($interview);

        // Admin company reject happy path & CompanyReviewed mail escaping.
        $pendingCompany = Company::factory()->create(['name' => '<b>Công ty Test</b>']);
        $this->actingAs($admin)->patch(route('admin.companies.reject', $pendingCompany), [
            'rejection_reason' => 'Website chưa khớp với thông tin doanh nghiệp <script>alert(1)</script>.',
        ])->assertRedirect(route('admin.companies.index'));

        $this->assertSame(CompanyStatus::Rejected, $pendingCompany->fresh()->status);
        Notification::assertSentTo($pendingCompany->owner, CompanyReviewed::class, function (CompanyReviewed $n) use ($pendingCompany): bool {
            $html = (string) $n->toMail($pendingCompany->owner)->render();

            return ! str_contains($html, '<script>alert(1)</script>');
        });

        // Community create, edit, and author self-delete happy paths.
        Storage::fake('public');
        $member = User::factory()->candidate()->create();
        $this->actingAs($member)->get(route('community.create'))->assertOk();
        $post = CommunityPost::factory()->for($member, 'author')->create();
        $this->actingAs($member)->get(route('community.edit', $post))->assertOk();
        $this->actingAs($member)->delete(route('community.destroy', $post))->assertRedirect(route('community.index'));
        $this->assertModelMissing($post);
    }
}
