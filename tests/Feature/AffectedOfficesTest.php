<?php

namespace Tests\Feature;

use App\Approval\DisputeDesk;
use App\Approval\NotAllowedNow;
use App\Approval\RecordCorrector;
use App\Enums\ChangeKind;
use App\Enums\RecordStatus;
use App\Importing\FileRemover;
use App\Importing\ListReconciler;
use App\Importing\ManifestImporter;
use App\Models\ChangeRequest;
use App\Models\ImportRecord;
use App\Models\ManifestImport;
use App\Models\Office;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Tests\TestCase;

/** After a change only the offices it can touch are compared again. The answer must be the same as comparing everybody. */
#[Group('import')]
class AffectedOfficesTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
    }

    #[TestWith([1])]
    #[TestWith([2])]
    #[TestWith([3])]
    public function test_many_random_changes_give_the_same_answer_as_comparing_every_office(int $seed): void
    {
        $random = new Randomizer(new Mt19937($seed));
        foreach ($random->shuffleArray(['NHO', 'IHS', 'APO']) as $code) {
            $this->import($code);
            $this->assertNothingWasMissed("import {$code}");
        }

        $done = 0;
        for ($step = 1; $step <= 25; $step++) {
            $what = $this->change($random);
            str_contains($what, 'refused') || $done++;
            $this->assertNothingWasMissed("seed {$seed}, step {$step}: {$what}");
        }
        $this->assertGreaterThan(10, $done);
    }

    public function test_an_office_that_shares_nobody_is_left_alone(): void
    {
        $this->import('NHO');
        $this->import('APO');
        $other = Office::firstWhere('code', 'APO')->currentImport;
        $record = $this->import('IHS')->records()->firstWhere('status', RecordStatus::Accepted);

        DB::enableQueryLog();
        app(RecordCorrector::class)->remove($record, $this->user('ihs-entry'), 'Not travelling');
        $read = collect(DB::getQueryLog())->filter(fn (array $query) => str_starts_with($query['query'], 'select "import_records".*'));

        $this->assertNotEmpty($read);
        $this->assertFalse($read->contains(fn (array $query) => in_array($other->office_id, $query['bindings'], true)));
    }

    /** One of the things people do, on a person chosen by chance. Half of the time somebody whom two offices list. */
    private function change(Randomizer $random): string
    {
        $lists = ManifestImport::where('is_current', true)->orderBy('id')->get();
        $people = ImportRecord::whereIn('manifest_import_id', $lists->modelKeys())->whereNotNull('passport_no')->orderBy('id')->get();
        $offices = $people->groupBy('passport_no')->map(fn ($rows) => $rows->pluck('office_id')->unique()->count());
        $shared = $people->filter(fn (ImportRecord $r) => $offices[$r->passport_no] > 1)->values();
        $from = $shared->isNotEmpty() && $random->getInt(0, 1) ? $shared : $people;
        $record = ImportRecord::findOrFail($from[$random->getInt(0, $from->count() - 1)]->id);
        $by = $this->user(strtolower($record->office->code).'-entry');
        $corrector = app(RecordCorrector::class);
        $what = $random->getInt(1, 10);

        try {
            match (true) {
                $what <= 3 => $record->removed_reason === null ? $corrector->remove($record, $by, 'Test') : $corrector->restore($record, $by, 'Test'),
                $what <= 6 => $corrector->correct($record, ['passport_no' => $people[$random->getInt(0, $people->count() - 1)]->passport_no], $by, 'Test'),
                $what <= 8 => $this->decide($record),
                $what === 9 && $lists->count() > 1 => app(FileRemover::class)->remove($record->import, $by, 'Test', (bool) $random->getInt(0, 1)),
                default => $this->sendWithoutOneLine(['NHO', 'IHS'][$random->getInt(0, 1)], $random),
            };
        } catch (NotAllowedNow|ValidationException $e) {
            return "{$what} was refused: {$e->getMessage()}";
        }

        return "{$what} on {$record->office->code} {$record->source_ref}";
    }

    /** Operations decides, after the office asked for the person. */
    private function decide(ImportRecord $record): void
    {
        $request = $record->import->changeRequests()->create(['office_id' => $record->office_id, 'import_record_id' => $record->id, 'kind' => ChangeKind::Claim, 'changes' => ['passport_no' => $record->passport_no], 'reason' => 'Test', 'status' => ChangeRequest::OPEN, 'requested_by' => $this->user('ihs-entry')->id]);
        $request->forceFill(['forwarded_at' => now()])->save();
        app(DisputeDesk::class)->settle($record->passport_no, $record->office_id, $this->user('operations'), 'Test');
    }

    private function sendWithoutOneLine(string $code, Randomizer $random): void
    {
        $lines = explode("\n", $this->contents($code));
        array_splice($lines, $random->getInt(10, count($lines) - 10), 1);
        app(ManifestImporter::class)->import(Office::firstWhere('code', $code), implode("\n", $lines), "{$code}.csv", replaceManualWork: true);
    }

    private function assertNothingWasMissed(string $after): void
    {
        $before = $this->everything();
        $list = ManifestImport::where('is_current', true)->firstOrFail();
        DB::transaction(fn () => app(ListReconciler::class)->run($list, everyOffice: true));
        $this->assertSame($before, $this->everything(), $after);
    }

    /** @return array<string, array<mixed>> */
    private function everything(): array
    {
        return [
            'records' => DB::table('import_records')->orderBy('id')->get(['id', 'status', 'duplicate_of_id'])->map(fn ($row) => (array) $row)->all(),
            'issues' => DB::table('record_issues')->orderBy('import_record_id')->orderBy('code')->orderBy('detail')->get(['import_record_id', 'code', 'scope', 'detail', 'params'])
                ->map(fn ($row) => (array) $row)->sortBy(fn (array $row) => implode('|', $row))->values()->all(),
            'pilgrims' => DB::table('pilgrims')->orderBy('passport_no')->get()->map(fn ($row) => array_diff_key((array) $row, ['updated_at' => 1]))->all(),
            'disputes' => DB::table('open_disputes')->orderBy('passport_no')->pluck('passport_no')->all(),
        ];
    }
}
