<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Tenant\ScormPackage;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Serve i file di un pacchetto SCORM dal disco media, restando sull'origine dell'app.
 * Un URL firmato del bucket copre solo il file di launch: i riferimenti relativi (js, css, media) restano chiusi.
 */
final class ScormPackageAsset
{
    /**
     * Chrome blocca unload negli iframe se la pagina non lo riabilita.
     * Senza questo header il player SCORM si ferma all'avvio.
     */
    public const FRAME_POLICY = 'unload=(self), autoplay=(self)';
    public function launchRelativePath(ScormPackage $pkg): string
    {
        $fromManifest = data_get($pkg->manifest, 'launch_path');
        if (is_string($fromManifest) && $fromManifest !== '') {
            return ltrim(str_replace('\\', '/', $fromManifest), '/');
        }

        $launchKey = ltrim((string) $pkg->s3_path, '/');
        $rootPrefix = $this->packageRootPrefix($launchKey, (string) $pkg->id);

        if (str_starts_with($launchKey, $rootPrefix)) {
            return substr($launchKey, strlen($rootPrefix));
        }

        return basename($launchKey);
    }

    public function respond(ScormPackage $pkg, ?string $path): Response|StreamedResponse
    {
        $objectKey = $this->resolveObjectKey((string) $pkg->s3_path, (string) $pkg->id, $path);

        /** @var FilesystemAdapter $disk */
        $disk = Storage::disk(MediaStorage::disk());

        return $this->streamAsset($disk, $objectKey);
    }

    private function resolveObjectKey(string $launchS3Path, string $packageId, ?string $path): string
    {
        $launchKey = ltrim($launchS3Path, '/');
        $rootPrefix = $this->packageRootPrefix($launchKey, $packageId);

        $launchRel = str_starts_with($launchKey, $rootPrefix)
            ? substr($launchKey, strlen($rootPrefix))
            : basename($launchKey);

        $requested = $path !== null && $path !== ''
            ? ltrim($path, '/')
            : $launchRel;

        $normalized = $this->normalizePath($requested);
        abort_if($normalized === null, 400);

        return $rootPrefix.$normalized;
    }

    private function packageRootPrefix(string $launchS3Path, string $packageId): string
    {
        $tenantId = (string) (tenant('id') ?? '');
        if ($tenantId !== '') {
            return "tenants/{$tenantId}/scorm/{$packageId}/";
        }

        $launchKey = ltrim($launchS3Path, '/');
        $dir = trim(str_replace('\\', '/', dirname($launchKey)), '/');

        return $dir !== '' ? ($dir.'/') : '';
    }

    /**
     * Normalizza un path relativo dentro il pacchetto (consente ".." senza uscire dalla root).
     */
    private function normalizePath(string $path): ?string
    {
        $p = str_replace('\\', '/', trim($path));
        if ($p === '') {
            return null;
        }

        $parts = array_values(array_filter(explode('/', $p), fn ($x) => $x !== ''));
        $out = [];
        foreach ($parts as $seg) {
            if ($seg === '.') {
                continue;
            }
            if ($seg === '..') {
                if ($out === []) {
                    return null;
                }
                array_pop($out);

                continue;
            }
            $out[] = $seg;
        }

        return implode('/', $out);
    }

    private function streamAsset(FilesystemAdapter $disk, string $objectKey): Response|StreamedResponse
    {
        $key = ltrim($objectKey, '/');
        $mime = $this->guessMimeType($key);
        $ext = strtolower(pathinfo($key, PATHINFO_EXTENSION) ?: '');

        if (in_array($ext, ['html', 'htm'], true)) {
            $html = $disk->get($key);
            abort_unless(is_string($html) && $html !== '', 404);

            $html = $this->injectScormApiShim($html);

            return response($html, 200, [
                'Content-Type' => $mime,
                'Cache-Control' => 'no-store',
                'X-Content-Type-Options' => 'nosniff',
                'Permissions-Policy' => self::FRAME_POLICY,
            ]);
        }

        $stream = $disk->readStream($key);
        abort_unless(is_resource($stream), 404);

        return response()->stream(function () use ($stream) {
            fpassthru($stream);
            fclose($stream);
        }, 200, [
            'Content-Type' => $mime,
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function injectScormApiShim(string $html): string
    {
        $html = preg_replace('/\s(?:onunload)\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $html) ?? $html;
        $shim = <<<'HTML'
<script>(function(){try{var p=window.parent;if(p&&p!==window){window.API=window.API||p.API;window.API_1484_11=window.API_1484_11||p.API_1484_11;}}catch(e){}try{var add=EventTarget.prototype.addEventListener,rem=EventTarget.prototype.removeEventListener;function map(t){return t==="unload"?"pagehide":t;}EventTarget.prototype.addEventListener=function(t,l,o){return add.call(this,map(t),l,o);};EventTarget.prototype.removeEventListener=function(t,l,o){return rem.call(this,map(t),l,o);};var slot=null;Object.defineProperty(window,"onunload",{configurable:true,enumerable:true,get:function(){return slot;},set:function(fn){slot=typeof fn==="function"?fn:null;window.onpagehide=slot;}});}catch(e){}try{var play=HTMLMediaElement.prototype.play;HTMLMediaElement.prototype.play=function(){var el=this,res=play.apply(el,arguments);if(!res||typeof res.catch!=="function")return res;return res.catch(function(err){if(!err||err.name!=="NotAllowedError")throw err;el.muted=true;el.setAttribute("playsinline","");return play.call(el);});};}catch(e){}})();</script>
HTML;
        $fitCss = '<style id="csm-scorm-fit">html,body{margin:0!important;padding:0!important;width:100%!important;height:100%!important;overflow:hidden!important;}</style>';
        $inject = $fitCss.$shim;

        if (stripos($html, '<head') !== false) {
            $out = preg_replace('#(<head\b[^>]*>)#i', '$1'.$inject, $html, 1);
            if (is_string($out) && $out !== '') {
                return $out;
            }
        }

        return $inject.$html;
    }

    private function guessMimeType(string $path): string
    {
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION) ?: '');

        return match ($ext) {
            'html', 'htm' => 'text/html; charset=UTF-8',
            'js', 'mjs' => 'application/javascript; charset=UTF-8',
            'css' => 'text/css; charset=UTF-8',
            'json' => 'application/json; charset=UTF-8',
            'xml' => 'application/xml; charset=UTF-8',
            'txt' => 'text/plain; charset=UTF-8',
            'svg' => 'image/svg+xml',
            'png' => 'image/png',
            'jpg', 'jpeg' => 'image/jpeg',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            'mp3' => 'audio/mpeg',
            'wav' => 'audio/wav',
            'mp4' => 'video/mp4',
            'webm' => 'video/webm',
            'woff' => 'font/woff',
            'woff2' => 'font/woff2',
            'ttf' => 'font/ttf',
            'otf' => 'font/otf',
            default => 'application/octet-stream',
        };
    }
}
