<?php

namespace Tests\Feature;

use App\Enums\DecisionAction;
use App\Enums\IssueCode;
use App\Enums\ListStage;
use App\Enums\RecordStatus;
use App\Importing\ListReconciler;
use App\Models\ChangeRequest;
use App\Models\Decision;
use App\Models\ImportRecord;
use App\Models\ManifestImport;
use App\Models\Pilgrim;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use LogicException;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

#[Group('approval')]
class ApprovalTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
    }

    public function test_a_list_goes_from_upload_to_approval_and_back_once(): void
    {
        $list = $this->withoutProblems($this->import('IHS'));

        $this->step('ihs-entry', 'submit', $list, null)->assertSessionHasNoErrors();
        $this->step('ihs-supervisor', 'send', $list, null)->assertSessionHasNoErrors();
        $this->step('operations', 'return-to-office', $list, null)->assertSessionHasErrors('reason');
        $this->step('operations', 'return-to-office', $list, 'Check group 4')->assertSessionHasNoErrors();
        $this->assertSame(ListStage::ReturnedToSupervisor, $list->fresh()->stage);

        // Operations never hands a list straight to data entry: the supervisor passes it on.
        $this->step('ihs-entry', 'submit', $list, null)->assertSessionHasErrors('action');
        $this->step('ihs-supervisor', 'send', $list, null)->assertSessionHasErrors('action');
        $this->step('ihs-supervisor', 'return-to-data-entry', $list, 'Please check group 4 again', ['assigned_to' => $this->user('nho-entry')->id])->assertSessionHasErrors('assigned_to');
        $this->step('ihs-supervisor', 'return-to-data-entry', $list, 'Please check group 4 again', ['assigned_to' => $this->user('ihs-entry')->id])->assertSessionHasNoErrors();
        $this->assertSame([ListStage::Returned, $this->user('ihs-entry')->id], [$list->fresh()->stage, $list->fresh()->assigned_to]);
        $this->actingAs($this->user('ihs-entry'))->get(route('imports.show', $list))->assertSee('Check group 4')->assertSee('Please check group 4 again');

        $this->step('ihs-entry', 'submit', $list, 'Checked');
        $this->step('ihs-supervisor', 'send', $list, null);
        $this->step('operations', 'approve', $list, 'Complete')->assertSessionHasNoErrors();
        $this->assertSame(ListStage::Approved, $list->fresh()->stage);

        $this->assertSame(
            ['file_uploaded', 'list_submitted', 'list_sent', 'list_returned_by_operations', 'list_returned_by_supervisor', 'list_submitted', 'list_sent', 'list_approved'],
            Decision::where('manifest_import_id', $list->id)->orderBy('id')->get()->map(fn ($d) => $d->action->value)->all(),
        );
        $last = Decision::latest('id')->first();
        $this->assertSame(['op-demo', 'Complete', DecisionAction::ListApproved], [$last->user_name, $last->reason, $last->action]);
        $this->assertNotNull($last->created_at);
    }

    public function test_steps_cannot_be_skipped(): void
    {
        $list = $this->withoutProblems($this->import('IHS'));

        $this->step('operations', 'approve', $list, 'Too early')->assertSessionHasErrors('action');
        $this->step('ihs-supervisor', 'send', $list, null)->assertSessionHasErrors('action');
        $this->assertSame(ListStage::WithOffice, $list->fresh()->stage);
        $this->assertSame(1, Decision::count());
    }

    public function test_open_problems_stop_a_list(): void
    {
        $list = $this->import('IHS');
        $this->step('ihs-entry', 'submit', $list, null)->assertSessionHasErrors('action');

        $list->forceFill(['stage' => ListStage::OperationsReview])->save();
        $this->step('operations', 'approve', $list, 'Approve anyway')->assertSessionHasErrors('action');
        $this->assertSame(ListStage::OperationsReview, $list->fresh()->stage);
    }

    public function test_nothing_can_be_edited_while_a_list_is_reviewed_or_approved(): void
    {
        $list = $this->import('IHS');
        $person = $list->records()->firstWhere('status', RecordStatus::Accepted);
        $this->actingAs($this->user('ihs-entry'));

        foreach ([ListStage::SupervisorReview, ListStage::OperationsReview, ListStage::Approved] as $stage) {
            ManifestImport::whereKey($list->id)->update(['stage' => $stage]);
            $this->post(route('records.correct', $person), ['name' => 'Other Name', 'reason' => 'Try'])->assertSessionHasErrors('action');
            $this->post(route('records.remove', $person), ['reason' => 'Try'])->assertSessionHasErrors('action');
            $this->post(route('imports.store'), ['file' => UploadedFile::fake()->createWithContent('b.csv', $this->contents('IHS')."\r\n")])->assertSessionHasErrors('action');
        }
        $this->assertSame($person->name, $person->fresh()->name);
        $this->assertSame(1, ManifestImport::count());
    }

    public function test_a_correction_follows_the_same_rules_and_is_recorded(): void
    {
        $this->import('NHO');
        $noPassport = $this->record('NHO', 'Line 40');
        $this->actingAs($this->user('nho-entry'));

        $this->correct($noPassport, ['passport_no' => 'ABC'])->assertSessionHasErrors('passport_no');
        $this->correct($noPassport, ['birth_date' => '2029-01-01'])->assertSessionHasErrors('birth_date');
        $this->correct($noPassport, ['group' => 'APO-G1'])->assertSessionHasErrors('group');
        $this->post(route('records.correct', $noPassport), ['passport_no' => 'C1234567'])->assertSessionHasErrors('reason');
        $this->assertNull($noPassport->fresh()->passport_no);

        $this->correct($noPassport, ['passport_no' => 'c 1234567'])->assertSessionHasNoErrors();
        $noPassport->refresh();
        $this->assertSame(['C1234567', RecordStatus::Accepted], [$noPassport->passport_no, $noPassport->status]);
        $this->assertTrue(Pilgrim::firstWhere('passport_no', 'C1234567')->is_active);
        $this->assertSame('', trim($noPassport->raw['Passport No']));

        $change = $noPassport->changes()->where('kind', 'manual')->where('field', 'passport_no')->sole();
        $decision = Decision::find($change->decision_id);
        $this->assertSame([null, 'C1234567', 'Checked the passport copy'], [$change->old_value, $change->new_value, $change->reason]);
        $this->assertSame(['de-eyad-1', DecisionAction::RecordCorrected], [$decision->user_name, $decision->action]);
        $this->get(route('records.show', $noPassport))->assertOk()->assertSee('Checked the passport copy');
        $this->get(route('audit.index', ['kind' => 'manual']))->assertOk()->assertSee('Found: 1');
    }

    public function test_correcting_a_repeated_person_keeps_the_rows_together(): void
    {
        $this->import('NHO');
        $this->actingAs($this->user('nho-entry'));
        $repeat = $this->record('NHO', 'Line 38');
        $person = $this->record('NHO', 'Line 4');

        $this->correct($repeat, ['name' => 'Other'])->assertSessionHasErrors('action');
        $this->correct($person, ['name' => 'Budi Rahman Hakim'])->assertSessionHasNoErrors();
        $this->assertSame(RecordStatus::Duplicate, $repeat->fresh()->status);

        $this->post(route('records.remove', $person), ['reason' => 'Not travelling']);
        $this->assertSame([RecordStatus::Removed, RecordStatus::Removed], [$person->fresh()->status, $repeat->fresh()->status]);
        $this->assertFalse(Pilgrim::firstWhere('passport_no', 'C9992130')->is_active);

        $this->post(route('records.restore', $person), ['reason' => 'Travelling after all'])->assertSessionHasNoErrors();
        $this->assertTrue($person->fresh()->status->isConfirmed());
        $this->assertSame(RecordStatus::Duplicate, $repeat->fresh()->status);
    }

    public function test_the_next_in_the_file_gets_the_place_of_a_person_who_is_taken_off(): void
    {
        $list = $this->import('NHO');
        $this->actingAs($this->user('nho-entry'));
        $waiting = fn () => $list->records()->whereHas('issues', fn ($q) => $q->where('code', IssueCode::GroupOverCapacity));
        $refs = fn () => $waiting()->orderBy('position')->pluck('source_ref')->all();
        $this->assertSame(['Line 102', 'Line 103', 'Line 104'], $refs());

        // The office gives a place to somebody who waits by taking off a confirmed person.
        $this->post(route('records.remove', $this->record('NHO', 'Line 53')), ['reason' => 'Hajj affairs office chose another person'])->assertSessionHasNoErrors();
        $this->assertSame(['Line 103', 'Line 104'], $refs());
        $this->assertTrue($this->record('NHO', 'Line 102')->status->isConfirmed());

        foreach ($waiting()->get() as $person) {
            $this->post(route('records.remove', $person), ['reason' => 'Moved to next season']);
        }
        $this->assertSame(0, $waiting()->count());
    }

    public function test_a_new_file_does_not_silently_replace_manual_work(): void
    {
        $this->import('NHO');
        $this->actingAs($this->user('nho-entry'));
        $this->correct($this->record('NHO', 'Line 40'), ['passport_no' => 'C1234567']);
        $file = fn () => ['file' => UploadedFile::fake()->createWithContent('new.csv', str_replace('Fajar Pratama', 'Fajar Pratama Putra', $this->contents('NHO')))];

        $this->post(route('imports.store'), $file())->assertSessionHasErrors('file');
        $this->post(route('imports.store'), $file() + ['replace' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(2, ManifestImport::count());
    }

    public function test_an_approved_list_changes_only_when_operations_agrees(): void
    {
        $list = $this->approved('IHS');
        $person = $list->records()->firstWhere('status', RecordStatus::Accepted);
        $this->actingAs($this->user('ihs-entry'));
        $request = fn () => $this->post(route('records.request-correction', $person), ['name' => 'Corrected Name', 'reason' => 'Passport copy']);

        $request()->assertSessionHasNoErrors();
        $request()->assertSessionHasErrors('action'); // already waiting
        $this->assertSame($person->name, $person->fresh()->name);

        // Operations does not see or answer it before the supervisor passes it on.
        $change = ChangeRequest::sole();
        $this->actingAs($this->user('operations'))->get(route('change-requests.index'))->assertOk()->assertDontSee('Passport copy');
        $this->post(route('change-requests.agree', $change), ['reason' => 'Too early'])->assertSessionHasErrors('action');
        $this->assertSame($person->name, $person->fresh()->name);

        $this->answer('decline', 'Send the copy')->assertSessionHasNoErrors();
        $this->assertSame($person->name, $person->fresh()->name);

        $this->actingAs($this->user('ihs-entry'));
        $request();
        $this->answer('agree', 'Copy checked')->assertSessionHasNoErrors();
        $this->assertSame('Corrected Name', $person->fresh()->name);
        $this->assertSame('Corrected Name', Pilgrim::firstWhere('passport_no', $person->passport_no)->name);
        $this->assertSame(ListStage::Approved, $list->fresh()->stage);
        $this->assertSame(['change_requested', 'change_forwarded', 'change_declined', 'change_requested', 'change_forwarded', 'change_agreed'], Decision::latest('id')->limit(6)->get()->reverse()->map(fn ($d) => $d->action->value)->values()->all());

        $answered = ChangeRequest::latest('id')->first();
        $this->actingAs($this->user('operations'))->post(route('change-requests.decline', $answered), ['reason' => 'Changed my mind'])->assertSessionHasErrors('action');
    }

    public function test_an_agreed_change_may_not_open_a_problem_in_an_approved_list(): void
    {
        $list = $this->approved('IHS');
        [$one, $other] = $list->records()->where('status', RecordStatus::Accepted)->limit(2)->get()->all();
        $this->actingAs($this->user('ihs-entry'))->post(route('records.request-correction', $one), ['passport_no' => $other->passport_no, 'reason' => 'Wrong number']);

        $this->answer('agree', 'Fine')->assertSessionHasErrors('action');
        $this->assertSame($one->passport_no, $one->fresh()->passport_no);
        $this->assertSame(ChangeRequest::OPEN, ChangeRequest::sole()->status);
    }

    public function test_reopening_sends_the_list_through_approval_again(): void
    {
        $list = $this->approved('IHS');
        $person = $list->records()->firstWhere('status', RecordStatus::Accepted);
        $this->actingAs($this->user('ihs-entry'));
        $this->post(route('records.request-removal', $person), ['reason' => 'Ill']);
        $this->post(route('lists.request-reopen', $list), ['reason' => 'New file is coming']);
        $this->answer('agree', 'Agreed by phone')->assertSessionHasNoErrors();
        $this->actingAs($this->user('ihs-entry'))->get(route('imports.show', $list))->assertSee('Returned by op-demo')->assertSee('Agreed by phone');

        $this->assertSame(ListStage::Returned, $list->fresh()->stage);
        $this->assertSame(0, ChangeRequest::whereIn('status', ChangeRequest::UNANSWERED)->count());
        $this->assertTrue($person->fresh()->status->isConfirmed());
    }

    public function test_recorded_decisions_cannot_be_changed_or_deleted(): void
    {
        $this->import('IHS');
        $decision = Decision::sole();

        try {
            $decision->update(['reason' => 'Rewritten']);
            $this->fail('A decision was changed.');
        } catch (LogicException) {
            $this->assertNull($decision->fresh()->reason);
        }
        $this->expectException(LogicException::class);
        $decision->delete();
    }

    public function test_only_operations_settles_a_passport_listed_by_two_offices(): void
    {
        $this->import('NHO');
        $this->import('APO');
        [$nho, $apo] = [$this->record('NHO', 'Line 35'), $this->record('APO', 'APO-001386')];

        // While it is open, each office sees its own side and never the name or data of the other.
        $this->actingAs($this->user('nho-entry'))->get(route('records.show', $nho))->assertOk()->assertSee('Another office has also listed this passport')->assertDontSee('Anatolia')->assertDontSee('APO-');
        $this->actingAs($this->user('apo-entry'))->get(route('records.show', $apo))->assertOk()->assertDontSee('Nusantara');
        $this->actingAs($this->user('operations'))->get(route('disputes.index'))->assertOk()->assertSee('Nusantara Hajj Office')->assertSee('Anatolia Pilgrims Office')->assertSee('C9672778');

        $this->claim($nho, 'nho');
        $this->claim($apo, 'apo');
        $this->actingAs($this->user('operations'));
        $settle = fn ($winner) => $this->post(route('disputes.settle'), ['passport_no' => 'C9672778', 'office_id' => $winner->office_id, 'reason' => 'Contract is with Nusantara']);
        $settle($nho)->assertSessionHasNoErrors();
        $this->assertTrue($nho->fresh()->status->isConfirmed());
        $this->assertSame(RecordStatus::Refused, $apo->fresh()->status);
        $this->assertSame($nho->office_id, Pilgrim::where('passport_no', 'C9672778')->where('is_active', true)->sole()->office_id);

        // The losing office learns the result, not the reason or the other office.
        $this->actingAs($this->user('apo-supervisor'));
        foreach ([route('records.show', $apo), route('decisions.index'), route('imports.show', $apo->manifest_import_id)] as $page) {
            $this->get($page)->assertOk()->assertSee('travels with another office')->assertDontSee('Nusantara');
        }

        // Operations can change its decision, and sending the file again does not lose it.
        $this->actingAs($this->user('operations'));
        $settle($apo)->assertSessionHasNoErrors();
        $this->assertTrue($apo->fresh()->status->isConfirmed());
        $this->assertSame(RecordStatus::Refused, $nho->fresh()->status);
        $this->import('NHO', str_replace('Fajar Pratama', 'Fajar Pratama Putra', $this->contents('NHO')));
        $this->assertSame(RecordStatus::Refused, $this->record('NHO', 'Line 35')->status);
    }

    public function test_another_offices_file_cannot_change_an_approved_list(): void
    {
        $list = $this->approved('NHO');
        $before = $list->records()->orderBy('id')->pluck('status', 'id')->all();
        $this->import('APO');

        $this->assertSame($before, $list->records()->orderBy('id')->pluck('status', 'id')->all());
        $this->assertTrue(Pilgrim::firstWhere('passport_no', 'C9672778')->is_active);
        $this->assertSame(RecordStatus::Waiting, $this->record('APO', 'APO-001386')->status);
        $this->actingAs($this->user('operations'))->get(route('disputes.index'))->assertSee('Nusantara Hajj Office')->assertSee('C9672778');
    }

    private function approved(string $office): ManifestImport
    {
        $list = $this->withoutProblems($this->import($office));
        $list->forceFill(['stage' => ListStage::Approved])->save();

        return $list;
    }

    /** Takes everyone with a problem off the list, and enough people from a group that is too full. */
    private function withoutProblems(ManifestImport $list): ManifestImport
    {
        $overfull = fn ($query) => $query->where('code', IssueCode::GroupOverCapacity);
        $list->openProblems()->whereDoesntHave('issues', $overfull)->update(['removed_reason' => 'Test']);
        $list->openProblems()->whereHas('issues', $overfull)->limit(3)->get()->each->update(['removed_reason' => 'Test']);
        app(ListReconciler::class)->run($list);
        $this->assertSame(0, $list->openProblems()->count());

        return $list->refresh();
    }

    /** The office sends its request for a pilgrim of two offices, and the supervisor passes it on. */
    private function claim(ImportRecord $record, string $office): void
    {
        $this->actingAs($this->user("{$office}-entry"))->post(route('records.claim', $record), ['reason' => 'We have the contract'])->assertSessionHasNoErrors();
        $this->actingAs($this->user("{$office}-supervisor"))->post(route('change-requests.forward', ChangeRequest::latest('id')->first()), ['reason' => 'I checked it'])->assertSessionHasNoErrors();
    }

    private function step(string $user, string $step, ManifestImport $list, ?string $reason, array $more = [])
    {
        return $this->actingAs($this->user($user))->post(route("lists.{$step}", $list), $more + ['reason' => $reason]);
    }

    private function correct(ImportRecord $record, array $values)
    {
        return $this->post(route('records.correct', $record), $values + ['reason' => 'Checked the passport copy']);
    }

    private function answer(string $answer, string $reason)
    {
        $request = ChangeRequest::where('status', ChangeRequest::WITH_SUPERVISOR)->latest('id')->first();
        $this->actingAs($this->user('ihs-supervisor'))->post(route('change-requests.forward', $request), ['reason' => 'I support this'])->assertSessionHasNoErrors();

        return $this->actingAs($this->user('operations'))->post(route("change-requests.{$answer}", $request), ['reason' => $reason]);
    }
}
