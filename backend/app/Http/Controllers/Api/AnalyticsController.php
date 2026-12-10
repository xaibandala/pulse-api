<?php

namespace App\Http\Controllers\Api;

use Illuminate\Http\Request;

class AnalyticsController extends ApiController
{
    public function summary($query): array
    {
        $s = $query->selectRaw('COUNT(*) as total, SUM(CASE WHEN success = 1 THEN 1 ELSE 0 END) as successful, AVG(response_time_ms) as average_ms, MIN(response_time_ms) as minimum_ms, MAX(response_time_ms) as maximum_ms')->first();
        $total = (int) $s->total;

        return ['checks' => $total, 'uptime' => $total ? round($s->successful / $total * 100, 3) : null, 'failure_rate' => $total ? round(($total - $s->successful) / $total * 100, 3) : null, 'average_ms' => $total ? round($s->average_ms) : null, 'minimum_ms' => $s->minimum_ms, 'maximum_ms' => $s->maximum_ms];
    }

    private function filtered(Request $r)
    {
        $r->validate(['days' => 'nullable|integer|between:1,90', 'endpoint_id' => 'nullable|integer']);

        return $this->results($r)->where('checked_at', '>=', now()->subDays((int) $r->input('days', 7)))->when($r->endpoint_id, fn ($q) => $q->where('api_endpoint_id', $r->endpoint_id));
    }

    public function dashboard(Request $r)
    {
        return $this->ok([...$this->summary($this->filtered($r)), 'total_endpoints' => $this->endpoints($r)->count(),
            'online' => $this->endpoints($r)->where('active', true)->where('availability', 'online')->count(), 'offline' => $this->endpoints($r)->where('active', true)->where('availability', 'offline')->count(),
            'paused' => $this->endpoints($r)->where('active', false)->count(), 'unknown' => $this->endpoints($r)->where('active', true)->where('availability', 'unknown')->count(),
            'open_incidents' => $this->incidents($r)->whereNull('resolved_at')->count(), 'projects' => $this->projects($r)->count(),
            'recent_incidents' => $this->incidents($r)->with('endpoint:id,name')->latest('started_at')->limit(5)->get(),
            'recent_activity' => $this->results($r)->with('endpoint:id,name,method')->latest('checked_at')->limit(6)->get()]);
    }

    public function series(Request $r)
    {
        $series = $this->filtered($r)->selectRaw('DATE(checked_at) as date, COUNT(*) as checks, SUM(CASE WHEN success = 1 THEN 1 ELSE 0 END) as successful, AVG(response_time_ms) as average_ms, MIN(response_time_ms) as minimum_ms, MAX(response_time_ms) as maximum_ms')->groupByRaw('DATE(checked_at)')->orderBy('date')->get()->map(fn ($s) => ['date' => $s->date, 'checks' => (int) $s->checks, 'uptime' => round($s->successful / $s->checks * 100, 3), 'average_ms' => round($s->average_ms), 'minimum_ms' => $s->minimum_ms, 'maximum_ms' => $s->maximum_ms]);

        return $this->ok(['summary' => $this->summary($this->filtered($r)), 'series' => $series]);
    }
}
