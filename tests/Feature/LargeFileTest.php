<?php

namespace Tests\Feature;

use App\Jobs\ImportUploadedFile;
use App\Models\ManifestImport;
use App\Models\Office;
use App\Models\Upload;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/** A large file is imported in the background. The result and the rules are the same as for a small one. */
#[Group('import')]
class LargeFileTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
        config(['queue.import_at_once_bytes' => 0]); // every file counts as large here
        $this->actingAs($this->user('ihs-entry'));
    }

    public function test_the_upload_answers_first_and_the_import_follows(): void
    {
        Queue::fake();
        $this->send()->assertRedirect(route('uploads.show', $upload = Upload::sole()));
        Queue::assertPushed(ImportUploadedFile::class, 1);
        $this->assertSame(0, ManifestImport::count());
        $this->get(route('uploads.show', $upload))->assertOk()->assertSee('Your file is being imported')->assertSee('list.csv');
        $this->get(route('imports.index'))->assertSee('This file is still being imported')->assertDontSee('type="file"', false);
        $this->send()->assertSessionHasErrors(['file' => 'Another file of your office is still being imported. Wait until it is finished.']);

        // Two workers with the same file: only one of them does it.
        $this->work($upload);
        $this->work($upload);
        $list = ManifestImport::sole();
        $this->assertSame(181, $list->records()->count());
        $this->assertSame($this->user('ihs-entry')->id, $upload->fresh()->user_id);
        $this->get(route('uploads.show', $upload))->assertRedirect(route('imports.show', $list))->assertSessionHas('message', 'The file was imported.');
        $this->get(route('notices.index'))->assertSee('The file list.csv was imported.');
        Storage::assertMissing($upload->stored_path);

        // The same file again changes nothing, also in the background.
        $this->send();
        $this->work($again = Upload::latest('id')->first());
        $this->get(route('uploads.show', $again))->assertSessionHas('message', 'This exact file is already the current list. Nothing was changed.');
        $this->assertSame(1, ManifestImport::count());
    }

    public function test_a_file_that_fails_says_why_in_the_language_of_the_person(): void
    {
        $this->withSession(['locale' => 'ar']);
        $this->send('no table here')->assertRedirect(route('uploads.show', $upload = Upload::sole()));

        $this->assertSame(Upload::FAILED, $upload->fresh()->status);
        $this->assertMatchesRegularExpression('/\p{Arabic}/u', $upload->fresh()->message);
        $this->get(route('uploads.show', $upload))->assertRedirect(route('imports.index'))->assertSessionHasErrors(['file' => $upload->fresh()->message]);
        $this->assertSame(0, ManifestImport::count());
        $this->get(route('notices.index'))->assertSee($upload->fresh()->message);
        $this->send()->assertSessionHasNoErrors(); // the next file is not held up
        $this->assertSame(1, ManifestImport::count());
    }

    public function test_a_worker_that_is_stopped_halfway_does_not_leave_the_person_waiting(): void
    {
        Queue::fake();
        $this->send();
        $upload = Upload::sole();
        $upload->forceFill(['status' => Upload::WORKING])->save();

        (new ImportUploadedFile($upload->id))->failed(null);

        $this->assertSame(Upload::FAILED, $upload->fresh()->status);
        Storage::assertMissing($upload->stored_path);
        $this->get(route('notices.index'))->assertSee('The file list.csv was not imported.');
        $this->send()->assertSessionHasNoErrors(); // the next file is not held up
    }

    public function test_what_can_be_refused_at_once_never_reaches_the_queue(): void
    {
        Queue::fake();
        $this->import('IHS')->forceFill(['stage' => 'approved'])->save();
        $this->send($this->contents('IHS').' ')->assertSessionHasErrors('action');
        $this->assertSame(0, Upload::count());
        Queue::assertNothingPushed();
    }

    public function test_nobody_waits_for_ever(): void
    {
        Queue::fake();
        $this->send();
        $upload = Upload::sole();
        foreach (['ihs-supervisor', 'nho-entry', 'operations'] as $name) {
            $this->actingAs($this->user($name))->get(route('uploads.show', $upload))->assertNotFound();
        }

        // No worker came: looking at the page changes nothing, but the person can start the work.
        $this->actingAs($this->user('ihs-entry'))->get(route('uploads.show', $upload))->assertDontSee('Start now');
        $this->travel(21)->seconds();
        $this->get(route('uploads.show', $upload))->assertOk()->assertSee('Start now');
        $this->get(route('uploads.status', $upload))->assertExactJson(['status' => Upload::WAITING]);
        $this->assertSame(0, ManifestImport::count());
        $this->actingAs($this->user('nho-entry'))->post(route('uploads.now', $upload))->assertNotFound();
        $this->get(route('uploads.status', $upload))->assertNotFound();
        $this->actingAs($this->user('ihs-entry'))->post(route('uploads.now', $upload))->assertRedirect(route('uploads.show', $upload));
        $this->get(route('uploads.show', $upload))->assertRedirect(route('imports.show', ManifestImport::sole()));

        // The server stopped in the middle: the office is told, and can upload again.
        $this->send($this->contents('IHS').' ');
        $broken = Upload::latest('id')->first();
        $broken->forceFill(['status' => Upload::WORKING])->save();
        $this->travel(16)->minutes();
        $this->get(route('uploads.show', $broken))->assertRedirect(route('imports.index'))->assertSessionHasErrors('file');
        $this->get(route('imports.index'))->assertSee('type="file"', false);
    }

    public function test_the_confirmed_columns_of_a_new_office_travel_with_the_file(): void
    {
        $office = Office::create(['code' => 'NEW', 'name' => 'New Office']);
        $office->groups()->create(['code' => 'MHO-G1', 'capacity' => 500, 'flight_no' => 'MH1', 'arrives_at_makkah' => '2027-04-20 10:00', 'airport' => 'JED']);
        $this->user('ihs-entry')->forceFill(['office_id' => $office->id])->save();
        $this->actingAs($this->user('ihs-entry'));
        $file = file_get_contents(base_path('samples/office-d-manifest.csv'));

        $this->send($file)->assertRedirect(route('imports.columns'));
        $guess = $this->get(route('imports.columns'))->viewData('guess');
        $this->post(route('imports.columns.store'), ['columns' => $guess->columns])->assertRedirect(route('uploads.show', $upload = Upload::sole()));
        $this->assertSame(Upload::DONE, $upload->fresh()->status, (string) $upload->fresh()->message);
        $this->assertSame(200, ManifestImport::sole()->records()->count());
        $this->assertNotNull(ManifestImport::sole()->file_layout_id);
    }

    private function send(?string $contents = null): TestResponse
    {
        return $this->post(route('imports.store'), ['file' => UploadedFile::fake()->createWithContent('list.csv', $contents ?? $this->contents('IHS'))]);
    }

    private function work(Upload $upload): void
    {
        app()->call([new ImportUploadedFile($upload->id), 'handle']);
    }
}
