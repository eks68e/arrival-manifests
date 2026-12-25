<?php

namespace Tests\Feature;

use App\Checking\SecondCheck;
use App\Enums\ListStage;
use App\Enums\RecordStatus;
use App\Models\ChangeRequest;
use App\Models\Decision;
use App\Models\Group;
use App\Models\ImportRecord;
use App\Models\ManifestImport;
use App\Models\Notice;
use App\Models\Pilgrim;
use App\Support\PrivateFiles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** One more person without a new file: at once while the list is with the office, by request when it is approved. */
#[\PHPUnit\Framework\Attributes\Group('approval')]
class AddPersonTest extends TestCase
{
    use RefreshDatabase;

    private const PERSON = [
        'passport_no' => 'c 7654321', 'passport_expires' => '2031-05-01', 'name' => 'Siti Rahmawati', 'name_ar' => '', 'sex' => 'F',
        'birth_date' => '1980-03-04', 'nationality' => 'IDN', 'mobile' => '0812 3456 7890', 'reason' => 'Registered late',
    ];

    protected bool $seed = true;

    private ManifestImport $list;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
        $this->list = $this->import('NHO');
        Notice::query()->delete();
    }

    public function test_a_person_is_added_cleaned_and_confirmed_at_once(): void
    {
        $this->actingAs($this->user('nho-entry'))->get(route('flights.people.create', 'NHO-G1'))->assertOk()->assertSee('name="passport_no"', false);
        $before = Pilgrim::where('is_active', true)->count();
        $this->add()->assertSessionHasNoErrors()->assertSessionHas('message', 'The pilgrim was added and confirmed.');

        $record = $this->added();
        $this->assertSame(['C7654321', '+6281234567890', 'NHO-G1', RecordStatus::Accepted, 'Added by hand 1'], [$record->passport_no, $record->mobile, $record->group->code, $record->status, $record->source_ref]);
        $this->assertSame($before + 1, Pilgrim::where('is_active', true)->count());
        $this->assertSame('c 7654321', $record->raw['passport_no']);

        $decision = Decision::latest('id')->first();
        $this->assertSame(['record_added', 'Registered late', $record->id], [$decision->action->value, $decision->reason, $decision->import_record_id]);

        // The supervisor of this office learns about it, and nobody else.
        $notice = Notice::sole();
        $this->assertSame([$this->user('nho-supervisor')->id, ':by added :name to flight :flight.'], [$notice->user_id, $notice->title]);
        $this->actingAs($this->user('nho-supervisor'))->get(route('notices.index'))->assertOk()->assertSee('added Siti Rahmawati to flight GA980.');
        $this->get(route('notices.open', $notice))->assertRedirect(route('records.show', $record));
        $this->get(route('records.show', $record))->assertOk();
        $this->actingAs($this->user('nho-entry'));

        // The pages that count rows still say what the file held.
        $this->get(route('imports.show', $this->list))->assertOk()->assertSee('Records that arrived: 199')->assertSee('Added by hand afterwards: 1.')->assertSee('which matches');
        foreach ([route('records.show', $record), route('audit.index', ['q' => 'C7654321']), route('audit.export'), route('decisions.index'), route('flights.show', 'NHO-G1'), route('flights.index')] as $page) {
            $this->get($page)->assertOk();
        }
        $this->actingAs($this->user('operations'))->get(route('reports.quality', ['office' => 'NHO']))->assertOk();
    }

    public function test_an_added_person_can_be_corrected_and_taken_off_like_any_other(): void
    {
        $this->add();
        $record = $this->added();
        $this->post(route('records.correct', $record), ['name' => 'Siti Rahmawati Putri', 'reason' => 'Full name'])->assertSessionHasNoErrors();
        $this->assertSame(['Siti Rahmawati Putri', 'C7654321', '1980-03-04'], [$record->refresh()->name, $record->passport_no, $record->birth_date]);

        $this->post(route('records.remove', $record), ['reason' => 'Cancelled'])->assertSessionHasNoErrors();
        $this->assertSame(RecordStatus::Removed, $record->refresh()->status);
        $this->add()->assertSessionHasNoErrors(); // somebody taken off can be added again
        $this->assertSame(RecordStatus::Accepted, $this->added()->status);
    }

    public function test_a_bad_value_is_sent_back_and_nothing_is_saved(): void
    {
        $taken = $this->list->records()->firstWhere('status', RecordStatus::Accepted)->passport_no;
        $bad = [
            'passport_no' => ['', 'X', $taken],
            'passport_expires' => ['', '2020-01-01', '2090-01-01', '01/02/2030'],
            'name' => ['', '12345', '???'],
            'sex' => ['', 'X'],
            'birth_date' => ['', '2030-01-01', '1850-01-01', '1980-02-31'],
            'nationality' => ['', 'XXX'],
            'mobile' => ['12'],
            'reason' => [''],
        ];

        foreach ($bad as $field => $values) {
            foreach ($values as $value) {
                $this->add([$field => $value])->assertSessionHasErrors($field);
            }
        }
        $this->assertSame([199, 0, 0], [ImportRecord::count(), Decision::where('action', 'record_added')->count(), Notice::count()]);
    }

    public function test_a_full_flight_takes_nobody_so_the_others_stay_confirmed(): void
    {
        $group = Group::firstWhere('code', 'NHO-G1');
        $confirmed = fn () => Pilgrim::where('group_id', $group->id)->where('is_active', true)->count();
        $group->update(['capacity' => $confirmed() + 1]);

        $this->add()->assertSessionHasNoErrors(); // the last place
        $full = $confirmed();
        $this->add(['passport_no' => 'C7654322', 'name' => 'Dewi Lestari'])->assertSessionHasErrors('action');
        $this->assertSame([$group->capacity, $full], [$full, $confirmed()]);
        $this->get(route('flights.people.create', $group))->assertOk()->assertDontSee('name="passport_no"', false)->assertSee('#places', false);

        // NHO-G2 has 45 places, and three people already wait for one.
        $this->add(['passport_no' => 'C7654322', 'name' => 'Dewi Lestari'], 'NHO-G2')->assertSessionHasErrors('action');
    }

    public function test_an_approved_list_needs_the_supervisor_and_operations(): void
    {
        $this->approve();
        $this->add()->assertSessionHasNoErrors()->assertSessionHas('message', 'Your request was sent to your supervisor.');
        $this->add()->assertSessionHasErrors('action'); // the same passport is not asked for twice
        $this->add(['passport_no' => 'C7654322', 'name' => 'Dewi Lestari'])->assertSessionHasNoErrors(); // another person is
        $request = ChangeRequest::oldest('id')->first();
        $this->assertSame(199, ImportRecord::count());
        $this->assertSame([$this->user('nho-supervisor')->id], Notice::pluck('user_id')->unique()->all());

        $this->answer('operations', 'agree', $request)->assertSessionHasErrors('action');
        $this->answer('nho-supervisor', 'supervisor-agree', $request)->assertSessionHasErrors('action');
        $this->get(route('change-requests.index'))->assertOk()->assertSee('Siti Rahmawati');
        $this->answer('nho-supervisor', 'forward', $request)->assertSessionHasNoErrors();
        $this->assertSame(199, ImportRecord::count());

        $this->answer('operations', 'agree', $request)->assertSessionHasNoErrors();
        $record = $this->added();
        $this->assertSame([RecordStatus::Accepted, ListStage::Approved, $record->id], [$record->status, $this->list->fresh()->stage, $request->fresh()->import_record_id]);
        $this->assertTrue(Pilgrim::where('passport_no', 'C7654321')->where('is_active', true)->exists());
        $this->get(route('change-requests.index'))->assertOk();
    }

    public function test_the_last_place_can_be_taken_while_a_request_waits(): void
    {
        $this->approve();
        $this->add();
        $request = ChangeRequest::sole();
        $this->answer('nho-supervisor', 'forward', $request);
        $group = Group::firstWhere('code', 'NHO-G1');
        $group->update(['capacity' => Pilgrim::where('group_id', $group->id)->where('is_active', true)->count()]);

        $this->answer('operations', 'agree', $request)->assertSessionHasErrors('action');
        $this->assertSame([199, ChangeRequest::OPEN], [ImportRecord::count(), $request->fresh()->status]);
    }

    public function test_a_passport_of_another_office_waits_or_is_stopped_on_an_approved_list(): void
    {
        $other = $this->import('APO')->records()->where('status', RecordStatus::Accepted)->where('nationality', 'TUR')->first();
        $same = ['passport_no' => $other->passport_no, 'nationality' => 'TUR', 'mobile' => ''];

        $this->add($same)->assertSessionHasNoErrors();
        $record = $this->added();
        $this->assertSame([RecordStatus::Waiting, RecordStatus::Waiting], [$record->status, $other->fresh()->status]);
        $this->post(route('records.remove', $record), ['reason' => 'Not ours']);

        $this->approve();
        $this->add($same)->assertSessionHasErrors('passport_no');
    }

    public function test_nobody_is_added_while_the_supervisor_has_the_list(): void
    {
        $this->list->forceFill(['stage' => ListStage::SupervisorReview])->save();
        $this->add()->assertSessionHasErrors('action');
        $this->assertSame(199, ImportRecord::count());
        $this->get(route('flights.people.create', 'NHO-G1'))->assertOk()->assertDontSee('name="passport_no"', false);
    }

    public function test_a_new_file_asks_before_it_replaces_people_added_by_hand(): void
    {
        $this->add();
        $file = fn () => UploadedFile::fake()->createWithContent('new.csv', $this->contents('NHO')."\n");
        $this->post(route('imports.store'), ['file' => $file()])->assertSessionHasErrors('file');
        $this->post(route('imports.store'), ['file' => $file(), 'replace' => '1'])->assertSessionHasNoErrors();
        $this->assertFalse(Pilgrim::where('passport_no', 'C7654321')->where('is_active', true)->exists());
    }

    /** The form once offered three countries only, so nobody from another country could be corrected. */
    public function test_a_person_of_any_known_country_can_be_added_and_corrected(): void
    {
        $this->add(['passport_no' => 'A12345678', 'nationality' => 'MYS'])->assertSessionHasNoErrors();
        $record = $this->added();
        $this->get(route('records.show', $record))->assertSee('<option value="MYS" selected', false);
        $this->post(route('records.correct', $record), ['nationality' => 'MYS', 'name' => 'Siti Aminah', 'reason' => 'Spelling'])->assertSessionHasNoErrors();
        $this->assertSame('Siti Aminah', $record->fresh()->name);
    }

    public function test_an_unusual_passport_number_can_be_confirmed_by_somebody_who_saw_it(): void
    {
        $form = route('flights.people.create', 'NHO-G1');
        $this->actingAs($this->user('nho-entry'))->get($form)->assertDontSee('name="passport_confirmed"', false);
        $this->from($form)->followingRedirects()->add(['passport_no' => 'AB1234567'])->assertSee('tick the box under it')->assertSee('name="passport_confirmed"', false);
        $this->add(['passport_no' => 'AB12', 'passport_confirmed' => '1'])->assertSessionHasErrors('passport_no'); // no passport looks like this
        $this->add(['passport_no' => 'AB1234567', 'passport_confirmed' => '1'])->assertSessionHasNoErrors();

        $record = $this->added();
        $this->assertSame(['AB1234567', true, RecordStatus::Accepted], [$record->passport_no, $record->passport_confirmed, $record->status]);
        $this->assertSame('Yes', collect(Decision::latest('id')->first()->explained())->firstWhere('label', 'Number seen in the passport')['new']);

        // Another value can be corrected without asking again, but another number has to be confirmed again.
        $correct = fn (array $values) => $this->post(route('records.correct', $record), $values + ['reason' => 'Saw the passport']);
        $correct(['name' => 'Siti Rahmawati Putri'])->assertSessionHasNoErrors();
        $this->assertTrue($record->fresh()->status->isConfirmed());
        $correct(['passport_no' => 'AB7654321'])->assertSessionHasErrors('passport_no');
        $correct(['passport_no' => 'AB7654321', 'passport_confirmed' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(['AB7654321', true], [$record->fresh()->passport_no, $record->fresh()->passport_confirmed]);
    }

    public function test_a_number_from_the_file_is_confirmed_without_changing_it(): void
    {
        $number = $this->record('NHO', 'Line 10')->passport_no;
        $list = $this->import('NHO', str_replace($number, 'AB1234567', $this->contents('NHO')));
        $record = $list->records()->firstWhere('passport_no', 'AB1234567');
        $this->assertSame(RecordStatus::Waiting, $record->status);

        $this->actingAs($this->user('nho-entry'))->get(route('records.show', $record))->assertSee('name="passport_confirmed"', false);
        $this->post(route('records.correct', $record), ['passport_no' => 'AB1234567', 'passport_confirmed' => '1', 'reason' => 'Saw the passport'])->assertSessionHasNoErrors();
        $this->assertTrue($record->fresh()->status->isConfirmed());
        $this->assertSame([], app(SecondCheck::class)->run($list->fresh(), PrivateFiles::get($list->stored_path))['differences']);

        // A new file would take this work away, so the office has to say that it may.
        $this->post(route('imports.store'), ['file' => UploadedFile::fake()->createWithContent('new.csv', $this->contents('NHO'))])->assertSessionHasErrors('file');
    }

    private function add(array $values = [], string $group = 'NHO-G1'): TestResponse
    {
        return $this->actingAs($this->user('nho-entry'))->post(route('flights.people.store', $group), $values + self::PERSON);
    }

    private function added(): ImportRecord
    {
        return ImportRecord::where('is_added', true)->latest('id')->firstOrFail();
    }

    private function answer(string $user, string $step, ChangeRequest $request): TestResponse
    {
        return $this->actingAs($this->user($user))->post(route("change-requests.{$step}", $request), ['reason' => 'Checked it']);
    }

    /** An approved list has no open problems, so the people who wait are taken off first. */
    private function approve(): void
    {
        $this->list->openProblems()->update(['status' => 'removed', 'removed_reason' => 'Test']);
        $this->list->forceFill(['stage' => ListStage::Approved])->save();
    }
}
