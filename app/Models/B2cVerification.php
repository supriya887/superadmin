<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class B2cVerification extends Model
{
    protected $connection = 'pgsql_customer';
    protected $table = 'b2c_verifications';

    protected $fillable = [
        'b2c_user_id',
        'email',
        'otp',
        'type',
        'verified',
        'expires_at',
    ];

    protected $casts = [
        'verified' => 'boolean',
        'expires_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(B2cUser::class, 'b2c_user_id');
    }
}