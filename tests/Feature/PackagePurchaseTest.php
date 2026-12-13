<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Company;
use App\Models\JobPost;
use App\Models\Order;
use App\Models\PurchasedPackage;
use App\Models\User;
use App\Notifications\OrderPaid;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PackagePurchaseTest extends TestCase
{
    use RefreshDatabase;

    private function employer(): User
    {
        return Company::factory()->verified()->create()->owner;
    }

    public function test_pricing_cart_checkout_confirm_and_activate(): void
    {
        $this->freezeTime();
        $employer = $this->employer();
        $job = JobPost::factory()->create(['user_id' => $employer->id, 'title' => 'Tin được đẩy']);
        $plain = JobPost::factory()->create(['title' => 'Tin thường', 'created_at' => now()->addMinute()]);

        $this->actingAs($employer)->get(route('employer.packages.index'))
            ->assertOk()->assertSee('Chọn gói giúp tin của bạn nổi bật hơn')->assertSee('750.000 đ');

        $this->post(route('employer.packages.cart.store'), ['tier' => 'pro', 'days' => 14, 'quantity' => 2]);
        $this->post(route('employer.packages.cart.store'), ['tier' => 'basic', 'days' => 7, 'quantity' => 1]);
        $this->get(route('employer.packages.cart'))->assertSee('1.750.000 đ');

        $this->post(route('employer.packages.checkout'));
        $order = Order::query()->sole();
        $this->assertSame(1750000, $order->total);
        $this->assertSame(3, $order->packages()->count());
        $this->get(route('employer.orders.show', $order))->assertOk()->assertSee($order->code)->assertSee('img.vietqr.io', false);

        // Not usable before payment is confirmed.
        $this->get(route('employer.purchased.index'))->assertViewHas('unused', fn ($u) => $u->isEmpty());

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->patch(route('admin.orders.confirm', $order))->assertSessionHasNoErrors();
        $this->assertSame(OrderStatus::Paid, $order->fresh()->status);

        $package = PurchasedPackage::query()->where('tier', 'pro')->first();
        $this->actingAs($employer)->post(route('employer.purchased.activate', $package), ['job_post_id' => $job->id])
            ->assertSessionHasNoErrors();

        $job->refresh();
        $this->assertSame('pro', $job->activePromotion()['tier']);
        $this->assertTrue($job->promoted_until->between(now()->addDays(14)->subMinute(), now()->addDays(14)->addMinute()));

        // Promoted job is listed before the newer plain job and carries the badge.
        $this->get(route('jobs.index'))->assertSeeInOrder(['Tin được đẩy', 'Tin thường'])->assertSee('🔥 Pro');

        // A package cannot be used twice.
        $this->post(route('employer.purchased.activate', $package), ['job_post_id' => $job->id])->assertStatus(422);
        $this->assertNotNull($plain);
    }

    public function test_admin_cancels_an_unpaid_order(): void
    {
        $order = Order::place($this->employer(), [['tier' => 'basic', 'days' => 7, 'quantity' => 1]]);

        $this->actingAs(User::factory()->admin()->create())
            ->patch(route('admin.orders.cancel', $order))
            ->assertRedirect()
            ->assertSessionHas('status', "Đã hủy đơn {$order->code}.");

        $this->assertSame(OrderStatus::Cancelled, $order->fresh()->status);
    }

    public function test_admin_cannot_cancel_a_paid_order(): void
    {
        $admin = User::factory()->admin()->create();
        $order = Order::place($this->employer(), [['tier' => 'basic', 'days' => 7, 'quantity' => 1]]);
        $order->markPaid($admin);

        $this->actingAs($admin)->patch(route('admin.orders.cancel', $order))->assertStatus(422);

        $this->assertSame(OrderStatus::Paid, $order->fresh()->status);
    }

    public function test_buy_now_and_ownership_rules(): void
    {
        $employer = $this->employer();
        $other = $this->employer();
        $foreignJob = JobPost::factory()->create(['user_id' => $other->id]);

        $this->actingAs($employer)->post(route('employer.packages.buy'), ['tier' => 'promax', 'days' => 30, 'quantity' => 1]);
        $order = Order::query()->sole();
        $this->assertSame(3500000, $order->total);

        $this->post(route('employer.packages.buy'), ['tier' => 'pro', 'days' => 99, 'quantity' => 1])->assertStatus(422);

        $order->markPaid(User::factory()->admin()->create());
        $package = $order->packages()->first();

        $this->post(route('employer.purchased.activate', $package), ['job_post_id' => $foreignJob->id])
            ->assertSessionHasErrors('job_post_id');

        $this->actingAs($other)->get(route('employer.orders.show', $order))->assertNotFound();
        $this->post(route('employer.purchased.activate', $package), ['job_post_id' => $foreignJob->id])->assertNotFound();
    }

    public function test_package_bought_for_a_job_promotes_it_when_admin_confirms_payment(): void
    {
        Notification::fake();
        $employer = $this->employer();
        $job = JobPost::factory()->create(['user_id' => $employer->id, 'title' => 'Tin mua gói']);
        JobPost::factory()->create(['title' => 'Tin thường', 'created_at' => now()->addMinute()]);

        $this->actingAs($employer)->post(route('employer.packages.buy'), ['tier' => 'pro', 'days' => 7, 'quantity' => 1, 'job_post_id' => $job->id]);
        $order = Order::query()->sole();
        $this->get(route('employer.orders.show', $order))->assertSee('Đẩy tin: Tin mua gói')->assertSee('PVcomBank');
        $this->assertNull($job->fresh()->activePromotion());

        $this->actingAs(User::factory()->admin()->create())->patch(route('admin.orders.confirm', $order));

        $this->assertSame('admin', $order->fresh()->paid_via);
        $this->assertSame('pro', $job->fresh()->activePromotion()['tier']);
        $this->get(route('jobs.index'))->assertSeeInOrder(['Tin mua gói', 'Tin thường']);
        Notification::assertSentTo($employer, OrderPaid::class, fn (OrderPaid $n) => $n->promotedJobs === ['Tin mua gói']);
        $this->actingAs($employer)->get(route('employer.orders.show', $order))->assertSee('Tin đã được đẩy lên top');
    }

    public function test_cannot_buy_a_package_for_another_employers_job(): void
    {
        $foreignJob = JobPost::factory()->create(['user_id' => $this->employer()->id]);

        $this->actingAs($this->employer())
            ->post(route('employer.packages.buy'), ['tier' => 'pro', 'days' => 7, 'quantity' => 1, 'job_post_id' => $foreignJob->id])
            ->assertSessionHasErrors('job_post_id');

        $this->assertSame(0, Order::query()->count());
    }

    public function test_package_goes_back_to_unused_when_its_job_was_hidden_before_payment(): void
    {
        Notification::fake();
        $employer = $this->employer();
        $job = JobPost::factory()->create(['user_id' => $employer->id, 'title' => 'Tin bị ẩn']);
        $order = Order::place($employer, [['tier' => 'basic', 'days' => 7, 'quantity' => 1, 'job_post_id' => $job->id]]);
        $admin = User::factory()->admin()->create();
        $job->hideByAdmin($admin, 'Nội dung vi phạm quy định');

        $this->assertTrue($order->markPaid($admin));

        $package = $order->packages()->sole();
        $this->assertNull($package->job_post_id);
        $this->assertNull($package->activated_at);
        $this->assertNull($job->fresh()->promoted_until);
        Notification::assertSentTo($employer, OrderPaid::class, fn (OrderPaid $n) => $n->skippedJobs === ['Tin bị ẩn']);
    }

    public function test_order_status_endpoint_is_owner_only(): void
    {
        $employer = $this->employer();
        $order = Order::place($employer, [['tier' => 'basic', 'days' => 7, 'quantity' => 1]]);

        $this->actingAs($employer)->getJson(route('employer.orders.status', $order))->assertExactJson(['status' => 'pending']);
        $this->actingAs($this->employer())->getJson(route('employer.orders.status', $order))->assertNotFound();
    }
}
