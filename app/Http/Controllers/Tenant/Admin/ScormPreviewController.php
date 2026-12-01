<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant\Admin;

use App\Enums\LessonType;
use App\Enums\ProcessingStatus;
use App\Http\Controllers\Controller;
use App\Models\Tenant\Lesson;
use App\Models\Tenant\Module;
use App\Models\Tenant\ScormPackage;
use App\Support\ScormPackageAsset;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Anteprima admin. Non passa dal player dell'allievo e non registra tempi.
 */
final class ScormPreviewController extends Controller
{
    public function __construct(
        private readonly ScormPackageAsset $assets,
    ) {}

    public function show(Module $module, Lesson $lesson): Response
    {
        $pkg = $this->readyPackage($module, $lesson);
        $launchPath = (string) (data_get($pkg->manifest, 'launch_path') ?: 'index.html');

        return response()->view('tenant.admin.modules.scorm-preview', [
            'module' => $module,
            'lesson' => $lesson,
            'launchPath' => $launchPath,
        ]);
    }

    public function asset(Module $module, Lesson $lesson, ?string $path = null): Response|StreamedResponse
    {
        return $this->assets->respond($this->readyPackage($module, $lesson), $path);
    }

    private function readyPackage(Module $module, Lesson $lesson): ScormPackage
    {
        abort_unless($lesson->module_id === $module->id, 404);
        abort_unless($lesson->type === LessonType::Scorm, 404);

        $lesson->loadMissing('scormPackage');
        $pkg = $lesson->scormPackage;
        abort_unless($pkg instanceof ScormPackage, 404);
        abort_unless($pkg->status === ProcessingStatus::Ready, 404);
        abort_unless(is_string($pkg->s3_path) && $pkg->s3_path !== '', 404);

        return $pkg;
    }
}
