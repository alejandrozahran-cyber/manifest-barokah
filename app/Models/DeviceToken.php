<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/**
 * Satu instalasi FCM terikat ke satu sesi bearer yang masih sah.
 * Registrasi lama tanpa ikatan sesi tidak boleh menerima push.
 */
class DeviceToken extends Model
{
    protected $fillable = [
        'user_id', 'api_token_id', 'registered_role', 'registration_id', 'token', 'platform', 'app_version', 'last_seen_at',
    ];

    protected $hidden = ['token', 'api_token_id', 'registered_role', 'registration_id'];

    protected $casts = [
        'last_seen_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function apiToken(): BelongsTo
    {
        return $this->belongsTo(ApiToken::class);
    }

    /** Filter on live session and current user permissions at dispatch time. */
    public function scopeEligibleForPush(Builder $query): Builder
    {
        return $query
            ->whereNotNull('api_token_id')
            ->whereNotNull('registration_id')
            ->whereHas('apiToken', fn (Builder $token) => $token
                ->whereColumn('api_tokens.user_id', 'device_tokens.user_id')
                ->where('expires_at', '>', now())
                ->where(fn (Builder $scope) => $scope
                    ->whereJsonContains('abilities', 'manifest:admin')
                    ->orWhereJsonContains('abilities', '*')))
            ->whereHas('user', fn (Builder $user) => $user
                ->whereIn(DB::raw('LOWER(TRIM(users.role))'), [
                    User::ROLE_OPERASIONAL, User::ROLE_MARKETING, User::ROLE_TOUR_LEADER, User::ROLE_OWNER,
                ])
                ->whereRaw('LOWER(TRIM(users.role)) = device_tokens.registered_role')
                ->where('must_change_password', false));
    }

    /**
     * A candidate may have been revoked/transferred while OAuth or a
     * previous device's request was in flight. Recheck the same binding,
     * not a new registration occupying the same globally unique token.
     */
    public function sameRegistration(): Builder
    {
        return static::whereKey($this->id)
            ->where('user_id', $this->user_id)
            ->where('api_token_id', $this->api_token_id)
            ->where('registered_role', $this->registered_role)
            ->where('registration_id', $this->registration_id)
            ->where('token', $this->token);
    }

    public function isStillPushEligible(): bool
    {
        $current = $this->sameRegistration()->eligibleForPush()->with('apiToken')->first();

        // Keep the exact same array/ability semantics as API middleware,
        // even if a database's JSON predicate also matches a scalar.
        return $current?->apiToken?->isActive() === true;
    }
}
