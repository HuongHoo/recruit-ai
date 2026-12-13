<?php

namespace Tests\Feature;

use App\Enums\ApplicationStatus;
use App\Models\Application;
use App\Models\Company;
use App\Models\JobPost;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_reports_system_totals_revenue_and_funnel(): void
    {
        $this->travelTo('2026-12-10 09:00:00');
        $admin = User::factory()->admin()->create();
        Application::factory()->count(2)->create();
        Application::factory()->status(ApplicationStatus::Passed)->create();
        JobPost::factory()->hiddenByAdmin()->create();
        $employer = Company::factory()->verified()->create()->owner;
        $paid = Order::place($employer, [['tier' => 'basic', 'days' => 7, 'quantity' => 1]]);
        $paid->markPaid($admin);
        Order::place($employer, [['tier' => 'basic', 'days' => 7, 'quantity' => 1]]);

        $response = $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk();

        $response->assertViewHas('stats', fn (array $stats) => collect($stats)->firstWhere('label', 'Tin đang hiển thị')['value'] === 3
            && collect($stats)->firstWhere('label', 'Hồ sơ ứng tuyển')['value'] === 3);
        $response->assertViewHas('revenue', ['total' => $paid->total, 'month' => $paid->total, 'orders' => 1]);
        $response->assertViewHas('todo', fn (array $todo) => collect($todo)->firstWhere('label', 'Đơn chờ xác nhận thanh toán')['value'] === 1
            && collect($todo)->firstWhere('label', 'Tin tuyển dụng đang bị ẩn')['value'] === 1);
        $response->assertViewHas('funnel', fn ($funnel) => $funnel->firstWhere('status', ApplicationStatus::Passed)['percent'] == 33);
        $response->assertViewHas('trend', fn ($trend) => $trend->count() === 6
            && $trend->last()['applications'] === 3
            && $trend->last()['revenue'] === $paid->total);
    }

    public function test_employer_cannot_open_the_admin_dashboard(): void
    {
        $this->actingAs(User::factory()->employer()->create())
            ->get(route('admin.dashboard'))
            ->assertForbidden();
    }
}
