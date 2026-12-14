<?php

namespace App\Services\Auth;

use Carbon\CarbonInterface;
use Laravel\Sanctum\PersonalAccessToken;

final class LoginTokenActivity
{
    public const TOKEN_NAME = 'campusbridge-login';

    private const LEGACY_TOKEN_NAME = 'auth-token';

    public function allowsAuthentication(PersonalAccessToken $token): bool
    {
        return match ($token->name) {
            self::LEGACY_TOKEN_NAME => false,
            self::TOKEN_NAME => $this->isWithinActivityWindow($token, now())
                || $this->checkCurrentToken($token, recordActivity: false),
            default => $token->created_at->gt(now()->subMinutes((int) config('sanctum.other_token_expiration'))),
        };
    }

    public function recordActivity(PersonalAccessToken $token): bool
    {
        return $token->name === self::TOKEN_NAME
            && $this->checkCurrentToken($token, recordActivity: true);
    }

    private function checkCurrentToken(PersonalAccessToken $token, bool $recordActivity): bool
    {
        return $token->getConnection()->transaction(function () use ($token, $recordActivity): bool {
            // Read after any competing activity write and check the clock after acquiring the lock.
            $current = $token->newQuery()->lockForUpdate()->find($token->getKey());
            $now = now();

            if ($current === null || $current->name !== self::TOKEN_NAME || ! $this->isWithinActivityWindow($current, $now)) {
                return false;
            }

            if ($recordActivity && $now->gt($current->last_used_at ?? $current->created_at)) {
                $current->forceFill(['last_used_at' => $now])->save();
            }

            return true;
        }, attempts: 3);
    }

    private function isWithinActivityWindow(PersonalAccessToken $token, CarbonInterface $now): bool
    {
        $cutoff = $now->copy()->subMinutes((int) config('sanctum.login_inactivity'));

        return ($token->last_used_at ?? $token->created_at)->gt($cutoff)
            && ($token->expires_at === null || $token->expires_at->gt($now));
    }
}
