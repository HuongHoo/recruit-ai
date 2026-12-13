<?php

namespace App\Notifications;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells the employer their package order was paid, and which job posts are now promoted.
 */
class OrderPaid extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  array<int, string>  $promotedJobs  titles of the job posts promoted by this order
     * @param  array<int, string>  $skippedJobs  titles of chosen job posts that could not take their package
     */
    public function __construct(public Order $order, public array $promotedJobs = [], public array $skippedJobs = []) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject("Thanh toán thành công đơn hàng {$this->order->code}")
            ->greeting("Xin chào {$notifiable->name},")
            ->line('Chúng tôi đã nhận được khoản thanh toán **'.number_format($this->order->total, 0, ',', '.')."đ** cho đơn hàng **{$this->order->code}**.");

        if ($this->promotedJobs !== []) {
            $mail->line('Các tin sau đã được đẩy lên đầu danh sách: '.implode(', ', $this->promotedJobs).'.');
        }

        if ($this->skippedJobs !== []) {
            $mail->line('Gói dành cho tin '.implode(', ', $this->skippedJobs).' chưa thể kích hoạt (tin không còn hiển thị hoặc đang chạy gói cấp cao hơn). Gói vẫn được giữ trong mục "Gói đã mua" để bạn gắn cho tin khác.');
        }

        return $mail->action('Xem đơn hàng', route('employer.orders.show', $this->order))
            ->line('Cảm ơn bạn đã sử dụng dịch vụ của chúng tôi!');
    }

    /**
     * @return array{icon: string, title: string, message: string, url: string}
     */
    public function toArray(object $notifiable): array
    {
        $message = "Đơn hàng {$this->order->code} đã được thanh toán.";
        if ($this->promotedJobs !== []) {
            $message .= ' Tin đã được đẩy lên đầu: '.implode(', ', $this->promotedJobs).'.';
        } else {
            $message .= ' Vào "Gói đã mua" để gắn gói cho tin tuyển dụng.';
        }

        return [
            'icon' => 'target',
            'title' => 'Thanh toán thành công',
            'message' => $message,
            'url' => route('employer.orders.show', $this->order),
        ];
    }
}
