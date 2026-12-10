<?php

namespace App\Http\Controllers\Api;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OperationsController extends ApiController
{
    public function logs(Request $r)
    {
        $r->validate(['endpoint_id' => 'nullable|integer', 'status_code' => 'nullable|integer|between:100,599', 'from' => 'nullable|date', 'to' => 'nullable|date'.($r->filled('from') ? '|after_or_equal:from' : ''), 'search' => 'nullable|string|max:120']);

        return $this->ok($this->results($r)->with('endpoint:id,name,method')->when($r->endpoint_id, fn ($q) => $q->where('api_endpoint_id', $r->endpoint_id))
            ->when($r->status_code, fn ($q) => $q->where('status_code', $r->status_code))->when($r->from, fn ($q) => $q->where('checked_at', '>=', $r->from))->when($r->to, fn ($q) => $q->where('checked_at', '<=', $r->to))
            ->when($r->search, fn ($q) => $q->whereHas('endpoint', fn ($e) => $e->where('name', 'like', '%'.$r->search.'%')))->latest('checked_at')->orderByDesc('id')->paginate($this->pageSize($r)));
    }

    public function log(Request $r, int $id)
    {
        return $this->ok($this->results($r)->with('endpoint:id,name,method')->findOrFail($id));
    }

    public function index(Request $r)
    {
        $r->validate(['status' => 'nullable|in:investigating,identified,monitoring,resolved']);

        return $this->ok($this->incidents($r)->with('endpoint:id,name')->when($r->status, fn ($q) => $q->where('status', $r->status))->latest('started_at')->paginate($this->pageSize($r)));
    }

    public function show(Request $r, int $id)
    {
        return $this->ok($this->incidents($r)->with(['endpoint:id,name', 'updates'])->findOrFail($id));
    }

    public function update(Request $r, int $id)
    {
        $v = $r->validate(['status' => 'required|in:investigating,identified,monitoring,resolved', 'message' => 'required|string|max:2000']);

        return DB::transaction(function () use ($r, $id, $v) {
            $i = $this->incidents($r)->lockForUpdate()->findOrFail($id);
            abort_if($i->resolved_at && $v['status'] !== 'resolved', 422, 'Resolved incidents cannot be reopened.');
            $i->update(['status' => $v['status'], 'resolved_at' => $v['status'] === 'resolved' ? ($i->resolved_at ?? now()) : null]);
            $i->updates()->create($v);
            $this->audit($r, 'updated', $i);

            return $this->ok($i->load('updates'));
        });
    }
}
