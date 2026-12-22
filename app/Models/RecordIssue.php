<?php

namespace App\Models;

use App\Enums\IssueCode;
use Illuminate\Database\Eloquent\Model;

class RecordIssue extends Model
{
    public const RECORD = 'record';

    public const LIST = 'list';

    protected $guarded = [];

    protected $casts = ['code' => IssueCode::class];

    public $timestamps = false;
}
