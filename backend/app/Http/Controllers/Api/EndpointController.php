<?php

namespace App\Http\Controllers\Api;

use App\Jobs\MonitorEndpoint;
use App\Models\ApiEndpoint;
use App\Services\PublicTarget;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class EndpointController extends ApiController
{
    private function validateEndpoint(Request $r): array
    {
        $v = $r->validate(['name' => 'required|string|max:120', 'project_id' => ['required', 'integer', Rule::exists('projects', 'id')->where(fn ($q) => $r->user()->isAdmin() ? $q : $q->where('user_id', $r->user()->id))],
            'url' => 'required|url:http,https|max:2048', 'method' => 'required|in:GET,POST,PUT,PATCH,DELETE', 'headers' => 'sometimes|nullable|array|max:30', 'headers.*' => 'string|max:4096', 'body' => 'sometimes|nullable|string|max:65536',
            'expected_status' => 'required|integer|between:100,599', 'interval_seconds' => 'required|integer|between:60,86400', 'timeout_seconds' => 'required|integer|between:1,30',
            'slow_threshold_ms' => 'required|integer|between:1,30000', 'failure_threshold' => 'required|integer|between:1,20', 'active' => 'required|boolean']);
        app(PublicTarget::class)->resolve($v['url']);
        foreach ($v['headers'] ?? [] as $name => $value) {
            abort_unless(preg_match('/^[A-Za-z0-9-]+$/', $name) && ! preg_match('/[\r\n]/', $value), 422, 'Invalid request header.');
            abort_if(in_array(strtolower($name), ['host', 'connection', 'content-length', 'transfer-encoding', 'proxy-authorization', 'proxy-connection']), 422, 'This header is not permitted.');
        }

        return $v;
    }

    public function index(Request $r)
    {
        $r->validate(['project_id' => 'nullable|integer', 'search' => 'nullable|string|max:120']);

        return $this->ok($this->endpoints($r)->with('project:id,name,environment')->when($r->project_id, fn ($q) => $q->where('project_id', $r->project_id))->when($r->search, fn ($q) => $q->where('name', 'like', '%'.$r->search.'%'))->withAvg('results', 'response_time_ms')->withCount(['results', 'results as successful_checks' => fn ($q) => $q->where('success', true)])->latest()->paginate($this->pageSize($r)));
    }

    public function store(Request $r)
    {
        $e = ApiEndpoint::create($this->validateEndpoint($r));
        $e->forceFill(['next_check_at' => now()])->save();
        $this->audit($r, 'created', $e);

        return $this->ok($e, 201);
    }

    public function show(Request $r, int $id)
    {
        return $this->ok($this->endpoints($r)->with('project')->findOrFail($id));
    }

    public function update(Request $r, int $id)
    {
        $e = $this->endpoints($r)->findOrFail($id);
        $e->update($this->validateEndpoint($r));
        $this->audit($r, 'updated', $e);

        return $this->ok($e);
    }

    public function destroy(Request $r, int $id)
    {
        $e = $this->endpoints($r)->findOrFail($id);
        $this->audit($r, 'deleted', $e);
        $e->delete();

        return $this->ok(['message' => 'Endpoint deleted.']);
    }

    public function test(Request $r, int $id)
    {
        $e = $this->endpoints($r)->findOrFail($id);
        MonitorEndpoint::dispatch($e->id);

        return $this->ok(['message' => 'Check queued. Results appear after the worker processes it.'],202);
    }
}
