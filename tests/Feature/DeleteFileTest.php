<?php

namespace Tests\Feature;

use App\Enums\DecisionAction;
use App\Enums\ListStage;
use App\Enums\RecordStatus;
use App\Models\ChangeRequest;
use App\Models\Decision;
use App\Models\ManifestImport;
use App\Models\Office;
use App\Models\Pilgrim;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

/** A file uploaded by mistake can be deleted: its people count nowhere, and the history stays. */
#[Group('access')]
class DeleteFileTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private ManifestImport $list;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
        $this->list = $this->import('IHS');
    }

    public function test_a_wrong_file_is_deleted_and_the_right_one_is_uploaded(): void
    {
        $this->actingAs($this->user('ihs-entry'));
        $this->get(route('imports.index'))->assertSee('Wrong file? Delete it')->assertDontSee('name="restore"', false);
        $this->get(route('imports.show', $this->list))->assertSee('Wrong file? Delete it');

        $this->delete(route('imports.destroy', $this->list))->assertSessionHasErrors('reason');
        $this->assertTrue($this->list->fresh()->is_current);
        $this->remove()->assertRedirect(route('imports.index'))->assertSessionHas('message', 'The file was deleted. You can upload the right one now.');

        // Its people are nowhere any more, but the file and the reason are kept.
        $this->assertNull(Office::firstWhere('code', 'IHS')->currentImport);
        $this->assertSame(0, Pilgrim::where('is_active', true)->count());
        $this->assertSame(181, $this->list->records()->count());
        Storage::assertExists($this->list->stored_path);
        $this->get('/')->assertOk()->assertSee('Upload your first file');
        $this->get(route('reports.arrivals'))->assertOk()->assertViewHas('report', fn ($report) => array_sum($report->totals) === 0);
        foreach (['reports.quality', 'flights.index', 'audit.index'] as $page) {
            $this->get(route($page))->assertOk();
        }
        $this->get(route('imports.index'))->assertSee('Deleted')->assertDontSee('Wrong file? Delete it');
        $this->get(route('imports.show', $this->list))->assertSee('This file was deleted.')->assertDontSee('Wrong file? Delete it');
        $this->get(route('decisions.index'))->assertSee('Deleted a file')->assertSee('Wrong office');
        $this->actingAs($this->user('ihs-supervisor'))->get(route('notices.index'))->assertSee('deleted the file office-b-manifest.csv.');

        // The very same file can be sent again too.
        $this->actingAs($this->user('ihs-entry'))->post(route('imports.store'), ['file' => UploadedFile::fake()->createWithContent('right.csv', $this->contents('IHS'))])->assertSessionHasNoErrors();
        $this->assertSame('right.csv', Office::firstWhere('code', 'IHS')->currentImport->filename);
        $this->assertSame(165, Pilgrim::where('is_active', true)->count());
    }

    public function test_the_earlier_file_can_come_back_with_the_work_done_on_it(): void
    {
        $person = $this->list->records()->firstWhere('status', RecordStatus::Accepted);
        $this->actingAs($this->user('ihs-entry'))->post(route('records.remove', $person), ['reason' => 'Not travelling'])->assertSessionHasNoErrors();
        $before = $this->list->records()->orderBy('id')->pluck('status', 'id')->all();
        $wrong = $this->wrongFile();
        $this->assertSame([$wrong->id], ManifestImport::where('is_current', true)->pluck('id')->all());

        $this->get(route('imports.index'))->assertSee('name="restore"', false)->assertSee('Go back to the file before it');
        $this->remove($wrong, ['restore' => 1])->assertSessionHas('message', 'The file was deleted. The current list is again: office-b-manifest.csv.');

        $this->assertTrue($this->list->fresh()->is_current);
        $this->assertEquals($before, $this->list->records()->orderBy('id')->pluck('status', 'id')->all());
        $this->assertSame(164, Pilgrim::where('is_active', true)->count());
        $this->artisan('manifests:check')->assertSuccessful();

        // A deleted file is never offered again.
        $this->get(route('imports.index'))->assertDontSee('name="restore"', false);
    }

    public function test_without_going_back_the_office_has_no_list(): void
    {
        $wrong = $this->wrongFile();
        $this->actingAs($this->user('ihs-entry'));
        $this->remove($wrong)->assertSessionHasNoErrors();

        $this->assertSame(0, ManifestImport::where('is_current', true)->count());
        $this->assertNull($this->list->fresh()->withdrawn_at); // replaced, not deleted
    }

    #[TestWith([ListStage::SupervisorReview])]
    #[TestWith([ListStage::OperationsReview])]
    #[TestWith([ListStage::ReturnedToSupervisor])]
    #[TestWith([ListStage::Approved])]
    public function test_a_file_that_is_with_somebody_else_or_approved_stays(ListStage $stage): void
    {
        $this->list->forceFill(['stage' => $stage])->save();
        $this->actingAs($this->user('ihs-entry'));

        $this->get(route('imports.index'))->assertDontSee('Wrong file? Delete it');
        $this->get(route('imports.show', $this->list))->assertDontSee('Wrong file? Delete it');
        $this->remove()->assertSessionHasErrors('action');
        $this->assertTrue($this->list->fresh()->is_current);
    }

    public function test_only_data_entry_of_the_office_deletes_and_only_once(): void
    {
        foreach (['ihs-supervisor' => 403, 'operations' => 403, 'nho-entry' => 404, 'nho-supervisor' => 404, 'admin' => 404] as $name => $status) {
            $this->actingAs($this->user($name));
            $this->remove()->assertStatus($status);
        }
        $this->assertTrue($this->list->fresh()->is_current);

        $this->list->forceFill(['stage' => ListStage::Returned])->save();
        $this->actingAs($this->user('ihs-entry'));
        $this->remove()->assertSessionHasNoErrors();
        $this->remove()->assertSessionHasErrors('action');
        $this->assertSame(1, Decision::where('action', DecisionAction::FileDeleted)->count());
    }

    public function test_other_offices_no_longer_wait_and_open_requests_are_closed(): void
    {
        $nusantara = $this->import('NHO');
        $anatolia = $this->import('APO');
        $shared = fn () => $nusantara->records()->whereRelation('issues', 'code', 'two_offices')->count();
        $this->assertSame(4, $shared());
        $refused = $nusantara->records()->firstWhere('status', RecordStatus::Refused);
        $request = $nusantara->changeRequests()->create(['office_id' => $nusantara->office_id, 'import_record_id' => $refused->id, 'kind' => 'correct', 'changes' => [], 'reason' => 'Test', 'status' => ChangeRequest::WITH_SUPERVISOR, 'requested_by' => $this->user('nho-entry')->id]);

        $this->actingAs($this->user('apo-entry'));
        $this->remove($anatolia)->assertSessionHasNoErrors();
        $this->assertSame(0, $shared());
        $this->assertSame(ChangeRequest::WITH_SUPERVISOR, $request->fresh()->status);

        $this->actingAs($this->user('nho-entry'));
        $this->get(route('imports.index'))->assertSee('Deleting it takes that work away too');
        $this->remove($nusantara)->assertSessionHasNoErrors();
        $this->assertSame([ChangeRequest::DECLINED, 'The file of the list this request was about was deleted.'], [$request->fresh()->status, $request->fresh()->answer_reason]);
    }

    public function test_a_file_is_not_deleted_without_a_real_reason(): void
    {
        $this->actingAs($this->user('ihs-entry'));
        $this->remove(data: ['reason' => 'x'])->assertSessionHasErrors('reason');
        $this->assertTrue($this->list->fresh()->is_current);
    }

    /** @param array<string, mixed> $data */
    private function remove(?ManifestImport $list = null, array $data = []): TestResponse
    {
        return $this->delete(route('imports.destroy', $list ?? $this->list), $data + ['reason' => 'Wrong office']);
    }

    /** The same file without its last people. */
    private function wrongFile(): ManifestImport
    {
        $lines = explode("\r\n", $this->contents('IHS'));
        array_splice($lines, 20, 40);
        $this->actingAs($this->user('ihs-entry'))->post(route('imports.store'), ['replace' => 1, 'file' => UploadedFile::fake()->createWithContent('wrong.csv', implode("\r\n", $lines))])->assertSessionHasNoErrors();

        return ManifestImport::latest('id')->first();
    }
}
