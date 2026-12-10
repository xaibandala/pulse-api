<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MonitoringResult extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['success' => 'boolean', 'checked_at' => 'datetime'];
    }

    public function endpoint()
    {
        return $this->belongsTo(ApiEndpoint::class, 'api_endpoint_id');
    }
}
