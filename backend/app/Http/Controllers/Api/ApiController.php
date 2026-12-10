<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ApiEndpoint;
use App\Models\Incident;
use App\Models\MonitoringResult;
use App\Models\Project;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ApiController extends Controller
{
    protected function projects(Request $r)
    {
        return Project::query()->when(! $r->user()->isAdmin(), fn ($q) => $q->where('user_id', $r->user()->id));
    }

    protected function endpoints(Request $r)
    {
        return ApiEndpoint::query()->whereIn('project_id', $this->projects($r)->select('id'));
    }

    protected function results(Request $r)
    {
        return MonitoringResult::query()->whereIn('api_endpoint_id', $this->endpoints($r)->select('id'));
    }

    protected function incidents(Request $r)
    {
        return Incident::query()->whereIn('api_endpoint_id', $this->endpoints($r)->select('id'));
    }

    protected function ok($data = null, int $status = 200)
    {
        return response()->json(['data' => $data], $status);
    }

    protected function audit(Request $r, string $action, $model): void
    {
        DB::table('audit_logs')->insert(['user_id' => $r->user()->id, 'action' => $action, 'resource' => class_basename($model), 'resource_id' => $model->id, 'created_at' => now(), 'updated_at' => now()]);
    }

    protected function pageSize(Request $r): int
    {
        return min(100, max(1, (int) $r->input('per_page', 20)));
    }
}
