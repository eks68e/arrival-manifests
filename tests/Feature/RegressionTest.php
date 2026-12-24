<?php

namespace Tests\Feature;

use App\Models\ImportRecord;
use App\Models\Pilgrim;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * Every value of all 567 records in the three real files, compared with the result we checked before.
 * A change to the code that moves even one value fails here and names the row.
 *
 * When the new result is meant, write it down again and read the difference in git before committing:
 *   UPDATE_EXPECTED=1 php artisan test --filter=RegressionTest
 */
#[Group('import')]
class RegressionTest extends TestCase
{
    use RefreshDatabase;

    private const EXPECTED = 'tests/fixtures/expected-records.json';

    protected bool $seed = true;

    public function test_the_three_files_still_give_exactly_the_same_result(): void
    {
        Storage::fake();
        foreach (array_keys(self::FILES) as $office) {
            $this->import($office);
        }

        $actual = $this->records();

        if (getenv('UPDATE_EXPECTED')) {
            $lines = array_map(fn ($key) => json_encode($key, JSON_UNESCAPED_UNICODE).': '.json_encode($actual[$key], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), array_keys($actual));
            file_put_contents(base_path(self::EXPECTED), "{\n".implode(",\n", $lines)."\n}\n");
            $this->markTestSkipped('The expected result was written again. Read the difference in git.');
        }

        $expected = json_decode(file_get_contents(base_path(self::EXPECTED)), true, flags: JSON_THROW_ON_ERROR);
        $different = [];

        foreach ($expected + $actual as $row => $_) {
            foreach (($expected[$row] ?? []) + ($actual[$row] ?? []) as $field => $_) {
                $was = $expected[$row][$field] ?? null;
                $is = $actual[$row][$field] ?? null;

                if ($was !== $is) {
                    $different[] = "{$row}, {$field}: ".json_encode($was, JSON_UNESCAPED_UNICODE).' became '.json_encode($is, JSON_UNESCAPED_UNICODE);
                }
            }
        }

        $this->assertCount(567, $actual);
        $this->assertSame([], array_slice($different, 0, 20), count($different).' values changed');
    }

    /** @return array<string, array<string, mixed>> by office and line */
    private function records(): array
    {
        $confirmed = Pilgrim::where('is_active', true)->pluck('import_record_id')->flip();

        return ImportRecord::with(['office', 'group', 'issues', 'changes', 'duplicateOf'])->orderBy('id')->get()
            ->mapWithKeys(fn (ImportRecord $record) => ["{$record->office->code} {$record->source_ref}" => [
                'state' => $record->status->value,
                'confirmed pilgrim' => $confirmed->has($record->id),
                'repeat of' => $record->duplicateOf?->source_ref,
                'group' => $record->group?->code,
                ...$record->only(['passport_no', 'passport_expires', 'name', 'name_ar', 'sex', 'birth_date', 'nationality', 'mobile']),
                'problems' => $record->issues->pluck('code.value')->sort()->values()->all(),
                'changes' => $record->changes->map(fn ($change) => "{$change->kind} {$change->field}: {$change->old_value} => {$change->new_value}")->sort()->values()->all(),
            ]])->all();
    }
}
