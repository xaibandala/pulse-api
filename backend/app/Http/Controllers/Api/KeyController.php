<?php

namespace App\Http\Controllers\Api;

use App\Models\ApiKey;
use Illuminate\Http\Request;

class KeyController extends ApiController
{
    public function index(Request $r)
    {
        return $this->ok(ApiKey::where('user_id', $r->user()->id)->latest()->paginate($this->pageSize($r)));
    }

    public function store(Request $r)
    {
        $v = $r->validate(['name' => 'required|string|max:120', 'scopes' => 'required|array|min:1|max:2', 'scopes.*' => 'required|in:read,write|distinct', 'expires_at' => 'nullable|date|after:now']);
        $raw = 'pulse_'.bin2hex(random_bytes(32));
        $key = ApiKey::create([...$v, 'user_id' => $r->user()->id, 'prefix' => substr($raw, 0, 14), 'key_hash' => hash('sha256', $raw)]);
        $this->audit($r, 'created', $key);

        return $this->ok(['key' => $key, 'plain_text_key' => $raw], 201);
    }

    public function destroy(Request $r, int $id)
    {
        $key = ApiKey::where('user_id', $r->user()->id)->findOrFail($id);
        $this->audit($r, 'revoked', $key);
        $key->delete();

        return $this->ok(['message' => 'Key revoked.']);
    }
}
