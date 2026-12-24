<?php

namespace Tests\Feature;

use App\Enums\ListStage;
use App\Enums\RecordStatus;
use App\Importing\ListReconciler;
use App\Models\ChangeRequest;
use App\Models\Group;
use App\Models\ImportRecord;
use App\Models\ManifestImport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** An approved list can be changed until 24 hours before the flight arrives, in Makkah time. */
#[\PHPUnit\Framework\Attributes\Group('approval')]
class LastDayTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private ManifestImport $list;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
        $this->list = $this->import('IHS'); // IHS-G1 arrives on 2027-04-26 at 02:30, IHS-G2 on 2027-04-29 at 14:30
        $this->list->openProblems()->update(['removed_reason' => 'Test']);
        app(ListReconciler::class)->run($this->list);
        $this->list->forceFill(['stage' => ListStage::Approved])->save();
    }

    public function test_a_change_is_possible_until_24_hours_before_the_flight(): void
    {
        $person = $this->person('IHS-G1');
        $this->at('2027-04-25 02:29');
        $this->ask($person, ['name' => 'Right Name'])->assertSessionHasNoErrors();
        $request = ChangeRequest::sole();

        // One minute later nobody can carry it on, but it can be declined.
        $this->at('2027-04-25 02:31');
        $this->answer('ihs-supervisor', 'forward', $request)->assertSessionHasErrors('action');
        $this->assertSame(ChangeRequest::WITH_SUPERVISOR, $request->fresh()->status);
        $this->answer('ihs-supervisor', 'supervisor-decline', $request)->assertSessionHasNoErrors();
        $this->ask($person, ['name' => 'Right Name'])->assertSessionHasErrors('action');
        $this->post(route('records.request-removal', $person), ['reason' => 'Is ill'])->assertSessionHasErrors('action');
        $this->post(route('flights.request-places', 'IHS-G1'), ['capacity' => 90, 'reason' => 'Larger plane'])->assertSessionHasErrors('action');
        $this->get(route('records.show', $person))->assertOk()->assertDontSee(route('records.request-correction', $person))->assertSee('2027-04-25 02:30');
        $this->get(route('flights.show', 'IHS-G1'))->assertOk()->assertDontSee(route('flights.request-places', 'IHS-G1'));
        $this->get(route('flights.people.create', 'IHS-G1'))->assertOk()->assertDontSee('id="add-reason"', false);
    }

    public function test_operations_cannot_agree_too_late(): void
    {
        $person = $this->person('IHS-G1');
        $this->at('2027-04-24 12:00');
        $this->ask($person, ['name' => 'Right Name']);
        $this->answer('ihs-supervisor', 'forward', $request = ChangeRequest::sole())->assertSessionHasNoErrors();

        $this->at('2027-04-25 12:00');
        $this->answer('operations', 'agree', $request)->assertSessionHasErrors('action');
        $this->assertSame([ChangeRequest::OPEN, $person->name], [$request->fresh()->status, $person->fresh()->name]);
    }

    public function test_later_flights_stay_open_but_nobody_moves_to_a_closed_one(): void
    {
        $this->at('2027-04-25 12:00');
        $later = $this->person('IHS-G2');

        $this->ask($later, ['name' => 'Right Name'])->assertSessionHasNoErrors();
        $this->ask($this->person('IHS-G3'), ['group' => 'IHS-G1'])->assertSessionHasErrors('action');
        $this->actingAs($this->user('ihs-entry'))->post(route('lists.request-reopen', $this->list), ['reason' => 'Many changes'])->assertSessionHasErrors('action');
        $this->get(route('imports.show', $this->list))->assertOk()->assertDontSee(route('lists.request-reopen', $this->list));
    }

    public function test_the_limit_is_only_for_an_approved_list(): void
    {
        $this->list->forceFill(['stage' => ListStage::WithOffice])->save();
        $this->at('2027-04-25 12:00');
        $person = $this->person('IHS-G1');

        $this->actingAs($this->user('ihs-entry'))->post(route('records.correct', $person), ['name' => 'Right Name', 'reason' => 'Checked it'])->assertSessionHasNoErrors();
        $this->assertSame('Right Name', $person->fresh()->name);
    }

    public function test_four_months_are_counted_to_a_real_day(): void
    {
        $until = fn (string $arrival) => (new Group(['arrives_at_makkah' => $arrival]))->passportValidUntil();

        $this->assertSame(['2027-08-24', '2028-02-29', '2027-02-28'], [$until('2027-04-24 14:20:00'), $until('2027-10-31 01:00:00'), $until('2026-10-30 01:00:00')]);
    }

    public function test_the_changed_rule_can_be_applied_to_lists_that_are_already_there(): void
    {
        $this->list->forceFill(['stage' => ListStage::WithOffice])->save();
        $person = $this->person('IHS-G1');
        $person->forceFill(['passport_expires' => '2027-06-01'])->save(); // was enough before the rule changed

        $this->artisan('manifests:apply-passport-rule')->assertSuccessful();
        $this->assertSame([RecordStatus::Refused, 'passport_expired'], [$person->fresh()->status, $person->issues()->sole()->code->value]);

        $person->forceFill(['passport_expires' => '2027-10-26'])->save();
        $this->artisan('manifests:apply-passport-rule')->assertSuccessful();
        $this->assertTrue($person->fresh()->status->isConfirmed());
    }

    public function test_a_passport_that_ends_within_six_months_is_accepted_with_a_warning(): void
    {
        $group = new Group(['arrives_at_makkah' => '2027-04-24 14:20:00']);
        $warned = fn (?string $expiry) => $group->passportWarning($expiry) !== null;
        $this->assertSame([false, true, true, false, false], array_map($warned, ['2027-08-23', '2027-08-24', '2027-10-23', '2027-10-24', null]));

        $person = $this->person('IHS-G1');
        $soon = substr($person->group->arrivalDate(), 0, 4).'-09-20';
        $person->forceFill(['passport_expires' => $soon])->save();
        $this->artisan('manifests:apply-passport-rule')->assertSuccessful();

        $this->assertTrue($person->fresh()->status->isConfirmed());
        $this->assertSame(0, $person->issues()->count()); // so it does not stop the list
        $this->actingAs($this->user('ihs-entry'));
        foreach ([route('records.show', $person), route('flights.show', 'IHS-G1').'?q='.$person->passport_no, route('imports.show', $this->list).'?q='.$person->passport_no, route('reports.quality')] as $page) {
            $this->get($page)->assertOk()->assertSee('Passport expires soon after arrival');
        }
        $this->get(route('reports.quality.download', 'csv'))->assertSee('less than 6 months after arrival');
    }

    private function at(string $makkah): void
    {
        $this->travelTo(Carbon::parse($makkah, 'Asia/Riyadh'));
    }

    private function person(string $group): ImportRecord
    {
        return $this->list->records()->where('status', RecordStatus::Accepted)->whereRelation('group', 'code', $group)->firstOrFail();
    }

    /** @param array<string, string> $values */
    private function ask(ImportRecord $person, array $values): TestResponse
    {
        return $this->actingAs($this->user('ihs-entry'))->post(route('records.request-correction', $person), $values + ['reason' => 'Checked the passport']);
    }

    private function answer(string $user, string $step, ChangeRequest $request): TestResponse
    {
        return $this->actingAs($this->user($user))->post(route("change-requests.{$step}", $request), ['reason' => 'I checked it']);
    }
}
