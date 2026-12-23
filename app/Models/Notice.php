<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['user_id', 'title', 'params', 'body', 'url', 'read_at', 'created_at'])]
class Notice extends Model
{
    protected $casts = ['params' => 'array', 'read_at' => 'datetime', 'created_at' => 'datetime'];

    public $timestamps = false;

    /** The title in the reader's language. Office names are translated too. */
    public function title(): string
    {
        return __($this->title, array_map(fn ($value) => __((string) $value), $this->params));
    }
}
