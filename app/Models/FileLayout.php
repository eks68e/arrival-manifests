<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * How one office writes its file, confirmed by a person of that office.
 *
 * @property list<string> $titles every column title, in order
 * @property array<string, string> $columns our field name => the office's title
 */
#[Fillable(['office_id', 'titles', 'columns', 'delimiter', 'confirmed_by', 'created_at'])]
class FileLayout extends Model
{
    /** Without these a pilgrim can never be complete, so the file cannot be read. */
    public const REQUIRED = ['passport_no', 'name', 'sex', 'birth_date', 'nationality', 'passport_expires', 'group'];

    public const OPTIONAL = ['name_ar', 'mobile', 'flight', 'arrival_date', 'arrival_time'];

    public $timestamps = false;

    protected $casts = ['titles' => 'array', 'columns' => 'array', 'created_at' => 'datetime'];

    /** @return array<string, string> the fields in the reader's language */
    public static function labels(): array
    {
        return [
            'passport_no' => __('Passport'), 'name' => __('Name'), 'sex' => __('Sex'), 'birth_date' => __('Birth date'),
            'nationality' => __('Nationality'), 'passport_expires' => __('Passport expiry'), 'group' => __('Group'),
            'name_ar' => __('Arabic name'), 'mobile' => __('Mobile (optional)'), 'flight' => __('Flight'),
            'arrival_date' => __('Arrival day'), 'arrival_time' => __('Arrival time'),
        ];
    }
}
