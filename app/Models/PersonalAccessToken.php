<?php

namespace App\Models;

use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\PersonalAccessToken as SanctumPersonalAccessToken;

class PersonalAccessToken extends SanctumPersonalAccessToken
{
    public const TYPE_B2B = 'b2b';
    public const TYPE_B2C = 'b2c';

    protected $connection = 'pgsql_auth';

    protected $fillable = [
        'name',
        'token',
        'abilities',
        'expires_at',
        'type',
    ];

    public static function findToken($token)
    {
        if (!is_string($token)) {
            return null;
        }

        $token = trim($token, " \t\n\r\0\x0B\"'");
        if ($token === '') {
            return null;
        }

        if (str_contains($token, '|')) {
            [$id, $plain] = explode('|', $token, 2);
            if ($id === '' || !ctype_digit($id) || $plain === '') {
                return null;
            }
            $token = $id . '|' . $plain;
        }

        return parent::findToken($token);
    }

    public static function stampLoginType(?self $token, string $type): void
    {
        if (!$token) {
            return;
        }

        $type = strtolower(trim($type));
        if (!in_array($type, [self::TYPE_B2B, self::TYPE_B2C], true)) {
            return;
        }

        try {
            if (!Schema::connection($token->getConnectionName())->hasColumn($token->getTable(), 'type')) {
                return;
            }
            $token->forceFill(['type' => $type])->save();
        } catch (\Throwable) {
            // Column may not exist yet on this environment.
        }
    }

    public function isB2b(): bool
    {
        return strtolower((string) ($this->type ?? '')) === self::TYPE_B2B;
    }

    public function isB2c(): bool
    {
        return strtolower((string) ($this->type ?? '')) === self::TYPE_B2C;
    }
}
