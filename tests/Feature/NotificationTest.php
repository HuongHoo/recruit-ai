<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class NotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_access_notifications(): void
    {
        $this->get(route('notifications.index'))->assertRedirect(route('login'));
        $this->post(route('notifications.read-all'))->assertRedirect(route('login'));
    }

    public function test_user_can_list_and_mark_all_notifications_as_read(): void
    {
        $user = User::factory()->candidate()->create();

        foreach (['Thông báo thứ nhất', 'Thông báo thứ hai'] as $title) {
            DB::table('notifications')->insert([
                'id' => (string) Str::uuid(),
                'type' => 'App\\Notifications\\TestNotification',
                'notifiable_type' => User::class,
                'notifiable_id' => $user->id,
                'data' => json_encode(['icon' => 'bell', 'title' => $title, 'message' => 'Chi tiết', 'url' => '/']),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->actingAs($user)->get(route('notifications.index'))
            ->assertOk()
            ->assertSee('Thông báo thứ nhất')
            ->assertSee('Đánh dấu tất cả đã đọc');

        $this->actingAs($user)->from(route('notifications.index'))
            ->post(route('notifications.read-all'))
            ->assertRedirect(route('notifications.index'));

        $this->assertSame(0, $user->unreadNotifications()->count());

        $this->actingAs($user)->get(route('notifications.index'))
            ->assertOk()
            ->assertDontSee('Đánh dấu tất cả đã đọc');
    }
}
