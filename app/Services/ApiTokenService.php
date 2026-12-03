<?php

namespace App\Services;

use App\Models\ApiToken;
use App\Models\User;
use Illuminate\Support\Str;

class ApiTokenService
{
    /** @return array{0: ApiToken, 1: string} модель и открытый токен (показывается один раз) */
    public function create(User $user, string $name): array
    {
        $plain = Str::random(48);

        $token = new ApiToken(['name' => $name]);
        $token->user_id = $user->id;
        $token->token_hash = ApiToken::hash($plain); 
        $token->save();

        return [$token, $plain];
    }

    public function revoke(ApiToken $token): void
    {
        if ($token->revoked_at === null) {
            $token->revoked_at = now();
            $token->save();
        }
    }

    public function findActive(?string $plain): ?ApiToken
    {
        if ($plain === null || $plain === '') {
            return null;
        }

        return ApiToken::where('token_hash', ApiToken::hash($plain))
            ->whereNull('revoked_at')
            ->first();
    }
}
