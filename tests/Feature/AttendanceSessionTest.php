<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class AttendanceSessionTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_is_always_remembered(): void
    {
        $user = User::factory()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertCookie(Auth::guard('web')->getRecallerName());
    }

    public function test_logout_keeps_other_devices_signed_in_and_clocks_out(): void
    {
        $user = User::factory()->create();
        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $token = $user->fresh()->remember_token;

        $this->post('/logout');

        $this->assertGuest();
        $this->assertSame($token, $user->fresh()->remember_token);
        $this->assertNull($user->openAttendance());
    }

    public function test_idle_clock_out_keeps_the_user_signed_in(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->postJson('/attendance/clock-in');

        $this->postJson('/attendance/idle-clock-out', ['reason' => 'idle'])->assertJson(['clocked_in' => false]);

        $this->assertAuthenticatedAs($user);
    }

    public function test_idle_device_cannot_clock_out_a_user_active_elsewhere(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->postJson('/attendance/clock-in');
        $this->postJson('/attendance/activity')->assertNoContent();

        $this->postJson('/attendance/idle-clock-out', ['reason' => 'idle'])->assertJson(['skipped' => true]);

        $this->assertNotNull($user->openAttendance());
    }

    public function test_late_auto_clock_out_records_when_the_countdown_ended(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->postJson('/attendance/clock-in');
        $ended = now()->addHour()->timestamp;
        $this->travel(9)->hours();

        $this->postJson('/attendance/idle-clock-out', ['reason' => 'idle', 'ended_at' => $ended]);

        $this->assertSame($ended, $user->attendances()->first()->clock_out_at->timestamp);
    }
}
