<?php

namespace Tests\Feature;

use App\Importing\ManifestImporter;
use App\Models\ImportRecord;
use App\Models\Office;
use App\Models\RecordChange;
use App\Models\RecordIssue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

#[Group('reports')]
class LanguageTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_a_person_can_switch_language_and_it_is_remembered(): void
    {
        $this->actingAs($this->user('operations'));
        $this->get('/')->assertSee('dir="ltr"', false)->assertSee('Home');

        $this->from('/')->post(route('language', 'ar'))->assertRedirect('/');
        $this->get('/')->assertSee('dir="rtl"', false)->assertSee('الصفحة الرئيسية')->assertDontSee('Home');

        $this->from('/')->post(route('language', 'en'));
        $this->get('/')->assertSee('Home');
        $this->post('/language/fr')->assertNotFound();
    }

    public function test_the_browser_language_is_used_until_a_choice_is_made(): void
    {
        $this->withHeader('Accept-Language', 'ar-SA,ar;q=0.9')->get('/login')->assertSee('تسجيل الدخول');
    }

    public function test_upload_errors_are_in_arabic(): void
    {
        $this->actingAs($this->user('nho-entry'))->withSession(['locale' => 'ar'])->post(route('imports.store'), [])
            ->assertSessionHasErrors(['file' => 'حقل الملف مطلوب.']);
    }

    public function test_every_text_in_the_code_has_an_arabic_translation(): void
    {
        foreach ([...File::allFiles(app_path()), ...File::allFiles(resource_path('views'))] as $file) {
            preg_match_all("/(?:__\\(|(?='\:by ))'((?:[^'\\\\]|\\\\.)+)'/", $file->getContents(), $found);

            foreach ($found[1] as $text) {
                $this->assertTrue(Lang::hasForLocale($text, 'ar'), "No Arabic for \"{$text}\" in {$file->getFilename()}");
            }
        }
    }

    public function test_every_reason_from_the_real_files_is_shown_in_arabic(): void
    {
        Storage::fake();
        foreach (['NHO' => 'office-a-manifest.csv', 'IHS' => 'office-b-manifest.csv', 'APO' => 'office-c-export.json'] as $code => $file) {
            app(ManifestImporter::class)->import(Office::firstWhere('code', $code), file_get_contents(base_path("data/{$file}")), $file);
        }

        $texts = RecordChange::distinct()->pluck('reason')->merge(RecordIssue::distinct()->pluck('detail'));
        foreach ($texts as $text) {
            $this->assertTrue(Lang::hasForLocale($text, 'ar'), "No Arabic for \"{$text}\"");
        }

        $this->actingAs($this->user('operations'));
        $record = ImportRecord::whereRelation('office', 'code', 'IHS')->firstWhere('source_ref', 'Line 5');
        $this->withSession(['locale' => 'ar'])->get(route('records.show', $record))
            ->assertOk()
            ->assertSee('هذا الشخص في أكثر من مجموعة: IHS-G1 (السطر 5)، IHS-G4 (السطر 94). أيها الصحيحة؟');
        $this->get(route('imports.show', $record->manifest_import_id))->assertOk()->assertSee('صحّحه النظام');
    }

    public function test_dates_keep_their_order_inside_arabic_sentences(): void
    {
        $issue = new RecordIssue(['detail' => 'The birth date :date is after the arrival day.', 'params' => ['date' => '2029-07-28']]);

        $this->assertSame('The birth date 2029-07-28 is after the arrival day.', $issue->message());
        app()->setLocale('ar');
        $this->assertStringContainsString("\u{200E}2029-07-28\u{200E}", $issue->message());
    }
}
