<?php

namespace Tests\Unit;

use App\Services\Accounting\AccountingException;
use App\Services\Documents\AttachmentService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AttachmentServiceTest extends TestCase
{
    private AttachmentService $attachments;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->attachments = new AttachmentService();

        Schema::create('invoices', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->default(1);
            $t->string('type')->default('sale');
        });
        Schema::create('attachments', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->default(1);
            $t->string('attachable_type', 100);
            $t->unsignedBigInteger('attachable_id');
            $t->string('file_name', 255);
            $t->string('mime_type', 100);
            $t->unsignedBigInteger('size_bytes')->default(0);
            $t->string('storage_path', 500);
            $t->timestamps();
        });

        DB::table('invoices')->insert([
            ['id' => 10, 'tenant_id' => 1, 'type' => 'sale'],
            ['id' => 20, 'tenant_id' => 2, 'type' => 'sale'],
        ]);
    }

    public function test_a_pdf_is_stored_privately_and_listed_for_its_tenant(): void
    {
        $file = UploadedFile::fake()->create('فاتورة-10.pdf', 120, 'application/pdf');

        $row = $this->attachments->store(1, 'invoice', 10, $file, 7);

        $this->assertSame('فاتورة-10.pdf', $row->file_name);
        $this->assertSame('application/pdf', $row->mime_type);
        $this->assertStringStartsWith('tenants/1/attachments/invoice/10/', $row->storage_path);
        Storage::disk('local')->assertExists($row->storage_path);
        $this->assertFileExists($this->attachments->absolutePath($row));

        $this->assertCount(1, $this->attachments->listing(1));
        $this->assertCount(0, $this->attachments->listing(2), 'another tenant must not see this attachment');
    }

    public function test_an_unlisted_mime_type_is_refused(): void
    {
        $file = UploadedFile::fake()->create('payload.exe', 10, 'application/x-msdownload');

        $this->expectException(AccountingException::class);
        $this->attachments->store(1, 'invoice', 10, $file);
    }

    public function test_an_oversized_file_is_refused(): void
    {
        $file = UploadedFile::fake()->create('big.pdf', 11 * 1024, 'application/pdf'); // 11 MB

        $this->expectException(AccountingException::class);
        $this->attachments->store(1, 'invoice', 10, $file);
    }

    public function test_cannot_attach_to_another_tenants_document(): void
    {
        $file = UploadedFile::fake()->create('x.pdf', 10, 'application/pdf');

        $this->expectException(ModelNotFoundException::class);
        $this->attachments->store(1, 'invoice', 20, $file);
    }

    public function test_delete_removes_the_row_and_the_file_and_respects_tenancy(): void
    {
        $file = UploadedFile::fake()->create('scan.pdf', 20, 'application/pdf');
        $row = $this->attachments->store(1, 'invoice', 10, $file);
        $path = $row->storage_path;

        try {
            $this->attachments->delete(2, $row->id);
            $this->fail('Another tenant must not delete this attachment.');
        } catch (ModelNotFoundException $e) {
            // expected
        }

        $this->assertDatabaseHas('attachments', ['id' => $row->id]);

        $this->attachments->delete(1, $row->id);

        $this->assertDatabaseMissing('attachments', ['id' => $row->id]);
        Storage::disk('local')->assertMissing($path);
    }

    public function test_a_path_laden_filename_cannot_escape_the_tenant_directory(): void
    {
        $file = UploadedFile::fake()->create('../../evil.pdf', 10, 'application/pdf');

        $row = $this->attachments->store(1, 'invoice', 10, $file);

        $this->assertStringNotContainsString('..', $row->storage_path);
        $this->assertStringStartsWith('tenants/1/attachments/invoice/10/', $row->storage_path);
    }
}
