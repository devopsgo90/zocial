<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreGroupPostRequest;
use App\Models\Group;
use App\Services\PostService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * TASK-139: posting inside a group. Members-only (GroupPolicy::post);
 * visibility is dictated by the group itself, never the composer.
 */
class GroupPostController extends Controller
{
    public function __construct(private readonly PostService $posts)
    {
    }

    public function store(StoreGroupPostRequest $request, Group $group): RedirectResponse
    {
        $this->authorize('post', $group);

        $data = $request->validated();

        $this->posts->create([
            'user_id' => $request->user()->id,
            'group_id' => $group->id,
            'content' => $data['content'] ?? null,
            // group posts live under group rules; the enum keeps a valid value
            'visibility' => 'public',
        ], $request->file('photos', []), $request->file('video'));

        return back()->with('success', 'Posted to the group.');
    }
}
