<?php

namespace Tests\Feature;

use App\Approval\ChangeRequests;
use App\Approval\DisputeDesk;
use App\Approval\ListWorkflow;
use App\Approval\NotAllowedNow;
use App\Approval\UserAccounts;
use App\Enums\ChangeKind;
use App\Enums\ListStage;
use App\Enums\RecordStatus;
use App\Enums\Role;
use App\Importing\ListReconciler;
use App\Models\ChangeRequest;
use App\Models\ImportRecord;
use App\Models\ManifestImport;
use App\Models\PassportRuling;
use App\Models\RecordChange;
use App\Models\RecordIssue;
use App\Models\Upload;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/** The defences behind the normal checks: they matter only when other code has a mistake. */
#[Group('access')]
class SafeguardTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
    }

    public function test_the_role_and_the_office_cannot_be_set_by_accident(): void
    {
        $user = $this->user('nho-entry');

        foreach (['role' => Role::Administrator, 'office_id' => 2, 'is_active' => false] as $field => $value) {
            $this->assertThrows(fn () => $user->update([$field => $value]), MassAssignmentException::class);
        }
        $this->assertEquals($user->only(['role', 'office_id', 'is_active']), $user->fresh()->only(['role', 'office_id', 'is_active']));
        $this->assertSame(Role::DataEntry, $user->fresh()->role);
    }

    public function test_the_stage_and_the_status_cannot_be_set_by_accident(): void
    {
        $list = $this->import('IHS');

        $this->assertThrows(fn () => $list->update(['stage' => ListStage::Approved]), MassAssignmentException::class);
        $this->assertThrows(fn () => $list->records()->first()->update(['status' => RecordStatus::Accepted]), MassAssignmentException::class);
        $this->assertSame(ListStage::WithOffice, $list->fresh()->stage);
    }

    /** The table name and column => every value the code can write. A new enum case without a migration fails here. */
    public function test_the_database_accepts_every_known_value_and_nothing_else(): void
    {
        $list = $this->import('NHO');
        $this->import('IHS');
        $this->askForAChange($list);
        Upload::create(['office_id' => $list->office_id, 'user_id' => $this->user('nho-entry')->id, 'filename' => 'large.csv', 'stored_path' => 'uploads/large', 'locale' => 'en']);
        $statuses = array_column(RecordStatus::cases(), 'value');

        $columns = [
            'users.role' => array_column(Role::cases(), 'value'),
            'manifest_imports.stage' => array_column(ListStage::cases(), 'value'),
            'import_records.status' => $statuses,
            'import_records.sex' => ['M', 'F'],
            'pilgrims.sex' => ['M', 'F'],
            'status_changes.from_status' => $statuses,
            'status_changes.to_status' => $statuses,
            'record_changes.kind' => [RecordChange::FORMAT, RecordChange::CORRECTION, RecordChange::MANUAL],
            'record_issues.scope' => [RecordIssue::RECORD, RecordIssue::LIST],
            'change_requests.kind' => array_column(ChangeKind::cases(), 'value'),
            'change_requests.status' => [...ChangeRequest::UNANSWERED, ChangeRequest::AGREED, ChangeRequest::DECLINED],
            'uploads.status' => [Upload::WAITING, Upload::WORKING, Upload::DONE, Upload::FAILED],
            'groups.capacity' => [1, 45],
        ];

        foreach ($columns as $target => $values) {
            [$table, $column] = explode('.', $target);
            $row = (array) DB::table($table)->orderBy('id')->first();
            $this->assertNotEmpty($row, "{$table} has no row to try");

            foreach ($values as $value) {
                // The history takes new rows only, see ProtectionTest.
                $table === 'status_changes'
                    ? $this->assertTrue(DB::table($table)->insert([$column => $value] + array_diff_key($row, ['id' => 1])), "{$target} = {$value}")
                    : $this->assertSame(1, DB::table($table)->where('id', $row['id'])->update([$column => $value]), "{$target} = {$value}");
            }

            $bad = $column === 'capacity' ? 0 : 'x';
            $table === 'status_changes' || $this->assertRefused(fn () => DB::table($table)->where('id', $row['id'])->update([$column => $bad]), $target);

            // Unique columns get a new value, so only the rule itself can refuse the new row.
            $copy = [$column => $bad] + array_diff_key($row, ['id' => 1]);
            foreach (['code', 'username', 'email', 'passport_no'] as $unique) {
                $copy = array_key_exists($unique, $copy) ? [$unique => 'new-value'] + $copy : $copy;
            }
            $this->assertRefused(fn () => DB::table($table)->insert($copy), $target);
        }
    }

    public function test_too_many_uploads_have_to_wait(): void
    {
        $entry = $this->user('ihs-entry');
        $upload = fn () => $this->post(route('imports.store'), ['file' => UploadedFile::fake()->createWithContent('list.csv', 'not a manifest')]);

        $this->freezeTime();
        $wait = ['file' => __('Too many attempts. Try again in :seconds seconds.', ['seconds' => 60])];

        $this->actingAs($entry);
        for ($left = 9; $left >= 0; $left--) {
            $upload()->assertHeader('X-RateLimit-Remaining', $left);
        }
        $upload()->assertRedirect()->assertSessionHasErrors($wait);

        // Someone else is not held up.
        $this->actingAs($this->user('nho-entry'));
        $upload()->assertHeader('X-RateLimit-Remaining', 9);
        $this->assertSame(0, ManifestImport::count());
    }

    /** Tests stop on a repeated query, so opening each page with several rows on it is enough. */
    public function test_every_first_page_opens_without_repeated_queries(): void
    {
        $this->import('NHO');
        $this->import('IHS');
        foreach (['nho-entry', 'ihs-entry'] as $name) {
            app(UserAccounts::class)->changeOwnPassword($this->user($name), 'another-password-1', '');
        }

        foreach (['nho-entry', 'nho-supervisor', 'operations', 'admin'] as $name) {
            $this->actingAs($this->user($name));
            foreach (['dashboard', 'decisions.index', 'notices.index', 'messages.index', 'account.edit'] as $page) {
                $this->get(route($page))->assertOk();
            }
            foreach (['flights.index', 'reports.arrivals', 'reports.quality'] as $page) {
                $this->get(route($page))->assertStatus($name === 'admin' ? 403 : 200);
            }
        }
    }

    /** The pages stop these before the services do, so the services are called directly. */
    public function test_the_services_refuse_what_the_pages_already_stop(): void
    {
        $old = $this->import('IHS');
        $list = $this->import('IHS', str_replace("\r\n", "\n", $this->contents('IHS'))."\n\n");
        $person = $list->records()->firstWhere('status', RecordStatus::Accepted);
        $ask = function (string $status) use ($list, $person) {
            return $list->changeRequests()->create([
                'office_id' => $list->office_id, 'import_record_id' => $person->id, 'kind' => ChangeKind::Remove, 'reason' => 'Test',
                'status' => $status, 'requested_by' => $this->user('ihs-entry')->id,
            ]);
        };

        $this->assertNotAllowed(fn () => app(ListWorkflow::class)->assertEditable($old->refresh()));
        $this->assertNotAllowed(fn () => app(ChangeRequests::class)->agree($ask(ChangeRequest::OPEN), $this->user('operations'), 'Not approved yet'));

        $list->openProblems()->update(['removed_reason' => 'Test']);
        app(ListReconciler::class)->run($list->refresh());
        $list->forceFill(['stage' => ListStage::Approved])->save();
        $this->assertNotAllowed(fn () => app(ChangeRequests::class)->agreeAsSupervisor($ask(ChangeRequest::WITH_SUPERVISOR), $this->user('ihs-supervisor'), 'Alone'));
        $this->assertTrue($person->fresh()->status->isConfirmed());

        $this->assertNotAllowed(fn () => app(DisputeDesk::class)->settle($person->passport_no, $person->office_id, $this->user('operations'), 'Only one office lists it'));
        $this->assertSame(0, PassportRuling::count());
    }

    public function test_an_administrator_finds_no_pilgrims_even_without_the_page_check(): void
    {
        $this->import('IHS');

        $this->assertSame(0, ImportRecord::visibleTo($this->user('admin'))->count());
        $this->assertSame(181, ImportRecord::visibleTo($this->user('operations'))->count());
    }

    private function assertNotAllowed(callable $step): void
    {
        try {
            $step();
        } catch (NotAllowedNow) {
            $this->addToAssertionCount(1);

            return;
        }
        $this->fail('A step that is not possible now was carried out.');
    }

    /** One waiting request, straight in the table. */
    private function askForAChange(ManifestImport $list): void
    {
        $list->changeRequests()->create([
            'office_id' => $list->office_id, 'kind' => ChangeKind::Reopen, 'reason' => 'Test',
            'status' => ChangeRequest::OPEN, 'requested_by' => $this->user('nho-entry')->id,
        ]);
    }

    /** The refusal must come from our rule, not from another problem with the row. */
    private function assertRefused(callable $change, string $target): void
    {
        try {
            $change();
        } catch (QueryException $e) {
            DB::getDriverName() === 'sqlite'
                ? $this->assertStringContainsString("CHECK failed: {$target}", $e->getMessage())
                : $this->assertSame('23514', $e->getCode()); // a CHECK in PostgreSQL

            return;
        }
        $this->fail("{$target} accepted a value it does not know");
    }
}
