<?php

namespace App\Http\Middleware;

use App\Http\Responses\ApiJson;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use PhpOffice\PhpSpreadsheet\IOFactory;
use RuntimeException;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Response;

final class ScanUploads
{
    private const MAX_SCAN_BYTES = 2147483647;

    private const IMAGE_MIMES = [
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'webp' => 'image/webp',
    ];

    private const CONVERTIBLE_IMAGE_EXTENSIONS = ['heic', 'heif', 'avif', 'gif'];

    public function handle(Request $request, Closure $next, string ...$extensions): Response
    {
        $original = $request->request->all()['original_filename'] ?? null;
        $uploads = [];
        foreach ($this->files($request->files->all()) as $file) {
            $extension = strtolower($file->getClientOriginalExtension());
            if (
                ! $file->isValid()
                || $this->validatedBasename($file->getClientOriginalPath()) !== $file->getClientOriginalName()
                || ! in_array($extension, $extensions, true)
            ) {
                return ApiJson::error($request, 422, 'INVALID_UPLOAD', __('uploads.invalid'));
            }

            $path = $file->getRealPath();
            $size = $file->getSize();
            if ($path === false || $size === false || $size < 1 || $size > self::MAX_SCAN_BYTES) {
                return ApiJson::error($request, 422, 'INVALID_UPLOAD_SIZE', __('uploads.size'));
            }

            $uploads[] = ['path' => $path, 'extension' => $extension, 'name' => $file->getClientOriginalName()];
        }

        if ($original !== null && (count($uploads) !== 1 || ! $this->validImageSource($original, $uploads[0]['name']))) {
            return ApiJson::error($request, 422, 'INVALID_UPLOAD', __('uploads.invalid'));
        }

        foreach ($uploads as ['path' => $path]) {
            try {
                $result = Process::timeout((int) config('uploads.scan_timeout'))->run([
                    config('uploads.scanner'),
                    '--no-summary',
                    '--max-filesize='.self::MAX_SCAN_BYTES,
                    '--max-scansize='.self::MAX_SCAN_BYTES,
                    '--max-scantime=0',
                    '--alert-exceeds-max=yes',
                    '--alert-encrypted=yes',
                    '--',
                    $path,
                ]);
            } catch (RuntimeException $exception) {
                Log::warning('Upload antivirus could not run.', ['exception_type' => $exception::class]);

                return ApiJson::error($request, 503, 'UPLOAD_SCAN_UNAVAILABLE', __('uploads.unavailable'));
            }

            if ($result->exitCode() === 1) {
                return ApiJson::error($request, 422, 'UNSAFE_UPLOAD', __('uploads.unsafe'));
            }

            if (! $result->successful() || ! str_ends_with(rtrim($result->output()), ': OK')) {
                Log::warning('Upload antivirus did not return a clean verdict.', ['exit_code' => $result->exitCode()]);

                return ApiJson::error($request, 503, 'UPLOAD_SCAN_UNAVAILABLE', __('uploads.unavailable'));
            }
        }

        foreach ($uploads as ['path' => $path, 'extension' => $extension]) {
            if (! $this->matchesContent($path, $extension)) {
                return ApiJson::error($request, 422, 'INVALID_UPLOAD', __('uploads.invalid'));
            }
        }

        return $next($request);
    }

    private function validatedBasename(mixed $path): ?string
    {
        if (! is_string($path) || preg_match('~[:\p{Cc}\p{Cf}\x{2024}\x{3002}\x{FE52}\x{FF0E}\x{FF61}]~u', $path) !== 0) {
            return null;
        }

        $segments = explode('/', str_replace(chr(92), '/', $path));
        $name = array_pop($segments);
        foreach ($segments as $folder) {
            if ($folder === '' || rtrim($folder, " .") !== $folder) {
                return null;
            }
        }

        // Ignore dots in ordinary folder names, and require exactly one dot in the actual file name.
        return preg_match('~\A[^.]+\.[A-Za-z0-9]+\z~u', $name) === 1 ? $name : null;
    }

    private function validImageSource(mixed $original, string $uploaded): bool
    {
        $name = $this->validatedBasename($original);
        if ($name === null) {
            return false;
        }

        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));

        return (isset(self::IMAGE_MIMES[$extension]) || in_array($extension, self::CONVERTIBLE_IMAGE_EXTENSIONS, true))
            && ($name === $uploaded || $uploaded === pathinfo($name, PATHINFO_FILENAME).'.jpg');
    }

    private function matchesContent(string $path, string $extension): bool
    {
        if (isset(self::IMAGE_MIMES[$extension])) {
            return (new \finfo(FILEINFO_MIME_TYPE))->file($path) === self::IMAGE_MIMES[$extension];
        }

        $header = file_get_contents($path, false, null, 0, 8);
        $signature = match ($extension) {
            'xls', 'doc' => hex2bin('d0cf11e0a1b11ae1'),
            'xlsx', 'docx' => hex2bin('504b0304'),
            'pdf' => '%PDF-',
            default => null,
        };
        if (! is_string($header) || $signature === null || ! str_starts_with($header, $signature)) {
            return false;
        }

        if ($extension === 'pdf') {
            return true;
        }
        if ($extension === 'doc') {
            // Stream names in the old Office container are UTF-16LE.
            return str_contains((string) file_get_contents($path), mb_convert_encoding('WordDocument', 'UTF-16LE', 'UTF-8'));
        }
        if ($extension === 'docx') {
            $zip = new \ZipArchive;

            return $zip->open($path, \ZipArchive::RDONLY) === true && $zip->locateName('word/document.xml') !== false;
        }

        try {
            return IOFactory::createReader(ucfirst($extension))->canRead($path);
        } catch (\PhpOffice\PhpSpreadsheet\Exception) {
            return false;
        }
    }

    /** @return iterable<UploadedFile> */
    private function files(array $entries): iterable
    {
        foreach ($entries as $entry) {
            if (is_array($entry)) {
                yield from $this->files($entry);
            } elseif ($entry instanceof UploadedFile) {
                yield $entry;
            }
        }
    }
}
