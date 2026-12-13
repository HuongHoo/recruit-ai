<?php

namespace App\Notifications;

use App\Models\Interview;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells the candidate by email and bell notification that an interview was scheduled, changed or cancelled.
 */
class InterviewScheduled extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  'scheduled'|'rescheduled'|'cancelled'  $kind
     */
    public function __construct(private Interview $interview, private string $kind = 'scheduled') {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $data = $this->toArray($notifiable);
        $message = (new MailMessage)
            ->subject($data['title'].' — '.$this->interview->application->jobPost->title)
            ->greeting("Xin chào {$notifiable->name},")
            ->line($data['message']);

        if ($this->kind !== 'cancelled') {
            $message->line("Thời lượng dự kiến: {$this->interview->duration_minutes} phút.");
            if ($this->interview->note) {
                $message->line("Ghi chú từ nhà tuyển dụng: {$this->interview->note}");
            }
        }

        return $message->action('Xem chi tiết', $data['url']);
    }

    /**
     * @return array{icon: string, title: string, message: string, url: string}
     */
    public function toArray(object $notifiable): array
    {
        $job = $this->interview->application->jobPost;
        $when = $this->interview->scheduled_at->format('H:i').' ngày '.$this->interview->scheduled_at->format('d/m/Y');
        $where = $this->interview->type->label().($this->interview->location ? ': '.$this->interview->location : '');

        return [
            'icon' => 'calendar',
            'title' => match ($this->kind) {
                'rescheduled' => 'Lịch phỏng vấn đã thay đổi',
                'cancelled' => 'Lịch phỏng vấn đã bị hủy',
                default => 'Bạn có lịch phỏng vấn mới',
            },
            'message' => $this->kind === 'cancelled'
                ? "{$job->company_name} đã hủy buổi phỏng vấn vị trí {$job->title} lúc {$when}."
                : "{$job->company_name} mời bạn phỏng vấn vị trí {$job->title} lúc {$when} ({$where}).",
            'url' => route('candidate.applications.index'),
        ];
    }
}
