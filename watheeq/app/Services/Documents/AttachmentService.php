<?php

namespace App\Services\Documents;

use App\Services\Accounting\AccountingException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * §11-05 — attachments for business documents.
 *
 * Files are private by design: an invoice scan or a signed PO is commercial data.
 * They are written to the local (private) disk and streamed back through an
 * authorised route, never exposed through a public storage symlink.
 */
class AttachmentService
{
    public const MAX_BYTES = 10 * 1024 * 1024;

    /** Whitelist, not a blacklist: anything not listed is refused. */
    public const ALLOWED_MIMES = [
        'application/pdf',
        'image/jpeg',
        'image/png',
        'image/webp',
        'application/msword',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/vnd.ms-excel',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'text/csv',
        'text/plain',
    ];

    /** attachable key => [table, label]. The table must carry tenant_id. */
    public const ATTACHABLE = [
        'invoice' => ['table' => 'invoices', 'label' => 'فاتورة'],
        'purchase_order' => ['table' => 'purchase_orders', 'label' => 'أمر شراء'],
        'project' => ['table' => 'projects', 'label' => 'مشروع'],
        'contact' => ['table' => 'contacts', 'label' => 'عميل / مورد'],
        'expense' => ['table' => 'expenses', 'label' => 'سند صرف'],
        'cheque' => ['table' => 'cheques', 'label' => 'شيك'],
    ];

    public function store(int $tenantId, string $type, int $documentId, UploadedFile $file, ?int $userId = null): object
    {
        $table = $this->tableFor($type);

        if (!$file->isValid()) {
            throw new AccountingException(t('تعذّر رفع الملف، أعد المحاولة.'));
        }
        if ($file->getSize() > self::MAX_BYTES) {
            throw new AccountingException(t('حجم الملف يتجاوز الحد المسموح (10 ميغابايت).'));
        }

        $mime = (string) $file->getMimeType();
        if (!in_array($mime, self::ALLOWED_MIMES, true)) {
            throw new AccountingException(t('نوع الملف غير مسموح. المسموح: PDF، صور، Word، Excel، CSV، نص.'));
        }

        if (!DB::table($table)->where('tenant_id', $tenantId)->where('id', $documentId)->exists()) {
            throw new ModelNotFoundException(t('المستند غير موجود.'));
        }

        $original = $this->safeName($file->getClientOriginalName());
        $extension = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: 'bin');
        $extension = preg_replace('/[^a-z0-9]/', '', $extension) ?: 'bin';

        $directory = sprintf('tenants/%d/attachments/%s/%d', $tenantId, $type, $documentId);
        $stored = $directory . '/' . Str::uuid()->toString() . '.' . $extension;

        Storage::disk('local')->putFileAs($directory, $file, basename($stored));

        $id = DB::table('attachments')->insertGetId([
            'tenant_id' => $tenantId,
            'attachable_type' => $type,
            'attachable_id' => $documentId,
            'file_name' => $original,
            'mime_type' => $mime,
            'size_bytes' => (int) $file->getSize(),
            'storage_path' => $stored,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return DB::table('attachments')->where('id', $id)->first();
    }

    /** @return \Illuminate\Support\Collection<int,object> */
    public function listing(int $tenantId, int $limit = 100)
    {
        return DB::table('attachments')
            ->where('tenant_id', $tenantId)
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    public function find(int $tenantId, int $id): object
    {
        $row = DB::table('attachments')->where('tenant_id', $tenantId)->where('id', $id)->first();
        if (!$row) {
            throw new ModelNotFoundException(t('المرفق غير موجود.'));
        }

        return $row;
    }

    public function absolutePath(object $attachment): string
    {
        $path = Storage::disk('local')->path($attachment->storage_path);
        if (!is_file($path)) {
            throw new ModelNotFoundException(t('ملف المرفق مفقود من التخزين.'));
        }

        return $path;
    }

    public function delete(int $tenantId, int $id): void
    {
        $row = $this->find($tenantId, $id);

        DB::table('attachments')->where('id', $row->id)->delete();
        Storage::disk('local')->delete($row->storage_path);
    }

    public function tableFor(string $type): string
    {
        if (!isset(self::ATTACHABLE[$type])) {
            throw new AccountingException(t('نوع المستند غير مدعوم للمرفقات.'));
        }

        return self::ATTACHABLE[$type]['table'];
    }

    /** Strip any path component and control characters from the uploaded name. */
    private function safeName(string $name): string
    {
        $name = basename(str_replace('\\', '/', $name));
        $name = preg_replace('/[\x00-\x1F\x7F]/u', '', $name) ?? $name;
        $name = trim($name);

        return $name === '' ? 'attachment' : mb_substr($name, 0, 200);
    }
}
