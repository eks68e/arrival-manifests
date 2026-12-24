<?php

namespace Tests\Unit;

use App\Importing\Countries;
use App\Importing\LayoutGuesser;
use App\Importing\Parsers\ArrivalTime;
use App\Importing\Text;
use PHPUnit\Framework\TestCase;

/** The small helpers that read text, times, countries and columns. */
class ReadingTest extends TestCase
{
    public function test_text_is_tidied_without_losing_letters(): void
    {
        $this->assertSame('محمد علي', Text::tidy("\u{200F} محمد \u{00A0} علي "));
        $this->assertSame('0123456789', Text::digits('٠١٢٣٤٥٦٧٨٩'));
        $this->assertSame(Text::nameKey('Hatice Kılıç'), Text::nameKey('HATİCE  KILIÇ'));
        $this->assertNotSame(Text::nameKey('Budi Rahman'), Text::nameKey('Budi Rahmat'));
    }

    public function test_files_of_older_programs_are_read(): void
    {
        $this->assertSame(['اسم', 'علي'], Text::lines("\xEF\xBB\xBFاسم\r\nعلي"));
        $this->assertSame(['اسم', 'علي'], Text::lines(iconv('UTF-8', 'CP1256', "اسم\nعلي")));
        $this->assertSame(['اسم', 'علي'], Text::lines("\xFF\xFE".mb_convert_encoding("اسم\nعلي", 'UTF-16LE', 'UTF-8')));
    }

    public function test_times_and_hijri_days_are_read(): void
    {
        foreach (['12:05 AM' => '00:05', '12:05 PM' => '12:05', '1:05 م' => '13:05', '09:40:00' => '09:40', ':20' => null] as $written => $time) {
            $this->assertSame($time, ArrivalTime::clock($written), $written);
        }
        $this->assertSame('2025-06-26', ArrivalTime::fromHijri(1447, 1, 1));
    }

    public function test_countries_are_known_in_several_ways(): void
    {
        foreach (['ID', 'IDN', 'indonesian', 'Indonesia'] as $written) {
            $this->assertSame('IDN', Countries::code($written), $written);
        }
        $this->assertNull(Countries::code('Atlantis'));
        $this->assertNull(Countries::code(''));
    }

    public function test_columns_are_recognised_in_any_order(): void
    {
        $guess = (new LayoutGuesser)->guess("Sex;PP No;DOB;Grp;Pilgrim Name;Expiry;Nationality\nM;A12345678;25/03/1980;G1;Adam Bakri;25/12/2031;MYS\n", ['G1']);

        $this->assertSame([';', 1], [$guess->delimiter, $guess->rows]);
        $this->assertEquals(['sex' => 'Sex', 'passport_no' => 'PP No', 'birth_date' => 'DOB', 'group' => 'Grp', 'name' => 'Pilgrim Name', 'passport_expires' => 'Expiry', 'nationality' => 'Nationality'], $guess->columns);
    }
}
