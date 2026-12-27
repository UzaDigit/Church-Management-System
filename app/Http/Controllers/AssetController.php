<?php

namespace App\Http\Controllers;

use Illuminate\Validation\Rule;
use App\Support\Choices;
use App\Models\Asset;
use App\Models\AuditEntry;
use Illuminate\Http\Request;

class AssetController extends Controller
{
    public function index(Request $request)
    {
        abort_unless($request->user()->isStaff() || $request->user()->managesAssets(), 403);

        return Asset::orderBy('name')->get(['id', 'name', 'quantity', 'condition', 'department_id', 'value', 'note']);
    }

    public function save(Request $request, ?Asset $asset = null)
    {
        abort_unless($request->user()->managesAssets(), 403);
        $data = $request->validate(['name' => 'required|string|max:160', 'quantity' => 'required|integer|min:0|max:1000000', 'condition' => ['required', Rule::in(Choices::open('conditions', $asset?->condition))], 'department_id' => 'nullable|exists:departments,id', 'value' => 'nullable|integer|min:0|max:100000000000', 'note' => 'nullable|string|max:300']);
        $asset?->exists ? $asset->update($data) : Asset::create($data);
        AuditEntry::record('Saved property', $data['name']);

        return $this->done(__('Saved'));
    }

    public function destroy(Request $request, Asset $asset)
    {
        abort_unless($request->user()->managesAssets(), 403);
        $asset->delete();
        AuditEntry::record('Removed property', $asset->name);

        return $this->done(__('Removed'));
    }
}
