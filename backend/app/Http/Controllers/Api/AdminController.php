<?php

namespace App\Http\Controllers\Api;

use App\Models\User;
use App\Services\PlatformSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminController extends ApiController
{
    public function index(Request $r)
    {
        abort_unless($r->user()->isAdmin(), 403);

        return $this->ok(User::latest()->paginate($this->pageSize($r)));
    }

    public function update(Request $r, int $id)
    {
        abort_unless($r->user()->isAdmin(), 403);
        $v = $r->validate(['name' => 'required|string|max:120', 'role_id' => 'required|integer|in:1,2']);
        abort_if($id === $r->user()->id && (int) $v['role_id'] !== 2, 422, 'You cannot demote your own administrator account.');
        $user = User::findOrFail($id);
        $user->forceFill($v)->save();
        $user->tokens()->delete();
        $this->audit($r, 'updated', $user);

        return $this->ok($user);
    }

    public function configuration(Request $r)
    {
        abort_unless($r->user()->isAdmin(), 403);

        return $this->ok(app(PlatformSettings::class)->get());
    }

    public function saveConfiguration(Request $r)
    {
        abort_unless($r->user()->isAdmin(), 403);
        $v = $r->validate(['allowed_hosts' => 'required|array|min:1|max:100', 'allowed_hosts.*' => ['required', 'string', 'distinct', 'regex:/^(?:\*|[a-z0-9][a-z0-9.:-]{0,252})$/'], 'max_response_bytes' => 'required|integer|between:65536,2097152']);
        DB::table('system_configurations')->updateOrInsert(['key' => 'monitoring'], ['value' => json_encode($v), 'created_at' => now(), 'updated_at' => now()]);
        $this->audit($r, 'configuration_updated', $r->user());

        return $this->configuration($r);
    }
}
