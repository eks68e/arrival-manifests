<?php

namespace Tests\Feature;

use App\Models\Decision;
use App\Models\Notice;
use App\Models\PasswordRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/** A forgotten password: a stranger may ask, only an administrator answers, and nobody learns which accounts exist. */
#[Group('access')]
class PasswordRequestTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private const NEW_PASSWORD = 'brand-new-pass-7';

    public function test_a_person_asks_and_can_log_in_with_the_password_the_administrator_sets(): void
    {
        $user = $this->user('nho-entry');
        $this->get(route('login'))->assertSee(route('password-requests.create'));
        $this->get(route('password-requests.create'))->assertOk()->assertDontSee('Nusantara');
        $request = $this->ask(['name' => 'Eyad']);
        $this->assertSame([$this->user('admin')->id], Notice::where('url', '/password-requests')->pluck('user_id')->all());

        $this->actingAs($this->user('admin'))->get('/')->assertSee('Password requests wait for you');
        $this->get(route('password-requests.index'))->assertSee('Nusantara Hajj Office')->assertSee('de-eyad-1')->assertDontSee('sp-eyad-1');
        $this->answer($request, $user)->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check(self::NEW_PASSWORD, $user->fresh()->password));
        $this->assertSame([PasswordRequest::DONE, $user->id, $this->user('admin')->id], [$request->fresh()->status, $request->fresh()->user_id, $request->fresh()->handled_by]);
        $decision = Decision::latest('id')->first();
        $this->assertSame('I called and checked', $decision->reason);
        $this->assertStringNotContainsString(self::NEW_PASSWORD, json_encode([Decision::all(), Notice::all(), PasswordRequest::all()]));
        $this->answer($request, $user)->assertSessionHasErrors('action'); // answered once only

        $this->post(route('logout'));
        $this->post('/login', ['username' => 'de-eyad-1', 'password' => self::NEW_PASSWORD])->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
    }

    public function test_the_answer_does_not_tell_which_accounts_exist(): void
    {
        $messages = [];
        foreach ([['name' => 'Eyad', 'office_number' => 1], ['name' => 'Nobody', 'office_number' => 1], ['name' => 'Eyad', 'office_number' => 999]] as $values) {
            $this->ask($values);
            $messages[] = session('message');
        }

        $this->assertCount(1, array_unique($messages));
        $this->actingAs($this->user('admin'))->get(route('password-requests.index'))->assertOk()->assertSee('There is no center with this number');
    }

    public function test_only_an_administrator_sees_and_answers_requests(): void
    {
        $user = $this->user('nho-entry');
        $request = $this->ask();
        $before = $user->fresh()->password;

        foreach (['nho-entry', 'nho-supervisor', 'operations'] as $name) {
            $this->actingAs($this->user($name))->get(route('password-requests.index'))->assertForbidden();
            $this->answer($request, $user, $name)->assertForbidden();
            $this->actingAs($this->user($name))->post(route('password-requests.decline', $request), ['reason' => 'Trying it'])->assertForbidden();
        }
        auth()->logout();
        $this->put(route('password-requests.update', $request), ['user_id' => $user->id, 'password' => self::NEW_PASSWORD, 'reason' => 'Trying it'])->assertRedirect('/login');

        $this->assertSame([$before, PasswordRequest::OPEN], [$user->fresh()->password, $request->fresh()->status]);
    }

    public function test_only_an_account_that_fits_the_request_can_be_chosen(): void
    {
        $request = $this->ask();

        foreach (['nho-supervisor', 'ihs-entry', 'operations', 'admin'] as $name) {
            $this->answer($request, $this->user($name))->assertSessionHasErrors('user_id');
        }
        $this->put(route('password-requests.update', $request), ['user_id' => $this->user('nho-entry')->id, 'password' => 'short', 'reason' => 'Checked'])->assertSessionHasErrors('password');
        $this->assertSame(PasswordRequest::OPEN, $request->fresh()->status);
    }

    public function test_a_request_can_be_declined_without_changing_a_password(): void
    {
        $before = $this->user('nho-entry')->password;
        $request = $this->ask();
        $this->actingAs($this->user('admin'))->post(route('password-requests.decline', $request), ['reason' => 'Nobody there asked'])->assertSessionHasNoErrors();

        $this->assertSame([PasswordRequest::DECLINED, $before], [$request->fresh()->status, $this->user('nho-entry')->password]);
        $this->get(route('decisions.index'))->assertSee('Nobody there asked');
        $this->actingAs($this->user('nho-supervisor'))->get(route('decisions.index'))->assertDontSee('Nobody there asked');
    }

    public function test_the_form_is_checked_and_cannot_be_used_to_flood_the_administrators(): void
    {
        $this->post(route('password-requests.store'), ['name' => 'Eyad', 'role' => 'data_entry'])->assertSessionHasErrors('office_number');
        $this->ask();
        $this->ask();
        $this->assertSame(1, PasswordRequest::count()); // the same request twice stays one
        $this->post(route('password-requests.store'), ['name' => 'Omar', 'role' => 'reviewer', 'office_number' => 3])->assertSessionHasNoErrors();
        $this->assertNull(PasswordRequest::latest('id')->first()->office_number);

        $this->post(route('password-requests.store'), ['name' => 'Fifth', 'role' => 'reviewer']);
        $this->post(route('password-requests.store'), ['name' => 'Sixth', 'role' => 'reviewer'])->assertSessionHasErrors('name');
        $this->assertSame(0, PasswordRequest::where('name', 'Sixth')->count());
    }

    /** @param array<string, mixed> $values */
    private function ask(array $values = []): PasswordRequest
    {
        $this->post(route('password-requests.store'), $values + ['name' => 'Eyad', 'role' => 'data_entry', 'office_number' => 1])->assertRedirect(route('login'))->assertSessionHasNoErrors();

        return PasswordRequest::latest('id')->firstOrFail();
    }

    private function answer(PasswordRequest $request, User $user, string $by = 'admin')
    {
        return $this->actingAs($this->user($by))->put(route('password-requests.update', $request), ['user_id' => $user->id, 'password' => self::NEW_PASSWORD, 'reason' => 'I called and checked']);
    }
}
