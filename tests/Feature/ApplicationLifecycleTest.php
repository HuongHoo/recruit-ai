<?php

namespace Tests\Feature;

use App\Enums\ApplicationStatus;
use App\Enums\InterviewStatus;
use App\Models\Application;
use App\Models\Interview;
use App\Models\User;
use App\Notifications\ApplicationStatusChanged;
use App\Notifications\ApplicationWithdrawn;
use App\Notifications\InterviewScheduled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ApplicationLifecycleTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{ApplicationStatus, ApplicationStatus}>
     */
    public static function forbiddenMoves(): array
    {
        return [
            'rejected back to passed' => [ApplicationStatus::Rejected, ApplicationStatus::Passed],
            'passed back to interview' => [ApplicationStatus::Passed, ApplicationStatus::Interview],
            'interview back to viewed' => [ApplicationStatus::Interview, ApplicationStatus::Viewed],
            'withdrawn to passed' => [ApplicationStatus::Withdrawn, ApplicationStatus::Passed],
        ];
    }

    #[DataProvider('forbiddenMoves')]
    public function test_employer_cannot_make_a_move_the_lifecycle_forbids(ApplicationStatus $from, ApplicationStatus $to): void
    {
        Notification::fake();
        $application = Application::factory()->status($from)->create();

        $this->actingAs($application->jobPost->employer)
            ->patch(route('employer.applications.update', $application), ['status' => $to->value])
            ->assertSessionHasErrors(['status' => "Không thể chuyển hồ sơ từ \"{$from->label()}\" sang \"{$to->label()}\"."]);

        $this->assertSame($from, $application->fresh()->status);
        Notification::assertNothingSent();
    }

    public function test_employer_moves_interview_to_passed_and_candidate_gets_mail_and_bell_notice(): void
    {
        Notification::fake();
        $application = Application::factory()->status(ApplicationStatus::Interview)->create();

        $this->actingAs($application->jobPost->employer)
            ->patch(route('employer.applications.update', $application), ['status' => ApplicationStatus::Passed->value])
            ->assertSessionHasNoErrors();

        $this->assertSame(ApplicationStatus::Passed, $application->fresh()->status);
        Notification::assertSentTo($application->candidate, ApplicationStatusChanged::class,
            fn (ApplicationStatusChanged $notification, array $channels) => $channels === ['mail', 'database']);
    }

    public function test_interview_invitation_is_sent_by_mail_and_bell(): void
    {
        Notification::fake();
        $application = Application::factory()->status(ApplicationStatus::Viewed)->create();

        $this->actingAs($application->jobPost->employer)->post(route('employer.interviews.store'), [
            'application_id' => $application->id,
            'scheduled_at' => now()->addDays(2)->format('Y-m-d\TH:i'),
            'duration_minutes' => 30,
            'type' => 'online',
            'location' => 'https://meet.google.com/abc',
        ]);

        Notification::assertSentTo($application->candidate, InterviewScheduled::class,
            fn (InterviewScheduled $notification, array $channels) => $channels === ['mail', 'database']);
    }

    public function test_employer_cannot_schedule_an_interview_for_a_closed_application(): void
    {
        $application = Application::factory()->status(ApplicationStatus::Rejected)->create();

        $this->actingAs($application->jobPost->employer)->post(route('employer.interviews.store'), [
            'application_id' => $application->id,
            'scheduled_at' => now()->addDays(2)->format('Y-m-d\TH:i'),
            'duration_minutes' => 30,
            'type' => 'online',
            'location' => 'https://meet.google.com/abc',
        ])->assertSessionHasErrors('application_id');

        $this->assertDatabaseCount('interviews', 0);
    }

    public function test_candidate_withdraws_cancels_upcoming_interviews_and_notifies_employer(): void
    {
        Notification::fake();
        $application = Application::factory()->status(ApplicationStatus::Interview)->create();
        $interview = Interview::factory()->create(['application_id' => $application->id, 'scheduled_at' => now()->addDay()]);

        $this->actingAs($application->candidate)
            ->patch(route('candidate.applications.withdraw', $application))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status');

        $this->assertSame(ApplicationStatus::Withdrawn, $application->fresh()->status);
        $this->assertSame(InterviewStatus::Cancelled, $interview->fresh()->status);
        Notification::assertSentTo($application->jobPost->employer, ApplicationWithdrawn::class);
    }

    public function test_candidate_cannot_withdraw_after_a_decision(): void
    {
        $application = Application::factory()->status(ApplicationStatus::Passed)->create();

        $this->actingAs($application->candidate)
            ->patch(route('candidate.applications.withdraw', $application))
            ->assertSessionHasErrors(['application' => 'Hồ sơ đang ở trạng thái "Đạt", không thể rút.']);

        $this->assertSame(ApplicationStatus::Passed, $application->fresh()->status);
    }

    public function test_candidate_cannot_withdraw_someone_elses_application(): void
    {
        $application = Application::factory()->create();

        $this->actingAs(User::factory()->candidate()->create())
            ->patch(route('candidate.applications.withdraw', $application))
            ->assertNotFound();

        $this->assertSame(ApplicationStatus::Submitted, $application->fresh()->status);
    }
}
