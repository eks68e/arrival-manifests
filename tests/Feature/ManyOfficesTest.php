<?php

namespace Tests\Feature;

use App\Approval\DisputeDesk;
use App\Models\Group as TravelGroup;
use App\Models\ManifestImport;
use App\Models\Office;
use App\Models\OpenDispute;
use App\Reports\QualityReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/** The pages about all offices ask the database the same number of questions, however many offices there are. */
#[Group('reports')]
class ManyOfficesTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_more_offices_do_not_mean_more_queries(): void
    {
        $this->import('NHO');
        $this->import('IHS');
        $this->actingAs($this->user('operations'));
        $pages = [route('dashboard'), route('flights.index'), route('reports.arrivals'), route('reports.quality'), route('reports.quality', ['office' => 'NHO']), route('reports.quality.download', 'csv'), route('imports.index')];

        $before = array_map($this->queries(...), $pages);
        foreach (range(1, 6) as $number) {
            $this->copyOffice(Office::firstWhere('code', 'IHS'), $number);
        }

        $this->get(route('flights.index'))->assertSee('Office 6');
        $this->assertSame(array_combine($pages, $before), array_combine($pages, array_map($this->queries(...), $pages)));
    }

    /** Offices read together must give the same table as each office read alone. */
    public function test_the_portions_of_the_download_change_nothing(): void
    {
        $this->import('NHO');
        $this->import('IHS');
        $offices = Office::orderBy('number')->get()->toBase(); // the third one has no file
        $alone = $offices->flatMap(fn (Office $office) => QualityReport::of($office->fresh())->table())->all();

        $this->assertSame($alone, QualityReport::tables(QualityReport::forOffices($offices)));
    }

    /** The numbers in the menu are counted by the database, the page itself loads the people. Both must agree. */
    public function test_the_counted_disputes_are_the_ones_on_the_page(): void
    {
        $this->import('NHO');
        $this->import('IHS');
        $this->import('APO');
        $desk = app(DisputeDesk::class);
        $this->assertGreaterThan(0, $desk->openCount());
        $this->assertSame($desk->open()->count(), $desk->openCount());
        $this->assertSame(0, $desk->decidable());

        $row = $desk->open()->firstOrFail()->firstOrFail();
        $office = strtolower($row->office->code);
        $this->actingAs($this->user("{$office}-entry"))->post(route('records.claim', $row), ['reason' => 'He signed with us'])->assertSessionHasNoErrors();
        $this->assertSame(0, $desk->decidable()); // still inside the office
        $request = $row->import->changeRequests()->sole();
        $this->actingAs($this->user("{$office}-supervisor"))->post(route('change-requests.forward', $request), ['reason' => 'True'])->assertSessionHasNoErrors();
        $this->assertSame(1, $desk->decidable());

        OpenDispute::whereKey($row->passport_no)->update(['opened_at' => now()->addDay()]); // opened again after the request
        $this->assertSame(0, $desk->decidable());
    }

    private function queries(string $page): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get($page)->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    }

    /** Another office with the same flights and a few people of the first one, with their problems and changes. */
    private function copyOffice(Office $from, int $number): void
    {
        $office = $from->replicate()->forceFill(['code' => "X{$number}", 'name' => "Office {$number}", 'number' => 100 + $number]);
        $office->save();
        $groups = $from->groups->mapWithKeys(function (TravelGroup $group) use ($office) {
            ($copy = $group->replicate()->forceFill(['office_id' => $office->id, 'code' => "{$office->code}-{$group->code}"]))->save();

            return [$group->id => $copy->id];
        });
        $old = ManifestImport::where('office_id', $from->id)->sole();
        ($list = $old->replicate()->forceFill(['office_id' => $office->id]))->save();

        foreach ($old->records()->with(['issues', 'changes', 'statusChanges'])->limit(12)->get() as $record) {
            ($copy = $record->replicate()->forceFill(['office_id' => $office->id, 'manifest_import_id' => $list->id, 'group_id' => $groups[$record->group_id] ?? null, 'duplicate_of_id' => null, 'passport_no' => "Z{$number}{$record->position}"]))->save();
            foreach ([...$record->issues, ...$record->changes] as $detail) {
                $detail->replicate()->forceFill(['import_record_id' => $copy->id])->save();
            }
            foreach ($record->statusChanges as $change) {
                $change->replicate()->forceFill(['import_record_id' => $copy->id, 'manifest_import_id' => $list->id, 'created_at' => $change->created_at])->save();
            }
        }
    }
}
