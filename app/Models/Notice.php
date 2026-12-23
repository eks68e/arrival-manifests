<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Notice extends Model
{
    protected $guarded = [];

    protected $casts = ['params' => 'array', 'read_at' => 'datetime', 'created_at' => 'datetime'];

    public $timestamps = false;

    /** The title in the reader's language. Office names are translated too. */
    public function title(): string
    {
        return __($this->title, array_map(fn ($value) => __((string) $value), $this->params));
    }
}
