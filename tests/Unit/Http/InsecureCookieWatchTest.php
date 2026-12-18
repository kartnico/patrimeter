<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Unit\Http;

use Patrimeter\Http\InsecureCookieWatch;
use Patrimeter\Infrastructure\Supervision\Heartbeats;
use Patrimeter\Tests\Support\RecordingLogger;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\EventListener\AbstractSessionListener;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\KernelEvents;

final class InsecureCookieWatchTest extends TestCase
{
    private string $directory;
    private MockClock $clock;
    private Heartbeats $heartbeats;
    private RecordingLogger $logger;
    private InsecureCookieWatch $watch;

    #[\Override]
    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/patrimeter-insecure-cookie-' . bin2hex(random_bytes(6));
        $this->clock = new MockClock('2026-11-15 12:00:00');
        $this->heartbeats = new Heartbeats($this->directory, $this->clock);
        $this->logger = new RecordingLogger();
        $this->watch = new InsecureCookieWatch($this->heartbeats, $this->clock, $this->logger);
    }

    #[\Override]
    protected function tearDown(): void
    {
        $files = glob($this->directory . '/*');
        foreach ($files === false ? [] : $files as $file) {
            unlink($file);
        }
        if (is_dir($this->directory)) {
            rmdir($this->directory);
        }
    }

    public function testAHostCookieOverPlainHttpIsLoggedOnceAnHour(): void
    {
        $request = Request::create('http://patrimeter.example/connexion', 'POST', server: ['REMOTE_ADDR' => '192.168.2.1', 'HTTP_X_FORWARDED_PROTO' => 'https']);

        $this->respond($request, '__Host-patrimeter');
        self::assertCount(1, $this->logger->logs);
        self::assertSame('error', $this->logger->logs[0]['level'], 'niveau écrit par le journal de production');
        self::assertSame(['cookies' => '__Host-patrimeter', 'remote' => '192.168.2.1', 'forwarded' => 'https'], $this->logger->logs[0]['context']);
        self::assertStringContainsString('TRUSTED_PROXIES', $this->logger->logs[0]['message']);
        self::assertSame($this->clock->now()->getTimestamp(), $this->heartbeats->last(Heartbeats::INSECURE_COOKIE), 'signalé par /sante');

        $this->clock->modify('+59 minutes');
        $this->respond($request, '__Secure-patrimeter');
        self::assertCount(1, $this->logger->logs, 'une ligne par heure au plus');

        $this->clock->modify('+1 minute');
        $this->respond($request, '__Secure-patrimeter');
        self::assertCount(2, $this->logger->logs);
    }

    public function testHttpsPlainCookiesAndSubRequestsAreIgnored(): void
    {
        $this->respond(Request::create('https://patrimeter.example/connexion'), '__Host-patrimeter');
        $this->respond(Request::create('http://localhost/connexion'), 'patrimeter');
        $this->respond(Request::create('http://localhost/connexion'), '__Host-patrimeter', HttpKernelInterface::SUB_REQUEST);

        self::assertSame([], $this->logger->logs);
        self::assertNull($this->heartbeats->last(Heartbeats::INSECURE_COOKIE));
    }

    public function testItRunsAfterTheSessionListenerThatAddsTheSessionCookie(): void
    {
        $session = AbstractSessionListener::getSubscribedEvents()[KernelEvents::RESPONSE];
        $watch = InsecureCookieWatch::getSubscribedEvents()[KernelEvents::RESPONSE];
        self::assertIsArray($session);
        self::assertIsArray($watch);
        self::assertLessThan($session[1], $watch[1]);
    }

    private function respond(Request $request, string $cookie, int $type = HttpKernelInterface::MAIN_REQUEST): void
    {
        $response = new Response();
        $response->headers->setCookie(Cookie::create($cookie, 'x'));
        $this->watch->onKernelResponse(new ResponseEvent(self::createStub(HttpKernelInterface::class), $request, $type, $response));
    }
}
