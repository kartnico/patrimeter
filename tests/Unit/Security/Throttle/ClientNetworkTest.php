<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Unit\Security\Throttle;

use Patrimeter\Security\Throttle\ClientNetwork;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class ClientNetworkTest extends TestCase
{
    public function testAnIpv6AddressCountsForItsWholeNetwork(): void
    {
        self::assertSame('2001:db8:1:2::/64', ClientNetwork::key('2001:db8:1:2::1'));
        self::assertSame('2001:db8:1:2::/64', ClientNetwork::key('2001:0db8:0001:0002:ffff:ffff:ffff:ffff'));
        self::assertSame('2001:db8:1:3::/64', ClientNetwork::key('2001:db8:1:3::1'), 'un autre réseau garde son compteur');
        self::assertSame('::/64', ClientNetwork::key('::1'));
    }

    public function testAnIpv4AddressStaysItself(): void
    {
        self::assertSame('192.0.2.10', ClientNetwork::key('192.0.2.10'));
        self::assertSame('::ffff:192.0.2.10', ClientNetwork::key('::ffff:192.0.2.10'), 'IPv4 vue par un serveur IPv6 : une adresse par client');
        self::assertSame('inconnue', ClientNetwork::key('inconnue'));
    }

    public function testRequest(): void
    {
        self::assertSame('2001:db8::/64', ClientNetwork::of(Request::create('/', server: ['REMOTE_ADDR' => '2001:db8::42'])));
    }
}
