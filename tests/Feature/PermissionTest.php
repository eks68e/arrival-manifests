<?php

namespace Tests\Feature;

use App\Approval\ChangeRequests;
use App\Enums\DecisionAction;
use App\Enums\ListStage;
use App\Enums\RecordStatus;
use App\Models\Decision;
use App\Models\ImportRecord;
use App\Models\ManifestImport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Sends requests straight to the server, as someone would who ignores what the pages show. */
class PermissionTest extends TestCase
{
    use RefreshDatabase;

    private const EVERYONE = ['ihs-entry', 'ihs-supervisor', 'nho-entry', 'nho-supervisor', 'operations', 'admin'];

    protected bool $seed = true;

    private ManifestImport $list;

    private ImportRecord $person;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
        $this->list = $this->import('IHS');
        $this->person = $this->list->records()->firstWhere('status', RecordStatus::Accepted);
    }

    public function test_every_page_needs_a_login(): void
    {
        $open = ['login', 'language', 'storage.local', 'storage.local.upload'];

        foreach (Route::getRoutes() as $route) {
            if ($route->uri() === 'up' || $route->uri() === 'login' || in_array($route->getName(), $open, true)) {
                continue;
            }
            $this->assertContains('auth', $route->gatherMiddleware(), $route->uri().' is open to everyone');
        }
        $this->get('/')->assertRedirect('/login');
        $this->get(route('records.show', $this->person))->assertRedirect('/login');
        $this->post(route('lists.approve', $this->list), ['reason' => 'No login'])->assertRedirect('/login');
    }

    /** 200: allowed, 403: wrong role, 404: another office's data, which looks like it does not exist. */
    public function test_who_can_read_what(): void
    {
        $pages = [
            route('imports.show', $this->list) => [200, 200, 404, 404, 200, 404],
            route('records.show', $this->person) => [200, 200, 404, 404, 200, 404],
            route('audit.index') => [200, 200, 200, 200, 200, 403],
            route('audit.export') => [200, 200, 200, 200, 200, 403],
            route('change-requests.index') => [200, 200, 200, 200, 200, 403],
            route('disputes.index') => [403, 403, 403, 403, 200, 403],
            route('users.index') => [403, 403, 403, 403, 403, 200],
            route('users.create') => [403, 403, 403, 403, 403, 200],
            route('decisions.index') => [200, 200, 200, 200, 200, 200],
        ];

        foreach ($pages as $url => $expected) {
            foreach (self::EVERYONE as $index => $name) {
                $this->assertSame($expected[$index], $this->actingAs($this->user($name))->get($url)->status(), "{$name} reading {$url}");
            }
        }
    }

    public function test_only_the_right_role_can_take_each_step(): void
    {
        $change = $this->approvedRequest();
        // The one person allowed for each step. Everyone else must be refused.
        $steps = [
            [route('imports.store'), [], ['ihs-entry', 'nho-entry']],
            [route('lists.submit', $this->list), [], ['ihs-entry']],
            [route('lists.send', $this->list), [], ['ihs-supervisor']],
            [route('lists.return-to-data-entry', $this->list), [], ['ihs-supervisor']],
            [route('lists.request-reopen', $this->list), [], ['ihs-supervisor']],
            [route('lists.return-to-office', $this->list), [], ['operations']],
            [route('lists.approve', $this->list), [], ['operations']],
            [route('records.correct', $this->person), ['name' => 'Changed Name'], ['ihs-entry']],
            [route('records.remove', $this->person), [], ['ihs-entry']],
            [route('records.restore', $this->person), [], ['ihs-entry']],
            [route('records.request-correction', $this->person), ['name' => 'Changed Name'], ['ihs-supervisor']],
            [route('records.request-removal', $this->person), [], ['ihs-supervisor']],
            [route('change-requests.agree', $change), [], ['operations']],
            [route('change-requests.decline', $change), [], ['operations']],
            [route('disputes.settle'), ['passport_no' => 'X', 'office_id' => 1], ['operations']],
            [route('users.store'), [], ['admin']],
        ];
        $before = [$this->person->fresh()->toArray(), $this->list->fresh()->toArray(), Decision::count(), User::count()];

        foreach ($steps as [$url, $data, $allowed]) {
            foreach (array_diff(self::EVERYONE, $allowed) as $name) {
                $status = $this->actingAs($this->user($name))->post($url, $data + ['reason' => 'Trying it directly'])->status();
                $this->assertContains($status, [403, 404], "{$name} could send {$url}");
            }
        }
        $this->assertSame($before, [$this->person->fresh()->toArray(), $this->list->fresh()->toArray(), Decision::count(), User::count()]);

        foreach ($steps as [$url, , $allowed]) {
            foreach ($allowed as $name) {
                // No reason or data is sent, so nothing happens, but the permission check is passed.
                $status = $this->actingAs($this->user($name))->post($url)->status();
                $this->assertSame(302, $status, "{$name} should be allowed to send {$url}");
            }
        }
    }

    public function test_an_office_sees_only_its_own_pilgrims_everywhere(): void
    {
        $this->import('NHO');
        $stranger = $this->record('NHO', 'Line 5');

        foreach (['ihs-entry', 'ihs-supervisor'] as $name) {
            $this->actingAs($this->user($name));
            $this->get('/')->assertOk()->assertSee('Indus Hajj Services')->assertDontSee('Nusantara')->assertDontSee('office-a-manifest.csv');
            $this->get(route('audit.index'))->assertSee('Found: 181')->assertDontSee('Nusantara');
            $this->get(route('audit.index', ['office' => 'NHO']))->assertSee('Found: 0');
            $this->get(route('audit.index', ['q' => $stranger->passport_no]))->assertSee('Found: 0');
            $this->get(route('decisions.index'))->assertDontSee('office-a-manifest.csv');
            $this->assertStringNotContainsString($stranger->passport_no, $this->get(route('audit.export'))->getContent());
        }
        $this->actingAs($this->user('operations'))->get(route('audit.index'))->assertSee('Found: 380');
    }

    public function test_an_upload_always_goes_to_the_persons_own_office(): void
    {
        $this->actingAs($this->user('nho-entry'))->post(route('imports.store'), [
            'office_id' => $this->list->office_id, // ignored
            'file' => UploadedFile::fake()->createWithContent('list.csv', $this->contents('NHO')),
        ])->assertSessionHasNoErrors();

        $this->assertTrue($this->list->fresh()->is_current);
        $this->assertSame('NHO', ManifestImport::latest('id')->first()->office->code);
    }

    public function test_an_administrator_manages_users_and_each_change_is_recorded(): void
    {
        $this->actingAs($this->user('admin'));
        $new = ['name' => 'New Person', 'email' => 'new@example.test', 'password' => 'a-long-password', 'role' => 'supervisor', 'reason' => 'New supervisor'];

        $this->post(route('users.store'), $new)->assertSessionHasErrors('office_id');
        $this->post(route('users.store'), $new + ['office_id' => $this->list->office_id])->assertSessionHasNoErrors();
        $user = User::firstWhere('email', 'new@example.test');
        $this->assertTrue($user->worksFor($this->list->office_id));

        // Moving to operations removes the office, even when the form still sends it.
        $this->put(route('users.update', $user), ['role' => 'reviewer', 'office_id' => $this->list->office_id, 'is_active' => '1', 'password' => null, 'reason' => 'Moved to JedX'] + $new)->assertSessionHasNoErrors();
        $this->assertNull($user->fresh()->office_id);
        $decision = Decision::latest('id')->first();
        $this->assertSame([DecisionAction::UserChanged, 'Moved to JedX', 'Demo Administrator'], [$decision->action, $decision->reason, $decision->user_name]);
        $this->assertStringNotContainsString('a-long-password', json_encode(Decision::all()));

        $admin = $this->user('admin');
        $this->put(route('users.update', $admin), ['name' => 'X', 'email' => $admin->email, 'role' => 'reviewer', 'reason' => 'Promote me'])->assertSessionHasErrors('action');
        $this->actingAs($this->user('operations'))->get(route('decisions.index'))->assertDontSee('Moved to JedX');
    }

    public function test_login_and_stopped_accounts(): void
    {
        $user = $this->user('ihs-entry');
        $user->update(['password' => 'correct-password']);

        $this->post('/login', ['email' => $user->email, 'password' => 'wrong'])->assertSessionHasErrors('email');
        $this->post('/login', ['email' => $user->email, 'password' => 'correct-password'])->assertRedirect('/');
        $this->assertAuthenticatedAs($user);

        $user->update(['is_active' => false]);
        $this->actingAs($user)->get('/')->assertRedirect('/login');
        $this->assertGuest();
        $this->post('/login', ['email' => $user->email, 'password' => 'correct-password'])->assertSessionHasErrors('email');

        foreach (range(1, 5) as $try) {
            $this->post('/login', ['email' => 'guess@example.test', 'password' => 'wrong']);
        }
        $this->post('/login', ['email' => 'guess@example.test', 'password' => 'wrong'])->assertInvalid(['email' => 'Too many attempts']);
    }

    private function approvedRequest()
    {
        $this->list->update(['stage' => ListStage::Approved]);
        $change = app(ChangeRequests::class)->askToRemove($this->person, $this->user('ihs-supervisor'), 'Cannot travel');
        $this->list->update(['stage' => ListStage::WithOffice]);

        return $change;
    }
}
