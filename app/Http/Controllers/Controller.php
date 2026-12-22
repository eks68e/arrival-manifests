<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

abstract class Controller
{
    /** Decisions are recorded with a reason, so most steps need one. */
    protected function reason(Request $request, bool $required = true): ?string
    {
        return $request->validate(['reason' => [$required ? 'required' : 'nullable', 'string', 'min:3', 'max:500']])['reason'] ?? null;
    }
}
