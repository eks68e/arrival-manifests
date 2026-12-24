<?php

namespace Tests\Feature;

use App\Audit\RecordAudit;
use App\Enums\FieldOutcome;
use App\Importing\ManifestImporter;
use App\Models\ImportRecord;
use App\Models\Office;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

#[Group('reports')]
class AuditTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();

        foreach (['NHO' => 'office-a-manifest.csv', 'IHS' => 'office-b-manifest.csv', 'APO' => 'office-c-export.json'] as $code => $file) {
            app(ManifestImporter::class)->import(Office::firstWhere('code', $code), file_get_contents(base_path("data/{$file}")), $file);
        }
    }

    public function test_no_value_in_the_real_files_changed_without_a_recorded_reason(): void
    {
        $records = ImportRecord::with(['office', 'import.layout', 'group', 'changes', 'issues'])->get();
        $this->assertCount(567, $records);

        foreach ($records as $record) {
            foreach (app(RecordAudit::class)->lines($record) as $line) {
                $this->assertNotSame(FieldOutcome::Unexplained, $line->outcome, "{$record->source_ref} {$line->field}: {$line->before} became {$line->after}");

                if (! in_array($line->outcome, [FieldOutcome::Unchanged, FieldOutcome::NotGiven], true)) {
                    $this->assertNotEmpty($line->reasons, "{$record->source_ref} {$line->field} has no reason");
                }
            }
        }
    }

    public function test_a_line_shows_the_value_before_and_after(): void
    {
        $lines = $this->lines('NHO', 'Line 30');
        $this->assertSame(['c 0422649', 'C0422649', FieldOutcome::Format], [$lines['passport_no']->before, $lines['passport_no']->after, $lines['passport_no']->outcome]);
        $this->assertSame(['2027-05-05 06:30', '2027-05-04 06:30', FieldOutcome::Fixed], [$lines['arrival']->before, $lines['arrival']->after, $lines['arrival']->outcome]);
        $this->assertSame(FieldOutcome::Unchanged, $lines['birth_date']->outcome);

        $twoPassports = $this->lines('APO', 'APO-001234');
        $this->assertSame('U81262488, U86486245', $twoPassports['passport_no']->before);
        $this->assertSame('2028-06-13', $twoPassports['passport_expires']->after);

        $impossible = $this->lines('NHO', 'Line 135')['birth_date'];
        $this->assertSame(['2031-07-21', null, FieldOutcome::Problem], [$impossible->before, $impossible->after, $impossible->outcome]);
    }

    public function test_the_page_filters_records(): void
    {
        $this->actingAs($this->user('operations'));
        // At first only what was corrected or needs a review, and never a value that did not change.
        $corrected = ImportRecord::whereHas('changes', fn ($changes) => $changes->where('kind', 'correction'))->orWhereIn('status', ['waiting', 'refused'])->count();
        $this->assertLessThan(567, $corrected);
        $outcomes = '/class="tag (unchanged|not_given|format)"/';
        for ($page = 1; $page <= ceil($corrected / 20); $page++) {
            $html = $this->get(route('audit.index', ['page' => $page]))->assertOk()->assertSee("Found: {$corrected}")->getContent();
            $this->assertDoesNotMatchRegularExpression($outcomes, $html);
            $this->assertStringNotContainsString('nothing needs a review', $html);
        }

        $this->get(route('audit.index', ['status' => 'accepted', 'office' => 'IHS']))->assertSee('Found: 162')->assertSee('nothing needs a review');
        $this->get(route('audit.index', ['kind' => 'format']))->assertSee('class="tag format"', false);
        $this->get(route('audit.index', ['office' => 'NHO', 'status' => 'refused']))->assertOk()->assertSee('Found: 4');
        $this->get(route('audit.index', ['kind' => 'correction', 'field' => 'arrival']))->assertOk()->assertSee('Found: 48');
    }

    public function test_the_excel_file_can_be_downloaded(): void
    {
        $response = $this->actingAs($this->user('operations'))->get(route('audit.export', ['office' => 'NHO']))->assertOk()->assertDownload('audit-details.xlsx');

        $this->assertStringStartsWith("PK\x03\x04", $response->getContent());
        $this->assertStringContainsString('006282170176895', $response->getContent());
        $this->assertStringNotContainsString('APO-001200', $response->getContent());
        $this->assertStringContainsString('The passport expires on 2026-07-06. It must be valid until 2027-09-01 or later: 4 months after arrival on 2027-05-01.', $response->getContent());
        $this->assertStringContainsString('Same person as Line 4<', $response->getContent());
    }

    public function test_a_download_that_is_too_large_is_refused_with_advice(): void
    {
        $row = ImportRecord::first()->only(['manifest_import_id', 'office_id', 'group_id']) + ['raw' => '[]', 'source_ref' => 'Line 1'];
        foreach (array_chunk(range(1000, 7000), 100) as $positions) {
            ImportRecord::insert(array_map(fn ($position) => $row + ['position' => $position], $positions));
        }

        $this->actingAs($this->user('operations'))->get(route('audit.export'))->assertRedirect()->assertSessionHasErrors('action');
        $this->get(route('audit.export', ['office' => 'IHS']))->assertOk()->assertDownload('audit-details.xlsx');
    }

    private function lines(string $office, string $ref): array
    {
        return app(RecordAudit::class)->lines(ImportRecord::whereRelation('office', 'code', $office)->firstWhere('source_ref', $ref));
    }
}
