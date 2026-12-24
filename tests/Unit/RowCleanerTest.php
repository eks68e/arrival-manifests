<?php

namespace Tests\Unit;

use App\Importing\CleanRow;
use App\Importing\DateReader;
use App\Importing\ParsedRow;
use App\Importing\RowCleaner;
use App\Models\Group;
use App\Models\Office;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** One row, cleaned on its own: no database and no other rows. */
class RowCleanerTest extends TestCase
{
    /** @return iterable<string, array{array<string, mixed>, string, mixed}> */
    public static function values(): iterable
    {
        yield 'spaces in a name' => [['name' => '  Budi   Rahman '], 'name', 'Budi Rahman'];
        yield 'Indonesian for a woman' => [['sex' => 'P'], 'sex', 'F'];
        yield 'Arabic for a man' => [['sex' => 'ذكر'], 'sex', 'M'];
        yield 'an unknown sex is not guessed' => [['sex' => 'X'], 'sex', null];
        yield 'a country in words' => [['nationality' => 'Pakistani'], 'nationality', 'PAK'];
        yield 'a misspelt country we know' => [['nationality' => 'Indonisia'], 'nationality', 'IDN'];
        yield 'an unknown country is not guessed' => [['nationality' => 'Atlantis'], 'nationality', null];
        yield 'a local mobile' => [['mobile' => '0812-3456-7890'], 'mobile', '+6281234567890'];
        yield 'a mobile with 00' => [['mobile' => '0092 300 1234567'], 'mobile', '+923001234567'];
        yield 'a mobile spoilt by Excel' => [['mobile' => '6.28E+11'], 'mobile', null];
        yield 'an age of 110 on arrival' => [['birth_date' => '1917-04-26'], 'birth_date', '1917-04-26'];
        yield 'one day older' => [['birth_date' => '1917-04-25'], 'birth_date', null];
        yield 'born after arrival' => [['birth_date' => '2027-04-27'], 'birth_date', null];
    }

    /** @param array<string, mixed> $change */
    #[DataProvider('values')]
    public function test_a_value_is_cleaned_or_left_empty(array $change, string $field, mixed $expected): void
    {
        $this->assertSame($expected, $this->clean($change)->values[$field]);
    }

    public function test_a_clean_row_has_no_problem_and_no_correction(): void
    {
        $row = $this->clean();

        $this->assertSame([], $row->issues);
        $this->assertSame([], $this->corrections($row));
    }

    public function test_the_operations_list_wins_and_the_difference_is_noted(): void
    {
        $this->assertSame([], $this->corrections($this->clean(['flight' => 'ga-981'])));
        $this->assertSame(['flight'], $this->corrections($this->clean(['flight' => 'GA999'])));
        $this->assertSame(['arrival'], $this->corrections($this->clean(arrival: '2027-04-26 10:00')));
    }

    public function test_an_unknown_group_is_asked_and_never_replaced(): void
    {
        $row = $this->clean(['group' => 'G9']);

        $this->assertNull($row->values['group_id']);
        $this->assertSame(['unknown_group'], $this->problems($row));
        $this->assertSame('G1', $row->issues[0]['params']['match']); // only a suggestion
    }

    public function test_the_passport_must_be_valid_for_four_months_after_arrival(): void
    {
        $this->assertSame([], $this->problems($this->clean(expires: '2027-08-26')));
        $this->assertSame(['passport_expired'], $this->problems($this->clean(expires: '2027-08-25')));
        $this->assertSame([], $this->problems($this->clean(expires: '2042-12-31')));
        $this->assertSame(['unclear_date'], $this->problems($this->clean(expires: '2043-01-01')));
    }

    /**
     * @param  array<string, mixed>  $change
     */
    private function clean(array $change = [], string $expires = '2031-01-01', string $arrival = '2027-04-26 09:40'): CleanRow
    {
        $group = (new Group)->forceFill(['id' => 1, 'code' => 'G1', 'flight_no' => 'GA981', 'arrives_at_makkah' => '2027-04-26 09:40:00', 'capacity' => 45]);
        $fields = $change + ['group' => 'G1', 'flight' => 'GA981', 'arrival' => $arrival, 'name' => 'Budi Rahman', 'sex' => 'M', 'nationality' => 'IDN', 'birth_date' => '1980-05-14', 'mobile' => ''];

        return (new RowCleaner((new Office)->forceFill(['dial_code' => '62']), collect(['G1' => $group]), new DateReader([])))
            ->clean(new ParsedRow('Line 2', [], $fields, [['number' => 'C1234567', 'expires' => $expires]], $arrival));
    }

    /** @return list<string> */
    private function problems(CleanRow $row): array
    {
        return array_map(fn ($issue) => $issue['code']->value, $row->issues);
    }

    /** @return list<string> */
    private function corrections(CleanRow $row): array
    {
        return array_values(array_column(array_filter($row->changes, fn ($change) => $change['kind'] === 'correction'), 'field'));
    }
}
