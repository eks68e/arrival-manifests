<?php

namespace Tests\Feature;

use App\Enums\DecisionAction;
use App\Enums\ListStage;
use App\Enums\RecordStatus;
use App\Models\ChangeRequest;
use App\Models\Decision;
use App\Models\ImportRecord;
use App\Models\ManifestImport;
use App\Models\Notice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/** A person the system refused changes only when the supervisor agrees. */
#[Group('approval')]
class RefusedPersonTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private ManifestImport $list;

    private ImportRecord $person;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
        $this->list = $this->import('NHO');
        $this->person = $this->record('NHO', 'Line 123'); // the passport expires before arrival
        Notice::query()->delete();
    }

    public function test_data_entry_cannot_change_a_refused_person_directly(): void
    {
        $before = $this->person->fresh()->toArray();
        $this->actingAs($this->user('nho-entry'));

        $this->post(route('records.correct', $this->person), ['passport_expires' => '2030-01-01', 'reason' => 'New passport'])->assertSessionHasErrors('action');
        $this->post(route('records.remove', $this->person), ['reason' => 'Not travelling'])->assertSessionHasErrors('action');

        $this->assertSame($before, $this->person->fresh()->toArray());
        $this->get(route('records.show', $this->person))->assertDontSee(route('records.correct', $this->person).'"', false)->assertSee(route('records.request-correction', $this->person));
    }

    public function test_the_change_is_made_when_the_supervisor_agrees_and_data_entry_is_told(): void
    {
        $request = $this->ask();
        $this->assertSame(RecordStatus::Refused, $this->person->fresh()->status);
        $this->assertSame([$this->user('nho-supervisor')->id], Notice::pluck('user_id')->all());
        $this->actingAs($this->user('nho-supervisor'))->get(route('change-requests.index'))->assertSee('New passport')->assertSee(route('change-requests.supervisor-agree', $request))->assertDontSee(route('change-requests.forward', $request));

        $this->answer('agree', $request)->assertSessionHasNoErrors();

        $this->assertSame(['2030-01-01', true], [$this->person->fresh()->passport_expires, $this->person->fresh()->status->isConfirmed()]);
        $notice = Notice::latest('id')->first();
        $this->assertSame([$this->user('nho-entry')->id, ':by agreed to the change, and it was made.', 'I saw the copy'], [$notice->user_id, $notice->title, $notice->body]);
        $this->assertSame([DecisionAction::ChangeRequested, DecisionAction::ChangeAgreed], Decision::where('import_record_id', $this->person->id)->orderBy('id')->get()->pluck('action')->all());
        $this->answer('agree', $request)->assertSessionHasErrors('action'); // answered once only
    }

    public function test_nothing_changes_when_the_supervisor_declines(): void
    {
        $request = $this->ask();
        $this->answer('decline', $request)->assertSessionHasNoErrors();

        $this->assertSame(RecordStatus::Refused, $this->person->fresh()->status);
        $notice = Notice::latest('id')->first();
        $this->assertSame([$this->user('nho-entry')->id, ':by declined your change request.', 'I saw the copy'], [$notice->user_id, $notice->title, $notice->body]);
        $this->assertSame(ChangeRequest::DECLINED, $request->fresh()->status);
        $this->ask(); // data entry may ask again
    }

    public function test_a_refused_person_can_be_taken_off_the_same_way(): void
    {
        $this->actingAs($this->user('nho-entry'))->post(route('records.request-removal', $this->person), ['reason' => 'Not travelling'])->assertSessionHasNoErrors();
        $this->answer('agree', ChangeRequest::sole())->assertSessionHasNoErrors();

        $this->assertSame(RecordStatus::Removed, $this->person->fresh()->status);
    }

    public function test_only_a_refused_person_takes_this_way_and_only_the_own_supervisor_answers(): void
    {
        $accepted = $this->list->records()->firstWhere('status', RecordStatus::Accepted);
        $this->actingAs($this->user('nho-entry'))->post(route('records.request-correction', $accepted), ['name' => 'Other Name', 'reason' => 'Try'])->assertSessionHasErrors('action');

        $request = $this->ask();
        foreach (['nho-entry' => 403, 'operations' => 403, 'ihs-supervisor' => 404, 'admin' => 404] as $name => $status) {
            $this->actingAs($this->user($name))->post(route('change-requests.supervisor-agree', $request), ['reason' => 'Trying it'])->assertStatus($status);
        }
        $this->actingAs($this->user('operations'))->get(route('change-requests.index'))->assertDontSee('New passport');
        $this->assertSame(RecordStatus::Refused, $this->person->fresh()->status);
    }

    public function test_the_supervisor_cannot_agree_alone_on_an_approved_list(): void
    {
        $this->list->forceFill(['stage' => ListStage::Approved])->save();
        $request = $this->ask();

        $this->answer('agree', $request)->assertSessionHasErrors('action');
        $this->assertSame(ChangeRequest::WITH_SUPERVISOR, $request->fresh()->status);
        $this->assertSame(RecordStatus::Refused, $this->person->fresh()->status);
    }

    public function test_the_list_is_not_sent_on_with_an_unanswered_request(): void
    {
        $request = $this->ask();
        $this->list->records()->where('status', RecordStatus::Waiting)->update(['status' => RecordStatus::Removed, 'removed_reason' => 'Test']);
        $this->list->forceFill(['stage' => ListStage::SupervisorReview])->save();
        $send = fn () => $this->actingAs($this->user('nho-supervisor'))->post(route('lists.send', $this->list), ['reason' => null]);

        $send()->assertSessionHasErrors('action');
        $this->assertSame(ListStage::SupervisorReview, $this->list->fresh()->stage);

        $this->answer('decline', $request);
        $send()->assertSessionHasNoErrors();
    }

    public function test_a_new_file_closes_the_requests_of_the_old_one(): void
    {
        $request = $this->ask();
        $file = fn () => ['file' => UploadedFile::fake()->createWithContent('new.csv', str_replace('Fajar Pratama', 'Fajar Pratama Putra', $this->contents('NHO')))];

        $this->actingAs($this->user('nho-entry'))->post(route('imports.store'), $file())->assertSessionHasErrors('file');
        $this->post(route('imports.store'), $file() + ['replace' => '1'])->assertSessionHasNoErrors();

        $this->assertSame(ChangeRequest::DECLINED, $request->fresh()->status);
        $this->actingAs($this->user('operations'))->get(route('change-requests.index'))->assertDontSee('New passport');
    }

    private function ask(): ChangeRequest
    {
        $this->actingAs($this->user('nho-entry'))->post(route('records.request-correction', $this->person), ['passport_expires' => '2030-01-01', 'reason' => 'New passport'])->assertSessionHasNoErrors();

        return ChangeRequest::latest('id')->firstOrFail();
    }

    private function answer(string $answer, ChangeRequest $request): TestResponse
    {
        return $this->actingAs($this->user('nho-supervisor'))->post(route("change-requests.supervisor-{$answer}", $request), ['reason' => 'I saw the copy']);
    }
}
