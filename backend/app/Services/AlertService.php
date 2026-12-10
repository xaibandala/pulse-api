<?php

namespace App\Services;

use App\Jobs\DeliverAlert;
use App\Models\ApiEndpoint;
use App\Models\MonitoringResult;
use App\Models\NotificationConfiguration;
use App\Models\NotificationLog;

class AlertService
{
    public function emit(ApiEndpoint $endpoint, string $event, string $key, MonitoringResult $check): void
    {
        $rules = NotificationConfiguration::where('user_id', $endpoint->project->user_id)->where('active', true)->where(fn ($q) => $q->whereNull('api_endpoint_id')->orWhere('api_endpoint_id', $endpoint->id))->get();
        foreach ($rules as $rule) {
            if (! in_array($event, $rule->events, true)) {
                continue;
            }
            if ($event === 'slow' && $check->response_time_ms < $rule->slow_threshold_ms) {
                continue;
            }
            if ($event === 'repeated_failure' && $endpoint->consecutive_failures < $rule->failure_threshold) {
                continue;
            }
            $log = NotificationLog::firstOrCreate(['event_key' => hash('sha256', "$rule->id:$event:$key")], ['notification_configuration_id' => $rule->id, 'payload' => ['event' => $event, 'endpoint_id' => $endpoint->id, 'endpoint' => $endpoint->name, 'status_code' => $check->status_code, 'response_time_ms' => $check->response_time_ms, 'at' => now()->toIso8601String()]]);
            if ($log->wasRecentlyCreated) {
                DeliverAlert::dispatch($log->id)->afterCommit();
            }
        }
    }
}
