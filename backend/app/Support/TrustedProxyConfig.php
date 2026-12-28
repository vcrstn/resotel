<?php

namespace App\Support;

class TrustedProxyConfig
{
    /**
     * Private / shared internal network ranges used by Render's ingress and container proxies.
     *
     * @var list<string>
     */
    public const INTERNAL_PROXY_CIDRS = [
        '10.0.0.0/8',
        '100.64.0.0/10',
        '172.16.0.0/12',
        '192.168.0.0/16',
    ];

    /**
     * Cloudflare published IPv4 edge proxy CIDR ranges (Render fronts services with Cloudflare).
     *
     * @see https://www.cloudflare.com/ips-v4
     *
     * @var list<string>
     */
    public const CLOUDFLARE_IPV4_CIDRS = [
        '173.245.48.0/20',
        '103.21.244.0/22',
        '103.22.200.0/22',
        '103.31.4.0/22',
        '141.101.64.0/18',
        '108.162.192.0/18',
        '190.93.240.0/20',
        '188.114.96.0/20',
        '197.234.240.0/22',
        '198.41.128.0/17',
        '162.158.0.0/15',
        '104.16.0.0/13',
        '104.24.0.0/14',
        '172.64.0.0/13',
        '131.0.72.0/22',
    ];

    /**
     * Cloudflare published IPv6 edge proxy CIDR ranges.
     *
     * @see https://www.cloudflare.com/ips-v6
     *
     * @var list<string>
     */
    public const CLOUDFLARE_IPV6_CIDRS = [
        '2400:cb00::/32',
        '2606:4700::/32',
        '2803:f800::/32',
        '2405:b500::/32',
        '2405:8100::/32',
        '2a06:98c0::/29',
        '2c0f:f248::/32',
    ];

    /**
     * Resolve trusted proxies for Laravel's TrustProxies middleware.
     *
     * Using `'REMOTE_ADDR'` together with internal + Cloudflare CIDRs allows Symfony's
     * X-Forwarded-For parser to strip both Render's immediate ingress hop and upstream
     * Cloudflare edge hops, stopping at the real client IP while ignoring any
     * client-spoofed leftmost entries.
     *
     * @return list<string>|string
     */
    public static function proxies(): array|string
    {
        $configured = env('TRUSTED_PROXIES');

        if (is_string($configured) && trim($configured) !== '') {
            $trimmed = trim($configured);

            if ($trimmed === '*' || $trimmed === '**') {
                return $trimmed;
            }

            $parsed = array_values(array_filter(array_map(
                static fn (string $entry): string => trim($entry),
                explode(',', $trimmed)
            )));

            if ($parsed !== []) {
                return $parsed;
            }
        }

        return [
            'REMOTE_ADDR',
            ...self::INTERNAL_PROXY_CIDRS,
            ...self::CLOUDFLARE_IPV4_CIDRS,
            ...self::CLOUDFLARE_IPV6_CIDRS,
        ];
    }
}
