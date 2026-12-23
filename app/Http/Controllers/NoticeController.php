<?php

namespace App\Http\Controllers;

use App\Models\Notice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class NoticeController extends Controller
{
    /** All notices of this person, the newest first. */
    public function index(Request $request): View
    {
        return view('notices.index', ['notices' => $request->user()->notices()->latest('id')->paginate(25)]);
    }

    /** Opening a notice marks it as read and goes to what it is about. */
    public function open(Request $request, Notice $notice): RedirectResponse
    {
        abort_unless($notice->user_id === $request->user()->id, 404);
        $notice->update(['read_at' => $notice->read_at ?? now()]);

        return redirect($notice->url);
    }

    /** Mark everything as read. */
    public function readAll(Request $request): RedirectResponse
    {
        $request->user()->notices()->whereNull('read_at')->update(['read_at' => now()]);

        return back();
    }

    /** Asked by every open page now and then, so new notices appear without reloading. */
    public function unread(Request $request): JsonResponse
    {
        $latest = $request->user()->notices()->whereNull('read_at')->latest('id')->first();

        return response()->json([
            'notices' => $request->user()->notices()->whereNull('read_at')->count(),
            'messages' => $request->user()->receivedMessages()->whereNull('read_at')->count(),
            'latest' => $latest?->title(),
        ]);
    }
}
