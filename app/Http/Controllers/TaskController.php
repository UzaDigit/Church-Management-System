<?php

namespace App\Http\Controllers;

use App\Models\Notice;
use App\Models\Task;
use App\Models\User;
use Illuminate\Http\Request;

class TaskController extends Controller
{
    /** Your own tasks, and for leaders their department's. */
    public function index(Request $request)
    {
        $me = $request->user();

        return Task::with('assignee:id,name')->when(! $me->isAdmin(), fn ($q) => $q->where(fn ($q) => $q->where('assigned_to', $me->id)->when($me->isStaff(), fn ($q) => $q->orWhere('department_id', $me->department_id ?? 0))))
            ->orderByRaw('done_on is not null')->orderByRaw('due_on is null')->orderBy('due_on')->limit(300)->get()
            ->map(fn (Task $t) => $t->only(['id', 'title', 'details', 'department_id', 'due_on', 'done_on', 'assigned_to']) + ['assignee' => $t->assignee?->name, 'mine' => $t->assigned_to === $me->id, 'can_manage' => $me->actsForDepartment($t->department_id)]);
    }

    public function store(Request $request)
    {
        $task = Task::create($this->checked($request) + ['created_by' => $request->user()->id]);
        Notice::send($task->assigned_to, 'New task: '.$task->title, 'Kazi mpya: '.$task->title, 'tasks', 'task');

        return $this->done(__('Saved'));
    }

    /** The words, the day, or who does it. */
    public function update(Request $request, Task $task)
    {
        abort_unless($request->user()->actsForDepartment($task->department_id), 403);
        $task->update($this->checked($request));
        if ($task->wasChanged('assigned_to')) {
            Notice::send($task->assigned_to, 'New task: '.$task->title, 'Kazi mpya: '.$task->title, 'tasks', 'task');
        }

        return $this->done(__('Saved'));
    }

    private function checked(Request $request): array
    {
        $data = $request->validate(['title' => 'required|string|max:190', 'details' => 'nullable|string|max:1000', 'department_id' => 'required|integer|exists:departments,id', 'assigned_to' => 'nullable|integer', 'due_on' => 'nullable|date_format:Y-m-d']);
        abort_unless($request->user()->actsForDepartment((int) $data['department_id']), 403);
        if (($data['assigned_to'] ?? null) && ! User::active()->whereKey($data['assigned_to'])->when(! $request->user()->isAdmin(), fn ($q) => $q->where('department_id', $data['department_id']))->exists()) {
            $this->refuse('assigned_to', __('Choose someone from this department.'));
        }

        return $data;
    }

    public function finish(Request $request, Task $task)
    {
        abort_unless($task->assigned_to === $request->user()->id || $request->user()->actsForDepartment($task->department_id), 403);
        $done = $request->validate(['done' => 'required|boolean'])['done'];
        $task->update(['done_on' => $done ? now()->toDateString() : null]);
        if ($done) {
            Notice::send($task->created_by, 'Task finished: '.$task->title, 'Kazi imekamilika: '.$task->title, 'tasks', 'task');
        }

        return $this->done(__('Saved'));
    }

    public function destroy(Request $request, Task $task)
    {
        abort_unless($request->user()->actsForDepartment($task->department_id), 403);
        $task->delete();

        return $this->done(__('Removed'));
    }
}
