<?php

namespace Tests\Feature;

use App\Enums\DecisionAction;
use App\Enums\IssueCode;
use App\Enums\ListStage;
use App\Enums\RecordStatus;
use App\Models\Decision;
use App\Models\ImportRecord;
use App\Models\ManifestImport;
use App\Models\Office;
use App\Models\RecordChange;
use App\Reports\ArrivalsReport;
use App\Reports\Indicators;
use App\Reports\OfficeSummary;
use App\Reports\QualityPeople;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/** The start page, the page of one pilgrim, the filters of the data quality page and the performance numbers. */
#[Group('reports'), Group('pages')]
class WorkPagesTest extends TestCase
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

    public function test_the_start_page_is_for_visitors_and_shows_no_pilgrim_data(): void
    {
        $this->get('/')->assertRedirect(route('welcome'));
        $this->get('/welcome')->assertOk()->assertSee('Four steps from the file to the arrival')->assertSee(route('login'))->assertDontSee('Nusantara')->assertDontSee('496');
        $this->withSession(['locale' => 'ar'])->get('/welcome')->assertSee('كل حاج في رحلته، وكل كشف في وقته')->assertSee('مشرف المكتب')->assertDontSee('Office supervisor');
        $this->actingAs($this->user('operations'))->get('/welcome')->assertRedirect('/');

        // Logging out leads back here, in the same language.
        $this->withSession(['locale' => 'ar'])->post(route('logout'))->assertRedirect(route('welcome'));
        $this->assertGuest();
        $this->get('/welcome')->assertOk()->assertSee('كل حاج في رحلته، وكل كشف في وقته');
    }

    public function test_the_page_of_a_pilgrim_shows_the_problem_the_file_value_and_the_next_one(): void
    {
        $list = $this->list('NHO');
        $waiting = $list->openProblems()->orderBy('position')->get();
        $this->actingAs($this->user('nho-entry'));

        $this->get(route('records.show', $waiting[0]))->assertOk()->assertSee('Waiting: 1 of 17')
            ->assertSee('href="'.route('records.show', $waiting[1]).'"', false)->assertSee(route('records.correct', $waiting[0]))->assertSee('In the file');
        $this->get(route('records.show', $waiting[16]))->assertOk()->assertSee('Waiting: 17 of 17')->assertSee('href="'.route('records.show', $waiting[15]).'"', false);

        // The value that is wrong is marked, and a button leads to it.
        $noBirthDate = $this->withIssue('IHS', IssueCode::MissingBirthDate);
        $this->actingAs($this->user('ihs-entry'))->get(route('records.show', $noBirthDate))->assertOk()->assertSee('data-jump', false)
            ->assertSeeInOrder(['value-field need', 'data-label="Birth date"'], false);
        // Operations reads the same page without a form.
        $this->actingAs($this->user('operations'))->get(route('records.show', $noBirthDate))->assertOk()->assertDontSee('name="birth_date"', false);
    }

    public function test_a_refused_form_keeps_what_was_typed_and_what_we_have(): void
    {
        $person = $this->withIssue('IHS', IssueCode::MissingBirthDate);
        $this->actingAs($this->user('ihs-entry'))->from(route('records.show', $person))
            ->post(route('records.correct', $person), ['passport_no' => $person->passport_no, 'name' => 'Typed Name', 'reason' => ''])->assertSessionHasErrors('reason');

        $this->get(route('records.show', $person))->assertSee('value="Typed Name"', false)->assertSee('data-now="'.e($person->name).'"', false);
    }

    public function test_the_filters_find_the_right_people(): void
    {
        $this->actingAs($this->user('operations'));
        $total = fn (array $filters) => $this->get(route('reports.quality', $filters))->assertOk()->viewData('people')->page()->total();
        $of = fn (RecordStatus ...$states) => ImportRecord::whereIn('status', $states);

        $this->assertSame($of(RecordStatus::Waiting, RecordStatus::Refused)->count(), $total([]));
        $this->assertSame(45, $total(['state' => 'waiting']));
        $this->assertSame(4, $total(['state' => 'refused']));
        $this->assertSame(94, $total(['state' => 'fixed']));
        $this->assertSame(11, $total(['office' => 'IHS']));

        $person = $this->withIssue('IHS', IssueCode::MissingBirthDate);
        $sameProblem = ImportRecord::whereRelation('office', 'code', 'IHS')->whereRelation('issues', 'code', IssueCode::MissingBirthDate);
        $this->assertSame($sameProblem->count(), $total(['office' => 'IHS', 'problem' => 'missing_birth_date']));
        $this->assertSame(1, $total(['office' => 'IHS', 'problem' => 'missing_birth_date', 'q' => $person->source_ref]));
        $this->assertSame(0, $total(['office' => 'NHO', 'problem' => 'missing_birth_date', 'q' => $person->source_ref]));
        $this->get(route('reports.quality', ['q' => 'nobody has this name']))->assertSee('Nobody fits these filters');

        // An unknown choice in the address is ignored instead of breaking the page.
        $this->assertSame(49, $total(['state' => 'wrong', 'problem' => 'wrong']));
        $this->get('/reports/data-quality?state[]=x')->assertSessionHasErrors('state');
    }

    public function test_long_lists_use_our_own_page_links_in_both_languages(): void
    {
        $this->actingAs($this->user('operations'));
        $this->get(route('reports.quality', ['state' => 'fixed', 'q' => 'a']))->assertSee('class="pagination"', false)->assertSee('Page 1 of')->assertSee('state=fixed&amp;q=a&amp;page=2#people', false);
        $this->withSession(['locale' => 'ar'])->get(route('reports.quality', ['page' => 2]))->assertSee('class="pagination"', false)->assertSee('السابق')->assertSee('التالي')
            ->assertDontSee('Previous')->assertDontSee('Showing')->assertDontSee('viewBox="0 0 20 20"', false);
    }

    public function test_the_number_next_to_each_choice_is_what_the_choice_shows(): void
    {
        $offices = Office::with('currentImport')->get();
        $count = fn (array $filters, ?Office $office = null) => (new QualityPeople($offices, $office, $filters))->page()->total();

        foreach (QualityPeople::states() as $state => $label) {
            $people = new QualityPeople($offices, null, ['state' => $state]);
            $this->assertSame($people->page()->total(), $people->byState()[$state]);
            foreach ($offices as $office) {
                $this->assertSame($count(['state' => $state], $office), (int) ($people->byOffice()[$office->id] ?? 0));
            }
            foreach ($people->byProblem() as $problem => $total) {
                $this->assertSame($count(['state' => $state, 'problem' => $problem]), (int) $total, $problem);
            }
            foreach ($people->byFlight() as $flight => $total) {
                $this->assertSame($count(['state' => $state, 'flight' => $flight]), (int) $total, $flight);
            }
        }
    }

    public function test_an_office_filters_only_its_own_people(): void
    {
        $stranger = $this->withIssue('IHS', IssueCode::MissingBirthDate);
        $this->actingAs($this->user('nho-entry'));

        $this->get(route('reports.quality', ['q' => $stranger->passport_no ?? $stranger->name]))->assertOk()->assertSee('Found: 0')->assertDontSee('Indus');
        $this->get(route('reports.quality'))->assertSee('Found: 21')->assertDontSee('name="office"', false)->assertSee('>Correct</a>', false);
        $this->get(route('reports.quality', ['office' => 'IHS']))->assertNotFound();
        $this->actingAs($this->user('nho-supervisor'))->get(route('reports.quality'))->assertSee('Found: 21')->assertDontSee('>Correct</a>', false);
    }

    public function test_the_performance_numbers_match_the_records(): void
    {
        $this->travelTo('2027-04-20 12:00');
        $all = new Indicators(Office::orderBy('id')->get()->map(fn (Office $office) => new OfficeSummary($office))->toBase());

        $this->assertSame([545, 496, 45, 94, 402, 564, 0], [$all->people(), $all->confirmed(), $all->waiting(), $all->fixed(), $all->rightAtOnce(), $all->places(), $all->approved()]);
        $this->assertSame(['GA980', 4], [$all->nextFlight()->flight_no, $all->nextFlight()->daysLeft()]);
        $this->assertNull($all->hoursToApprove());

        $this->actingAs($this->user('operations'))->get('/')->assertOk()->assertSee('91%')->assertSee('88%')->assertSee('74%')->assertSee('The offices side by side');
        $this->actingAs($this->user('ihs-entry'))->get('/')->assertOk()->assertSee('94%')->assertDontSee('The offices side by side')->assertDontSee('GA980');
    }

    public function test_the_arrivals_and_their_file_follow_the_filters(): void
    {
        $this->actingAs($this->user('operations'));
        $report = fn (array $filters) => $this->get(route('reports.arrivals', $filters))->assertOk()->viewData('details');
        $all = $report([]);
        $this->assertSame([12, 496, 564, 45], [$all->flights->count(), $all->confirmed(), $all->places(), $all->totals['waiting']]);

        // The parts add up to the whole. Only the people without a flight are missing from them.
        $airports = collect($all->airports)->keys()->map(fn (string $code) => $report(['airport' => $code]));
        $this->assertSame(12, $airports->sum(fn ($part) => $part->flights->count()));
        $this->assertSame($all->totals['waiting'] - $all->withoutFlight['waiting'], $airports->sum(fn ($part) => $part->totals['waiting']));
        $this->assertSame($all->totals['unapproved'], $all->days()->keys()->sum(fn (string $day) => $report(['from' => $day, 'to' => $day])->totals['unapproved']));

        $this->assertSame(['GA980'], $report(['q' => 'ga980'])->flights->map(fn ($flight) => $flight['group']->flight_no)->all());
        $this->assertSame(['NHO'], $report(['state' => 'refused'])->flights->map(fn ($flight) => $flight['group']->office->code)->unique()->values()->all());
        $this->assertSame(0, $report(['office' => 'IHS', 'q' => 'GA980'])->flights->count());
        $this->assertSame(12, $report(['state' => 'wrong'])->flights->count());
        $this->get(route('reports.arrivals', ['from' => 'soon']))->assertSessionHasErrors('from');

        $file = $this->get(route('reports.arrivals.download', ['format' => 'csv', 'office' => 'NHO', 'q' => 'GA980']))->assertOk()->assertSee('GA980')->assertDontSee('GA982')->getContent();
        $this->assertCount(3, explode("\n", trim($file))); // titles, the flight, total
        $this->actingAs($this->user('ihs-entry'))->get(route('reports.arrivals.download', ['format' => 'csv', 'office' => 'NHO']))->assertNotFound();
        $this->get(route('reports.arrivals', ['q' => 'GA980']))->assertOk()->assertViewHas('details', fn ($own) => $own->flights->isEmpty());
    }

    public function test_the_indicators_of_the_arrivals_match_the_flights(): void
    {
        $this->travelTo('2027-04-25 12:00');
        $report = new ArrivalsReport($this->user('operations'));
        $onDay = $report->days()->map(fn ($flights) => $flights->sum(fn ($flight) => $flight['counts']['unapproved']));

        $this->assertSame('PK741', $report->nextFlight()->flight_no); // GA980 landed the day before
        $this->assertSame(1, $report->nextFlight()->daysLeft());
        $this->assertSame($onDay->max(), $report->busiestDay()['people']);
        $this->assertSame($onDay->max(), $onDay[$report->busiestDay()['date']]);
        $this->assertSame(1, $report->fullFlights()); // GA982: 45 of 45
        $this->travelTo('2027-06-01');
        $this->assertNull($report->nextFlight());
    }

    public function test_the_indicators_of_the_data_quality_follow_the_office(): void
    {
        $this->actingAs($this->user('operations'));
        $this->get(route('reports.quality'))->assertOk()->assertSeeInOrder(['Right the first time', '74%', 'Problems solved', '0%', 'Corrected by the system', '94', 'Open problems', '45', 'Refused by the system', '4']);
        // Only the two tiles that are a share show a bar.
        $this->assertSame(2, substr_count($this->get(route('reports.quality'))->getContent(), 'class="meter"'));
        $this->get(route('reports.quality', ['office' => 'IHS']))->assertSeeInOrder(['Performance: Indus', '92%', 'Open problems', '11']);

        $list = $this->list('IHS');
        $numbers = new Indicators(collect([new OfficeSummary($list->office)]));
        $this->assertSame(['all' => 11, 'settled' => 0], $numbers->problemsOnArrival());
        $list->openProblems()->first()->forceFill(['status' => RecordStatus::Accepted])->save();
        $this->assertSame(['all' => 11, 'settled' => 1], $numbers->problemsOnArrival());
    }

    public function test_a_value_changed_by_hand_is_not_right_the_first_time(): void
    {
        $person = $this->list('NHO')->records()->firstWhere('status', RecordStatus::Accepted);
        $numbers = fn () => (new Indicators(collect([new OfficeSummary($person->office)])))->rightAtOnce();
        $before = $numbers();
        $person->changes()->create(['field' => 'name', 'kind' => RecordChange::MANUAL, 'old_value' => 'A', 'new_value' => 'B', 'reason' => 'Test']);

        $this->assertSame($before - 1, $numbers());
        $this->assertSame(1, (new Indicators(collect([new OfficeSummary($person->office)])))->correctedByPeople());
    }

    public function test_the_time_to_approve_starts_at_the_upload(): void
    {
        $list = $this->list('IHS');
        $list->forceFill(['stage' => ListStage::Approved])->save();
        foreach ([DecisionAction::ListReturnedByOperations->value => 2, DecisionAction::ListApproved->value => 5] as $action => $hours) {
            Decision::create(['action' => $action, 'user_name' => 'Test', 'user_role' => 'reviewer', 'reason' => 'Test', 'manifest_import_id' => $list->id, 'office_id' => $list->office_id, 'created_at' => $list->created_at->addHours($hours)]);
        }
        $numbers = new Indicators(collect([new OfficeSummary($list->office)]));

        $this->assertSame([1, 5.0, 1], [$numbers->approved(), $numbers->hoursToApprove(), $numbers->returns()]);
        $this->actingAs($this->user('operations'))->get('/')->assertSee('From upload to approval: 5 hours on average. Sent back: 1.');

        // Rounding never says that all or nobody is ready when that is not so.
        $this->assertSame([0, 0, 1, 50, 99, 100, 100], [Indicators::percent(0, 0), Indicators::percent(0, 9), Indicators::percent(1, 900), Indicators::percent(1, 2), Indicators::percent(899, 900), Indicators::percent(900, 900), Indicators::percent(910, 900)]);
    }

    private function list(string $office): ManifestImport
    {
        return Office::firstWhere('code', $office)->currentImport;
    }

    private function withIssue(string $office, IssueCode $code): ImportRecord
    {
        return $this->list($office)->records()->where('status', RecordStatus::Waiting)->whereRelation('issues', 'code', $code)->firstOrFail();
    }
}
