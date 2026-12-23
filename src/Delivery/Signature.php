<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Delivery;

use Illuminate\Support\Facades\Date;

/**
 * Signs and verifies webhook requests with the shared secret.
 *
 * Rubric's own requests send `X-Rubric-Signature: t={timestamp},v1={hmac}`,
 * an HMAC-SHA256 of the timestamp and body. They are refused once they are
 * five minutes off, and the webhook takes each one only once, so a captured
 * upload can't be replayed. GitHub's push webhooks send
 * `X-Hub-Signature-256: sha256={hmac}` of the body alone.
 */
final class Signature
{
    public const string HEADER = 'X-Rubric-Signature';

    public const string GITHUB_HEADER = 'X-Hub-Signature-256';

    public const int TOLERANCE = 300;

    public static function sign(string $body, string $secret, ?int $timestamp = null): string
    {
        $timestamp ??= Date::now()->getTimestamp();

        return 't='.$timestamp.',v1='.hash_hmac('sha256', $timestamp.'.'.$body, $secret);
    }

    public static function verify(string $header, string $body, string $secret, ?int $now = null): bool
    {
        if (preg_match('/^t=(\d+),v1=([a-f0-9]{64})$/', trim($header), $match) !== 1) {
            return false;
        }

        if (abs(($now ?? Date::now()->getTimestamp()) - (int) $match[1]) > self::TOLERANCE) {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $match[1].'.'.$body, $secret), $match[2]);
    }

    public static function verifyGitHub(string $header, string $body, string $secret): bool
    {
        return preg_match('/^sha256=([a-f0-9]{64})$/', trim($header), $match) === 1
            && hash_equals(hash_hmac('sha256', $body, $secret), $match[1]);
    }
}
