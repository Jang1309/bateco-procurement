<?php

namespace Tests\Unit\QuoteManagement;

use App\Models\QuotationAttachment;
use App\Services\QuoteManagement\QuotationAttachmentService;
use App\Services\QuoteManagement\QuotationRequestService;
use App\Services\QuoteManagement\QuotationService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Mockery;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class QuotationAttachmentServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (! extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('Needs pdo_sqlite.');
        }
        // Never touch the real procurement database.
        config(['database.connections.procurement' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        DB::purge('procurement');
        $schema = Schema::connection('procurement');
        $schema->create('quotations', fn (Blueprint $table) => $table->id());
        $schema->create('quotation_attachments', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('quotation_id');
            $table->string('original_name');
            $table->string('file_path');
            $table->unsignedBigInteger('file_size');
            $table->unsignedBigInteger('uploaded_by_user_id');
            $table->timestamps();
        });
        Storage::fake('local');
    }

    protected function tearDown(): void
    {
        DB::purge('procurement');
        parent::tearDown();
    }

    public function test_supplier_manages_documents_of_its_own_open_quotation(): void
    {
        $quotations = Mockery::mock(QuotationService::class);
        $quotations->shouldReceive('assertSupplierOwnsQuotation')->andReturnNull();
        $quotations->shouldReceive('assertSupplierCanEditQuotation')->andReturnNull();
        $service = new QuotationAttachmentService($quotations, Mockery::mock(QuotationRequestService::class));
        $file = static fn (): UploadedFile => UploadedFile::fake()->createWithContent('Chứng chỉ CO.PDF', '%PDF-1.7');

        $stored = $service->store($file(), 31, 42, 7);
        $this->assertSame('Chứng chỉ CO.PDF', $stored['original_name']);
        $this->assertSame([$stored], $service->listForSupplier(31, 42));
        $this->assertSame([], $service->listForSupplier(32, 42));
        $this->assertSame('application/pdf', $service->downloadForSupplier($stored['id'], 31, 42)->headers->get('Content-Type'));

        // A document of another quotation is unreachable even with a valid id.
        foreach (['downloadForSupplier', 'delete'] as $method) {
            try {
                $service->{$method}($stored['id'], 32, 42);
                $this->fail($method);
            } catch (HttpException $exception) {
                $this->assertSame(404, $exception->getStatusCode());
            }
        }

        for ($i = 1; $i < QuotationAttachmentService::MAX_FILES; $i++) {
            $service->store($file(), 31, 42, 7);
        }
        try {
            $service->store($file(), 31, 42, 7);
            $this->fail('Accepted too many files.');
        } catch (HttpException $exception) {
            $this->assertSame(422, $exception->getStatusCode());
        }
        $this->assertCount(QuotationAttachmentService::MAX_FILES, Storage::disk('local')->allFiles());

        $service->delete($stored['id'], 31, 42);
        $this->assertCount(QuotationAttachmentService::MAX_FILES - 1, Storage::disk('local')->allFiles());
        $this->assertNull(QuotationAttachment::query()->find($stored['id']));
    }

    public function test_closed_quotation_accepts_no_changes(): void
    {
        $quotations = Mockery::mock(QuotationService::class);
        $quotations->shouldReceive('assertSupplierCanEditQuotation')->once()->andThrow(ValidationException::withMessages(['items' => ['closed']]));
        $service = new QuotationAttachmentService($quotations, Mockery::mock(QuotationRequestService::class));

        $this->expectException(ValidationException::class);
        try {
            $service->store(UploadedFile::fake()->createWithContent('a.pdf', '%PDF-1.7'), 31, 42, 7);
        } finally {
            $this->assertSame([], Storage::disk('local')->allFiles());
        }
    }
}
