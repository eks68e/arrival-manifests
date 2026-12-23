<?php

namespace App\Models;

use App\Enums\IssueCode;
use App\Support\SourceRef;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['code', 'scope', 'detail', 'params'])]
class RecordIssue extends Model
{
    public const RECORD = 'record';

    public const LIST = 'list';

    protected $casts = ['code' => IssueCode::class, 'params' => 'array'];

    public $timestamps = false;

    /** The detail as a full sentence in the current language. */
    public function message(): string
    {
        $params = array_map(
            fn ($value) => is_array($value) ? implode(__(', '), array_map(SourceRef::label(...), $value)) : $this->keepDateOrder($value),
            $this->params ?? [],
        );

        return __($this->detail, $params);
    }

    /** Inside an Arabic sentence 2029-07-28 would be displayed as 28-07-2029. An invisible left-to-right mark stops that. */
    private function keepDateOrder(mixed $value): mixed
    {
        return app()->getLocale() === 'ar' && preg_match('/^\d+([-\/]\d+)+$/', (string) $value) ? "\u{200E}{$value}\u{200E}" : $value;
    }
}
