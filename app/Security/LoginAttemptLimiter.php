<?php

namespace App\Security;

use Illuminate\Support\Facades\RateLimiter;

final class LoginAttemptLimiter
{
    public const IDENTITY_IP_MAX_ATTEMPTS = 5;

    public const IP_MAX_ATTEMPTS = 30;

    public const DECAY_SECONDS = 60;

    /**
     * Return cache keys and short pseudonymous fingerprints for one login identity and IP.
     * HMAC keeps both the email identity and IP out of cache keys and logs.
     *
     * @return array{identity_ip: string, ip: string, identity_ip_fingerprint: string, ip_fingerprint: string}
     */
    public function keysFor(string $identity, string $ip): array
    {
        $appKey = (string) config('app.key');
        $normalizedIdentity = mb_strtolower(trim($identity), 'UTF-8');
        $identityIpFingerprint = hash_hmac('sha256', $normalizedIdentity."\0".$ip, $appKey);
        $ipFingerprint = hash_hmac('sha256', $ip, $appKey);

        return [
            'identity_ip' => 'auth:login:identity-ip:'.$identityIpFingerprint,
            'ip' => 'auth:login:ip:'.$ipFingerprint,
            'identity_ip_fingerprint' => substr($identityIpFingerprint, 0, 16),
            'ip_fingerprint' => substr($ipFingerprint, 0, 16),
        ];
    }

    /** Return the wait in seconds when either bucket is exhausted. */
    public function retryAfter(array $keys): ?int
    {
        $wait = 0;

        if (RateLimiter::tooManyAttempts($keys['identity_ip'], self::IDENTITY_IP_MAX_ATTEMPTS)) {
            $wait = max($wait, RateLimiter::availableIn($keys['identity_ip']));
        }

        if (RateLimiter::tooManyAttempts($keys['ip'], self::IP_MAX_ATTEMPTS)) {
            $wait = max($wait, RateLimiter::availableIn($keys['ip']));
        }

        return $wait > 0 ? $wait : null;
    }

    /** Record a failed credential check in both windows. */
    public function recordFailure(array $keys): array
    {
        RateLimiter::hit($keys['identity_ip'], self::DECAY_SECONDS);
        RateLimiter::hit($keys['ip'], self::DECAY_SECONDS);

        return [
            'identity_ip_attempts' => RateLimiter::attempts($keys['identity_ip']),
            'ip_attempts' => RateLimiter::attempts($keys['ip']),
        ];
    }

    /** Clear only this identity/IP pair after successful authentication. */
    public function clearIdentityIp(array $keys): void
    {
        RateLimiter::clear($keys['identity_ip']);
    }
}
