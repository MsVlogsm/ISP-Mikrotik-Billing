<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MikrotikRouterEvent extends Model
{
    protected $fillable = [
        'router_name',
        'router_log_id',
        'router_time',
        'topics',
        'raw_message',
        'event_type',
        'ppp_username',
        'caller_mac',
        'ip_address',
        'interface_name',
        'link_state',
        'customer_unique_id',
        'customer_name_snapshot',
        'event_hash',
        'captured_at',
    ];

    protected $casts = [
        'captured_at' => 'datetime',
    ];
}
