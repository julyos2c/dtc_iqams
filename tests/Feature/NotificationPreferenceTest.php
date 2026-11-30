<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Department;
use App\Models\Role;
use App\Models\Student;
use App\Models\User;
use App\Services\NotificationPreferences;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NotificationPreferenceTest extends TestCase
{
    use RefreshDatabase;

    private function account(string $role): User
    {
        return User::factory()->create(['role_id' => Role::firstOrCreate(['role_name' => $role])->id, 'name' => ucfirst($role).' User']);
    }

    public function test_settings_for_all_roles(): void
    {
        foreach (['admin' => 'profile.edit', 'instructor' => 'instructor.settings', 'staff' => 'staff.settings', 'student' => 'student.settings'] as $role => $page) {
            $user = $this->account($role);
            if ($role === 'student') {
                $department = Department::create(['department_code' => 'IT', 'department_name' => 'Information Technology']);
                $course = Course::create(['department_id' => $department->id, 'course_code' => 'BSIT', 'course_name' => 'Information Technology']);
                Student::create(['user_id' => $user->id, 'student_no' => 'TEST-001', 'first_name' => 'Student', 'last_name' => 'User', 'course_id' => $course->id, 'status' => 'active']);
            }
            $response = $this->actingAs($user)->get(route($page))->assertOk()->assertSee('Notification preferences')
                ->assertSee('Required')->assertSee('Password setup and reset links');
            $response->assertSeeInOrder(match ($role) {
                'admin' => ['Withdrawn leave requests', 'Leave requests for review'],
                'staff' => ['Leave submission receipt', 'Leave decisions'],
                'instructor' => ['Approved student enrollments', 'Five-absence warning per subject'],
                'student' => ['Excuse request decisions', 'Five-absence warning per subject'],
            });
            if ($role === 'student') {
                $response->assertDontSee('Save preferences');
                $this->patchJson(route('notification-preferences'), ['preferences' => ['absence_warning' => false]])->assertForbidden();
            } else {
                $response->assertSee('Save preferences');
            }
        }
    }

    public function test_defaults_persistence_isolation_and_atomic_validation(): void
    {
        $user = $this->account('staff');
        $other = $this->account('staff');
        $key = NotificationPreferences::LEAVE_RECEIPT;
        $route = route('notification-preferences');
        $this->assertTrue(NotificationPreferences::enabled($user, $key));
        $this->actingAs($user);
        foreach ([
            ['preferences' => [$key => false, 'leave_decision' => false]],
            ['preferences' => [$key => false, NotificationPreferences::ENROLLMENT => false]],
            ['preferences' => [$key => 'wrong']],
            ['preferences' => [$key => false], 'user_id' => $other->id],
        ] as $payload) {
            $this->patchJson($route, $payload)->assertUnprocessable();
            $this->assertDatabaseCount('notification_preferences', 0);
        }
        foreach ([false, false, true] as $enabled) {
            $this->patch($route, ['preferences' => [$key => $enabled]])->assertSessionHasNoErrors();
            $this->assertDatabaseCount('notification_preferences', 1);
            $this->assertSame($enabled, NotificationPreferences::enabled($user->fresh(), $key));
            $this->assertTrue(NotificationPreferences::enabled($other, $key));
        }
    }

    public function test_saved_choices_survive_logout_and_login(): void
    {
        $user = $this->account('staff');
        $this->actingAs($user)->patch(route('notification-preferences'), [
            'preferences' => [NotificationPreferences::LEAVE_RECEIPT => false],
        ])->assertSessionHasNoErrors();
        $this->post(route('logout'));
        $this->assertGuest();
        $this->post(route('login'), ['user_id' => $user->username, 'password' => 'password'])->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($user);
        $response = $this->get(route('staff.settings'))->assertOk();
        $this->assertDoesNotMatchRegularExpression('/type="checkbox" name="preferences\[leave_submission_receipt\]" value="1"\s+checked/', $response->getContent());
        $this->assertMatchesRegularExpression('/type="checkbox" name="preferences\[leave_cancellation_receipt\]" value="1"\s+checked/', $response->getContent());
    }

    public function test_role_changes_ignore_stale_overrides_and_mandatory_rows(): void
    {
        $user = $this->account('instructor');
        $this->actingAs($user)->patch(route('notification-preferences'), [
            'preferences' => [NotificationPreferences::ENROLLMENT => false],
        ])->assertSessionHasNoErrors();
        $this->account('staff');
        $user->syncRoles('staff');
        $this->assertTrue(NotificationPreferences::enabled($user->fresh(), NotificationPreferences::ENROLLMENT));
        $this->get(route('staff.settings'))->assertOk()->assertDontSee('Approved student enrollments');
        \Illuminate\Support\Facades\DB::table('notification_preferences')->insert([
            'user_id' => $user->id, 'preference_key' => 'leave_decision', 'enabled' => false,
        ]);
        $this->assertTrue(NotificationPreferences::enabled($user, 'leave_decision'));
    }

    public function test_preference_endpoint_requires_csrf_token(): void
    {
        $user = $this->account('staff');
        // Exercise the web middleware normally bypassed by Laravel's testing environment.
        $this->app->instance('env', 'local');
        $this->actingAs($user)->patch(route('notification-preferences'), [
            'preferences' => [NotificationPreferences::LEAVE_RECEIPT => false],
        ])->assertStatus(419);
        $this->assertDatabaseCount('notification_preferences', 0);
    }

    public function test_write_access_requires_current_session_and_admin_confirmation(): void
    {
        $route = route('notification-preferences');
        $payload = ['preferences' => [NotificationPreferences::LEAVE_RECEIPT => false]];
        $this->patch($route, $payload)->assertRedirect(route('login'));
        $this->actingAs($this->account('admin'))->patch(route('admin.notification-preferences'), $payload)
            ->assertRedirect(route('password.confirm'));
        $user = $this->account('staff');
        $user->forceFill(['must_change_password' => true])->save();
        $this->actingAs($user)->patch($route, $payload)->assertRedirect(route('password.force-change'));
        $user->update(['status' => 'inactive']);
        $this->actingAs($user)->patch($route, $payload)->assertRedirect(route('login'));
        $this->assertDatabaseCount('notification_preferences', 0);
    }
}
