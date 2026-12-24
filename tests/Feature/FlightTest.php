<?php

namespace Tests\Feature;

use App\Enums\RecordStatus;
use App\Models\Group;
use App\Models\ImportRecord;
use App\Models\Pilgrim;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** The list of flights and the people on each. PermissionTest covers who may open them. */
#[\PHPUnit\Framework\Attributes\Group('reports')]
class FlightTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
        $this->import('NHO');
        $this->import('IHS');
    }

    public function test_an_office_sees_only_its_flights_and_operations_sees_each_center(): void
    {
        foreach (['ihs-entry', 'ihs-supervisor'] as $name) {
            $this->actingAs($this->user($name))->get(route('flights.index'))->assertSee('PK741')->assertDontSee('GA980')->assertDontSee('Nusantara');
        }
        $this->actingAs($this->user('operations'))->get(route('flights.index'))->assertSeeInOrder(['Nusantara', 'GA980', 'GA986', 'Indus', 'PK741', 'PK747', 'Anatolia', 'TK5102']);
        $this->actingAs($this->user('admin'))->get('/')->assertDontSee(route('flights.index'));
    }

    public function test_a_flight_lists_exactly_its_travellers(): void
    {
        $this->actingAs($this->user('operations'));

        foreach (Group::whereRelation('office', 'code', 'NHO')->get() as $group) {
            $page = $this->get(route('flights.show', $group))->assertOk();
            $confirmed = Pilgrim::where('is_active', true)->where('group_id', $group->id)->pluck('passport_no');
            $this->assertSame($confirmed->count(), $page->viewData('confirmed'));

            $shown = collect($this->get(route('flights.show', [$group, 'state' => 'confirmed']))->viewData('travellers')->items());
            $this->assertEqualsCanonicalizing($confirmed->all(), $shown->pluck('passport_no')->all());

            $waiting = $this->get(route('flights.show', [$group, 'state' => 'waiting']))->viewData('travellers');
            $this->assertSame($page->viewData('waiting'), $waiting->total());
            $this->assertSame([], array_filter($waiting->items(), fn ($row) => $row->status !== RecordStatus::Waiting));
        }
    }

    public function test_people_without_a_known_group_are_pointed_out(): void
    {
        $page = $this->actingAs($this->user('nho-entry'))->get(route('flights.index'));
        $missing = ImportRecord::whereRelation('office', 'code', 'NHO')->where('status', RecordStatus::Waiting)->whereNull('group_id')->count();

        $this->assertGreaterThan(0, $missing);
        $page->assertSee("their group is not known: {$missing}.");
        $this->assertSame($missing, $page->viewData('centers')->first()->withoutFlight());
    }

    public function test_a_traveller_can_be_found_by_name_or_passport(): void
    {
        $person = Pilgrim::whereRelation('group', 'code', 'IHS-G1')->firstOrFail();
        $this->actingAs($this->user('ihs-entry'));

        foreach ([$person->passport_no, $person->name] as $search) {
            $found = $this->get(route('flights.show', ['group' => 'IHS-G1', 'q' => $search]))->assertSee($person->passport_no)->viewData('travellers');
            $this->assertContains($person->passport_no, collect($found->items())->pluck('passport_no'));
        }
        $this->get(route('flights.show', ['group' => 'IHS-G2', 'q' => $person->passport_no]))->assertSee('Nobody on this flight matches.');
    }
}
