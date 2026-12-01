<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant\Learner;

use App\Enums\TenantPermission;
use App\Http\Controllers\Controller;
use App\Models\Tenant\Enrollment;
use App\Models\Tenant\ScormPackage;
use App\Models\Tenant\User;
use App\Services\CourseScheduleService;
use App\Services\LessonSequentialAccessService;
use App\Support\ScormPackageAsset;
use App\Support\TenantPermissions;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ScormContentController extends Controller
{
    public function __construct(
        private readonly LessonSequentialAccessService $lessonSequentialAccess,
        private readonly CourseScheduleService $courseSchedule,
        private readonly ScormPackageAsset $assets,
    ) {}

    public function __invoke(Request $request, string $package, ?string $path = null): Response|StreamedResponse
    {
        $user = $request->user();
        abort_unless($user, 401);

        $pkg = ScormPackage::query()
            ->whereKey($package)
            ->with('lesson.module')
            ->first(['id', 'lesson_id', 's3_path']);

        abort_unless($pkg && is_string($pkg->s3_path) && $pkg->s3_path !== '', 404);

        $lesson = $pkg->lesson;
        abort_unless($lesson !== null, 404);

        if ($user instanceof User && TenantPermissions::allows($user, TenantPermission::ContentLessons)) {
            return $this->assets->respond($pkg, $path);
        }

        $enrollment = Enrollment::query()
            ->where('user_id', $user->id)
            ->whereIn('status', ['active', 'completed'])
            ->whereHas('course', function ($q) use ($pkg) {
                $q->whereHas('lessons', fn ($lq) => $lq->whereKey($pkg->lesson_id));
            })
            ->with('course')
            ->first();

        abort_unless($enrollment !== null, 403);

        abort_unless(
            $enrollment->course->hasStarted(),
            403,
            $enrollment->course->notStartedMessage(),
        );

        abort_unless(
            $this->courseSchedule->isOpenFor($enrollment->course, $user),
            403,
            $this->courseSchedule->closedMessage($enrollment->course),
        );

        $enrollment->loadMissing('course.modules');

        abort_unless(
            $this->lessonSequentialAccess->canAccessLesson($enrollment->course, $lesson, $enrollment, $user),
            403,
            'Completa le lezioni precedenti prima di accedere a questo contenuto.',
        );

        return $this->assets->respond($pkg, $path);
    }
}
