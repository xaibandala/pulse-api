<?php

namespace App\Jobs;

use App\Models\ApiEndpoint;
use App\Services\MonitoringService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

class MonitorEndpoint implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 45;

    public function __construct(public int $endpointId) {}

    public function handle(MonitoringService $service): void
    {
        $lock = Cache::lock('endpoint:'.$this->endpointId, 60);
        if (! $lock->get()) {
            return;
        }
        try {
            $endpoint = ApiEndpoint::find($this->endpointId);
            if ($endpoint && $endpoint->active) {
                $service->check($endpoint);
            }
        } finally {
            $lock->release();
        }
    }
}
