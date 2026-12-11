<?php

namespace App\Http\Middleware;

use App\Http\Responses\ApiJson;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use RuntimeException;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Response;

final class ScanUploads
{
    private const MAX_SCAN_BYTES = 2147483647;

    public function handle(Request $request, Closure $next, string ...$extensions): Response
    {
        $originalName = $request->post('original_filename');
        if ($originalName !== null && ! $this->hasSingleExtension($originalName)) {
            return ApiJson::error($request, 422, 'INVALID_UPLOAD', __('uploads.invalid'));
        }

        $paths = [];
        foreach ($this->files($request->files->all()) as $file) {
            if (
                ! $file->isValid()
                || ! $this->hasSingleExtension($file->getClientOriginalName())
                || ! in_array(strtolower($file->getClientOriginalExtension()), $extensions, true)
            ) {
                return ApiJson::error($request, 422, 'INVALID_UPLOAD', __('uploads.invalid'));
            }

            $path = $file->getRealPath();
            $size = $file->getSize();
            if ($path === false || $size === false || $size < 1 || $size > self::MAX_SCAN_BYTES) {
                return ApiJson::error($request, 422, 'INVALID_UPLOAD_SIZE', __('uploads.size'));
            }

            $paths[] = $path;
        }

        foreach ($paths as $path) {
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

        return $next($request);
    }

    private function hasSingleExtension(mixed $name): bool
    {
        // Reject lookalike dots and invisible formatting before checking the ASCII extension.
        return is_string($name)
            && preg_match('~\A[^.:/\x{005C}\p{Cc}\p{Cf}\x{2024}\x{3002}\x{FE52}\x{FF0E}\x{FF61}]+\.[A-Za-z0-9]+\z~u', $name) === 1;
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
