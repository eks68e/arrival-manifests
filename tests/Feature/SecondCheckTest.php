<?php

namespace Tests\Feature;

use App\Checking\RawFile;
use App\Checking\SecondCheck;
use App\Enums\RecordStatus;
use App\Importing\ImportFailed;
use App\Models\Group as TravelGroup;
use App\Models\ImportRecord;
use App\Models\ManifestImport;
use App\Models\Pilgrim;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Group;
use ReflectionMethod;
use Tests\TestCase;

/** The second reading of every file: silent when all is right, and loud for each kind of mistake. */
#[Group('import')]
class SecondCheckTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
    }

    public function test_the_three_files_are_saved_without_a_difference(): void
    {
        foreach (['NHO' => 199, 'IHS' => 181, 'APO' => 187] as $office => $people) {
            $result = $this->import($office)->second_check;
            $this->assertSame([$people, 0], [$result['records'], $result['unproven']]);
            $this->assertGreaterThanOrEqual($people * 8, $result['values']);
        }

        $this->artisan('manifests:check')->assertSuccessful();
        $this->actingAs($this->user('nho-entry'))->get(route('imports.show', ManifestImport::first()))->assertSee('No differences');
    }

    /** Each mistake is made in the database behind the back of the import. */
    public function test_every_planted_mistake_is_found(): void
    {
        $list = $this->import('NHO');
        $person = $this->record('NHO', 'Line 30'); // confirmed, with a change of format and a correction
        $other = ImportRecord::where('status', 'accepted')->where('id', '!=', $person->id)->first();
        $waiting = ImportRecord::where('status', 'waiting')->whereNull('birth_date')->first();
        $repeat = ImportRecord::where('status', 'duplicate')->first();
        $set = fn (ImportRecord $record, array $values) => fn () => DB::table('import_records')->where('id', $record->id)->update($values);
        $this->assertTrue($person->status->isConfirmed());

        // The database protects the history of a person, so losing one takes even more than a mistake in our code.
        DB::unprepared('DROP TRIGGER status_changes_no_delete');

        $mistakes = [
            'another name' => $set($person, ['name' => 'Somebody Else']),
            'one letter of a name' => $set($person, ['name' => substr($person->name, 0, -1)]),
            'the wrong sex' => $set($person, ['sex' => $person->sex === 'M' ? 'F' : 'M']),
            'day and month swapped' => $set($person, ['birth_date' => '1901-02-03']),
            'one digit of a passport' => $set($person, ['passport_no' => 'C0422640']),
            'another expiry' => $set($person, ['passport_expires' => '2033-01-01']),
            'another country' => $set($person, ['nationality' => 'PAK']),
            'another mobile' => $set($person, ['mobile' => '+6281111111111']),
            'another group' => $set($person, ['group_id' => TravelGroup::where('office_id', $list->office_id)->where('id', '!=', $person->group_id)->value('id')]),
            'another original' => $set($person, ['raw' => json_encode(['Full Name' => 'X'] + $person->raw)]),
            'a wrong state' => $set($person, ['status' => 'accepted']),
            'confirmed with a question open' => $set($waiting, ['status' => 'accepted']),
            'a lost value' => $set($other, ['nationality' => null]),
            'a repeat of the wrong person' => $set($repeat, ['duplicate_of_id' => $person->id]),
            'a lost person' => fn () => DB::table('import_records')->where('id', $waiting->id)->delete(),
            'a person read twice' => fn () => ImportRecord::create(['position' => 999] + $waiting->only(['manifest_import_id', 'office_id', 'source_ref', 'raw'])),
            'an invented person' => fn () => ImportRecord::create(['position' => 999, 'source_ref' => 'Line 999'] + $waiting->only(['manifest_import_id', 'office_id', 'raw'])),
            'a person called an empty line' => function () use ($list, $waiting) {
                DB::table('import_records')->where('id', $waiting->id)->delete();
                $list->update(['skipped_lines' => [...$list->skipped_lines, ['line' => (int) substr($waiting->source_ref, 5), 'reason' => 'Empty line']]]);
            },
            'a change without a note' => fn () => $person->changes()->where('field', 'passport_no')->delete(),
            'a question without a reason' => fn () => $waiting->issues()->delete(),
            'a pilgrim who is missing' => fn () => Pilgrim::where('import_record_id', $other->id)->update(['is_active' => false]),
            'a pilgrim with another name' => fn () => Pilgrim::where('import_record_id', $other->id)->update(['name' => 'Somebody Else']),
            'a place for somebody later in the file' => function () use ($list) {
                // Two people of NHO-G2 change places, everything else fits together.
                [$first, $last] = array_map(fn ($line) => $list->records()->firstWhere('source_ref', $line), ['Line 54', 'Line 104']);
                [$firstPosition, $lastPosition] = [$first->position, $last->position];
                $first->update(['position' => 0]); // two rows can never share a position
                $last->update(['position' => $firstPosition]);
                $first->update(['position' => $lastPosition]);
            },
            'an overfull group' => fn () => TravelGroup::whereKey($person->group_id)->update(['capacity' => 3]),
        ];

        foreach ($mistakes as $name => $make) {
            DB::beginTransaction();
            $make();
            $this->assertNotSame([], app(SecondCheck::class)->run($list->fresh(), $this->contents('NHO'))['differences'], "Not found: {$name}");
            DB::rollBack();
        }

        $this->assertSame([], app(SecondCheck::class)->run($list->fresh(), $this->contents('NHO'))['differences']);
    }

    public function test_one_difference_stops_the_import_and_nothing_is_saved(): void
    {
        $this->import('NHO');
        $before = [ManifestImport::count(), ImportRecord::count(), Pilgrim::where('is_active', true)->count()];

        // As if the code read one name wrongly: changed in the database itself, right after the rows are saved.
        DB::listen(function (QueryExecuted $query) {
            if (str_starts_with($query->sql, 'insert into "import_records"')) {
                DB::table('import_records')->where('manifest_import_id', ManifestImport::max('id'))->where('source_ref', 'Line 20')->update(['name' => 'Read Wrongly']);
            }
        });

        try {
            $this->import('IHS');
            $this->fail('The import was not stopped.');
        } catch (ImportFailed $e) {
            $this->assertStringContainsString('Line 20', $e->getMessage());
            $this->assertStringContainsString('Nothing was saved', $e->getMessage());
        }
        $this->assertSame($before, [ManifestImport::count(), ImportRecord::count(), Pilgrim::where('is_active', true)->count()]);
    }

    public function test_two_expired_passports_are_not_reduced_to_one_silently(): void
    {
        $export = json_decode($this->contents('APO'), true);
        $export['groups'][0]['members'][0]['docs'] = [['type' => 'passport', 'no' => 'U11112222', 'expires' => '2020-01-01'], ['type' => 'passport', 'no' => 'U33334444', 'expires' => '2024-01-01']];
        $this->import('APO', json_encode($export));

        $record = $this->record('APO', $export['groups'][0]['members'][0]['ref']);
        $this->assertSame([RecordStatus::Refused, 'U33334444'], [$record->status, $record->passport_no]);
        $this->assertSame('U11112222, U33334444', $record->changes()->where('field', 'passport_no')->sole()->old_value);
    }

    /** Two ways to cut a line into cells must agree, also for quotes in odd places. */
    public function test_both_readers_cut_lines_the_same_way(): void
    {
        $split = new ReflectionMethod(RawFile::class, 'split');
        mt_srand(2027);

        for ($i = 0; $i < 3000; $i++) {
            $cells = array_map(fn () => implode('', array_map(fn () => ['a', 'ب', ' ', ',', '"', '1', "'"][mt_rand(0, 6)], range(1, mt_rand(1, 6)))), range(1, mt_rand(1, 5)));
            $line = implode(',', array_map(fn ($cell) => strpbrk($cell, ',"') !== false || mt_rand(0, 3) === 0 ? '"'.str_replace('"', '""', $cell).'"' : $cell, $cells));
            $this->assertSame($cells, $split->invoke(null, $line, ','), $line);
            $this->assertSame(str_getcsv($line, ',', '"', ''), $split->invoke(null, $line, ','), $line);
        }
    }

    public function test_the_check_uses_no_code_of_the_import(): void
    {
        foreach (glob(app_path('Checking/*.php')) as $file) {
            $this->assertDoesNotMatchRegularExpression('/^use App\\\\Importing|new \\\\?App\\\\Importing|str_getcsv/m', file_get_contents($file), basename($file));
        }
    }
}
