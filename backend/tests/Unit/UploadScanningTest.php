<?php

namespace Tests\Unit;

use App\Http\Middleware\ScanUploads;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Process;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

final class UploadScanningTest extends TestCase
{
    #[DataProvider('invalidNames')]
    public function test_one_invalid_file_rejects_the_entire_folder_before_scanning(string $name): void
    {
        Process::fake();

        $response = $this->upload([
            'album' => [
                UploadedFile::fake()->createWithContent('album.v1/ok.JPG', 'clean'),
                ['nested' => UploadedFile::fake()->createWithContent("album.v1/sub/$name", 'invalid')],
            ],
        ]);

        self::assertSame(422, $response->getStatusCode());
        self::assertSame('INVALID_UPLOAD', $response->getData(true)['error']['code']);
        Process::assertNothingRan();
    }

    public static function invalidNames(): array
    {
        return [
            ['app.exe.jpg'],
            ['app.bat.jpg'],
            ['app.sh.jpg'],
            ['app.jpg.exe'],
            ['app.jpg.(exe)'],
            ['app.JPG.EXE'],
            ['app.exe'],
            ['app..jpg'],
            ['app.jpg.'],
            ['app.jpg '],
            ["app\u{FF0E}exe.jpg"],
            ["app\u{2024}exe.jpg"],
            ["app\u{202E}exe.jpg"],
            ['app:exe.jpg'],
        ];
    }

    public function test_converted_photo_keeps_its_original_name_subject_to_validation(): void
    {
        Process::fake(['*' => Process::result(output: 'sample: OK')]);

        $response = $this->upload(
            ['file' => UploadedFile::fake()->createWithContent('app.jpg', 'converted')],
            ['original_filename' => 'app.jpg.(exe)'],
        );

        self::assertSame(422, $response->getStatusCode());
        self::assertSame('INVALID_UPLOAD', $response->getData(true)['error']['code']);
        Process::assertNothingRan();
    }

    public function test_every_file_in_a_clean_folder_is_scanned(): void
    {
        Process::fake([
            '*' => Process::sequence()
                ->push(Process::result(output: 'first: OK'))
                ->push(Process::result(output: 'second: OK')),
        ]);

        $first = UploadedFile::fake()->createWithContent('album.v1/first.JPG', 'first');
        $second = UploadedFile::fake()->createWithContent('album.v1/sub/second.jpg', 'second');
        $response = $this->upload([
            'album' => [
                $first,
                ['nested' => $second],
            ],
        ], ['original_filename' => 'Ảnh kiểm kê.HEIC']);

        self::assertSame(204, $response->getStatusCode());
        Process::assertRanTimes(fn ($process) => in_array($first->getRealPath(), $process->command, true));
        Process::assertRanTimes(fn ($process) => in_array($second->getRealPath(), $process->command, true));
    }

    #[DataProvider('unsuccessfulScans')]
    public function test_unclean_or_unconfirmed_files_never_reach_the_handler(int $exitCode, string $output, int $status): void
    {
        Process::fake(['*' => Process::result(output: $output, exitCode: $exitCode)]);

        $response = $this->upload(['file' => UploadedFile::fake()->createWithContent('photo.jpg', 'sample')]);

        self::assertSame($status, $response->getStatusCode());
    }

    public static function unsuccessfulScans(): array
    {
        return [[1, 'sample: FOUND', 422], [2, 'scanner error', 503], [0, 'scan skipped', 503]];
    }

    private function upload(array $files, array $fields = []): Response
    {
        $request = Request::create('/api/test-uploads', 'POST', $fields, files: $files);

        return (new ScanUploads)->handle($request, static fn () => response()->noContent(), 'jpg');
    }
}
