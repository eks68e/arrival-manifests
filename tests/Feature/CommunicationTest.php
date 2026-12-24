<?php

namespace Tests\Feature;

use App\Enums\ListStage;
use App\Enums\RecordStatus;
use App\Models\ChangeRequest;
use App\Models\Message;
use App\Models\Notice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/** Notices, messages and the password page. */
#[Group('access')]
class CommunicationTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
    }

    public function test_each_step_of_a_list_tells_the_right_people(): void
    {
        $list = $this->import('IHS');
        $list->openProblems()->update(['status' => RecordStatus::Refused]);
        $step = fn (string $user, string $step, ?string $reason = null) => $this->actingAs($this->user($user))->post(route("lists.{$step}", $list), ['reason' => $reason])->assertSessionHasNoErrors();
        Notice::query()->delete();

        $step('ihs-entry', 'submit');
        $this->assertTold(['ihs-supervisor' => ':by gave you the list for review.']);
        $step('ihs-supervisor', 'send');
        $this->assertTold(['operations' => ':by sent the list of :office for approval.', 'ihs-entry' => ':by sent your list to operations.']);
        $step('operations', 'return-to-office', 'Group 4 is wrong');
        $this->assertTold(['ihs-supervisor' => ':by returned the list. Pass it to data entry for correction.', 'ihs-entry' => ':by returned the list to your supervisor.'], 'Group 4 is wrong');
        $step('ihs-supervisor', 'return-to-data-entry', 'Correct group 4');
        $this->assertTold(['ihs-entry' => ':by returned the list to you for correction.'], 'Correct group 4');
        $step('ihs-entry', 'submit');
        $step('ihs-supervisor', 'send');
        Notice::query()->delete();
        $step('operations', 'approve', 'Complete');
        $this->assertTold(['ihs-supervisor' => ':by approved the list. It is now locked.', 'ihs-entry' => ':by approved the list. It is now locked.'], 'Complete');
    }

    public function test_the_answer_to_a_change_request_reaches_both_people_of_the_office(): void
    {
        $list = $this->import('IHS');
        $people = $list->records()->where('status', RecordStatus::Accepted)->limit(3)->get();
        $list->openProblems()->update(['removed_reason' => 'Test', 'status' => RecordStatus::Removed]);
        $list->forceFill(['stage' => ListStage::Approved])->save();
        Notice::query()->delete();
        $ask = function (int $index) use ($people) {
            $this->actingAs($this->user('ihs-entry'))->post(route('records.request-removal', $people[$index]), ['reason' => 'Ill'])->assertSessionHasNoErrors();

            return ChangeRequest::latest('id')->first();
        };
        $answer = fn (string $user, string $answer, ChangeRequest $request, string $reason) => $this->actingAs($this->user($user))->post(route("change-requests.{$answer}", $request), ['reason' => $reason])->assertSessionHasNoErrors();

        $request = $ask(0);
        $this->assertTold(['ihs-supervisor' => ':by asks for a change to the approved list.'], 'Ill');
        $answer('ihs-supervisor', 'forward', $request, 'Confirmed');
        $this->assertTold(['operations' => ':by (:office) asks for a change to an approved list.', 'ihs-entry' => ':by passed your change request to operations.'], 'Confirmed');
        $answer('operations', 'agree', $request, 'Fine');
        $this->assertTold(['ihs-supervisor' => ':by agreed to the change, and it was made.', 'ihs-entry' => ':by agreed to the change, and it was made.'], 'Fine');
        $this->assertSame(RecordStatus::Removed, $people[0]->fresh()->status);

        $request = $ask(1);
        $answer('ihs-supervisor', 'forward', $request, 'Confirmed');
        Notice::query()->delete();
        $answer('operations', 'decline', $request, 'No proof');
        $this->assertTold(['ihs-supervisor' => ':by declined the change request.', 'ihs-entry' => ':by declined the change request.'], 'No proof');

        $request = $ask(2);
        Notice::query()->delete();
        $answer('ihs-supervisor', 'supervisor-decline', $request, 'Not needed');
        $this->assertTold(['ihs-entry' => ':by declined your change request.'], 'Not needed'); // operations is not disturbed
        $this->assertTrue($people[2]->fresh()->status->isConfirmed());
    }

    public function test_new_notices_are_shown_once_at_login_and_belong_to_one_person(): void
    {
        $this->import('IHS'); // tells the supervisor about the file
        $supervisor = $this->user('ihs-supervisor');
        $supervisor->update(['password' => 'some-password-1']);
        $this->post('/login', ['username' => 'sp-elyas-2', 'password' => 'some-password-1'])->assertRedirect('/');
        $this->get('/')->assertSee('id="news"', false)->assertSee('uploaded a new file');
        $this->get('/')->assertDontSee('id="news"', false);

        $notice = $supervisor->notices()->sole();
        $this->getJson(route('notices.unread'))->assertJson(['notices' => 1, 'messages' => 0]);
        $this->actingAs($this->user('ihs-entry'))->get(route('notices.open', $notice))->assertNotFound();
        $this->actingAs($supervisor)->get(route('notices.open', $notice))->assertRedirect($notice->url);
        $this->getJson(route('notices.unread'))->assertJson(['notices' => 0]);
    }

    public function test_messages_reach_everyone_except_another_office(): void
    {
        $everyone = ['ihs-entry', 'ihs-supervisor', 'nho-entry', 'nho-supervisor', 'operations', 'admin'];

        foreach ($everyone as $from) {
            foreach (array_diff($everyone, [$from]) as $to) {
                $offices = [substr($from, 0, 4), substr($to, 0, 4)];
                $allowed = $offices[0] === $offices[1] || array_intersect($offices, ['oper', 'admi']);
                $response = $this->actingAs($this->user($from))->post(route('messages.store', $this->user($to)), ['body' => "{$from} to {$to}"]);
                $allowed ? $response->assertRedirect() : $response->assertNotFound();
            }
        }
        $this->assertSame(22, Message::count());
        $this->assertDatabaseMissing('messages', ['body' => 'ihs-entry to nho-entry']);

        $this->actingAs($this->user('ihs-supervisor'))->get(route('messages.show', $this->user('ihs-entry')))->assertOk()
            ->assertSee('ihs-entry to ihs-supervisor')->assertDontSee('operations to')->assertDontSee('de-eyad-1');
        $this->assertNotNull(Message::firstWhere('body', 'ihs-entry to ihs-supervisor')->read_at);
        $this->assertNull(Message::firstWhere('body', 'operations to ihs-supervisor')->read_at);
        $this->get(route('messages.show', $this->user('nho-entry')))->assertNotFound();
        $this->post(route('messages.store', $this->user('ihs-entry')), ['body' => ' '])->assertSessionHasErrors('body');
    }

    public function test_people_change_only_their_own_password(): void
    {
        $user = $this->user('ihs-entry');
        $user->update(['password' => 'old-password-1']);
        $this->actingAs($user);
        $change = fn (string $new, string $current = 'old-password-1', ?string $again = null) => $this->put(route('account.update'), [
            'current_password' => $current, 'password' => $new, 'password_confirmation' => $again ?? $new,
            'username' => 'ad-hacker', 'role' => 'administrator', 'name' => 'Other', // ignored
        ]);

        $change('new-password-2', 'wrong')->assertSessionHasErrors('current_password');
        foreach (['short1', 'only-letters-here', '1234567890123', 'old-password-1'] as $bad) {
            $change($bad)->assertSessionHasErrors('password');
        }
        $change('new-password-2', again: 'different-2')->assertSessionHasErrors('password');
        $this->assertTrue(Hash::check('old-password-1', $user->fresh()->password));

        $change('new-password-2')->assertSessionHasNoErrors();
        $fresh = User::find($user->id);
        $this->assertTrue(Hash::check('new-password-2', $fresh->password));
        $this->assertSame(['de-elyas-2', 'data_entry', 'Elyas'], [$fresh->username, $fresh->role->value, $fresh->name]);
    }

    public function test_the_dashboards_show_the_real_numbers(): void
    {
        foreach (['NHO', 'IHS', 'APO'] as $office) {
            $this->import($office);
        }

        $this->actingAs($this->user('nho-entry'))->get('/')->assertOk()->assertSeeInOrder(['Confirmed pilgrims', '164', 'Open problems', '17']);
        $this->actingAs($this->user('nho-supervisor'))->get('/')->assertOk()->assertSee('164');
        $this->actingAs($this->user('operations'))->get('/')->assertOk()->assertSeeInOrder(['Confirmed pilgrims', '496', 'Passports listed by two offices', '4']);
        $this->get(route('centers.show', $this->record('IHS', 'Line 3')->office_id))->assertOk()->assertSeeInOrder(['Confirmed pilgrims', '165', 'sp-elyas-2']);
        $this->actingAs($this->user('admin'))->get('/')->assertOk()->assertSee('de-eyad-1')->assertDontSee('496');
    }

    /** Checks who was told what since the last check. @param array<string, string> $expected title by person */
    private function assertTold(array $expected, ?string $reason = null): void
    {
        $told = Notice::orderBy('user_id')->pluck('title', 'user_id')->all();
        $wanted = collect($expected)->mapWithKeys(fn ($title, $name) => [$this->user($name)->id => $title])->sortKeys()->all();
        $this->assertSame($wanted, $told);

        if ($reason) {
            $this->assertSame([$reason], Notice::distinct()->pluck('body')->all());
        }
        Notice::query()->delete();
    }
}
