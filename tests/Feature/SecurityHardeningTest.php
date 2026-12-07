<?php

namespace Tests\Feature;

use App\Models\CommunityComment;
use App\Models\CommunityPost;
use App\Models\Company;
use App\Models\Cv;
use App\Models\JobAlert;
use App\Models\JobPost;
use App\Models\Order;
use App\Models\User;
use App\Notifications\NewJobsForAlert;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_untrusted_forwarded_headers_do_not_poison_password_reset_or_bypass_login_throttle(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'victim@example.com']);

        $this->withHeaders(['X-Forwarded-Host' => 'evil.attacker.test'])
            ->post('/forgot-password', ['email' => $user->email])
            ->assertSessionHas('status');

        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user): bool {
            $rendered = (string) $notification->toMail($user)->render();

            return ! str_contains($rendered, 'evil.attacker.test');
        });

        // Part A: Rotating X-Forwarded-For from the same REMOTE_ADDR cannot bypass throttle:10,1.
        for ($i = 1; $i <= 10; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.1'])
                ->withHeaders(['X-Forwarded-For' => "203.0.113.{$i}"])
                ->post('/login', ['email' => $user->email, 'password' => 'wrong-pass']);
        }

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.1'])
            ->withHeaders(['X-Forwarded-For' => '203.0.113.200'])
            ->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertTooManyRequests();

        // Part B: Rotating actual REMOTE_ADDR IPs still hits the per-email lockout after 15 failed attempts.
        for ($i = 1; $i <= 15; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => "198.51.100.{$i}"])
                ->post('/login', ['email' => $user->email, 'password' => 'wrong-pass']);
        }

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.200'])
            ->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_google_oauth_linking_unverified_local_account_clears_password_and_sessions(): void
    {
        Notification::fake();
        config(['session.driver' => 'database']);

        $squatted = User::factory()->unverified()->create([
            'email' => 'target@example.com',
            'password' => 'attacker-chosen-pass',
            'remember_token' => 'old-remember-token',
        ]);

        $attackerSessionId = Str::random(40);
        DB::table('sessions')->insert([
            'id' => $attackerSessionId,
            'user_id' => $squatted->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'AttackerBrowser',
            'payload' => base64_encode('test'),
            'last_activity' => time(),
        ]);

        $googleUser = (new SocialiteUser)
            ->setRaw(['email_verified' => true])
            ->map(['id' => 'google-999', 'email' => 'target@example.com', 'name' => 'Real Owner']);

        config(['services.google.client_id' => 'id', 'services.google.client_secret' => 'secret']);
        Socialite::fake('google', $googleUser);

        $this->get('/auth/google/callback')->assertRedirect('/');

        $squatted->refresh();
        $this->assertNull($squatted->password);
        $this->assertNotSame('old-remember-token', $squatted->remember_token);
        $this->assertDatabaseMissing('sessions', ['id' => $attackerSessionId]);

        // Attacker can no longer sign in using the pre-registered password.
        $this->post('/logout');
        $this->post('/login', ['email' => 'target@example.com', 'password' => 'attacker-chosen-pass'])
            ->assertSessionHasErrors('email');
    }

    public function test_notification_redirect_blocks_open_redirect_prefix_bypasses(): void
    {
        $user = User::factory()->create();
        $root = rtrim(url('/'), '/');

        foreach ([
            $root.'.attacker.test/phish',
            $root.'@attacker.test/phish',
            '//attacker.test/phish',
            'https://evil.example/steal',
        ] as $unsafeUrl) {
            $id = (string) Str::uuid();
            DB::table('notifications')->insert([
                'id' => $id,
                'type' => 'App\\Notifications\\TestNotification',
                'notifiable_type' => User::class,
                'notifiable_id' => $user->id,
                'data' => json_encode(['title' => 'Test', 'message' => 'Body', 'url' => $unsafeUrl]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->actingAs($user)
                ->get(route('notifications.show', $id))
                ->assertRedirect(route('notifications.index'));
        }

        $safeId = (string) Str::uuid();
        DB::table('notifications')->insert([
            'id' => $safeId,
            'type' => 'App\\Notifications\\TestNotification',
            'notifiable_type' => User::class,
            'notifiable_id' => $user->id,
            'data' => json_encode(['title' => 'Safe', 'message' => 'Body', 'url' => '/cong-dong/1#comment-2']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($user)
            ->get(route('notifications.show', $safeId))
            ->assertRedirect('/cong-dong/1#comment-2');
    }

    public function test_package_activation_prevents_lower_tier_extension_of_promax(): void
    {
        $admin = User::factory()->admin()->create();
        $employer = Company::factory()->verified()->create()->owner;
        $job = JobPost::factory()->create(['user_id' => $employer->id]);

        $order = Order::place($employer, [
            ['tier' => 'promax', 'days' => 7, 'quantity' => 1],
            ['tier' => 'basic', 'days' => 30, 'quantity' => 1],
        ]);
        $order->markPaid($admin);

        $promax = $order->packages()->where('tier', 'promax')->sole();
        $basic = $order->packages()->where('tier', 'basic')->sole();

        $this->actingAs($employer)
            ->post(route('employer.purchased.activate', $promax), ['job_post_id' => $job->id])
            ->assertSessionHasNoErrors();

        $this->actingAs($employer)
            ->post(route('employer.purchased.activate', $basic), ['job_post_id' => $job->id])
            ->assertSessionHasErrors('job_post_id');

        $this->assertNull($basic->fresh()->activated_at);
    }

    public function test_locked_user_session_is_revoked_and_jobs_and_alerts_are_suppressed(): void
    {
        Notification::fake();
        config(['session.driver' => 'database']);
        $admin = User::factory()->admin()->create();
        $employer = Company::factory()->verified()->create()->owner;
        $job = JobPost::factory()->create(['user_id' => $employer->id, 'title' => 'Locked Employer Job']);

        $lockedCandidate = User::factory()->candidate()->create();
        JobAlert::factory()->for($lockedCandidate)->create(['keyword' => 'Laravel']);
        JobPost::factory()->create(['title' => 'Laravel Alert Job', 'description' => 'Laravel']);

        DB::table('sessions')->insert([
            'id' => Str::random(40),
            'user_id' => $employer->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'Browser',
            'payload' => base64_encode('test'),
            'last_activity' => time(),
        ]);

        $this->actingAs($admin)->patch(route('admin.users.toggle-active', $employer));
        $this->actingAs($admin)->patch(route('admin.users.toggle-active', $lockedCandidate));

        $this->assertDatabaseMissing('sessions', ['user_id' => $employer->id]);

        // Locked user cannot access auth-only routes like /thong-bao.
        $this->actingAs($employer->fresh())->get(route('notifications.index'))->assertRedirect(route('login'));

        // Locked employer's open job post is hidden from public listing.
        $this->get(route('jobs.index'))->assertOk()->assertDontSee('Locked Employer Job');

        // Locked candidate receives no job alerts.
        $this->artisan('job-alerts:send')->assertSuccessful();
        Notification::assertNotSentTo($lockedCandidate, NewJobsForAlert::class);
    }

    public function test_hidden_community_posts_and_comments_cannot_be_edited_or_deleted_by_author(): void
    {
        $author = User::factory()->candidate()->create();
        $post = CommunityPost::factory()->for($author, 'author')->hidden()->create();
        $comment = CommunityComment::factory()->for($post, 'post')->for($author, 'author')->create();

        $this->actingAs($author)->get(route('community.edit', $post))->assertForbidden();
        $this->actingAs($author)->put(route('community.update', $post), [
            'title' => 'Sửa lén',
            'topic' => 'question',
            'body' => 'Nội dung mới',
        ])->assertForbidden();
        $this->actingAs($author)->delete(route('community.destroy', $post))->assertForbidden();

        $this->actingAs($author)->put(route('community.comments.update', $comment), ['body' => 'Sửa bình luận lén'])
            ->assertForbidden();
        $this->actingAs($author)->delete(route('community.comments.destroy', $comment))
            ->assertForbidden();
    }

    public function test_in_house_employer_cannot_spoof_company_name_on_job_posts(): void
    {
        $company = Company::factory()->verified()->create([
            'name' => 'Công ty Thật ABC',
            'business_model' => 'in_house',
        ]);

        $this->actingAs($company->owner)->post(route('employer.jobs.store'), [
            'title' => 'Kỹ sư Phần mềm',
            'company_name' => 'Google Việt Nam (Giả mạo)',
            'category' => 'IT - Phần mềm',
            'location' => 'Hà Nội',
            'job_type' => 'full_time',
            'description' => 'Mô tả công việc.',
            'status' => 'open',
        ])->assertRedirect();

        $job = $company->owner->jobPosts()->sole();
        $this->assertSame('Công ty Thật ABC', $job->company_name);

        // Agency (headhunter) employers may post on behalf of client companies.
        $agency = Company::factory()->verified()->create([
            'name' => 'Headhunt Agency',
            'business_model' => 'agency',
        ]);

        $this->actingAs($agency->owner)->post(route('employer.jobs.store'), [
            'title' => 'Tech Lead',
            'company_name' => 'Khách hàng Enterprise X',
            'category' => 'IT - Phần mềm',
            'location' => 'Hồ Chí Minh',
            'job_type' => 'full_time',
            'description' => 'Mô tả.',
            'status' => 'open',
        ])->assertRedirect();

        $this->assertSame('Khách hàng Enterprise X', $agency->owner->jobPosts()->sole()->company_name);
    }

    public function test_update_cv_request_authorizes_before_validation(): void
    {
        $owner = User::factory()->candidate()->create();
        $other = User::factory()->candidate()->create();
        $cv = Cv::factory()->for($owner)->create();

        $this->actingAs($other)->put(route('candidate.cvs.update', $cv), [])->assertForbidden();
    }

    public function test_forgot_password_does_not_leak_registered_email_on_repeat_throttle(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $first = $this->post('/forgot-password', ['email' => $user->email]);
        $second = $this->post('/forgot-password', ['email' => $user->email]);

        $first->assertSessionHas('status')->assertSessionHasNoErrors();
        $second->assertSessionHas('status')->assertSessionHasNoErrors();
    }

    public function test_uploaded_cv_serves_utf8_content_disposition_and_security_headers(): void
    {
        Storage::fake('local');
        $candidate = User::factory()->candidate()->create();
        $file = UploadedFile::fake()->create('CV Nguyễn Văn A.pdf', 100, 'application/pdf');

        $this->actingAs($candidate)->post(route('candidate.cvs.upload'), ['file' => $file])->assertRedirect();
        $cv = $candidate->cvs()->sole();

        $response = $this->actingAs($candidate)->get(route('candidate.cvs.show', $cv));
        $response->assertOk();
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $this->assertStringContainsString('filename*=utf-8', strtolower((string) $response->headers->get('Content-Disposition')));
    }
}
