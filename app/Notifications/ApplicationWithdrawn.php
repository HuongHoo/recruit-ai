<?php

namespace App\Notifications;

use App\Models\Application;
use Illuminate\Notifications\Notification;

/**
 * In-app (bell) notification telling the employer a candidate withdrew an application.
 */
class ApplicationWithdrawn extends Notification
{
    public function __construct(private Application $application) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array{icon: string, title: string, message: string, url: string}
     */
    public function toArray(object $notifiable): array
    {
        return [
            'icon' => 'target',
            'title' => 'Ứng viên đã rút hồ sơ',
            'message' => "{$this->application->candidate->name} đã rút hồ sơ ứng tuyển vị trí {$this->application->jobPost->title}.",
            'url' => route('employer.applications.show', $this->application),
        ];
    }
}
