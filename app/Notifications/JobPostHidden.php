<?php

namespace App\Notifications;

use App\Models\JobPost;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells the employer an admin took one of their job posts off the site, and why.
 */
class JobPostHidden extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public JobPost $jobPost) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("Tin tuyển dụng \"{$this->jobPost->title}\" đã bị ẩn")
            ->greeting("Xin chào {$notifiable->name},")
            ->line("Quản trị viên đã ẩn tin tuyển dụng **{$this->jobPost->title}** khỏi trang web.")
            ->line("Lý do: {$this->jobPost->hidden_reason}")
            ->line('Vui lòng chỉnh sửa tin cho phù hợp với quy định đăng tin rồi liên hệ Quản trị viên để được xem xét hiển thị lại.')
            ->action('Xem tin tuyển dụng', route('employer.jobs.show', $this->jobPost));
    }

    /**
     * @return array{icon: string, title: string, message: string, url: string}
     */
    public function toArray(object $notifiable): array
    {
        return [
            'icon' => 'alert',
            'title' => 'Tin tuyển dụng đã bị ẩn',
            'message' => "Tin \"{$this->jobPost->title}\" bị Quản trị viên ẩn. Lý do: {$this->jobPost->hidden_reason}",
            'url' => route('employer.jobs.show', $this->jobPost),
        ];
    }
}
