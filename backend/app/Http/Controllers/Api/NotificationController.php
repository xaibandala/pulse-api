<?php

namespace App\Http\Controllers\Api;

use App\Jobs\DeliverAlert;
use App\Models\NotificationConfiguration;
use App\Models\NotificationLog;
use App\Services\PublicTarget;
use Illuminate\Http\Request;

class NotificationController extends ApiController
{
    private function rulesFor(Request $r): array
    {
        $v = $r->validate(['name' => 'required|string|max:120', 'channel' => 'required|in:email,webhook', 'destination' => 'nullable|string|max:2048', 'api_endpoint_id' => 'nullable|integer', 'events' => 'required|array|min:1', 'events.*' => 'required|in:downtime,recovery,slow,repeated_failure|distinct', 'failure_threshold' => 'required|integer|between:1,20', 'slow_threshold_ms' => 'required|integer|between:1,30000', 'active' => 'required|boolean']);
        if (! empty($v['api_endpoint_id'])) {
            $this->endpoints($r)->whereHas('project', fn ($q) => $q->where('user_id', $r->user()->id))->findOrFail($v['api_endpoint_id']);
        }
        if (! empty($v['destination'])) {
            if ($v['channel'] === 'email') {
                validator($v, ['destination' => 'required|email'])->validate();
            } else {
                abort_unless(str_starts_with($v['destination'], 'https://'), 422, 'Webhook must use HTTPS.');
                app(PublicTarget::class)->resolve($v['destination']);
            }
        } else {
            unset($v['destination']);
        }

        return $v;
    }

    private function owned(Request $r)
    {
        return NotificationConfiguration::where('user_id', $r->user()->id);
    }

    public function configurations(Request $r)
    {
        return $this->ok($this->owned($r)->with('endpoint:id,name')->latest()->paginate($this->pageSize($r)));
    }

    public function index(Request $r)
    {
        return $this->ok(NotificationLog::whereIn('notification_configuration_id', $this->owned($r)->select('id'))->with('configuration:id,name,channel')->latest()->paginate($this->pageSize($r)));
    }

    public function store(Request $r)
    {
        $v = $this->rulesFor($r);
        abort_unless(isset($v['destination']), 422, 'A destination is required.');
        $rule = NotificationConfiguration::create([...$v, 'user_id' => $r->user()->id]);
        $this->audit($r, 'created', $rule);

        return $this->ok($rule, 201);
    }

    public function update(Request $r, int $id)
    {
        $rule = $this->owned($r)->findOrFail($id);
        $v = $this->rulesFor($r);
        abort_if($rule->channel !== $v['channel'] && ! isset($v['destination']), 422, 'Changing channel requires a destination.');
        $rule->update($v);
        $this->audit($r, 'updated', $rule);

        return $this->ok($rule);
    }

    public function destroy(Request $r, int $id)
    {
        $rule = $this->owned($r)->findOrFail($id);
        $this->audit($r, 'deleted', $rule);
        $rule->delete();

        return $this->ok(['message' => 'Rule deleted.']);
    }

    public function retry(Request $r, int $id)
    {
        $log = NotificationLog::whereIn('notification_configuration_id', $this->owned($r)->select('id'))->findOrFail($id);
        abort_unless($log->status === 'failed', 422, 'Only failed deliveries can be retried.');
        DeliverAlert::dispatch($id);

        return $this->ok(['message' => 'Retry queued.'],202);
    }
}
