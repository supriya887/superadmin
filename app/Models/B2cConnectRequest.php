<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class B2cConnectRequest extends Model
{
    protected $connection = 'pgsql_customer';
    protected $table = 'b2c_connect_requests';

    protected $fillable = [
        'name',
        'email',
        'phone',
        'message',
        'status',
        'source',
    ];

    protected $attributes = [
        'status' => 'new',
        'source' => 'website',
    ];

    protected $casts = [
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];
}
