<?php

declare(strict_types=1);

namespace Patrimeter\Security\Throttle;

use Patrimeter\Security\PasswordLoginAuthenticator;
use Symfony\Component\HttpFoundation\Request;

/**
 * Key of the limiters counted per address: an IPv4 address as is, an IPv6 address by its /64 network, the smallest
 * block a subscriber receives. Counted address by address, one network would give billions of attempts.
 */
final class ClientNetwork
{
    private const string IPV4_MAPPED_PREFIX = "\0\0\0\0\0\0\0\0\0\0\xff\xff";
    private const int NETWORK_BYTES = 8;

    public static function of(Request $request): string
    {
        return self::key(PasswordLoginAuthenticator::clientIp($request));
    }

    /** "2001:db8:1:2::/64" for any address of that network; an IPv4 address (mapped into IPv6 or not) unchanged. */
    public static function key(string $ip): string
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) === false) {
            return $ip;
        }
        $packed = (string) inet_pton($ip);
        if (str_starts_with($packed, self::IPV4_MAPPED_PREFIX)) {
            return $ip;
        }

        return (string) inet_ntop(substr($packed, 0, self::NETWORK_BYTES) . str_repeat("\0", 16 - self::NETWORK_BYTES)) . '/64';
    }
}
