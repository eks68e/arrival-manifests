<?php

namespace App\Http\Controllers;

use App\Models\Decision;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DecisionController extends Controller
{
    public function index(Request $request): View
    {
        return view('decisions.index', [
            'decisions' => Decision::visibleTo($request->user())->with(['record', 'office'])->latest('id')->paginate(50),
        ]);
    }
}
