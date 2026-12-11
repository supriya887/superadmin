<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class B2cUser extends Authenticatable
{
    use HasApiTokens, Notifiable;
    // Point to your dedicated B2C / customer database connection
    protected $connection = 'pgsql_customer'; // or 'pgsql_b2c'
    protected $table = 'b2c_users';

    protected $fillable = [
        'name',
        'email',
        'mobile',
        'password',
        'gstin',
        'pan_no',
        'company_name',
        'company_address',
        'legal_name',
        'trade_name',
        'gst_status',
        'constitution',
        'nature_of_business',
        'address',
        'city',
        'state',
        'country',
        'pincode',
        'email_verified',
        'status',
        'current_session_token',
    ];

    protected $casts = [
        'email_verified' => 'boolean',
        'status' => 'integer',
    ];

    public function verifications()
    {
        return $this->hasMany(B2cVerification::class, 'b2c_user_id');
    }
}