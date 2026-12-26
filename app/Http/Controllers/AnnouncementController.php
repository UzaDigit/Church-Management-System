<?php

namespace App\Http\Controllers;

use App\Models\Announcement;
use Illuminate\Http\Request;

class AnnouncementController extends Controller
{
    public function store(Request $request)
    {
        $data = $request->validate(['title' => 'required|string|max:120', 'body' => 'required|string|max:3000', 'department_id' => 'nullable|integer|exists:departments,id']);
        abort_unless($request->user()->actsForDepartment(isset($data['department_id']) ? (int) $data['department_id'] : null), 403);
        Announcement::create($data + ['user_id' => $request->user()->id]);

        return $this->done(__('Posted'));
    }

    public function destroy(Request $request, Announcement $announcement)
    {
        abort_unless($request->user()->isAdmin() || $announcement->user_id === $request->user()->id, 403);
        $announcement->delete();

        return $this->done(__('Removed'));
    }
}
