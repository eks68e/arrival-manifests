<?php

namespace Tests\Feature;

use App\Enums\IssueCode;
use App\Enums\RecordStatus;
use App\Importing\DateReader;
use App\Importing\ImportFailed;
use App\Importing\LayoutGuesser;
use App\Importing\ManifestImporter;
use App\Importing\ParsedRow;
use App\Importing\RowCleaner;
use App\Models\FileLayout;
use App\Models\Group;
use App\Models\ImportRecord;
use App\Models\ManifestImport;
use App\Models\Office;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\RandomFile;
use Tests\TestCase;

/** Files with a random layout and planted mistakes, and strange values. A wrong row may never be accepted silently. */
#[\PHPUnit\Framework\Attributes\Group('import')]
class AccuracyTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private const ROW = ['Group' => 'T1', 'Name' => 'Adam Bakri', 'Passport No' => 'A31112222', 'DOB' => '14/05/1980', 'Sex' => 'M', 'Nationality' => 'Malaysia', 'Mobile' => '', 'Expiry Date' => '25/12/2031'];

    private Office $office;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
        $this->office = new Office(['code' => 'RND', 'name' => 'Random office', 'dial_code' => '60']);
        $this->office->forceFill(['number' => 4])->save();

        foreach (RandomFile::GROUPS as [$code, $capacity, $flight, $arrives, $airport]) {
            Group::create(['office_id' => $this->office->id, 'code' => $code, 'capacity' => $capacity, 'flight_no' => $flight, 'arrives_at_makkah' => "{$arrives}:00", 'airport' => $airport]);
        }
    }

    /** @return iterable<string, array{int}> */
    public static function seeds(): iterable
    {
        foreach ([3, 5, 7, 31, 44, 58] as $seed) {
            yield "random file {$seed}" => [$seed];
        }
    }

    #[DataProvider('seeds')]
    public function test_a_random_file_is_understood_and_every_line_gets_the_right_state(int $seed): void
    {
        $file = new RandomFile($seed);
        $guess = (new LayoutGuesser)->guess($file->contents, array_column(RandomFile::GROUPS, 0));
        $this->assertEquals($file->columns, $guess->columns, $file->layout);

        $records = $this->importFile($file->contents)->records()->with('issues')->get()->keyBy('source_ref');
        $this->assertCount(count($file->expected), $records);
        $repeated = [];

        foreach ($file->expected as $line => [$state, $problem, $planted]) {
            $record = $records["Line {$line}"];
            $message = "Line {$line}, {$planted}, {$file->layout}";

            if ($state === 'same') {
                $repeated[] = $record->status->value;

                continue;
            }
            $this->assertSame($state, $record->status->value, $message);
            $problem === '' || $this->assertContains($problem, $record->issues->pluck('code.value'), $message);
        }

        $this->assertEqualsCanonicalizing(['accepted', 'duplicate'], $repeated);
    }

    /** @return iterable<string, array{array<string, string>, IssueCode}> */
    public static function strangeValues(): iterable
    {
        yield 'a name of signs' => [['Name' => '???'], IssueCode::MissingName];
        yield 'a name that says empty' => [['Name' => 'N/A'], IssueCode::MissingName];
        yield 'a name of numbers' => [['Name' => '12345'], IssueCode::MissingName];
        yield 'a name with a program in it' => [['Name' => '<script>alert(1)</script>'], IssueCode::MissingName];
        yield 'a formula as name' => [['Name' => '=1+1'], IssueCode::MissingName];
        yield 'a passport of zeros' => [['Passport No' => 'A00000000'], IssueCode::PassportFormat];
        yield 'a passport spoilt by Excel' => [['Passport No' => '3.1E+08'], IssueCode::PassportFormat];
        yield 'an expiry in 2099' => [['Expiry Date' => '25/12/2099'], IssueCode::UnclearDate];
        yield 'a Hijri birth date' => [['DOB' => '14/05/1400'], IssueCode::ImpossibleBirthDate];
        yield 'an Excel day number' => [['DOB' => '29355'], IssueCode::UnclearDate];
    }

    /** @param array<string, string> $change */
    #[DataProvider('strangeValues')]
    public function test_a_strange_value_waits_for_a_person(array $change, IssueCode $problem): void
    {
        $record = $this->importRows([$change])[0];

        $this->assertSame(RecordStatus::Waiting, $record->status);
        $this->assertContains($problem, $record->issues->pluck('code'));
    }

    public function test_names_of_other_languages_and_harmless_differences_are_accepted(): void
    {
        $records = $this->importRows([
            ['Name' => "Nur'Ain D/O O’Neil-Şahin Jr."], ['Name' => 'محمد عبد الله', 'Passport No' => 'A31112223'],
            ['Name' => 'Chik Daud', 'Passport No' => "\u{200F}A٣١١١٢٢٢٤\u{200E}"], ['Name' => 'Ehsan Fikri', 'Passport No' => 'A31112225', 'DOB' => '14/05/1980 00:00:00'],
        ]);

        $this->assertSame(['accepted'], $records->pluck('status.value')->unique()->all());
        $this->assertSame('A31112224', $records[2]->passport_no);
        $this->assertSame('1980-05-14', $records[3]->birth_date);
    }

    public function test_one_person_with_two_passports_is_not_counted_twice(): void
    {
        $records = $this->importRows([[], ['Passport No' => 'A31119999'], ['Name' => 'Chik Daud', 'Passport No' => 'A31118888'], ['Name' => 'Chik Daud', 'Passport No' => 'A31117777', 'DOB' => '15/06/1981']]);

        $this->assertSame(['waiting', 'waiting', 'accepted', 'accepted'], $records->pluck('status.value')->all());
        $this->assertSame([IssueCode::TwoPassports], $records[0]->issues->pluck('code')->all());
    }

    public function test_a_group_may_be_exactly_full(): void
    {
        $people = fn (int $count) => array_map(fn ($i) => ['Group' => 'T4', 'Name' => 'Person '.chr(64 + $i).'a', 'Passport No' => 'A3111200'.$i], range(1, $count));

        $this->assertSame(['accepted'], $this->importRows($people(8))->pluck('status.value')->unique()->all());
        $this->assertSame([...array_fill(0, 8, 'accepted'), 'waiting'], $this->importRows($people(9))->pluck('status.value')->all()); // the last in the file
    }

    public function test_a_passport_must_be_valid_for_four_months_after_arrival(): void
    {
        $records = $this->importRows([['Expiry Date' => '26/08/2027'], ['Name' => 'Chik Daud', 'Passport No' => 'A31118888', 'Expiry Date' => '25/08/2027']]);

        $this->assertSame(['accepted', 'refused'], $records->pluck('status.value')->all());
    }

    public function test_nobody_chooses_between_two_valid_passports(): void
    {
        $fields = ['group' => 'T1', 'name' => 'Adam Bakri', 'sex' => 'M', 'nationality' => 'MYS', 'birth_date' => '1980-05-14', 'mobile' => ''];
        $cleaner = new RowCleaner($this->office, $this->office->groups->keyBy('code'), new DateReader([]));
        $clean = fn (string $first) => $cleaner->clean(new ParsedRow('Line 2', [], $fields, [['number' => 'A31112222', 'expires' => $first], ['number' => 'A31113333', 'expires' => '2032-01-01']]));

        $this->assertSame([IssueCode::SeveralPassports], array_column($clean('2031-01-01')->issues, 'code'));
        $this->assertSame('A31113333', $clean('2020-01-01')->values['passport_no']);
    }

    public function test_an_impossible_date_does_not_prove_the_order_of_dates(): void
    {
        $records = $this->importRows([['DOB' => '31/02/1985', 'Expiry Date' => '12/25/2031'], ['Name' => 'Chik Daud', 'Passport No' => 'A31118888', 'DOB' => '05/14/1980', 'Expiry Date' => '12/25/2031']]);

        $this->assertSame(['waiting', 'accepted'], $records->pluck('status.value')->all());
        $this->assertSame('1980-05-14', $records[1]->birth_date);
    }

    public function test_a_file_that_is_not_a_table_is_refused_quickly(): void
    {
        foreach (['', "PK\x03\x04".str_repeat("\x00\xFF", 500), str_repeat(',', 300_000), implode(',', range(1, 10_000))] as $contents) {
            try {
                (new LayoutGuesser)->guess($contents, ['T1']);
                $this->fail('This file was read as a table.');
            } catch (ImportFailed) {
                $this->addToAssertionCount(1);
            }
        }
    }

    /**
     * @param  list<array<string, string>>  $changes
     * @return Collection<int, ImportRecord>
     */
    private function importRows(array $changes): Collection
    {
        $rows = array_map(fn ($change) => implode(',', array_replace(self::ROW, $change)), $changes);

        return $this->importFile(implode("\n", [implode(',', array_keys(self::ROW)), ...$rows]))->records()->with('issues')->orderBy('position')->get();
    }

    private function importFile(string $contents): ManifestImport
    {
        $guess = (new LayoutGuesser)->guess($contents, array_column(RandomFile::GROUPS, 0));

        return app(ManifestImporter::class)->import($this->office, $contents, 'file.csv', confirmed: new FileLayout(['titles' => $guess->titles, 'columns' => $guess->columns, 'delimiter' => $guess->delimiter]));
    }
}
