<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Company;
use App\Models\JobPost;
use App\Models\Order;
use App\Models\PaymentTransaction;
use App\Notifications\OrderPaid;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class SepayWebhookTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'test-sepay-key';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.sepay.webhook_key' => self::KEY]);
        Notification::fake();
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function sendTransfer(array $overrides = [], string $key = self::KEY): TestResponse
    {
        return $this->postJson(route('webhooks.sepay'), $overrides + [
            'id' => 92704,
            'gateway' => 'PVcomBank',
            'transactionDate' => '2026-12-13 10:00:00',
            'accountNumber' => '0000000000',
            'code' => null,
            'content' => 'CHUYEN TIEN',
            'transferType' => 'in',
            'transferAmount' => 250000,
            'referenceCode' => 'FT123',
        ], ['Authorization' => 'Apikey '.$key]);
    }

    /**
     * @return array{0: Order, 1: JobPost}
     */
    private function pendingOrderForJob(): array
    {
        $employer = Company::factory()->verified()->create()->owner;
        $job = JobPost::factory()->create(['user_id' => $employer->id]);
        $order = Order::place($employer, [['tier' => 'basic', 'days' => 7, 'quantity' => 1, 'job_post_id' => $job->id]]);

        return [$order, $job];
    }

    public function test_rejects_requests_without_the_right_api_key(): void
    {
        [$order] = $this->pendingOrderForJob();

        $this->sendTransfer(['content' => $order->code], 'wrong')->assertUnauthorized();

        config(['services.sepay.webhook_key' => null]);
        $this->sendTransfer(['content' => $order->code], '')->assertUnauthorized();

        $this->assertSame(OrderStatus::Pending, $order->fresh()->status);
        $this->assertSame(0, PaymentTransaction::query()->count());
    }

    public function test_matching_transfer_pays_the_order_and_promotes_the_chosen_job(): void
    {
        [$order, $job] = $this->pendingOrderForJob();

        $this->sendTransfer(['content' => 'MBVCB.123 '.strtolower($order->code).' thanh toan'])
            ->assertOk()->assertExactJson(['success' => true]);

        $order->refresh();
        $this->assertSame(OrderStatus::Paid, $order->status);
        $this->assertSame('sepay', $order->paid_via);
        $this->assertNull($order->confirmed_by);
        $this->assertSame('basic', $job->fresh()->activePromotion()['tier']);
        $this->assertSame('matched', PaymentTransaction::query()->sole()->result);
        Notification::assertSentTo($order->user, OrderPaid::class);
    }

    public function test_repeated_delivery_is_acknowledged_once(): void
    {
        [$order, $job] = $this->pendingOrderForJob();

        $this->sendTransfer(['code' => $order->code])->assertExactJson(['success' => true]);
        $promotedUntil = $job->fresh()->promoted_until;
        $this->sendTransfer(['code' => $order->code])->assertExactJson(['success' => true]);

        $this->assertSame(1, PaymentTransaction::query()->count());
        $this->assertEquals($promotedUntil, $job->fresh()->promoted_until);
        Notification::assertSentTimes(OrderPaid::class, 1);
    }

    public function test_underpaid_transfer_leaves_the_order_pending(): void
    {
        [$order] = $this->pendingOrderForJob();

        $this->sendTransfer(['content' => $order->code, 'transferAmount' => 100000])->assertOk();

        $this->assertSame(OrderStatus::Pending, $order->fresh()->status);
        $this->assertSame('underpaid', PaymentTransaction::query()->sole()->result);
        Notification::assertNothingSent();
    }

    public function test_transfer_without_a_known_order_code_is_only_logged(): void
    {
        $this->sendTransfer(['content' => 'DH991231ZZZZZZ'])->assertExactJson(['success' => true]);
        $this->sendTransfer(['id' => 2, 'content' => 'DH991231ZZZZZZ', 'transferType' => 'out']);

        $this->assertSame(['no_order', 'ignored'], PaymentTransaction::query()->orderBy('id')->pluck('result')->all());
    }
}
