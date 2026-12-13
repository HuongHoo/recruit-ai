<?php

namespace App\Providers;

use App\Enums\CompanyStatus;
use App\Enums\OrderStatus;
use App\Models\CommunityReport;
use App\Models\Company;
use App\Models\Order;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\View as ViewFacade;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\View;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        ResetPassword::toMailUsing(fn (object $notifiable, string $token): MailMessage => (new MailMessage)
            ->subject('Đặt lại mật khẩu')
            ->greeting("Xin chào {$notifiable->name},")
            ->line('Chúng tôi nhận được yêu cầu đặt lại mật khẩu cho tài khoản của bạn.')
            ->action('Đặt lại mật khẩu', route('password.reset', ['token' => $token, 'email' => $notifiable->getEmailForPasswordReset()]))
            ->line('Liên kết sẽ hết hạn sau '.config('auth.passwords.users.expire').' phút.')
            ->line('Nếu bạn không yêu cầu, hãy bỏ qua email này — mật khẩu của bạn vẫn an toàn.'));

        ViewFacade::composer('partials.notification-bell', function (View $view): void {
            $user = Auth::user();
            if ($user === null) {
                return;
            }

            $view->with([
                'unreadCount' => $user->unreadNotifications()->count(),
                'recentNotifications' => $user->notifications()->limit(5)->get(),
            ]);
        });

        ViewFacade::composer('layouts.app', function (View $view): void {
            $user = Auth::user();
            $view->with('adminBadges', $user?->isAdmin() ? [
                'companies' => Company::query()->where('status', CompanyStatus::Pending)->count(),
                'reports' => CommunityReport::query()->whereNull('resolved_at')->count(),
                'orders' => Order::query()->where('status', OrderStatus::Pending)->count(),
            ] : []);
        });
    }
}
