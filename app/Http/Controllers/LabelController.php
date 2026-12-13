<?php

namespace App\Http\Controllers;

use App\Models\Label;
use App\Models\Project;
use Illuminate\Http\Request;

class LabelController extends Controller
{
    public function store(Request $request, Project $project)
    {
        $this->authorize('update', $project);

        $data = $request->validate([
            'name'  => ['required', 'string', 'max:50'],
            'color' => ['required', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ]);

        $label = $project->labels()->create($data);

        return response()->json([
            'label' => ['id' => $label->id, 'name' => $label->name, 'color' => $label->color],
        ]);
    }

    public function update(Request $request, Label $label)
    {
        $this->authorize('update', $label->project);

        $data = $request->validate([
            'name'  => ['required', 'string', 'max:50'],
            'color' => ['required', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ]);

        $label->update($data);

        return response()->json([
            'label' => ['id' => $label->id, 'name' => $label->name, 'color' => $label->color],
        ]);
    }

    public function destroy(Label $label)
    {
        $this->authorize('update', $label->project);

        $label->tasks()->detach();
        $label->delete();

        return response()->json(['ok' => true]);
    }
}
