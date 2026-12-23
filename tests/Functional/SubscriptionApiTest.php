<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Functional;

use Patrimeter\Application\Settings\InstanceSettings;
use Patrimeter\Infrastructure\Persistence\SubscriptionRepository;
use Patrimeter\Subscription\Subscription;
use Patrimeter\Subscription\SubscriptionStatus;
use Patrimeter\Tests\Support\ApiTestCase;
use Patrimeter\Tests\Support\FakeStripe;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;

/** The API and the MCP service follow the subscription like the pages: nothing without one, read only once it is over. */
final class SubscriptionApiTest extends ApiTestCase
{
    #[DataProvider('states')]
    public function testTheApiFollowsTheSubscription(SubscriptionStatus $status, int $read, int $write): void
    {
        $token = $this->personalToken(write: true);
        foreach (['SUBSCRIPTION_ENABLED' => '1', 'STRIPE_SECRET_KEY' => FakeStripe::TEST_KEY, 'SUBSCRIPTION_PRICE_MONTH' => '3'] as $name => $value) {
            self::service(InstanceSettings::class)->save($name, $value);
        }
        self::service(SubscriptionRepository::class)->save(self::owner(), new Subscription($status), '2026-11-15T11:00:00Z');

        self::assertSame($read, $this->api('GET', '/api/v1/accounts', $token)->getStatusCode());
        $type = self::queryInt("SELECT id FROM account_types WHERE code = 'livret_a'");
        $response = $this->api('POST', '/api/v1/accounts', $token, ['name' => 'Livret A', 'type_id' => $type, 'opened_on' => '2026-01-01']);
        self::assertSame($write, $response->getStatusCode());
        if ($write === Response::HTTP_PAYMENT_REQUIRED) {
            self::assertSame('application/problem+json', $response->headers->get('Content-Type'));
            self::assertSame(['title' => 'Abonnement requis', 'status' => 402], $this->json());
        }
        self::assertSame($read === 402, $this->isRefused('list_accounts', $token));
        self::assertSame($write === 402, $this->isRefused('save_statement', $token));
    }

    /** @return iterable<string, array{SubscriptionStatus, int, int}> */
    public static function states(): iterable
    {
        yield 'never subscribed' => [SubscriptionStatus::None, 402, 402];
        yield 'subscribed' => [SubscriptionStatus::Active, 200, 201];
        yield 'over' => [SubscriptionStatus::Ended, 200, 402];
    }

    /** Tool of the MCP service refused for lack of a subscription, whatever it would have answered. */
    private function isRefused(string $tool, string $token): bool
    {
        return $this->api('POST', '/mcp', $token, ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $tool]])->getStatusCode() === 402;
    }
}
