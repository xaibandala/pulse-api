<?php

namespace App\Http\Controllers\Api;

use App\Models\Project;
use Illuminate\Http\Request;

class ProjectController extends ApiController
{
    private function rules(): array
    {
        return ['name' => 'required|string|max:120', 'description' => 'nullable|string|max:2000', 'environment' => 'required|in:development,staging,production'];
    }

    public function index(Request $r)
    {
        return $this->ok($this->projects($r)->withCount('endpoints')->latest()->paginate($this->pageSize($r)));
    }

    public function store(Request $r)
    {
        $p = Project::create([...$r->validate($this->rules()), 'user_id' => $r->user()->id]);
        $this->audit($r, 'created', $p);

        return $this->ok($p, 201);
    }

    public function show(Request $r, int $id)
    {
        $p = $this->projects($r)->with('endpoints')->findOrFail($id);
        $p->setAttribute('analytics', app(AnalyticsController::class)->summary($this->results($r)->whereIn('api_endpoint_id', $p->endpoints->pluck('id'))));

        return $this->ok($p);
    }

    public function update(Request $r, int $id)
    {
        $p = $this->projects($r)->findOrFail($id);
        $p->update($r->validate($this->rules()));
        $this->audit($r, 'updated', $p);

        return $this->ok($p);
    }

    public function destroy(Request $r, int $id)
    {
        $p = $this->projects($r)->findOrFail($id);
        $this->audit($r, 'deleted', $p);
        $p->delete();

        return $this->ok(['message' => 'Project deleted.']);
    }
}
