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

/**
 * Stesso player dell'allievo. I file escono da tenant.scorm.asset e il runtime non invia i tempi.
 */
final class ScormPreviewController extends Controller
{
    public function show(Module $module, Lesson $lesson): Response
    {
        abort_unless($lesson->module_id === $module->id, 404);
        abort_unless($lesson->type === LessonType::Scorm, 404);

        $lesson->loadMissing('scormPackage');
        $pkg = $lesson->scormPackage;
        abort_unless($pkg instanceof ScormPackage, 404);
        abort_unless($pkg->status === ProcessingStatus::Ready, 404);
        abort_unless(is_string($pkg->s3_path) && $pkg->s3_path !== '', 404);

        return response()->view('tenant.admin.modules.scorm-preview', [
            'module' => $module,
            'lesson' => $lesson,
        ])->header('Permissions-Policy', ScormPackageAsset::FRAME_POLICY);
    }
}
