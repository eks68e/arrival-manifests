<?php

namespace Tests\Feature;

use App\Approval\DisputeDesk;
use App\Enums\ListStage;
use App\Enums\RecordStatus;
use App\Models\ChangeRequest;
use App\Models\ImportRecord;
use App\Models\Notice;
use App\Models\OpenDispute;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/** One pilgrim on the lists of two offices: everyone is told, each office sends its request, operations decides. */
#[Group('approval')]
class TwoOfficesTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private ImportRecord $nho;

    private ImportRecord $apo;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
        $this->import('NHO');
        Notice::query()->delete();
        $this->import('APO');
        [$this->nho, $this->apo] = [$this->record('NHO', 'Line 35'), $this->record('APO', 'APO-001386')];
    }

    public function test_both_offices_and_operations_are_told_once(): void
    {
        $told = fn () => Notice::where('title', 'like', 'Pilgrims %')->get()->map(fn ($notice) => User::find($notice->user_id)->email)->sort()->values()->all();
        $everyone = ['apo-entry@example.test', 'apo-supervisor@example.test', 'nho-entry@example.test', 'nho-supervisor@example.test', 'operations@example.test'];

        $this->assertSame($everyone, $told());
        $this->assertStringNotContainsString('Nusantara', Notice::all()->toJson().Notice::pluck('params')->toJson());

        $this->import('APO', str_replace('"ref"', ' "ref"', $this->contents('APO'))); // the same people in another file
        $this->assertSame($everyone, $told());
    }

    public function test_the_pilgrim_waits_until_a_request_reaches_operations(): void
    {
        $this->assertSame(0, app(DisputeDesk::class)->decidable());
        $this->assertSame([RecordStatus::Waiting, RecordStatus::Waiting], $this->states());
        $this->settle($this->nho)->assertSessionHasErrors('action');

        $this->claim($this->nho, 'nho')->assertSessionHasNoErrors();
        $this->claim($this->nho, 'nho')->assertSessionHasErrors('action'); // one at a time
        $this->settle($this->nho)->assertSessionHasErrors('action'); // still with the supervisor
        $this->actingAs($this->user('operations'))->get(route('disputes.index'))->assertDontSee('Contract 77');

        $request = ChangeRequest::sole();
        $this->answer('nho-supervisor', 'supervisor-agree', $request)->assertSessionHasErrors('action');
        $this->answer('nho-supervisor', 'forward', $request)->assertSessionHasNoErrors();
        $this->answer('operations', 'agree', $request)->assertSessionHasErrors('action'); // only with both sides in view
        $this->actingAs($this->user('operations'))->get(route('disputes.index'))->assertSee('Contract 77')->assertSee('No request yet');
        $this->assertSame(1, app(DisputeDesk::class)->decidable());

        $this->settle($this->apo)->assertSessionHasErrors('action'); // this office has sent nothing
        $this->assertSame([RecordStatus::Waiting, RecordStatus::Waiting], $this->states());
        $this->settle($this->nho)->assertSessionHasNoErrors();

        $this->assertTrue($this->nho->fresh()->status->isConfirmed());
        $this->assertSame(RecordStatus::Refused, $this->apo->fresh()->status);
        $this->assertSame(ChangeRequest::AGREED, $request->fresh()->status);
        $this->assertFalse(OpenDispute::whereKey($this->nho->passport_no)->exists());

        // The office that lost can still bring its own proof, and operations can change the decision.
        $this->claim($this->apo, 'apo')->assertSessionHasNoErrors();
        $this->answer('apo-supervisor', 'forward', ChangeRequest::latest('id')->first())->assertSessionHasNoErrors();
        $this->settle($this->apo)->assertSessionHasNoErrors();
        $this->assertTrue($this->apo->fresh()->status->isConfirmed());
    }

    public function test_each_office_sees_only_its_own_side(): void
    {
        $this->claim($this->nho, 'nho');

        $this->actingAs($this->user('apo-entry'))->get(route('disputes.index'))->assertOk()->assertSee($this->apo->name)->assertSee('Not sent yet')
            ->assertDontSee('Nusantara')->assertDontSee('Contract 77')->assertDontSee(route('records.show', $this->nho).'"', false);
        $this->get(route('change-requests.index'))->assertDontSee('Contract 77');
        $this->get(route('records.show', $this->apo))->assertSee('Does this pilgrim travel with you?')->assertDontSee('Nusantara');
        $this->claim($this->nho, 'apo')->assertNotFound();
        $this->actingAs($this->user('nho-supervisor'))->post(route('records.claim', $this->nho), ['reason' => 'Not my task'])->assertForbidden();
    }

    public function test_a_document_is_only_for_the_own_office_and_operations(): void
    {
        $this->claim($this->nho, 'nho', UploadedFile::fake()->createWithContent('contract.pdf', "%PDF-1.4\n<script>alert(1)</script>"))->assertSessionHasNoErrors();
        $request = ChangeRequest::sole();
        $read = fn (string $user) => $this->actingAs($this->user($user))->get(route('change-requests.document', $request));

        $read('nho-supervisor')->assertDownload('contract.pdf')->assertHeader('X-Content-Type-Options', 'nosniff');
        $read('operations')->assertNotFound(); // not passed on yet
        $this->answer('nho-supervisor', 'forward', $request);
        $read('operations')->assertDownload('contract.pdf');
        foreach (['apo-entry', 'apo-supervisor', 'admin'] as $other) {
            $read($other)->assertNotFound();
        }

        $this->claim($this->apo, 'apo', UploadedFile::fake()->createWithContent('page.html', '<script></script>'))->assertSessionHasErrors('document');
        $this->claim($this->apo, 'apo', UploadedFile::fake()->create('large.pdf', 6000, 'application/pdf'))->assertSessionHasErrors('document');
    }

    public function test_it_is_over_when_one_office_takes_the_person_off(): void
    {
        $this->claim($this->nho, 'nho');
        $this->actingAs($this->user('apo-entry'))->post(route('records.remove', $this->apo), ['reason' => 'Travels with somebody else'])->assertSessionHasNoErrors();

        $this->assertTrue($this->nho->fresh()->status->isConfirmed());
        $this->assertSame(ChangeRequest::AGREED, ChangeRequest::sole()->status);
        $this->claim($this->nho, 'nho')->assertSessionHasErrors('action');
        $this->actingAs($this->user('nho-entry'))->get(route('change-requests.index'))->assertOk()->assertSee('no longer listed by two offices');
    }

    public function test_a_new_file_keeps_the_request(): void
    {
        $this->claim($this->nho, 'nho');
        $this->answer('nho-supervisor', 'forward', ChangeRequest::sole());
        $this->import('NHO', str_replace('Fajar Pratama', 'Fajar Pratama Putra', $this->contents('NHO')));

        $this->settle($this->nho)->assertSessionHasNoErrors();
        $this->assertTrue($this->record('NHO', 'Line 35')->status->isConfirmed());
    }

    public function test_the_last_day_also_protects_the_list_the_pilgrim_would_join(): void
    {
        $this->claim($this->nho, 'nho');
        $this->answer('nho-supervisor', 'forward', ChangeRequest::sole());
        $this->settle($this->nho);
        foreach ($this->apo->import->openProblems()->get() as $other) {
            $this->actingAs($this->user('apo-entry'))->post(route('records.remove', $other), ['reason' => 'Does not travel']);
        }
        $this->apo->import->forceFill(['stage' => ListStage::Approved])->save();

        // The office that lost brings new proof, but its own flight lands in five hours.
        $this->travelTo(Carbon::parse($this->apo->group->arrives_at_makkah, 'Asia/Riyadh')->subHours(5));
        $this->claim($this->apo, 'apo');
        $this->answer('apo-supervisor', 'forward', ChangeRequest::latest('id')->first());
        $this->settle($this->apo)->assertSessionHasErrors('action');
        $this->assertSame(RecordStatus::Refused, $this->apo->fresh()->status);

        // Three days before, the same decision is possible.
        $this->travelTo(Carbon::parse($this->apo->group->arrives_at_makkah, 'Asia/Riyadh')->subDays(3));
        $this->settle($this->apo)->assertSessionHasNoErrors();
        $this->assertTrue($this->apo->fresh()->status->isConfirmed());
    }

    /** @return list<RecordStatus> */
    private function states(): array
    {
        return [$this->nho->fresh()->status, $this->apo->fresh()->status];
    }

    private function claim(ImportRecord $record, string $office, ?UploadedFile $document = null): TestResponse
    {
        return $this->actingAs($this->user("{$office}-entry"))->post(route('records.claim', $record), ['reason' => 'Contract 77', 'document' => $document]);
    }

    private function answer(string $user, string $step, ChangeRequest $request): TestResponse
    {
        return $this->actingAs($this->user($user))->post(route("change-requests.{$step}", $request), ['reason' => 'I checked it']);
    }

    private function settle(ImportRecord $winner): TestResponse
    {
        return $this->actingAs($this->user('operations'))->post(route('disputes.settle'), ['passport_no' => $winner->passport_no, 'office_id' => $winner->office_id, 'reason' => 'The contract is clear']);
    }
}
