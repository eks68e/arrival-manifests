<?php

namespace Tests\Feature;

use App\Enums\ListStage;
use App\Enums\RecordStatus;
use App\Importing\ListReconciler;
use App\Models\ImportRecord;
use App\Models\Office;
use App\Reports\ArrivalsReport;
use App\Reports\QualityReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/** The two reports: the numbers must add up, and nobody sees more than their own office. */
#[Group('reports')]
class ReportTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
        foreach (array_keys(self::FILES) as $office) {
            $this->import($office);
        }
    }

    public function test_everyone_except_the_administrator_opens_the_reports(): void
    {
        $addresses = ['/reports/arrivals', '/reports/arrivals/csv', '/reports/arrivals/xlsx', '/reports/data-quality', '/reports/data-quality/csv', '/reports/data-quality/xlsx'];

        foreach ($addresses as $address) {
            $this->get($address)->assertRedirect('/login');
        }
        foreach (['ihs-entry' => 200, 'ihs-supervisor' => 200, 'operations' => 200, 'admin' => 403] as $name => $status) {
            foreach ($addresses as $address) {
                $this->actingAs($this->user($name))->get($address)->assertStatus($status);
            }
        }
        $this->get('/')->assertDontSee('/reports/');
    }

    public function test_an_office_sees_only_its_own_numbers(): void
    {
        foreach (['ihs-entry', 'ihs-supervisor'] as $name) {
            $this->actingAs($this->user($name));
            foreach (['arrivals', 'arrivals/csv', 'data-quality', 'data-quality/csv'] as $path) {
                $page = $this->get("/reports/{$path}")->assertSee('Indus');
                foreach (['Nusantara', 'Anatolia', 'NHO', 'APO', 'GA980', 'TK5102'] as $other) {
                    $page->assertDontSee($other);
                }
            }
        }
        $this->actingAs($this->user('operations'));
        foreach (['arrivals', 'data-quality'] as $path) {
            $this->get("/reports/{$path}")->assertSee('Indus')->assertSee('Nusantara')->assertSee('Anatolia');
        }
    }

    public function test_the_arrivals_of_an_office_open_when_its_card_is_clicked(): void
    {
        $this->actingAs($this->user('operations'));
        $page = $this->get('/reports/arrivals')->assertSee('?office=NHO#details', false)->assertDontSee('id="details"', false);
        $sums = array_fill_keys(ArrivalsReport::STATES, 0);
        foreach (Office::all() as $office) {
            $own = $page->viewData('report')->totalsOf($office);
            $this->assertSame($own, $this->get("/reports/arrivals?office={$office->code}")->assertSee('id="details"', false)->viewData('details')->totals);
            $sums = array_map(fn ($sum, $total) => $sum + $total, $sums, $own);
        }
        $this->assertSame(array_values($page->viewData('report')->totals), array_values($sums));
        $this->get('/reports/arrivals?office=NHO')->assertSee('GA980')->assertDontSee('PK741');
        $this->get('/reports/arrivals?office=XXX')->assertNotFound();

        $this->actingAs($this->user('ihs-entry'))->get('/reports/arrivals')->assertSee('id="details"', false)->assertSee('PK741')->assertDontSee('?office=', false);
        $this->get('/reports/arrivals?office=NHO')->assertNotFound();
    }

    public function test_the_details_of_an_office_open_when_its_card_is_clicked(): void
    {
        $this->actingAs($this->user('operations'));
        $this->get('/reports/data-quality')->assertSee('?office=NHO#details', false)->assertDontSee('id="details"', false);
        $this->get('/reports/data-quality?office=NHO')->assertSee('id="details"', false)->assertSee('office-a-manifest.csv')->assertDontSee('office-b-manifest.csv');
        $this->get('/reports/data-quality?office=XXX')->assertNotFound();

        // An office has only its own card, so its details are open at once, and it cannot ask for another one.
        $this->actingAs($this->user('ihs-entry'))->get('/reports/data-quality')->assertSee('id="details"', false)->assertSee('office-b-manifest.csv');
        $this->get('/reports/data-quality?office=NHO')->assertNotFound();
    }

    public function test_every_row_of_the_files_is_counted_exactly_once(): void
    {
        $report = new ArrivalsReport($this->user('operations'));

        $this->assertSame(ImportRecord::count(), array_sum($report->totals) + array_sum($report->leftOut));
        foreach (ArrivalsReport::STATES as $state) {
            $this->assertSame($report->totals[$state], $report->flights->sum(fn ($flight) => $flight['counts'][$state]) + $report->withoutFlight[$state]);
        }
        $this->assertSame(ImportRecord::where('status', RecordStatus::Waiting)->whereNull('group_id')->count(), $report->withoutFlight['waiting']);
        $this->assertGreaterThan(0, $report->withoutFlight['waiting']);
        $this->assertSame($report->withoutFlight['waiting'], collect($report->withoutFlightByOffice)->sum('waiting'));
    }

    public function test_the_first_page_carries_the_same_numbers_as_the_report(): void
    {
        foreach (['operations', 'nho-entry', 'nho-supervisor'] as $name) {
            preg_match_all('/data-counts="([^"]+)"/', $this->actingAs($this->user($name))->get('/')->assertOk()->getContent(), $rows);
            $rows = array_map(fn ($row) => json_decode(html_entity_decode($row), true), $rows[1]);

            foreach ((new ArrivalsReport($this->user($name)))->totals as $state => $total) {
                $this->assertSame($total, array_sum(array_column($rows, $state)));
            }
        }
    }

    public function test_only_an_approved_list_arrives(): void
    {
        $before = new ArrivalsReport($this->user('operations'));
        $this->assertSame(0, $before->totals['arriving']);

        $list = Office::firstWhere('code', 'IHS')->currentImport;
        $list->forceFill(['stage' => ListStage::Approved])->save();
        $good = $list->records()->whereIn('status', [RecordStatus::Accepted, RecordStatus::Fixed])->count();
        $after = new ArrivalsReport($this->user('operations'));

        $this->assertSame($good, $after->totals['arriving']);
        $this->assertSame($before->totals['unapproved'] - $good, $after->totals['unapproved']);
        $this->assertSame($good, $after->flights->filter(fn ($flight) => $flight['group']->office->code === 'IHS')->sum(fn ($flight) => $flight['counts']['arriving']));
    }

    public function test_a_flight_after_midnight_stays_on_its_makkah_day(): void
    {
        $days = (new ArrivalsReport($this->user('operations')))->days();

        $this->assertContains('IHS-G1', $days['2027-04-26']->map(fn ($flight) => $flight['group']->code)); // 02:30, still the 25th in UTC
        $this->assertArrayNotHasKey('2027-04-25', $days->all());
        $this->assertSame($days->keys()->sort()->values()->all(), $days->keys()->all());
    }

    public function test_the_quality_report_explains_every_record_that_is_not_accepted(): void
    {
        foreach (Office::with('currentImport')->get() as $office) {
            $report = new QualityReport($office);
            $this->assertSame($report->list->records()->count(), array_sum($report->now));
            $this->assertSame(array_sum($report->now), array_sum($report->onArrival));

            foreach ([RecordStatus::Waiting, RecordStatus::Refused] as $status) {
                $named = $report->problems($status)->flatMap(fn ($problem) => $problem['records']->keys())->unique();
                $this->assertEqualsCanonicalizing($report->records($status)->pluck('id')->all(), $named->all());
            }
            $this->assertSame($report->list->records()->withCount('changes')->get()->sum('changes_count'), $report->changes()->sum(fn ($change) => count($change['rows'])));
        }
    }

    public function test_the_state_on_arrival_stays_when_a_record_changes_later(): void
    {
        $office = Office::firstWhere('code', 'APO');
        $before = new QualityReport($office);
        $list = $office->currentImport;
        $list->openProblems()->first()->update(['removed_reason' => 'Test']);
        app(ListReconciler::class)->run($list);
        $after = new QualityReport($office->fresh());

        $this->assertSame($before->onArrival, $after->onArrival);
        $this->assertSame(1, $after->now['removed']);
    }

    public function test_the_files_hold_the_numbers_of_the_page_and_no_formula(): void
    {
        $report = new ArrivalsReport($this->user('operations'));
        $this->actingAs($this->user('operations'));
        $rows = $this->rows($this->get('/reports/arrivals/csv')->getContent());

        $this->assertCount($report->flights->count() + 3, $rows); // titles, no flight, total
        $this->assertSame(array_map('strval', array_values($report->totals)), array_slice(end($rows), -4));

        ImportRecord::firstWhere('status', RecordStatus::Fixed)->changes()->first()->update(['old_value' => '=1+1', 'reason' => '=HYPERLINK("x")']);
        $cells = array_merge(...$this->rows($this->get('/reports/data-quality/csv')->getContent()));
        $this->assertContains('\'=HYPERLINK("x")', $cells);
        $this->assertSame([], array_values(preg_grep('/^[=@]/', $cells)));
        $this->assertStringStartsWith('PK', $this->get('/reports/data-quality/xlsx')->getContent());
    }

    public function test_the_reports_are_in_arabic_too(): void
    {
        $this->actingAs($this->user('operations'))->withSession(['locale' => 'ar']);

        $this->get('/reports/arrivals')->assertSee('24 أبريل 2027')->assertSee('مؤكد ومعتمد');
        $this->get('/reports/data-quality?office=NHO')->assertSee('عند وصول الملف')->assertSee('الأسطر');
    }

    /** @return list<list<string>> */
    private function rows(string $csv): array
    {
        $file = fopen('php://memory', 'r+');
        fwrite($file, substr($csv, 3));
        rewind($file);
        for ($rows = []; ($row = fgetcsv($file, escape: '')) !== false;) {
            $rows[] = $row;
        }

        return $rows;
    }
}
