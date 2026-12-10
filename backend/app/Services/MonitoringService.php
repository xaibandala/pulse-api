<?php

namespace App\Services;

use App\Models\ApiEndpoint;
use App\Models\MonitoringResult;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MonitoringService
{
    public function check(ApiEndpoint $endpoint): void
    {
        $endpoint = $endpoint->fresh();
        if (! $endpoint) {
            return;
        }
        try {
            $result = app(PublicHttp::class)->send($endpoint->url, $endpoint->method, $endpoint->headers ?? [], $endpoint->body, $endpoint->timeout_seconds);
        } catch (ValidationException $e) {
            $result = ['status_code' => null, 'response_time_ms' => 0, 'response_size' => 0, 'error' => 'Target rejected by public network policy.'];
        }
        $result['success'] = $result['error'] === null && $result['status_code'] === $endpoint->expected_status;
        $result['slow'] = $result['success'] && $result['response_time_ms'] > $endpoint->slow_threshold_ms;
        if (! $result['success'] && ! $result['error']) {
            $result['error'] = 'Unexpected HTTP status.';
        }
        DB::transaction(function () use ($endpoint, $result) {
            $e = ApiEndpoint::lockForUpdate()->find($endpoint->id);
            if (! $e) {
                return;
            }
            $check = MonitoringResult::create([...$result, 'api_endpoint_id' => $e->id, 'checked_at' => now()]);
            $e->forceFill(['consecutive_failures' => $result['success'] ? 0 : $e->consecutive_failures + 1, 'availability' => $result['success'] ? 'online' : 'offline', 'last_checked_at' => now()])->save();
            $incident = $e->incidents()->whereNull('resolved_at')->first();
            if (! $result['success'] && $e->consecutive_failures >= $e->failure_threshold && ! $incident) {
                $incident = $e->incidents()->create(['title' => $e->name.' is unavailable', 'status' => 'investigating', 'started_at' => now(), 'error_details' => $result['error']]);
                $incident->updates()->create(['status' => 'investigating', 'message' => 'Failure threshold reached. Investigation opened automatically.']);
                app(AlertService::class)->emit($e, 'downtime', 'incident:'.$incident->id, $check);
            } elseif ($result['success'] && $incident) {
                $incident->update(['status' => 'resolved', 'resolved_at' => now()]);
                $incident->updates()->create(['status' => 'resolved', 'message' => 'Endpoint recovered automatically.']);
                app(AlertService::class)->emit($e, 'recovery', 'incident:'.$incident->id, $check);
            }
            if (! $result['success']) {
                app(AlertService::class)->emit($e, 'repeated_failure', 'streak:'.$e->id.':'.($e->results()->where('success', true)->max('id') ?? 0), $check);
            }
            if ($result['success']) {
                app(AlertService::class)->emit($e, 'slow', 'hour:'.$e->id.':'.now()->format('YmdH'), $check);
            }
        });
    }
}
