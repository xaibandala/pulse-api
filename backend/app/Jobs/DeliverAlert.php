<?php

namespace App\Jobs;

use App\Models\NotificationLog;
use App\Services\PublicHttp;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;

class DeliverAlert implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 30;

    public function backoff(): array
    {
        return [30, 120, 300];
    }

    public function __construct(public int $logId) {}

    public function handle(PublicHttp $http): void
    {
        $lock = Cache::lock('delivery:'.$this->logId, 40);
        if (! $lock->get()) {
            $this->release(30);

            return;
        }
        try {
            $log = NotificationLog::with('configuration')->find($this->logId);
            if (! $log || $log->status === 'sent' || ! $log->configuration->active) {
                return;
            }
            $log->increment('attempts');
            $rule = $log->configuration;
            try {
                if ($rule->channel === 'email') {
                    Mail::raw(json_encode($log->payload, JSON_PRETTY_PRINT), fn ($m) => $m->to($rule->destination)->subject('PulseAPI: '.$log->payload['event']));
                } else {
                    $response = $http->send($rule->destination, 'POST', ['Content-Type' => 'application/json', 'Idempotency-Key' => $log->event_key], json_encode($log->payload), 10);
                    if ($response['error'] || $response['status_code'] < 200 || $response['status_code'] >= 300) {
                        throw new \RuntimeException('Webhook delivery failed.');
                    }
                }
                $log->update(['status' => 'sent', 'sent_at' => now(), 'error' => null]);
            } catch (\Throwable $e) {
                $log->update(['status' => 'failed', 'error' => 'Delivery failed. Check destination and transport configuration.']);
                throw new \RuntimeException('Alert delivery failed.');
            }
        } finally {
            $lock->release();
        }
    }
}
