<?php

namespace Tests\Feature;

use App\Enums\IssueCode;
use App\Enums\RecordStatus;
use App\Models\ImportRecord;
use App\Models\ManifestImport;
use App\Models\Office;
use App\Models\Pilgrim;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/** Runs against the three real files. The expected numbers were counted separately, not by this code. */
#[Group('import')]
class ImportTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
    }

    public function test_every_record_ends_in_the_expected_state(): void
    {
        $this->importAll();

        $this->assertSame(['confirmed' => 164, 'waiting' => 17, 'refused' => 4, 'duplicate' => 14], $this->states('NHO'));
        $this->assertSame(['confirmed' => 165, 'waiting' => 11, 'refused' => 0, 'duplicate' => 5], $this->states('IHS'));
        $this->assertSame(['confirmed' => 167, 'waiting' => 17, 'refused' => 0, 'duplicate' => 3], $this->states('APO'));
        $this->assertSame(496, Pilgrim::where('is_active', true)->count());
    }

    public function test_the_order_of_the_files_does_not_change_the_result(): void
    {
        $this->importAll(['APO', 'IHS', 'NHO']);

        $this->assertSame(['confirmed' => 164, 'waiting' => 17, 'refused' => 4, 'duplicate' => 14], $this->states('NHO'));
        $this->assertSame(['confirmed' => 167, 'waiting' => 17, 'refused' => 0, 'duplicate' => 3], $this->states('APO'));
    }

    public function test_importing_the_same_files_twice_changes_nothing(): void
    {
        $this->importAll();
        $before = Pilgrim::orderBy('id')->get()->toArray();
        $this->importAll();

        $this->assertSame(3, ManifestImport::count());
        $this->assertSame(567, ImportRecord::count());
        $this->assertSame($before, Pilgrim::orderBy('id')->get()->toArray());
    }

    /** The README tells people to run this command first. */
    public function test_the_command_imports_the_three_files_and_can_be_repeated(): void
    {
        $this->artisan('manifests:import')->expectsOutputToContain('NHO: imported')->assertSuccessful();
        $this->assertSame([199, 181, 187], ManifestImport::orderBy('office_id')->withCount('records')->pluck('records_count')->all());
        $this->artisan('manifests:import')->expectsOutputToContain('NHO: already imported, nothing changed')->assertSuccessful();
        $this->assertSame(3, ManifestImport::count());
    }

    public function test_a_corrected_file_replaces_the_list_without_repeating_anyone(): void
    {
        $this->import('NHO');
        $corrected = str_replace(',BUDI PERMANA,', 'C1234567,BUDI PERMANA,', $this->contents('NHO'));
        $corrected = str_replace('B1261051,Fajar Pratama,', 'B1261051,Fajar Pratama Putra,', $corrected);
        $corrected = preg_replace('/^C0453337,.*\r\n/m', '', $corrected);
        $import = $this->import('NHO', $corrected);

        $this->assertSame(['added' => 1, 'updated' => 1, 'removed' => 1, 'unchanged' => 166], $import->people_summary);
        $this->assertTrue(Pilgrim::firstWhere('passport_no', 'C1234567')->is_active);
        $this->assertFalse(Pilgrim::firstWhere('passport_no', 'C0453337')->is_active);
        $this->assertSame(199, ImportRecord::whereRelation('import', 'is_current', false)->count());
    }

    public function test_a_change_keeps_the_original_value_and_the_reason(): void
    {
        $this->import('NHO');
        $record = $this->record('NHO', 'Line 38');

        $this->assertSame('C999213O', $record->raw['Passport No']);
        $this->assertSame(' Budi  Rahman ', $record->raw['Full Name']);
        $this->assertSame('C9992130', $record->passport_no);
        $this->assertSame('Line 4', $record->duplicateOf->source_ref);
        $this->assertDatabaseHas('record_changes', ['import_record_id' => $record->id, 'field' => 'passport_no', 'old_value' => 'C999213O', 'new_value' => 'C9992130', 'kind' => 'correction']);
    }

    public function test_letter_o_is_not_changed_without_a_matching_row(): void
    {
        $import = $this->import('NHO', str_replace('B1261051,', 'B1261O51,', $this->contents('NHO')));
        $record = $import->records()->firstWhere('source_ref', 'Line 5');

        $this->assertSame('B1261O51', $record->passport_no);
        $this->assertHasIssue($record, IssueCode::PassportFormat);
    }

    public function test_arabic_text_hijri_dates_and_mobile_numbers_are_read(): void
    {
        $this->importAll();
        $record = $this->record('IHS', 'Line 3');

        $this->assertSame('اصف انور', $record->name_ar);
        $this->assertSame('M', $record->sex);
        $this->assertSame('1981-09-02', $record->birth_date);
        $this->assertDatabaseHas('record_changes', ['import_record_id' => $record->id, 'old_value' => '1448/11/19 02:30', 'new_value' => '2027-04-26 02:30', 'kind' => 'format']);
        $this->assertSame('+6281255335421', $this->record('NHO', 'Line 57')->mobile);
    }

    public function test_a_utc_arrival_is_the_same_moment_in_makkah(): void
    {
        $this->import('APO');

        $this->assertDatabaseHas('record_changes', [
            'import_record_id' => $this->record('APO', 'APO-001200')->id,
            'old_value' => '2027-04-27T21:40:00Z', 'new_value' => '2027-04-28 00:40', 'kind' => 'format',
        ]);
    }

    public function test_the_valid_passport_is_used_when_an_old_one_is_also_listed(): void
    {
        $this->import('APO');

        $this->assertSame('U86486245', $this->record('APO', 'APO-001234')->passport_no);
        $this->assertSame(RecordStatus::Fixed, $this->record('APO', 'APO-001234')->status);
    }

    public function test_a_pilgrim_listed_by_two_offices_waits_on_both_sides(): void
    {
        $this->import('NHO');
        $this->assertTrue(Pilgrim::firstWhere('passport_no', 'C9672778')->is_active);
        $this->import('APO');

        $this->assertFalse(Pilgrim::firstWhere('passport_no', 'C9672778')->is_active);
        foreach ([$this->record('NHO', 'Line 35'), $this->record('APO', 'APO-001386')] as $record) {
            $this->assertHasIssue($record, IssueCode::TwoOffices);
            $message = $record->issues->map->message()->join(' ');
            $this->assertStringNotContainsString('Anatolia', $message);
            $this->assertStringNotContainsString('Nusantara', $message);
        }
        $this->assertCount(2, $this->record('NHO', 'Line 35')->statusChanges);
    }

    public function test_problems_are_given_to_a_person(): void
    {
        $this->importAll();

        $this->assertHasIssue($this->record('NHO', 'Line 40'), IssueCode::MissingPassport);
        $this->assertHasIssue($this->record('NHO', 'Line 34'), IssueCode::ImpossibleBirthDate);
        $this->assertHasIssue($this->record('NHO', 'Line 120'), IssueCode::UnknownGroup);
        $this->assertHasIssue($this->record('IHS', 'Line 5'), IssueCode::TwoGroups);
        $this->assertHasIssue($this->record('IHS', 'Line 14'), IssueCode::PassportShared);
        $this->assertHasIssue($this->record('APO', 'APO-001213'), IssueCode::MissingSex);
        $this->assertSame(RecordStatus::Refused, $this->record('NHO', 'Line 123')->status);
    }

    public function test_no_group_is_confirmed_above_its_capacity(): void
    {
        $this->importAll();

        foreach (Office::with('groups')->get()->flatMap->groups as $group) {
            $this->assertLessThanOrEqual($group->capacity, Pilgrim::where('is_active', true)->where('group_id', $group->id)->count(), $group->code);
        }

        // 48 people are ready for the 45 places of NHO-G2. The last three in the file wait.
        $this->assertTrue($this->record('NHO', 'Line 53')->status->isConfirmed());
        $waiting = ImportRecord::whereRelation('issues', 'code', IssueCode::GroupOverCapacity)->orderBy('position')->pluck('source_ref')->all();
        $this->assertSame(['Line 102', 'Line 103', 'Line 104'], $waiting);
    }

    public function test_a_file_can_be_uploaded_and_traced_in_the_browser(): void
    {
        $response = $this->upload('NHO', 'NHO');
        $import = ManifestImport::sole();

        $response->assertRedirect(route('imports.show', $import));
        $this->get(route('imports.index'))->assertOk()->assertSee('Nusantara Hajj Office');
        $this->get(route('imports.show', $import))->assertOk()->assertSee('Records that arrived: 199');
        $this->get(route('imports.show', [$import, 'issue' => 'unknown_group']))->assertOk()->assertSee('Found: 4');
        $this->get(route('records.show', $this->record('NHO', 'Line 38')))->assertOk()->assertSee('C999213O')->assertSee('Letter O changed to zero');
    }

    public function test_a_file_for_the_wrong_office_is_rejected_and_the_current_list_stays(): void
    {
        $this->import('NHO');
        $this->upload('NHO', 'APO')->assertSessionHasErrors('file');
        $this->upload('APO', 'NHO')->assertSessionHasErrors('file');

        $this->assertTrue(ManifestImport::sole()->is_current);
    }

    private function importAll(array $order = ['NHO', 'IHS', 'APO']): void
    {
        array_map($this->import(...), $order);
    }

    private function upload(string $office, string $fileOf)
    {
        return $this->actingAs($this->user(strtolower($office).'-entry'))->post(route('imports.store'), [
            'file' => UploadedFile::fake()->createWithContent(self::FILES[$fileOf], $this->contents($fileOf)),
        ]);
    }

    private function states(string $office): array
    {
        $records = ImportRecord::whereRelation('office', 'code', $office)->get();

        return [
            'confirmed' => $records->filter(fn ($r) => $r->status->isConfirmed())->count(),
            'waiting' => $records->where('status', RecordStatus::Waiting)->count(),
            'refused' => $records->where('status', RecordStatus::Refused)->count(),
            'duplicate' => $records->where('status', RecordStatus::Duplicate)->count(),
        ];
    }

    private function assertHasIssue(ImportRecord $record, IssueCode $code): void
    {
        $this->assertSame(RecordStatus::Waiting, $record->status);
        $this->assertContains($code, $record->issues->pluck('code')->all());
    }
}
