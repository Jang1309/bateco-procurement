<?php

namespace Tests\Unit;

use App\Http\Middleware\AuthenticateViaAuth;
use App\Http\Middleware\EnsureAppBoundToken;
use App\Http\Middleware\EnsureInternalFunction;
use App\Http\Middleware\EnsureInternalUser;
use App\Http\Middleware\EnsureSupplierUser;
use App\Http\Middleware\ScanUploads;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Route;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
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
            ['../app.jpg'],
            ['folder./app.jpg'],
            ['folder /app.jpg'],
            ["folder\x00/app.jpg"],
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

        $first = UploadedFile::fake()->image('album.v1/first.JPG', 8, 8);
        $second = UploadedFile::fake()->image('album.v1/sub/second.jpg', 8, 8);
        $response = $this->upload([
            'album' => [
                $first,
                ['nested' => $second],
            ],
        ]);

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

    public function test_camera_conversion_keeps_the_original_relative_path_and_name(): void
    {
        Process::fake(['*' => Process::result(output: 'sample: OK')]);
        $response = $this->upload(
            ['file' => UploadedFile::fake()->image('Ảnh kiểm kê.jpg', 8, 8)],
            ['original_filename' => 'album.v1/sub/Ảnh kiểm kê.HEIC'],
        );

        self::assertSame(204, $response->getStatusCode());

        foreach (['album/sub/Ảnh kiểm kê.exe', 'album/../Ảnh kiểm kê.HEIC', 'album/sub/other.HEIC'] as $name) {
            $response = $this->upload(
                ['file' => UploadedFile::fake()->image('Ảnh kiểm kê.jpg', 8, 8)],
                ['original_filename' => $name],
            );
            self::assertSame(422, $response->getStatusCode(), $name);
        }

        Process::assertRanTimes(fn () => true, 1);
    }

    public function test_clean_verdict_does_not_accept_content_that_mismatches_the_extension(): void
    {
        Process::fake(['*' => Process::result(output: 'sample: OK')]);
        $response = $this->upload([
            'file' => UploadedFile::fake()->createWithContent('picture.jpg', 'Inert text fixture, not an image'),
        ]);

        self::assertSame(422, $response->getStatusCode());
        self::assertSame('INVALID_UPLOAD', $response->getData(true)['error']['code']);
        Process::assertRanTimes(fn () => true, 1);
    }

    public function test_clean_xls_and_xlsx_are_recognized_from_their_content(): void
    {
        Process::fake(['*' => Process::result(output: 'sample: OK')]);
        $book = new Spreadsheet;
        $book->getActiveSheet()->setCellValue('A1', 'Procurement');
        foreach (['xls', 'xlsx'] as $extension) {
            $stream = fopen('php://temp', 'w+b');
            try {
                IOFactory::createWriter($book, ucfirst($extension))->save($stream);
                rewind($stream);
                $workbook = UploadedFile::fake()->createWithContent('template.'.$extension, stream_get_contents($stream));
                self::assertSame(204, $this->upload(['file' => $workbook], [], $extension)->getStatusCode(), $extension);
            } finally {
                fclose($stream);
            }
        }
        $book->disconnectWorksheets();
    }

    public function test_documents_are_recognized_from_their_content(): void
    {
        Process::fake(['*' => Process::result(output: 'sample: OK')]);
        $zip = static function (string $entry): string {
            $path = tempnam(sys_get_temp_dir(), 'doc');
            $archive = new \ZipArchive;
            $archive->open($path, \ZipArchive::OVERWRITE);
            $archive->addFromString($entry, '<xml/>');
            $archive->close();
            $bytes = (string) file_get_contents($path);
            unlink($path);

            return $bytes;
        };
        $ole = (string) hex2bin('d0cf11e0a1b11ae1');
        $cases = [
            ['pdf', "%PDF-1.7\n", 204],
            ['pdf', '<html></html>', 422],
            ['docx', $zip('word/document.xml'), 204],
            ['docx', $zip('xl/workbook.xml'), 422],
            ['doc', $ole.mb_convert_encoding('WordDocument', 'UTF-16LE', 'UTF-8'), 204],
            ['doc', $ole.'Workbook', 422],
        ];
        foreach ($cases as [$extension, $content, $status]) {
            $file = UploadedFile::fake()->createWithContent('Chứng chỉ.'.$extension, $content);
            self::assertSame($status, $this->upload(['file' => $file], [], $extension)->getStatusCode(), $extension.' '.$status);
        }
    }

    public function test_upload_to_a_route_without_a_scan_allowlist_never_reaches_the_handler(): void
    {
        Route::middleware('api')->post('/api/test/undeclared-upload', static fn () => response()->noContent());
        Route::middleware(['api', 'uploads.scan:jpg'])->post('/api/test/declared-upload', static fn () => response()->noContent());
        Process::fake(['*' => Process::result(output: 'sample: OK')]);

        foreach (['undeclared-upload' => 422, 'declared-upload' => 204] as $route => $status) {
            $this->post('/api/test/'.$route, ['file' => UploadedFile::fake()->image('photo.jpg', 8, 8)], ['Accept' => 'application/json'])
                ->assertStatus($status);
        }
        Process::assertRanTimes(fn () => true, 1);
    }

    #[DataProvider('uploadRoutes')]
    public function test_public_api_routes_reject_double_extensions_before_storage(string $uri, string $extension): void
    {
        $this->withoutMiddleware([
            AuthenticateViaAuth::class,
            EnsureAppBoundToken::class,
            EnsureInternalFunction::class,
            EnsureInternalUser::class,
            EnsureSupplierUser::class,
        ]);
        Process::fake();

        $this->post($uri, ['file' => UploadedFile::fake()->createWithContent('app.exe.'.$extension, 'Inert fixture')], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'INVALID_UPLOAD');
        Process::assertNothingRan();
    }

    public static function uploadRoutes(): array
    {
        $web = [
            ['/api/supplier/quotations/1/template', 'xlsx'],
            ['/api/supplier/quotations/1/attachments', 'pdf'],
            ['/api/imports/purchase-goods-prices', 'xls'],
            ['/api/inventory/sessions/1/import/preview', 'xlsx'],
            ['/api/inventory/sessions/1/book-quantities/import/preview', 'xlsx'],
            ['/api/inventory/chemicals/1/attachments', 'jpg'],
            ['/api/inventory/equipment/1/attachments', 'jpg'],
        ];

        return [...$web, ...array_map(static fn (array $route): array => ['/mobile'.$route[0], $route[1]], $web)];
    }

    private function upload(array $files, array $fields = [], string $extension = 'jpg'): Response
    {
        $request = Request::create('/api/test-uploads', 'POST', $fields, files: $files);

        return (new ScanUploads)->handle($request, static fn () => response()->noContent(), $extension);
    }
}
