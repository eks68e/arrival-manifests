<?php

namespace Tests\Unit;

use App\Importing\DateReader;
use PHPUnit\Framework\TestCase;

class DateReaderTest extends TestCase
{
    public function test_an_unclear_date_is_read_day_first_when_the_file_proves_it(): void
    {
        $read = (new DateReader(['1990-01-01', '25/03/1990', '09/01/1968']))->read('09/01/1968');

        $this->assertSame('1968-01-09', $read['date']);
        $this->assertTrue($read['interpreted']);
    }

    public function test_an_unclear_date_is_not_guessed_without_proof(): void
    {
        $this->assertNull((new DateReader(['09/01/1968']))->read('09/01/1968'));
        $this->assertNull((new DateReader(['25/03/1990', '03/25/1990']))->read('09/01/1968'));
    }

    public function test_impossible_dates_are_not_rolled_over(): void
    {
        $this->assertNull((new DateReader([]))->read('2027-02-30'));
        $this->assertNull((new DateReader([]))->read('N/A'));
    }

    public function test_unix_timestamps_before_1970_are_read(): void
    {
        $this->assertSame('1966-12-16', (new DateReader([]))->read(-96076800)['date']);
    }
}
