<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ApplicationStatus;
use App\Enums\CompanyStatus;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Models\CommunityReport;
use App\Models\Company;
use App\Models\JobPost;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * System-wide statistics: totals, a six-month trend, revenue and the application funnel.
 */
class DashboardController extends Controller
{
    private const TREND_MONTHS = 6;

    public function __invoke(): View
    {
        $userCounts = User::query()
            ->selectRaw('role, count(*) as total')
            ->groupBy('role')
            ->pluck('total', 'role');

        $applicationsByStatus = Application::query()->toBase()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');
        $applicationCount = (int) $applicationsByStatus->sum();

        $paidOrders = Order::query()->where('status', OrderStatus::Paid);
        $since = now()->startOfMonth()->subMonths(self::TREND_MONTHS - 1);

        return view('admin.dashboard', [
            'stats' => [
                ['label' => 'Ứng viên', 'value' => (int) ($userCounts[UserRole::Candidate->value] ?? 0), 'border' => 'border-l-blue-500'],
                ['label' => 'Nhà tuyển dụng', 'value' => (int) ($userCounts[UserRole::Employer->value] ?? 0), 'border' => 'border-l-emerald-500'],
                ['label' => 'Tin đang hiển thị', 'value' => JobPost::query()->visible()->count(), 'border' => 'border-l-violet-500'],
                ['label' => 'Hồ sơ ứng tuyển', 'value' => $applicationCount, 'border' => 'border-l-amber-500'],
            ],
            'revenue' => [
                'total' => (int) (clone $paidOrders)->sum('total'),
                'month' => (int) (clone $paidOrders)->where('paid_at', '>=', now()->startOfMonth())->sum('total'),
                'orders' => (clone $paidOrders)->count(),
            ],
            'todo' => [
                ['label' => 'Công ty chờ xác thực', 'value' => Company::query()->where('status', CompanyStatus::Pending)->count(), 'route' => route('admin.companies.index', ['status' => CompanyStatus::Pending->value])],
                ['label' => 'Đơn chờ xác nhận thanh toán', 'value' => Order::query()->where('status', OrderStatus::Pending)->count(), 'route' => route('admin.orders.index')],
                ['label' => 'Báo cáo cộng đồng chưa xử lý', 'value' => CommunityReport::query()->whereNull('resolved_at')->count(), 'route' => route('admin.community.reports')],
                ['label' => 'Tin tuyển dụng đang bị ẩn', 'value' => JobPost::query()->whereNotNull('hidden_at')->count(), 'route' => route('admin.jobs.index', ['filter' => 'hidden'])],
            ],
            'trend' => $this->monthlyTrend($since),
            'funnel' => collect(ApplicationStatus::cases())->map(fn (ApplicationStatus $status) => [
                'status' => $status,
                'total' => (int) ($applicationsByStatus[$status->value] ?? 0),
                'percent' => $applicationCount ? round(($applicationsByStatus[$status->value] ?? 0) / $applicationCount * 100) : 0,
            ]),
            'latestUsers' => User::query()->latest()->limit(6)->get(),
        ]);
    }

    /**
     * New users, new applications and paid revenue per month, oldest month first.
     * Grouped in PHP so the query stays portable across MySQL and SQLite.
     *
     * @return Collection<int, array{label: string, users: int, applications: int, revenue: int}>
     */
    private function monthlyTrend(Carbon $since): Collection
    {
        $byMonth = fn (Collection $dates) => $dates->countBy(fn ($date) => Carbon::parse($date)->format('Y-m'));

        $users = $byMonth(User::query()->where('created_at', '>=', $since)->pluck('created_at'));
        $applications = $byMonth(Application::query()->where('created_at', '>=', $since)->pluck('created_at'));
        $revenue = Order::query()->where('status', OrderStatus::Paid)->where('paid_at', '>=', $since)->get(['paid_at', 'total'])
            ->groupBy(fn (Order $order) => $order->paid_at->format('Y-m'))
            ->map(fn (Collection $orders) => (int) $orders->sum('total'));

        return collect(range(0, self::TREND_MONTHS - 1))->map(function (int $offset) use ($since, $users, $applications, $revenue) {
            $key = $since->copy()->addMonths($offset)->format('Y-m');

            return [
                'label' => 'T'.$since->copy()->addMonths($offset)->format('m/Y'),
                'users' => (int) ($users[$key] ?? 0),
                'applications' => (int) ($applications[$key] ?? 0),
                'revenue' => (int) ($revenue[$key] ?? 0),
            ];
        });
    }
}
