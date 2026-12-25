<?php

namespace Tests\Feature;

use App\Approval\UserAccounts;
use App\Enums\DecisionAction;
use App\Enums\Role;
use App\Importing\GroupList;
use App\Importing\LayoutGuesser;
use App\Models\Decision;
use App\Models\FileLayout;
use App\Models\Group;
use App\Models\ImportRecord;
use App\Models\ManifestImport;
use App\Models\Office;
use App\Models\RecordChange;
use App\Models\RecordIssue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** An office the code has never heard of: added on the site, its file read by columns a person confirmed. */
#[\PHPUnit\Framework\Attributes\Group('import')]
class NewOfficeTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
    }

    /** The expected answers were written when the mistakes were planted, not copied from what the system says. */
    public function test_every_line_of_a_new_office_ends_as_expected(): void
    {
        $this->newOffice();
        $this->upload($this->sample('manifest'))->assertRedirect(route('imports.columns'));
        $this->assertSame(0, ManifestImport::count()); // nothing before the columns are confirmed
        $this->get(route('imports.columns'))->assertOk()->assertSee('PP Valid Until')->assertSee('People in the file: 200.')->assertDontSee('Please check');
        $this->confirm()->assertSessionHasNoErrors();

        $records = ImportRecord::with('issues')->get()->keyBy('source_ref');
        $lines = array_map(fn ($line) => str_getcsv($line, escape: ''), array_slice(file(base_path('samples/office-d-expected.csv')), 1));
        $wrong = [];
        foreach ($lines as [$line, $state, $problem, $planted]) {
            $record = $records["Line {$line}"];
            $problems = $record->issues->pluck('code.value')->all();
            if ($record->status->value !== $state || ($problem !== '' && ! in_array($problem, $problems, true))) {
                $wrong[] = "Line {$line} ({$planted}): expected {$state} {$problem}, got {$record->status->value} ".implode(', ', $problems);
            }
        }

        $this->assertSame([], $wrong);
        foreach (RecordChange::distinct()->pluck('reason')->merge(RecordIssue::distinct()->pluck('detail')) as $text) {
            $this->assertTrue(Lang::hasForLocale($text, 'ar'), "No Arabic for \"{$text}\"");
        }
        $this->assertCount(200, $records);
        $this->assertSame(200, ManifestImport::sole()->declared_total);
    }

    public function test_the_columns_are_asked_only_once(): void
    {
        $this->newOffice();
        $this->upload($this->sample('manifest'));
        $this->confirm();
        $this->assertSame(1, Decision::where('action', DecisionAction::ColumnsConfirmed)->count());
        Storage::assertMissing('waiting/'.$this->user('mho-entry')->id); // the file does not stay behind

        $this->upload(str_replace('wheelchair', 'walks', $this->sample('manifest')))->assertRedirect(route('imports.show', ManifestImport::max('id')));
        $this->assertSame([2, 1], [ManifestImport::count(), FileLayout::count()]);

        // Another title is another layout, so it is asked again, and the old file keeps its own.
        $this->upload(str_replace('PP No.', 'Document', $this->sample('manifest')))->assertRedirect(route('imports.columns'));
    }

    public function test_a_file_without_a_table_is_refused_and_not_kept(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class); // more uploads than one person makes in a minute
        $this->newOffice();

        foreach ([" \n", "\n\n\n", 'only words', "\x00\x01\x02"] as $contents) {
            $this->upload($contents);
            $this->get(route('imports.columns'))->assertRedirect(route('imports.index'))->assertSessionHasErrors('file');
            Storage::assertMissing('waiting/'.$this->user('mho-entry')->id);

            // The same answer for somebody who sends the columns without opening the page.
            $this->upload($contents);
            $this->confirm()->assertRedirect(route('imports.index'))->assertSessionHasErrors('file');
        }
        $this->get(route('imports.index'))->assertOk();
        $this->assertSame(0, ManifestImport::count());
    }

    public function test_a_wrong_or_missing_column_is_not_accepted(): void
    {
        $this->newOffice();
        $this->upload($this->sample('manifest'));

        $this->confirm(['sex' => ''])->assertSessionHasErrors('columns.sex');
        $this->confirm(['sex' => 'No such column'])->assertSessionHasErrors('columns.sex');
        $this->confirm(['birth_date' => 'PP Valid Until'])->assertSessionHasErrors('columns');
        $this->assertSame([0, 0], [ManifestImport::count(), FileLayout::count()]);
    }

    public function test_columns_are_recognised_in_other_layouts(): void
    {
        $guesser = new LayoutGuesser;
        $arabic = $guesser->guess("رقم الجواز;الاسم الكامل;الجنس;تاريخ الميلاد;الجنسية;تاريخ الانتهاء;المجموعة\nA12345678;Ali Hassan;ذكر;14/05/1980;ماليزي;01/02/2031;MHO-G1", ['MHO-G1']);
        $this->assertSame([';', []], [$arabic->delimiter, array_diff(FileLayout::REQUIRED, array_keys($arabic->columns))]);
        $this->assertNotContains(false, $arabic->sure);

        // Unknown titles: found by their values, but never called clear.
        $strange = $guesser->guess("AA\tBB\tCC\nA12345678\tMHO-G1\tM\nA12345679\tMHO-G2\tF", ['MHO-G1', 'MHO-G2']);
        $this->assertSame(['group' => 'BB', 'passport_no' => 'AA', 'sex' => 'CC'], $strange->columns);
        $this->assertNotContains(true, $strange->sure);

        // The titles of the two dates are swapped: the values give it away.
        $swapped = $guesser->guess("PP No,Name,DOB,Expiry\nA12345678,Ali Hassan,01/02/2031,14/05/1980", []);
        $this->assertSame([false, false], [$swapped->sure['birth_date'], $swapped->sure['passport_expires']]);
    }

    public function test_a_file_waits_for_the_groups_and_is_read_again_when_they_come(): void
    {
        $this->newOffice(groups: false);
        $this->upload($this->sample('manifest'))->assertSessionHasErrors('file');

        $lines = explode("\n", $this->sample('groups'));
        app(GroupList::class)->add(app(GroupList::class)->read(implode("\n", array_slice($lines, 0, 5))), $this->user('operations'));
        $this->upload($this->sample('manifest'));
        $this->confirm();
        $this->upload($this->sample('manifest'));
        $this->assertSame(1, ManifestImport::count()); // the same file changes nothing

        $this->actingAs($this->user('operations'))->post(route('groups.store'), ['file' => UploadedFile::fake()->createWithContent('groups.csv', $this->sample('groups'))])->assertSessionHas('message', 'Groups added: 1.');
        $this->upload($this->sample('manifest'));
        $this->assertSame(2, ManifestImport::count());
        $this->assertSame(23, ImportRecord::whereRelation('import', 'is_current', true)->whereRelation('group', 'code', 'MHO-G5')->count());
    }

    public function test_groups_are_checked_and_never_changed(): void
    {
        $this->actingAs($this->user('operations'));
        $good = ['office_code' => 'NHO', 'group_code' => 'nho-g9', 'capacity' => '10', 'flight_no' => 'ga 980', 'arrival_makkah_time' => '2027-05-01T10:00', 'airport' => 'JED'];

        foreach (['office_code' => 'XXX', 'capacity' => '0', 'flight_no' => '?', 'arrival_makkah_time' => '5/1/2027 10:00', 'airport' => 'Jeddah'] as $field => $bad) {
            $this->post(route('groups.store'), [$field => $bad] + $good)->assertSessionHasErrors('file');
        }
        $this->post(route('groups.store'), $good)->assertSessionHasNoErrors();
        $this->assertSame(['GA980', '2027-05-01 10:00'], [Group::firstWhere('code', 'NHO-G9')->flight_no, Group::firstWhere('code', 'NHO-G9')->arrival()]);
        $this->post(route('groups.store'), $good)->assertSessionHas('message', 'All these groups are already there. Nothing was changed.');
        $this->post(route('groups.store'), ['capacity' => '99'] + $good)->assertSessionHasErrors('file');
        $this->assertSame(10, Group::firstWhere('code', 'NHO-G9')->capacity);
    }

    public function test_only_the_right_role_adds_offices_groups_and_columns(): void
    {
        foreach (['nho-entry', 'nho-supervisor', 'admin'] as $name) {
            $this->actingAs($this->user($name))->get(route('offices.index'))->assertForbidden();
            $this->post(route('offices.store'), ['code' => 'NEW', 'name' => 'New Office', 'dial_code' => '1'])->assertForbidden();
        }
        foreach (['nho-entry', 'nho-supervisor', 'admin'] as $name) {
            $this->actingAs($this->user($name))->get(route('groups.index'))->assertForbidden();
            $this->post(route('groups.store'))->assertForbidden();
        }
        foreach (['nho-supervisor', 'operations', 'admin'] as $name) {
            $this->actingAs($this->user($name))->get(route('imports.columns'))->assertForbidden();
            $this->post(route('imports.columns.store'))->assertForbidden();
        }
        $this->assertSame([3, 12], [Office::count(), Group::count()]);

        $this->actingAs($this->user('operations'))->get(route('offices.index'))->assertOk()->assertSee('Nusantara');
        $this->post(route('offices.store'), ['code' => 'nho', 'name' => 'Copy', 'dial_code' => '1'])->assertSessionHasErrors('code');

        // The administrator has to give the new office its accounts, so both see that it was added.
        $this->post(route('offices.store'), ['code' => 'NEW', 'name' => 'New Office', 'dial_code' => '1'])->assertSessionHasNoErrors();
        foreach (['operations', 'admin'] as $name) {
            $this->actingAs($this->user($name))->get(route('decisions.index'))->assertSee('New Office (NEW)');
        }
    }

    public function test_a_new_office_stays_separate_and_shows_everywhere(): void
    {
        $this->newOffice();
        $this->upload($this->sample('manifest'));
        $this->confirm();

        foreach (['mho-entry', 'operations'] as $name) {
            $this->actingAs($this->user($name));
            foreach (['dashboard', 'imports.index', 'flights.index', 'reports.arrivals', 'reports.quality', 'audit.index', 'audit.export', 'decisions.index'] as $page) {
                $this->get(route($page))->assertOk();
            }
            $this->get(route('records.show', ImportRecord::firstWhere('source_ref', 'Line 4')))->assertOk();
        }
        $this->actingAs($this->user('nho-entry'))->get(route('imports.show', ManifestImport::sole()))->assertNotFound();
        $this->get(route('imports.index'))->assertDontSee('Melati');
    }

    public function test_a_person_of_a_new_office_can_be_corrected(): void
    {
        $this->newOffice();
        $this->upload($this->sample('manifest'));
        $this->confirm();
        $record = ImportRecord::whereHas('issues', fn ($query) => $query->where('code', 'missing_birth_date'))->first();

        $this->post(route('records.correct', $record), ['birth_date' => '1980-05-14', 'reason' => 'Seen in the passport'])->assertSessionHasNoErrors();
        $this->assertSame('1980-05-14', $record->fresh()->birth_date);
        $this->assertNotSame('waiting', $record->fresh()->status->value);
    }

    /** Through the site, as a person would do it. */
    private function newOffice(bool $groups = true): void
    {
        $this->actingAs($this->user('operations'))->post(route('offices.store'), ['code' => 'MHO', 'name' => 'Melati Hajj Office', 'dial_code' => '+60'])->assertSessionHasNoErrors();
        $office = Office::firstWhere('code', 'MHO');
        $this->assertSame([4, '60'], [$office->number, $office->dial_code]);

        $user = app(UserAccounts::class)->create(['name' => 'Melati', 'handle' => 'melati', 'role' => Role::DataEntry, 'office_id' => $office->id, 'password' => 'melati-pass-2027', 'is_active' => true], $this->user('admin'), 'New office');
        $user->forceFill(['email' => 'mho-entry@example.test'])->save();

        if ($groups) {
            $this->actingAs($this->user('operations'))->post(route('groups.store'), ['file' => UploadedFile::fake()->createWithContent('groups.csv', $this->sample('groups'))])->assertSessionHas('message', 'Groups added: 5.');
        }
    }

    private function sample(string $name): string
    {
        return file_get_contents(base_path("samples/office-d-{$name}.csv"));
    }

    private function upload(string $contents)
    {
        return $this->actingAs($this->user('mho-entry'))->post(route('imports.store'), ['file' => UploadedFile::fake()->createWithContent('melati.csv', $contents)]);
    }

    /** @param array<string, string> $changes */
    private function confirm(array $changes = [])
    {
        return $this->post(route('imports.columns.store'), ['columns' => $changes + [
            'passport_no' => 'PP No.', 'name' => 'Pilgrim Name', 'sex' => 'M/F', 'birth_date' => 'DOB', 'nationality' => 'Citizenship', 'passport_expires' => 'PP Valid Until',
            'group' => 'Grp', 'name_ar' => '', 'mobile' => 'Phone No.', 'flight' => 'Flt', 'arrival_date' => 'Arr. Date', 'arrival_time' => 'Arr. Time',
        ]]);
    }
}
