<?php

namespace App\Console\Commands;

use App\Jobs\MonitorEndpoint;
use App\Models\ApiEndpoint;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class DispatchChecks extends Command
{
    protected $signature = 'monitor:dispatch';

    protected $description = 'Reserve due endpoints and dispatch monitoring jobs';

    public function handle(): int
    {
        ApiEndpoint::where('active', true)->where(fn ($q) => $q->whereNull('next_check_at')->orWhere('next_check_at', '<=', now()))->select('id')->chunkById(100, function ($rows) {
            foreach ($rows as $row) {
                DB::transaction(function () use ($row) {
                    $e = ApiEndpoint::lockForUpdate()->find($row->id);
                    if (! $e || ! $e->active || ($e->next_check_at && $e->next_check_at->isFuture())) {
                        return;
                    }
                    $e->forceFill(['next_check_at' => now()->addSeconds($e->interval_seconds)])->save();
                    MonitorEndpoint::dispatch($e->id)->afterCommit();
                });
            }
        });

        return self::SUCCESS;
    }
}
