<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class NotificationConfiguration extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['destination'];

    protected function casts(): array
    {
        return ['destination' => 'encrypted', 'events' => 'array', 'active' => 'boolean'];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function endpoint()
    {
        return $this->belongsTo(ApiEndpoint::class, 'api_endpoint_id');
    }
}
