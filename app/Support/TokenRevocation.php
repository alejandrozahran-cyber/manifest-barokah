<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Revoke all API sessions of ONE account; web and Android use the same core. */
class TokenRevocation
{
    public static function allFor(User $actor, string $source): array
    {
        return DB::transaction(function () use ($actor, $source) {
            $user = User::whereKey($actor->id)->lockForUpdate()->firstOrFail();

            // Also remove SOS push registrations for the devices that are
            // no longer signed in. No other account's sessions are touched.
            $revoked = $user->apiTokens()->delete();
            $deviceTokens = $user->deviceTokens()->delete();

            AuditLog::record('api_token.revoked_all',
                $revoked.' token API dicabut dari '.$source.'.', $user,
                actor: $user, details: ['device_tokens_revoked' => $deviceTokens], strict: true);

            return [
                'all_revoked' => true,
                'revoked' => $revoked,
                'device_tokens_revoked' => $deviceTokens,
            ];
        });
    }
}
