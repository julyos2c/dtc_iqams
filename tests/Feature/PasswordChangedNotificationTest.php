<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Notifications\PasswordChangedNotification;
use App\Services\PasswordSetupService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class PasswordChangedNotificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_completing_an_email_link_sends_a_security_notice_without_the_password(): void
    {
        Notification::fake();
        $user = User::factory()->create(['role_id' => Role::findByName('student', 'web')->id]);

        $status = app(PasswordSetupService::class)->consume([
            'email' => $user->email,
            'token' => Password::createToken($user),
            'password' => 'Chosen-password-123',
            'password_confirmation' => 'Chosen-password-123',
        ]);

        $this->assertSame(Password::PASSWORD_RESET, $status);
        Notification::assertSentTo($user, PasswordChangedNotification::class);
    }

    public function test_profile_password_change_sends_a_notice(): void
    {
        Notification::fake();
        $user = User::factory()->create(['role_id' => Role::findByName('staff', 'web')->id, 'password' => Hash::make('Old-password-123')]);
        $user->assignRole('staff');

        $this->actingAs($user)->patch(route('staff.settings.update'), [
            'name' => $user->name,
            'email' => $user->email,
            'current_password' => 'Old-password-123',
            'password' => 'New-password-456!',
            'password_confirmation' => 'New-password-456!',
        ])->assertSessionHasNoErrors();

        Notification::assertSentTo($user, PasswordChangedNotification::class);
    }

    public function test_notice_renders_branding_and_never_contains_a_password(): void
    {
        config(['mail.default' => 'array']);
        $user = User::factory()->create(['name' => 'Notice Person', 'username' => 'NOTICE-1']);
        $transport = Mail::mailer('array')->getSymfonyTransport();
        $transport->flush();

        $user->notifyNow(new PasswordChangedNotification('December 1, 2026 9:00 AM PST'));

        $message = $transport->messages()->first()->getOriginalMessage();
        $this->assertSame('IQAMS: Your password was changed', $message->getSubject());
        $html = $message->getHtmlBody();
        $this->assertStringContainsString('NOTICE-1', $html);
        $this->assertStringContainsString('Danao Technological College', $html);
        $this->assertStringContainsString(route('password.request'), $html);
        $this->assertStringContainsString('does not contain your password', $html);
    }
}
