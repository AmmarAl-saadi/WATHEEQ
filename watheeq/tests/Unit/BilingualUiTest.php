<?php

namespace Tests\Unit;

use App\Support\Ui;
use Tests\TestCase;

class BilingualUiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Ui::flush();
    }

    public function test_a_known_phrase_is_translated_in_english_and_kept_in_arabic(): void
    {
        app()->setLocale('en');
        $this->assertSame('Save', t('حفظ'));
        $this->assertSame('Balance sheet', t('الميزانية العمومية'));

        app()->setLocale('ar');
        $this->assertSame('حفظ', t('حفظ'));
    }

    public function test_an_untranslated_phrase_falls_back_to_its_arabic_source(): void
    {
        app()->setLocale('en');
        $this->assertSame('عبارة غير مترجمة بعد', t('عبارة غير مترجمة بعد'));
        $this->assertSame('', t('   '));
    }

    public function test_placeholders_can_be_replaced(): void
    {
        app()->setLocale('en');
        $this->assertSame('Hello Watheeq', t('مرحبا :name', ['name' => 'Watheeq']));
    }

    public function test_every_english_entry_is_a_non_empty_phrase_without_arabic_left_in_it(): void
    {
        $map = Ui::english();
        $this->assertGreaterThan(200, count($map), 'The interface dictionary must keep growing with the sweep.');

        foreach ($map as $source => $translation) {
            $this->assertMatchesRegularExpression('/[\x{0600}-\x{06FF}]/u', $source, "Source is not Arabic: {$source}");
            $this->assertNotSame('', trim($translation), "Empty translation for: {$source}");
            $this->assertDoesNotMatchRegularExpression('/[\x{0600}-\x{06FF}]/u', $translation, "English still contains Arabic: {$source}");
        }
    }

    public function test_the_shared_shell_calls_the_dictionary_instead_of_printing_arabic(): void
    {
        $layout = file_get_contents(resource_path('views/layouts/app.blade.php'));

        $this->assertGreaterThanOrEqual(70, substr_count($layout, "t('"));
        $this->assertStringNotContainsString("dir=\"rtl\"", $layout);
    }

    public function test_the_extract_command_reports_no_remaining_backlog(): void
    {
        // §16-02 is complete: every Arabic phrase in a view has an English
        // entry. This guards the sweep so a new screen cannot ship untranslated.
        $this->artisan('ui:extract')
            ->expectsOutputToContain('Missing occurrences: 0 across 0 file(s)')
            ->assertSuccessful();

        $report = storage_path('app/ui-missing.txt');
        $this->assertFileExists($report);
        $this->assertStringContainsString('Watheeq UI translation backlog', (string) file_get_contents($report));
    }
}
