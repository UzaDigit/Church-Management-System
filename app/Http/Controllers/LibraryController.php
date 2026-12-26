<?php

namespace App\Http\Controllers;

use App\Models\Resource;
use Illuminate\Http\Request;

class LibraryController extends Controller
{
    public function index()
    {
        return Resource::orderByRaw('week is null')->orderBy('week')->latest('id')->get(['id', 'title', 'description', 'url', 'kind', 'week']);
    }

    public function store(Request $request)
    {
        abort_unless($request->user()->managesLibrary(), 403);
        Resource::create($request->validate(['title' => 'required|string|max:160', 'description' => 'nullable|string|max:600', 'url' => 'required|url:https|max:500', 'kind' => 'required|in:video,audio,document,book,link', 'week' => 'nullable|integer|min:1|max:10']) + ['user_id' => $request->user()->id]);

        return $this->done(__('Saved'));
    }

    public function destroy(Request $request, Resource $resource)
    {
        abort_unless($request->user()->isAdmin() || ($request->user()->managesLibrary() && $resource->user_id === $request->user()->id), 403);
        $resource->delete();

        return $this->done(__('Removed'));
    }
}
