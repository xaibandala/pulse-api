<?php

namespace Database\Seeders;

use App\Models\ApiEndpoint;
use App\Models\Incident;
use App\Models\MonitoringResult;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Seeder;

class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('production')) {
            throw new \RuntimeException('Demo seeding is disabled in production.');
        }
        $u = User::firstOrCreate(['email' => 'demo@pulseapi.dev'], ['name' => 'Alex Morgan', 'password' => 'PulseDemo2026!']);
        if (Project::where('user_id', $u->id)->exists()) {
            return;
        }
        $u->forceFill(['role_id' => 2])->save();
        foreach ([['Commerce API', 'production'], ['Identity Services', 'production'], ['Developer Platform', 'staging']] as $index => [$name,$environment]) {
            $p = Project::create(['user_id' => $u->id, 'name' => $name, 'description' => 'Seeded demonstration project. Replace sample targets with your own APIs.', 'environment' => $environment]);
            foreach (['Health check', 'Service status'] as $j => $label) {
                $e = ApiEndpoint::create(['project_id' => $p->id, 'name' => ['Commerce', 'Identity', 'Platform'][$index].' · '.$label, 'url' => 'https://example.com/', 'method' => 'GET', 'interval_seconds' => 300, 'timeout_seconds' => 10, 'failure_threshold' => 3, 'slow_threshold_ms' => 1000, 'active' => false]);
                $rows = [];
                for ($i = 335; $i >= 0; $i--) {
                    $success = ! ($index === 1 && $j === 1 && $i <= 3);
                    $rows[] = ['api_endpoint_id' => $e->id, 'status_code' => $success ? 200 : 503, 'response_time_ms' => 110 + (($i * 17 + $index * 47 + $j * 31) % 180), 'response_size' => 1256, 'success' => $success, 'error' => $success ? null : 'Unexpected HTTP status.', 'checked_at' => now()->subHours($i)->toDateTimeString()];
                }
                foreach (array_chunk($rows, 100) as $chunk) {
                    MonitoringResult::insert($chunk);
                }
                $offline = $index === 1 && $j === 1;
                $e->forceFill(['availability' => $offline ? 'offline' : 'online', 'last_checked_at' => now(), 'consecutive_failures' => $offline ? 4 : 0, 'next_check_at' => now()])->save();
                if ($offline) {
                    $incident = Incident::create(['api_endpoint_id' => $e->id, 'title' => 'Identity service returned HTTP 503', 'status' => 'identified', 'started_at' => now()->subHours(3), 'error_details' => 'Seeded example incident.']);
                    $incident->updates()->create(['status' => 'investigating', 'message' => 'Sample: consecutive failures detected.']);
                    $incident->updates()->create(['status' => 'identified', 'message' => 'Sample: upstream service degradation identified.']);
                }
            }
        }
        $this->command?->info('Demo: demo@pulseapi.dev / PulseDemo2026! — endpoints are paused. Resume them to collect real checks.');
    }
}
