<?php

namespace App\Http\Controllers;

use App\Models\Message;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class MessageController extends Controller
{
    public function index(Request $request): View
    {
        return $this->page($request->user());
    }

    public function show(Request $request, User $user): View
    {
        Gate::authorize('message', $user);
        $me = $request->user();
        Message::where('sender_id', $user->id)->where('recipient_id', $me->id)->whereNull('read_at')->update(['read_at' => now()]);

        return $this->page($me, $user);
    }

    public function store(Request $request, User $user): RedirectResponse
    {
        Gate::authorize('message', $user);
        $data = $request->validate(['body' => ['required', 'string', 'max:2000']]);
        Message::create($data + ['sender_id' => $request->user()->id, 'recipient_id' => $user->id, 'created_at' => now()]);

        return redirect()->route('messages.show', $user);
    }

    private function page(User $me, ?User $with = null): View
    {
        $people = User::reachableBy($me)->with('office')->orderBy('role')->orderBy('username')->get();
        $last = Message::where('sender_id', $me->id)->orWhere('recipient_id', $me->id)->selectRaw('case when sender_id = ? then recipient_id else sender_id end as other, max(id) as last', [$me->id])->groupBy('other')->pluck('last', 'other');
        $unread = $me->receivedMessages()->whereNull('read_at')->selectRaw('sender_id, count(*) as total')->groupBy('sender_id')->pluck('total', 'sender_id');

        return view('messages.index', [
            'people' => $people->sortByDesc(fn ($person) => $last[$person->id] ?? 0)->values(),
            'unread' => $unread,
            'with' => $with,
            'messages' => $with ? Message::between($me, $with)->latest('id')->limit(100)->get()->reverse() : collect(),
        ]);
    }
}
