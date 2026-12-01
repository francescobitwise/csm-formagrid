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
 * Anteprima admin: il pacchetto resta sul sito. Il bucket non viene aperto nel browser.
 */
final class ScormPreviewController extends Controller
{
    public function __construct(
        private readonly ScormPackageAsset $assets,
    ) {}

    public function show(Module $module, Lesson $lesson): Response
    {
        $pkg = $this->readyPackage($module, $lesson);
        $launchPath = $this->assets->launchRelativePath($pkg);

        $slideW = (int) (data_get($pkg->manifest, 'slide_width') ?: 16);
        $slideH = (int) (data_get($pkg->manifest, 'slide_height') ?: 9);
        if ($slideW < 1 || $slideH < 1) {
            $slideW = 16;
            $slideH = 9;
        }

        return response()->view('tenant.admin.modules.scorm-preview', [
            'module' => $module,
            'lesson' => $lesson,
            'slideW' => $slideW,
            'slideH' => $slideH,
            'frameUrl' => route('tenant.admin.modules.lessons.scorm.file', [
                'module' => $module,
                'lesson' => $lesson,
                'path' => $launchPath,
            ]),
        ]);
    }

    public function asset(Module $module, Lesson $lesson, ?string $path = null): Response|StreamedResponse
    {
        $pkg = $this->readyPackage($module, $lesson);

        return $this->assets->respond($pkg, $path);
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
