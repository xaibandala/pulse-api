<?php

namespace Tests\Feature;

use App\Jobs\DeliverAlert;
use App\Jobs\MonitorEndpoint;
use App\Models\ApiEndpoint;
use App\Models\ApiKey;
use App\Models\Incident;
use App\Models\MonitoringResult;
use App\Models\NotificationConfiguration;
use App\Models\NotificationLog;
use App\Models\Project;
use App\Models\User;
use App\Services\AlertService;
use App\Services\MonitoringService;
use App\Services\PublicHttp;
use App\Services\PublicTarget;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PulseTest extends TestCase
{
    use RefreshDatabase;

    private function loginUser(): User
    {
        $u = User::factory()->create();
        $this->withToken($u->createToken('test')->plainTextToken);

        return $u;
    }

    private function endpoint(User $user): ApiEndpoint
    {
        $p = Project::create(['user_id' => $user->id, 'name' => 'Payments', 'environment' => 'production']);

        return ApiEndpoint::create(['project_id' => $p->id, 'name' => 'Health', 'url' => 'https://example.com/health', 'failure_threshold' => 2, 'headers' => ['Authorization' => 'secret']]);
    }

    public function test_registration_login_logout_and_protected_routes(): void
    {
        $this->getJson('/api/v1/projects')->assertUnauthorized();
        $this->postJson('/api/v1/auth/register', ['name' => 'Dev', 'email' => 'dev@example.com', 'password' => 'SecurePassword42', 'password_confirmation' => 'SecurePassword42', 'role_id' => 2])->assertCreated()->assertJsonPath('data.user.email', 'dev@example.com');
        $this->assertDatabaseHas('users', ['email' => 'dev@example.com', 'role_id' => 1]);
        $this->postJson('/api/v1/auth/login', ['email' => 'dev@example.com', 'password' => 'wrong'])->assertUnprocessable();
        $token = $this->postJson('/api/v1/auth/login', ['email' => 'dev@example.com', 'password' => 'SecurePassword42'])->assertOk()->json('data.token');
        $this->withToken($token)->getJson('/api/v1/auth/me')->assertOk();
        $this->postJson('/api/v1/auth/logout')->assertOk();
        $this->assertDatabaseMissing('personal_access_tokens', ['token' => hash('sha256', explode('|', $token)[1])]);
    }

    public function test_dashboard_session_survives_requests_and_logout_ends_it(): void
    {
        $user = User::factory()->create();
        $this->withHeader('Origin', 'http://127.0.0.1:5173');

        $this->postJson('/api/v1/auth/session/login', ['email' => $user->email, 'password' => 'password'])
            ->assertOk()
            ->assertJsonPath('data.user.id', $user->id)
            ->assertJsonMissingPath('data.token');
        $this->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.id', $user->id);

        $this->postJson('/api/v1/auth/session/logout')->assertOk();
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_dashboard_registration_establishes_a_session_without_a_bearer_token(): void
    {
        $this->withHeader('Origin', 'http://127.0.0.1:5173');
        $this->postJson('/api/v1/auth/session/register', [
            'name' => 'Dashboard User',
            'email' => 'dashboard@example.com',
            'password' => 'SecurePassword42',
            'password_confirmation' => 'SecurePassword42',
        ])->assertCreated()
            ->assertJsonPath('data.user.email', 'dashboard@example.com')
            ->assertJsonMissingPath('data.token');

        $this->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.email', 'dashboard@example.com');
    }

    public function test_project_crud_and_tenant_isolation(): void
    {
        $u = $this->loginUser();
        $foreign = Project::create(['user_id' => User::factory()->create()->id, 'name' => 'Private', 'environment' => 'staging']);
        $id = $this->postJson('/api/v1/projects', ['name' => 'App', 'environment' => 'production'])->assertCreated()->json('data.id');
        $this->getJson('/api/v1/projects')->assertJsonPath('data.total', 1);
        $this->getJson('/api/v1/projects/'.$foreign->id)->assertNotFound();
        $this->putJson('/api/v1/projects/'.$id, ['name' => 'Updated', 'environment' => 'staging'])->assertOk();
        $this->deleteJson('/api/v1/projects/'.$id)->assertOk();
    }

    public function test_endpoint_crud_validation_and_secrets(): void
    {
        $u = $this->loginUser();
        $e = $this->endpoint($u);
        $payload = ['project_id' => $e->project_id, 'name' => 'Public health', 'url' => 'https://8.8.8.8/', 'method' => 'GET', 'headers' => ['Authorization' => 'Bearer test'], 'expected_status' => 200, 'interval_seconds' => 60, 'timeout_seconds' => 5, 'slow_threshold_ms' => 1000, 'failure_threshold' => 2, 'active' => true];
        $id = $this->postJson('/api/v1/endpoints', $payload)->assertCreated()->assertJsonMissingPath('data.headers')->json('data.id');
        $this->assertNotSame('Bearer test', ApiEndpoint::find($id)->getRawOriginal('headers'));
        $this->putJson('/api/v1/endpoints/'.$id, [...$payload, 'url' => 'http://127.0.0.1'])->assertUnprocessable();
        $this->putJson('/api/v1/endpoints/'.$id, [...$payload, 'headers' => ['Host' => 'internal']])->assertUnprocessable();
        $this->putJson('/api/v1/endpoints/'.$id, [...$payload, 'name' => 'Renamed'])->assertOk();
        $this->deleteJson('/api/v1/endpoints/'.$id)->assertOk();
    }

    public function test_foreign_endpoints_logs_incidents_and_analytics_are_hidden(): void
    {
        $this->loginUser();
        $e = $this->endpoint(User::factory()->create());
        $result = MonitoringResult::create(['api_endpoint_id' => $e->id, 'status_code' => 500, 'response_time_ms' => 40, 'success' => false, 'checked_at' => now()]);
        $incident = Incident::create(['api_endpoint_id' => $e->id, 'title' => 'Private', 'started_at' => now()]);
        $this->getJson('/api/v1/endpoints/'.$e->id)->assertNotFound();
        $this->getJson('/api/v1/logs/'.$result->id)->assertNotFound();
        $this->getJson('/api/v1/incidents/'.$incident->id)->assertNotFound();
        $this->getJson('/api/v1/analytics/dashboard')->assertJsonPath('data.checks', 0)->assertJsonPath('data.uptime', null);
        $this->getJson('/api/v1/admin/users')->assertForbidden();
    }

    public function test_keys_are_hashed_scoped_expiring_and_revocable(): void
    {
        $u = $this->loginUser();
        $response = $this->postJson('/api/v1/api-keys', ['name' => 'CI', 'scopes' => ['read']])->assertCreated();
        $raw = $response->json('data.plain_text_key');
        $id = $response->json('data.key.id');
        $this->assertSame(hash('sha256', $raw), ApiKey::find($id)->key_hash);
        $this->withHeader('X-API-Key', $raw)->getJson('/api/v1/projects')->assertOk();
        $this->postJson('/api/v1/projects', ['name' => 'Blocked', 'environment' => 'production'])->assertForbidden();
        $this->getJson('/api/v1/api-keys')->assertForbidden();
        ApiKey::find($id)->update(['expires_at' => now()->subMinute()]);
        $this->getJson('/api/v1/projects')->assertUnauthorized();
        $this->withoutHeader('X-API-Key')->deleteJson('/api/v1/api-keys/'.$id)->assertOk();
        $this->withHeader('X-API-Key', $raw)->getJson('/api/v1/projects')->assertUnauthorized();
    }

    public function test_public_target_rejects_private_reserved_and_unsafe_urls(): void
    {
        $policy = new PublicTarget;
        foreach (['127.0.0.1', '10.0.0.1', '169.254.169.254', '100.64.0.1', '224.0.0.1', '198.18.0.1', '::1', '::ffff:127.0.0.1', '2001:db8::1'] as $ip) {
            $this->assertFalse($policy->isPublic($ip), $ip);
        }
        $this->assertTrue($policy->isPublic('8.8.8.8'));
        foreach (['http://127.0.0.1', 'https://user:pass@example.com', 'http://8.8.8.8:8080', 'file:///etc/passwd', 'http://[::1]'] as $url) {
            try {
                $policy->resolve($url);
                $this->fail('Unsafe target accepted: '.$url);
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('url', $e->errors());
            }
        }
    }

    public function test_monitoring_opens_one_incident_and_recovers(): void
    {
        Queue::fake();
        $e = $this->endpoint(User::factory()->create());
        $http = $this->mock(PublicHttp::class);
        $http->shouldReceive('send')->times(3)->andReturn(['status_code' => 503, 'response_time_ms' => 25, 'response_size' => 5, 'error' => null]);
        $service = app(MonitoringService::class);
        $service->check($e);
        $this->assertDatabaseCount('incidents', 0);
        $service->check($e);
        $service->check($e);
        $this->assertDatabaseCount('incidents', 1);
        $this->assertDatabaseCount('monitoring_results', 3);
        $http->shouldReceive('send')->once()->andReturn(['status_code' => 200, 'response_time_ms' => 20, 'response_size' => 5, 'error' => null]);
        $service->check($e);
        $this->assertDatabaseHas('incidents', ['status' => 'resolved']);
        $this->assertSame(0, $e->fresh()->consecutive_failures);
        $this->assertDatabaseCount('incident_updates', 2);
    }

    public function test_alerts_deduplicate_and_email_delivers(): void
    {
        Queue::fake();
        Mail::fake();
        $e = $this->endpoint(User::factory()->create());
        NotificationConfiguration::create(['user_id' => $e->project->user_id, 'name' => 'Operations', 'channel' => 'email', 'destination' => 'ops@example.com', 'events' => ['downtime']]);
        $check = MonitoringResult::create(['api_endpoint_id' => $e->id, 'response_time_ms' => 100, 'success' => false, 'checked_at' => now()]);
        app(AlertService::class)->emit($e, 'downtime', 'incident:1', $check);
        app(AlertService::class)->emit($e, 'downtime', 'incident:1', $check);
        $this->assertDatabaseCount('notification_logs', 1);
        (new DeliverAlert(NotificationLog::first()->id))->handle(app(PublicHttp::class));
        $this->assertDatabaseHas('notification_logs', ['status' => 'sent', 'attempts' => 1]);
    }

    public function test_scheduler_reserves_due_endpoints_once(): void
    {
        Queue::fake();
        $this->endpoint(User::factory()->create());
        $this->artisan('monitor:dispatch')->assertSuccessful();
        $this->artisan('monitor:dispatch')->assertSuccessful();
        Queue::assertPushed(MonitorEndpoint::class, 1);
    }

    public function test_log_filters_and_analytics(): void
    {
        $u = $this->loginUser();
        $e = $this->endpoint($u);
        foreach ([200, 500] as $code) {
            MonitoringResult::create(['api_endpoint_id' => $e->id, 'status_code' => $code, 'response_time_ms' => 100, 'success' => $code === 200, 'checked_at' => now()]);
        }
        $this->getJson('/api/v1/logs?status_code=500')->assertJsonPath('data.total', 1);
        $this->getJson('/api/v1/logs?to=2100-01-01')->assertOk()->assertJsonPath('data.total', 2);
        $this->getJson('/api/v1/analytics/uptime?days=7')->assertOk()->assertJsonPath('data.summary.uptime',50);
        $this->getJson('/api/v1/analytics/dashboard')->assertJsonPath('data.checks',2);
    }
}
