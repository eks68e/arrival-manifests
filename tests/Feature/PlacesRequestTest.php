<?php

namespace Tests\Feature;

use App\Enums\IssueCode;
use App\Enums\ListStage;
use App\Models\ChangeRequest;
use App\Models\Decision;
use App\Models\Group;
use App\Models\ManifestImport;
use App\Models\Notice;
use App\Models\Pilgrim;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** More places in a group: data entry asks, the supervisor passes it on, operations answers. */
#[\PHPUnit\Framework\Attributes\Group('approval')]
class PlacesRequestTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private ManifestImport $list;

    private Group $group;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
        $this->list = $this->import('NHO');
        $this->group = Group::firstWhere('code', 'NHO-G2'); // 45 places, 48 people ready
        Notice::query()->delete();
    }

    public function test_the_waiting_people_are_confirmed_when_operations_agrees(): void
    {
        $this->assertSame([45, 3], [$this->confirmed(), $this->heldBack()]);
        $this->actingAs($this->user('nho-entry'))->get(route('flights.show', $this->group))->assertOk()->assertSee('value="48"', false);

        $this->ask(48)->assertSessionHasNoErrors();
        $request = ChangeRequest::sole();
        $this->assertSame([$this->user('nho-supervisor')->id], Notice::pluck('user_id')->all());
        $this->ask(49)->assertSessionHasErrors('action'); // one at a time

        // Operations does not see it, and cannot answer it, before the supervisor.
        $this->actingAs($this->user('operations'))->get(route('change-requests.index'))->assertDontSee('Larger plane');
        $this->answer('operations', 'agree', $request)->assertSessionHasErrors('action');
        $this->assertSame(45, $this->group->fresh()->capacity);

        // The supervisor can pass it on, but cannot add places alone.
        $this->answer('nho-supervisor', 'supervisor-agree', $request)->assertSessionHasErrors('action');
        $this->assertSame(45, $this->group->fresh()->capacity);
        $this->answer('nho-supervisor', 'forward', $request)->assertSessionHasNoErrors();
        $this->assertSame([45, 45], [$this->group->fresh()->capacity, $this->confirmed()]);

        $this->actingAs($this->user('operations'))->get(route('change-requests.index'))->assertSee('Larger plane')->assertSee('NHO-G2');
        $this->answer('operations', 'agree', $request)->assertSessionHasNoErrors();

        $this->assertSame([48, 48, 0], [$this->group->fresh()->capacity, $this->confirmed(), $this->heldBack()]);
        $decisions = Decision::latest('id')->limit(3)->get()->reverse()->values();
        $this->assertSame(['change_requested', 'change_forwarded', 'change_agreed'], $decisions->map(fn ($d) => $d->action->value)->all());
        $this->assertSame(['field' => 'capacity', 'old' => '45', 'new' => '48'], $decisions[2]->details[1]);
        $this->assertTrue(Notice::where('user_id', $this->user('nho-entry')->id)->where('title', ':by agreed to the change, and it was made.')->exists());

        $this->seed(DatabaseSeeder::class); // loading groups.csv again does not undo the decision
        $this->assertSame(48, $this->group->fresh()->capacity);
    }

    public function test_nothing_changes_when_the_supervisor_or_operations_declines(): void
    {
        $this->ask(48);
        $this->answer('nho-supervisor', 'supervisor-decline', ChangeRequest::sole())->assertSessionHasNoErrors();

        $this->ask(50)->assertSessionHasNoErrors(); // a declined request does not stop a new one
        $second = ChangeRequest::latest('id')->first();
        $this->answer('nho-supervisor', 'forward', $second);
        $this->answer('operations', 'decline', $second)->assertSessionHasNoErrors();

        $this->assertSame([45, 45, 3], [$this->group->fresh()->capacity, $this->confirmed(), $this->heldBack()]);
    }

    public function test_places_that_are_still_too_few_go_to_the_next_in_the_file(): void
    {
        $this->ask(47);
        $this->answer('nho-supervisor', 'forward', ChangeRequest::sole());
        $this->answer('operations', 'agree', ChangeRequest::sole())->assertSessionHasNoErrors();

        $this->assertSame([47, 47, 1], [$this->group->fresh()->capacity, $this->confirmed(), $this->heldBack()]);
    }

    public function test_only_a_larger_number_can_be_asked_for(): void
    {
        foreach ([45, 44, 0, -1, 1001, 'many', null] as $places) {
            $this->ask($places)->assertSessionHasErrors('capacity');
        }
        $this->actingAs($this->user('nho-entry'))->post(route('flights.request-places', $this->group), ['capacity' => 48])->assertSessionHasErrors('reason');

        // Operations added places in another way while the request was waiting.
        $this->ask(48)->assertSessionHasNoErrors();
        $this->answer('nho-supervisor', 'forward', ChangeRequest::sole());
        $this->group->update(['capacity' => 60]);
        $this->answer('operations', 'agree', ChangeRequest::sole())->assertSessionHasErrors('action');
        $this->assertSame([60, ChangeRequest::OPEN], [$this->group->fresh()->capacity, ChangeRequest::sole()->status]);
    }

    public function test_an_office_without_a_list_uploads_it_first(): void
    {
        $this->actingAs($this->user('ihs-entry'))->post(route('flights.request-places', 'IHS-G1'), ['capacity' => 60, 'reason' => 'Too early'])->assertSessionHasErrors('action');
        $this->assertSame(0, ChangeRequest::count());
    }

    public function test_the_request_stays_when_the_office_sends_a_new_file(): void
    {
        $this->ask(48);
        // It is not work on the list, so the new file needs no confirmation and does not close it.
        $new = $this->import('NHO', $this->contents('NHO')."\n");
        $this->assertNotSame($this->list->id, $new->id);
        $this->assertSame(ChangeRequest::WITH_SUPERVISOR, ChangeRequest::sole()->status);

        $this->answer('nho-supervisor', 'forward', ChangeRequest::sole())->assertSessionHasNoErrors();
        $this->answer('operations', 'agree', ChangeRequest::sole())->assertSessionHasNoErrors();
        $this->assertSame([48, 0], [$this->confirmed(), $this->heldBack()]);
    }

    public function test_it_does_not_hold_up_the_approval_of_the_list(): void
    {
        $this->ask(48);
        $this->list->openProblems()->update(['status' => 'removed', 'removed_reason' => 'Test']);
        $this->list->forceFill(['stage' => ListStage::SupervisorReview])->save();

        $this->actingAs($this->user('nho-supervisor'))->post(route('lists.send', $this->list), ['reason' => null])->assertSessionHasNoErrors();
        $this->assertSame(ListStage::OperationsReview, $this->list->fresh()->stage);
    }

    public function test_places_can_be_agreed_while_the_office_has_no_file(): void
    {
        $this->ask(48);
        $this->answer('nho-supervisor', 'forward', ChangeRequest::sole());
        $this->actingAs($this->user('nho-entry'))->delete(route('imports.destroy', $this->list), ['reason' => 'Wrong file'])->assertSessionHasNoErrors();

        $this->answer('operations', 'agree', ChangeRequest::sole())->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame([48, ChangeRequest::AGREED], [$this->group->fresh()->capacity, ChangeRequest::sole()->status]);

        $this->import('NHO');
        $this->assertSame([48, 0], [$this->confirmed(), $this->heldBack()]); // the next file finds the places
    }

    private function ask(mixed $places): TestResponse
    {
        return $this->actingAs($this->user('nho-entry'))->post(route('flights.request-places', $this->group), ['capacity' => $places, 'reason' => 'Larger plane']);
    }

    private function answer(string $user, string $step, ChangeRequest $request): TestResponse
    {
        return $this->actingAs($this->user($user))->post(route("change-requests.{$step}", $request), ['reason' => 'Checked it']);
    }

    private function confirmed(): int
    {
        return Pilgrim::where('group_id', $this->group->id)->where('is_active', true)->count();
    }

    private function heldBack(): int
    {
        return ManifestImport::where('office_id', $this->group->office_id)->firstWhere('is_current', true)->records()
            ->whereRelation('issues', 'code', IssueCode::GroupOverCapacity)->count();
    }
}
