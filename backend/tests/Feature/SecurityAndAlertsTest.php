<?php

namespace Tests\Feature;

use App\Jobs\DeliverAlert;
use App\Models\ApiEndpoint;
use App\Models\Incident;
use App\Models\NotificationConfiguration;
use App\Models\NotificationLog;
use App\Models\Project;
use App\Models\User;
use App\Services\MonitoringService;
use App\Services\PublicHttp;
use App\Services\PublicTarget;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SecurityAndAlertsTest extends TestCase
{
    use RefreshDatabase;

    public function test_reset_password_requires_valid_token_and_revokes_sessions(): void
    {
        Notification::fake();
        $u = User::factory()->create(['email' => 'reset@example.com']);
        $u->createToken('old');
        $this->postJson('/api/v1/auth/forgot-password', ['email' => $u->email])->assertOk();
        Notification::assertSentTo($u, ResetPassword::class, function ($notification) use ($u) {
            $this->postJson('/api/v1/auth/reset-password', ['token' => $notification->token, 'email' => $u->email, 'password' => 'NewSecurePassword42', 'password_confirmation' => 'NewSecurePassword42'])->assertOk();

            return true;
        });
        $this->assertSame(0, $u->tokens()->count());
        $this->postJson('/api/v1/auth/login', ['email' => $u->email, 'password' => 'NewSecurePassword42'])->assertOk();
    }

    public function test_project_and_endpoint_policies_protect_foreign_resources(): void
    {
        $owner = User::factory()->create();
        $foreign = User::factory()->create();
        $p = Project::create(['user_id' => $owner->id, 'name' => 'Private', 'environment' => 'production']);
        $e = ApiEndpoint::create(['project_id' => $p->id, 'name' => 'Health', 'url' => 'https://example.com']);
        $this->assertTrue(Gate::forUser($owner)->allows('update', $p));
        $this->assertFalse(Gate::forUser($foreign)->allows('view', $p));
        $this->assertFalse(Gate::forUser($foreign)->allows('delete', $e));
    }

    public function test_only_administrators_can_update_network_configuration(): void
    {
        $u = User::factory()->create();
        $this->withToken($u->createToken('test')->plainTextToken);
        $this->putJson('/api/v1/admin/configuration', ['allowed_hosts' => ['*'], 'max_response_bytes' => 65536])->assertForbidden();
        $u->forceFill(['role_id' => 2])->save();
        $this->app['auth']->forgetGuards();
        $this->putJson('/api/v1/admin/configuration', ['allowed_hosts' => ['8.8.8.8'], 'max_response_bytes' => 65536])->assertOk();
        $this->getJson('/api/v1/admin/configuration')->assertJsonPath('data.allowed_hosts', ['8.8.8.8']);
        $this->assertSame('8.8.8.8', app(PublicTarget::class)->resolve('https://8.8.8.8')['ip']);
        $this->expectException(ValidationException::class);
        app(PublicTarget::class)->resolve('https://9.9.9.9');
    }

    public function test_webhook_failure_is_recorded_without_transport_secrets(): void
    {
        $u = User::factory()->create();
        $rule = NotificationConfiguration::create(['user_id' => $u->id, 'name' => 'Webhook', 'channel' => 'webhook', 'destination' => 'https://example.com/hook?token=secret', 'events' => ['downtime']]);
        $log = NotificationLog::create(['notification_configuration_id' => $rule->id, 'event_key' => 'unique-event', 'payload' => ['event' => 'downtime']]);
        $http = $this->mock(PublicHttp::class);
        $http->shouldReceive('send')->once()->andReturn(['error' => null, 'status_code' => 503]);
        try {
            (new DeliverAlert($log->id))->handle($http);
            $this->fail('Expected retryable delivery failure.');
        } catch (\RuntimeException $e) {
            $this->assertSame('Alert delivery failed.', $e->getMessage());
        }
        $this->assertSame('failed', $log->fresh()->status);
        $this->assertStringNotContainsString('secret', $log->fresh()->error);
    }

    public function test_repeated_failure_alerts_deduplicate_across_incident_threshold(): void
    {
        Queue::fake();
        $u = User::factory()->create();
        $p = Project::create(['user_id' => $u->id, 'name' => 'App', 'environment' => 'production']);
        $e = ApiEndpoint::create(['project_id' => $p->id, 'name' => 'Health', 'url' => 'https://example.com', 'failure_threshold' => 3]);
        NotificationConfiguration::create(['user_id' => $u->id, 'name' => 'Failures', 'channel' => 'email', 'destination' => 'ops@example.com', 'events' => ['repeated_failure'], 'failure_threshold' => 1]);
        $this->mock(PublicHttp::class)->shouldReceive('send')->times(4)->andReturn(['status_code' => 500, 'response_time_ms' => 20, 'response_size' => 2, 'error' => null]);
        for ($i = 0; $i < 4; $i++) {
            app(MonitoringService::class)->check($e);
        }
        $this->assertDatabaseCount('notification_logs', 1);
        $this->assertDatabaseCount('incidents', 1);
    }

    public function test_manual_incident_updates_append_timeline_and_resolved_is_terminal(): void
    {
        $u = User::factory()->create();
        $this->withToken($u->createToken('test')->plainTextToken);
        $p = Project::create(['user_id' => $u->id, 'name' => 'App', 'environment' => 'production']);
        $e = ApiEndpoint::create(['project_id' => $p->id, 'name' => 'Health', 'url' => 'https://example.com']);
        $i = Incident::create(['api_endpoint_id' => $e->id, 'title' => 'Down', 'started_at' => now()]);
        $this->patchJson('/api/v1/incidents/'.$i->id, ['status' => 'identified', 'message' => 'Upstream issue identified.'])->assertOk();
        $this->patchJson('/api/v1/incidents/'.$i->id, ['status' => 'resolved', 'message' => 'Recovered.'])->assertOk();
        $this->patchJson('/api/v1/incidents/'.$i->id, ['status' => 'investigating', 'message' => 'Reopen.'])->assertUnprocessable();
        $this->assertDatabaseCount('incident_updates',2);
    }
}
