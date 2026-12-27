<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Ui;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/**
 * §16-02 — the English interface must never fall back to Arabic.
 *
 * Every runtime message (flash notice, validation error, exception text) is
 * written in Arabic at its call site and translated by App\Support\Ui. These
 * tests pin both halves: the catalogue covers every phrase actually used, and
 * switching the locale changes what the user sees — including messages raised
 * by a controller during a real request.
 */
class BilingualMessagesTest extends TestCase
{
    use RefreshDatabase;

    private object $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\DatabaseSeeder::class);
        $this->tenant = DB::table('tenants')->first();

        DB::table('users')->insert([
            'name' => 'Test Admin', 'username' => 'testadmin',
            'email' => 'testadmin@local.test',
            'password' => bcrypt('TempCheck2026!'),
            'role' => 'admin', 'role_name_ar' => 'مدير النظام',
            'tenant_id' => $this->tenant->id, 'is_active' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        Ui::flush();
    }

    /**
     * Every Arabic phrase handed to t() in app/ or in a Blade view has an
     * English entry. A new message added without its translation fails here.
     */
    public function test_every_runtime_message_has_an_english_translation(): void
    {
        $missing = [];

        foreach ([app_path(), resource_path('views')] as $root) {
            $files = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS)
            );

            foreach ($files as $file) {
                if (!$file->isFile() || !str_ends_with($file->getFilename(), '.php')) {
                    continue;
                }

                $source = (string) file_get_contents($file->getPathname());
                if (!preg_match_all('/\bt\(\s*([\'"])((?:\\\\.|(?!\1).)*)\1/u', $source, $matches)) {
                    continue;
                }

                foreach ($matches[2] as $phrase) {
                    $phrase = trim($phrase);
                    if ($phrase === '' || !preg_match('/[\x{0600}-\x{06FF}]/u', $phrase)) {
                        continue;
                    }
                    if (!Ui::has($phrase)) {
                        $missing[$phrase] = str_replace(base_path() . DIRECTORY_SEPARATOR, '', $file->getPathname());
                    }
                }
            }
        }

        $this->assertSame([], $missing, 'Arabic interface phrases with no English entry: ' . implode(', ', array_keys($missing)));
    }

    /** English substitutes the caller's values instead of dropping them. */
    public function test_english_messages_keep_their_placeholders(): void
    {
        app()->setLocale('en');
        Ui::flush();

        $message = t('تم حفظ الفاتورة (:no) وترحيل القيد المحاسبي وحركة المخزون بدقة!', ['no' => 'INV-2026-0001']);

        $this->assertStringContainsString('INV-2026-0001', $message);
        $this->assertSame('Invoice (INV-2026-0001) saved; its journal entry and stock movement were posted.', $message);
        $this->assertDoesNotMatchRegularExpression('/[\x{0600}-\x{06FF}]/u', $message);
    }

    /** Arabic is still the source language when the interface is Arabic. */
    public function test_arabic_messages_are_returned_unchanged(): void
    {
        app()->setLocale('ar');
        Ui::flush();

        $arabic = 'تم حفظ الفاتورة (:no) وترحيل القيد المحاسبي وحركة المخزون بدقة!';

        $this->assertSame(
            'تم حفظ الفاتورة (INV-1) وترحيل القيد المحاسبي وحركة المخزون بدقة!',
            t($arabic, ['no' => 'INV-1'])
        );
    }

    /** A controller's flash notice follows the locale of the request. */
    public function test_controller_flash_messages_are_english_in_english_mode(): void
    {
        $user = User::where('role', 'admin')->firstOrFail();

        $response = $this
            ->withSession([
                'active_user_id' => $user->id,
                'active_tenant_id' => $this->tenant->id,
                'locale' => 'en',
            ])
            ->post('/vouchers/payment-editor', [
                'voucher_no' => 'PV-EN-001',
                'date' => now()->toDateString(),
                'expense_account' => 'مصروفات عمومية وإدارية',
                'cash_amount' => '125.000',
            ]);

        $response->assertRedirect();
        $flash = (string) session('success');

        $this->assertNotSame('', $flash, 'the voucher must flash a confirmation');
        $this->assertDoesNotMatchRegularExpression('/[\x{0600}-\x{06FF}]/u', $flash);
        $this->assertSame('Payment voucher saved and journal entries/cheques posted!', $flash);
    }

    /** The same flash notice stays Arabic for an Arabic request. */
    public function test_controller_flash_messages_stay_arabic_in_arabic_mode(): void
    {
        $user = User::where('role', 'admin')->firstOrFail();

        $this->withSession([
            'active_user_id' => $user->id,
            'active_tenant_id' => $this->tenant->id,
            'locale' => 'ar',
        ])->post('/vouchers/payment-editor', [
            'voucher_no' => 'PV-AR-001',
            'date' => now()->toDateString(),
            'expense_account' => 'مصروفات عمومية وإدارية',
            'cash_amount' => '125.000',
        ])->assertRedirect();

        $this->assertMatchesRegularExpression('/[\x{0600}-\x{06FF}]/u', (string) session('success'));
    }
}
