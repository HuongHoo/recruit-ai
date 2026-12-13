<?php

namespace Tests\Feature;

use App\Models\Cv;
use App\Models\JobPost;
use App\Models\User;
use App\Notifications\JobPostHidden;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AdminJobPostModerationTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_lists_and_searches_job_posts_from_every_employer(): void
    {
        JobPost::factory()->create(['title' => 'Kế toán tổng hợp']);
        JobPost::factory()->create(['title' => 'Lập trình viên Java']);

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.jobs.index', ['q' => 'Java']))
            ->assertOk()
            ->assertSee('Lập trình viên Java')
            ->assertDontSee('Kế toán tổng hợp');
    }

    public function test_hidden_filter_lists_only_hidden_posts(): void
    {
        JobPost::factory()->hiddenByAdmin()->create(['title' => 'Tin vi phạm']);
        JobPost::factory()->create(['title' => 'Tin bình thường']);

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.jobs.index', ['filter' => 'hidden']))
            ->assertOk()
            ->assertSee('Tin vi phạm')
            ->assertDontSee('Tin bình thường');
    }

    public function test_hiding_a_post_removes_it_from_the_site_and_notifies_the_employer(): void
    {
        Notification::fake();
        $admin = User::factory()->admin()->create();
        $job = JobPost::factory()->create();

        $this->actingAs($admin)
            ->patch(route('admin.jobs.hide', $job), ['hidden_reason' => 'Tin tuyển dụng thu phí ứng viên.'])
            ->assertRedirect()
            ->assertSessionHas('status');

        $job->refresh();
        $this->assertTrue($job->isHiddenByAdmin());
        $this->assertSame($admin->id, $job->hidden_by);
        $this->assertFalse($job->isVisible());
        $this->assertFalse(JobPost::query()->visible()->whereKey($job->id)->exists());
        $this->actingAs(User::factory()->candidate()->create())->get(route('jobs.show', $job))->assertNotFound();
        Notification::assertSentTo($job->employer, JobPostHidden::class);
    }

    public function test_hiding_requires_a_reason(): void
    {
        $job = JobPost::factory()->create();

        $this->actingAs(User::factory()->admin()->create())
            ->patch(route('admin.jobs.hide', $job), ['hidden_reason' => ''])
            ->assertSessionHasErrors(['hidden_reason' => 'Vui lòng nhập lý do ẩn tin.']);

        $this->assertFalse($job->fresh()->isHiddenByAdmin());
    }

    public function test_unhiding_puts_the_post_back_on_the_site(): void
    {
        $job = JobPost::factory()->hiddenByAdmin()->create();

        $this->actingAs(User::factory()->admin()->create())
            ->patch(route('admin.jobs.unhide', $job))
            ->assertRedirect();

        $this->assertTrue($job->fresh()->isVisible());
    }

    public function test_candidate_cannot_apply_to_a_hidden_post(): void
    {
        $candidate = User::factory()->candidate()->create();
        $cv = Cv::factory()->for($candidate)->create();
        $job = JobPost::factory()->hiddenByAdmin()->create();

        $this->actingAs($candidate)
            ->post(route('candidate.applications.store', $job), ['cv_id' => $cv->id])
            ->assertForbidden();

        $this->assertDatabaseCount('applications', 0);
    }

    public function test_employer_cannot_moderate_job_posts(): void
    {
        $job = JobPost::factory()->create();

        $this->actingAs($job->employer)
            ->patch(route('admin.jobs.hide', $job), ['hidden_reason' => 'Tự ẩn tin của mình.'])
            ->assertForbidden();

        $this->assertFalse($job->fresh()->isHiddenByAdmin());
    }

    public function test_admin_can_open_a_hidden_post_page(): void
    {
        $job = JobPost::factory()->hiddenByAdmin()->create();

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('jobs.show', $job))
            ->assertOk();
    }
}
