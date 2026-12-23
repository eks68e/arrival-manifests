<?php

namespace Tests\Unit;

use App\Importing\DateReader;
use App\Importing\Parsers\ArrivalTime;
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

    public function test_other_ways_to_write_a_date_are_read(): void
    {
        $reader = new DateReader(['25/03/1990']);
        foreach (['14 May 1980', '14-May-1980', 'May 14, 1980', '14.05.1980', '1980/05/14', '19800514'] as $written) {
            $this->assertSame('1980-05-14', $reader->read($written)['date'] ?? null, $written);
        }
        foreach (['14/05/80', '1980', '14 Foo 1980', '29355', '31.02.1985'] as $unclear) {
            $this->assertNull($reader->read($unclear), $unclear);
        }
    }

    public function test_a_damaged_arrival_time_does_not_blame_the_day(): void
    {
        $reader = new DateReader(['26/04/2027']);
        $this->assertSame('2027-05-02 00:20', ArrivalTime::read($reader, '02/05/2027', '12:20 AM'));
        $this->assertSame('2027-05-02 :20', ArrivalTime::read($reader, '02/05/2027', ':20'));
        $this->assertNull(ArrivalTime::read($reader, 'soon', '10:00'));
    }

    public function test_the_american_order_needs_proof_too(): void
    {
        $this->assertSame('1990-03-04', (new DateReader(['12/25/1990']))->read('03/04/1990')['date']);
        $this->assertNull((new DateReader(['12/25/1990', '25/12/1990']))->read('03/04/1990')); // the file contradicts itself
        $this->assertNull((new DateReader(['-96076800']))->read('19800514')); // could be a timestamp here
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
