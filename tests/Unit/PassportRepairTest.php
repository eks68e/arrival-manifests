<?php

namespace Tests\Unit;

use App\Importing\CleanRow;
use App\Importing\ParsedRow;
use App\Importing\PassportRepair;
use PHPUnit\Framework\TestCase;

class PassportRepairTest extends TestCase
{
    public function test_letter_o_becomes_zero_only_with_proof(): void
    {
        [$proof, $typo, $stranger] = $this->apply([['C1204567', 'Budi'], ['C12O4567', 'Budi'], ['C12O4567', 'Sari']]);

        $this->assertSame(['C1204567', []], [$proof->values['passport_no'], $proof->issues]);
        $this->assertSame(['C1204567', []], [$typo->values['passport_no'], $typo->issues]);
        $this->assertSame('correction', $typo->changes[0]['kind']);
        $this->assertSame('C12O4567', $stranger->values['passport_no']);
        $this->assertSame('passport_format', $stranger->issues[0]['code']->value);
    }

    public function test_a_number_must_fit_its_country(): void
    {
        foreach ([['C1234567', 'IDN', true], ['CC123456', 'IDN', false], ['AB1234567', 'PAK', true], ['U12345678', 'TUR', true], ['U1234567', 'TUR', false], ['C0000000', 'IDN', false]] as [$number, $country, $fits]) {
            $this->assertSame($fits, $this->apply([[$number, 'Budi', $country]])[0]->issues === [], "{$number} {$country}");
        }
    }

    public function test_the_pattern_of_a_new_country_is_learned_from_twenty_rows(): void
    {
        $people = fn (int $count) => array_map(fn ($i) => ['A'.(12345600 + $i), "Person {$i}", 'MYS'], range(1, $count));
        $odd = ['AB1234567', 'Odd', 'MYS'];

        $this->assertNotSame([], $this->apply([...$people(20), $odd])[20]->issues);
        $this->assertSame([], $this->apply([...$people(10), $odd])[10]->issues); // too few rows to know
    }

    /**
     * @param  list<array{0: string, 1: string, 2?: string}>  $people
     * @return list<CleanRow>
     */
    private function apply(array $people): array
    {
        $rows = array_map(function ($person) {
            $row = new CleanRow(new ParsedRow('Line', []));
            $row->values = ['passport_no' => $person[0], 'name' => $person[1], 'birth_date' => '1980-05-14', 'nationality' => $person[2] ?? 'IDN'];

            return $row;
        }, $people);
        (new PassportRepair)->apply($rows);

        return $rows;
    }
}
