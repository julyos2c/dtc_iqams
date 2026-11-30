<?php

namespace App\Providers;

use App\Models\AttendanceLog;
use App\Models\Course;
use App\Models\Department;
use App\Models\Instructor;
use App\Models\LeaveRequest;
use App\Models\NonTeachingStaff;
use App\Models\Schedule;
use App\Models\SchoolEvent;
use App\Models\SchoolEventTarget;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentScheduleEnrollment;
use App\Models\Subject;
use App\Models\User;
use App\Observers\AttendanceSummaryCacheObserver;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(\App\Services\EnrollmentWorkflow::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Event::listen(Login::class, function (Login $event): void {
            if ($event->guard === 'web' && request()->hasSession()) {
                request()->session()->put('auth.session_version', (int) $event->user->session_version);
            }
        });

        ResetPassword::toMailUsing(function (User $user, #[\SensitiveParameter] string $token): MailMessage {
            // First-time holders receive the activation invitation; everyone else a reset notice.
            $setup = \App\Services\AccountProvisioning::awaitingFirstPassword($user);
            $data = [
                'user' => $user,
                'url' => route('password.reset', ['token' => $token, 'email' => $user->email]),
                'expires' => (int) config('auth.passwords.users.expire', 60),
                'forgotUrl' => route('password.request'),
            ];

            return (new MailMessage)
                ->subject($setup ? 'IQAMS: Activate your account' : 'IQAMS: Reset your password')
                ->action($setup ? 'Activate my account' : 'Choose a new password', $data['url'])
                ->markdown($setup ? 'emails.account.setup' : 'emails.account.reset', $data);
        });

        $observer = AttendanceSummaryCacheObserver::class;
        AttendanceLog::observe($observer);
        Course::observe($observer);
        Department::observe($observer);
        Instructor::observe($observer);
        LeaveRequest::observe($observer);
        NonTeachingStaff::observe($observer);
        Schedule::observe($observer);
        SchoolEvent::observe($observer);
        SchoolEventTarget::observe($observer);
        Section::observe($observer);
        Student::observe($observer);
        StudentScheduleEnrollment::observe($observer);
        Subject::observe($observer);
        User::observe($observer);

        // The fixed admin portal role is the production super-admin role.
        Gate::before(function (User $user, string $ability, array $arguments = []) {
            // Audit/review permissions remain revocable. Ownership and review
            // policies also apply to admins so private lists and self-review
            // restrictions cannot be bypassed by the super-role.
            if (in_array($ability, ['view-audit-logs', 'review-enrollment-requests', 'review', 'resubmit'], true)
                || ($ability === 'update' && ($arguments[0] ?? null) instanceof \App\Models\ClassList)) {
                return null;
            }

            return $user->hasRole('admin') ? true : null;
        });
    }
}
