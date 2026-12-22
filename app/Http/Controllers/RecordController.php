<?php

namespace App\Http\Controllers;

use App\Models\ImportRecord;
use Illuminate\View\View;

class RecordController extends Controller
{
    public function show(ImportRecord $record): View
    {
        return view('records.show', [
            'record' => $record->load(['import.office', 'group', 'changes', 'issues', 'duplicateOf', 'duplicates', 'statusChanges']),
        ]);
    }
}
