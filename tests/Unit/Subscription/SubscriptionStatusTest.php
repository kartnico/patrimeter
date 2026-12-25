<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Unit\Subscription;

use Patrimeter\Subscription\Access;
use Patrimeter\Subscription\SubscriptionStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Every status of a Stripe subscription (https://docs.stripe.com/api/subscriptions/object#subscription_object-status). */
final class SubscriptionStatusTest extends TestCase
{
    #[DataProvider('statuses')]
    public function testEveryStatusOfStripeGivesAnAccess(string $status, ?SubscriptionStatus $expected, ?Access $access, bool $billed): void
    {
        $known = SubscriptionStatus::fromStripe($status);
        self::assertSame($expected, $known);
        self::assertSame($access, $known?->access());
        self::assertSame($billed, $known?->isBilled() ?? false);
    }

    /** @return iterable<string, array{string, ?SubscriptionStatus, ?Access, bool}> */
    public static function statuses(): iterable
    {
        yield 'trial' => ['trialing', SubscriptionStatus::Trialing, Access::Full, true];
        yield 'running' => ['active', SubscriptionStatus::Active, Access::Full, true];
        yield 'last payment declined, retried' => ['past_due', SubscriptionStatus::PastDue, Access::Full, true];
        yield 'stopped' => ['canceled', SubscriptionStatus::Ended, Access::ReadOnly, false];
        yield 'never paid in the end' => ['unpaid', SubscriptionStatus::Ended, Access::ReadOnly, false];
        yield 'suspended' => ['paused', SubscriptionStatus::Ended, Access::ReadOnly, false];
        yield 'first payment in progress' => ['incomplete', null, null, false];
        yield 'first payment given up' => ['incomplete_expired', null, null, false];
    }

    public function testWhatTheAdministratorDecides(): void
    {
        self::assertSame([Access::Full, Access::None], [SubscriptionStatus::Free->access(), SubscriptionStatus::None->access()]);
        self::assertFalse(SubscriptionStatus::Free->isBilled());
    }
}
