<?php

namespace App\Providers;

use App\Authorization\AcademicRecordReads;
use App\Authorization\StaffPermissions;
use App\Http\Requests\StaffLoginRequest;
use App\Models\AcademicSession;
use App\Models\Enrollment;
use App\Models\ExamClass;
use App\Models\Examination;
use App\Models\ExamSubject;
use App\Models\Mark;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\StudentResult;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use App\Models\User;
use App\Policies\AcademicRecordPolicy;
use App\Policies\AcademicSessionPolicy;
use App\Policies\AcademicStructurePolicy;
use App\Policies\ClassResultPolicy;
use App\Policies\EnrollmentPolicy;
use App\Policies\ExaminationPolicy;
use App\Policies\MarkPolicy;
use App\Policies\StudentPolicy;
use App\Policies\TeacherAssignmentPolicy;
use App\Policies\TeacherPolicy;
use App\Policies\UserPolicy;
use App\Session\StaffDatabaseSessionHandler;
use App\Validation\FailClosedPasswordVerifier;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Validation\UncompromisedVerifier;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->extend(UncompromisedVerifier::class, fn ($verifier, $app) => new FailClosedPasswordVerifier($app->make(Factory::class), 5));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Queue::failing(static function (JobFailed $event): void {
            Log::error('Synchronous work failed.', ['connection' => $event->connectionName, 'failure_type' => $event->exception::class]);
        });

        Gate::policy(StudentResult::class, ClassResultPolicy::class);
        Gate::policy(Mark::class, MarkPolicy::class);
        Gate::policy(User::class, UserPolicy::class);
        foreach ([Examination::class, ExamClass::class, ExamSubject::class] as $resource) {
            Gate::policy($resource, ExaminationPolicy::class);
        }

        foreach (array_keys(AcademicRecordReads::FIELDS) as $resource) {
            Gate::policy($resource, AcademicRecordPolicy::class);
        }
        Gate::policy(Enrollment::class, EnrollmentPolicy::class);
        Gate::policy(Student::class, StudentPolicy::class);
        Gate::policy(Teacher::class, TeacherPolicy::class);
        Gate::policy(AcademicSession::class, AcademicSessionPolicy::class);
        foreach ([SchoolClass::class, Subject::class] as $resource) {
            Gate::policy($resource, AcademicStructurePolicy::class);
        }
        Gate::define('read-academic-records', fn (User $actor, mixed $resource = null, mixed $scope = null): bool => AcademicRecordReads::canRead($actor, $resource, $scope));
        Gate::policy(TeacherAssignment::class, TeacherAssignmentPolicy::class);
        foreach (array_keys(StaffPermissions::ROLE_ABILITIES) as $ability) {
            Gate::define($ability, fn (User $user): bool => StaffPermissions::allows($user, $ability));
        }
        RateLimiter::for('public-results', fn (Request $request) => Limit::perMinute(10)->by('result-ip:'.$request->ip()));
        RateLimiter::for('staff-login', fn (Request $request): array => [
            Limit::perMinute(5)->by('staff-identifier:'.hash('sha256', StaffLoginRequest::normalizeIdentifier($request->input('identifier')).'|'.$request->ip())),
            Limit::perMinute(20)->by('staff-ip:'.$request->ip()),
        ]);
        $this->app['session']->extend('database', fn ($app) => new StaffDatabaseSessionHandler(
            $app['db']->connection(config('session.connection')), config('session.table'),
            config('session.lifetime'), $app,
        ));
    }
}
